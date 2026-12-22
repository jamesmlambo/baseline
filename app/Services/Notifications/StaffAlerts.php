<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\BookingStatus;
use App\Enums\GuestRequestStatus;
use App\Enums\GuestRequestType;
use App\Enums\KitchenTicketStatus;
use App\Enums\LeaveStatus;
use App\Enums\MailFolderRole;
use App\Enums\PaymentRecordStatus;
use App\Enums\StaffRole;
use App\Enums\TaskPriority;
use App\Filament\Pages\EmailCentre;
use App\Filament\Pages\Messages as AdminMessages;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\ChannelExceptions\ChannelExceptionResource;
use App\Filament\Resources\GuestMessages\GuestMessageResource;
use App\Filament\Resources\GuestRequests\GuestRequestResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\RoomProblems\RoomProblemResource;
use App\Filament\Resources\Tasks\TaskResource;
use App\Filament\Staff\Pages\Messages as StaffMessages;
use App\Filament\Staff\Pages\MyShifts;
use App\Filament\Staff\Resources\Kitchen\KitchenTicketResource;
use App\Filament\Staff\Resources\MyTasks\MyTaskResource;
use App\Models\BookingStatusHistory;
use App\Models\ChannelException;
use App\Models\DutyTransfer;
use App\Models\Employee;
use App\Models\GuestMessage;
use App\Models\GuestRequest;
use App\Models\KitchenTicket;
use App\Models\LeaveRequest;
use App\Models\MailMessage;
use App\Models\Payment;
use App\Models\RoomProblem;
use App\Models\RosterChange;
use App\Models\StaffMessage;
use App\Models\Task;
use App\Models\User;
use App\Services\MailCentre\MailboxAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * NOTIF-01: sound alerts for staff. Each alert kind is a short list of the records that should
 * get someone's attention right now (a new guest request, a task given to me …). The alert centre
 * on every staff page keeps the last list and alerts for anything that is new since then.
 * Nothing is stored: an alert only sounds while the admin or staff app is open.
 */
final class StaffAlerts
{
    /** Guest requests and messages sound again this often while nobody has opened them. */
    public const REPEAT_SECONDS = 60;

    /** Most important first: when several alerts arrive together, only the first sound plays. */
    public const SOUNDS = ['urgent', 'guest', 'kitchen', 'task', 'booking', 'payment', 'message', 'email', 'soft'];

    /** Kinds that keep sounding while they wait. */
    public const GUEST_KINDS = ['guest_request', 'guest_message', 'checkout_request'];

    private const LIMIT = 50;

    /**
     * @return array<string, list<string>>
     */
    public function snapshot(User $user): array
    {
        $snapshot = [];

        foreach ($this->kindsFor($user) as $kind) {
            $snapshot[$kind] = $this->idsFor($kind, $user);
        }

        return $snapshot;
    }

    /**
     * @param  array<string, list<string>>  $before
     * @param  array<string, list<string>>  $after
     * @return list<array{kind: string, sound: string, title: string, body: string, url: string|null, urgent: bool}>
     */
    public function newAlerts(array $before, array $after, User $user, string $panel): array
    {
        $alerts = [];

        foreach ($after as $kind => $ids) {
            // A kind the user did not have before (a role was just added) starts quietly.
            if (! array_key_exists($kind, $before)) {
                continue;
            }

            $new = array_values(array_diff($ids, $before[$kind]));

            if ($new !== []) {
                $alerts[] = $this->describe($kind, $new, $user, $panel);
            }
        }

        $removed = array_values(array_diff($before['my_task'] ?? [], $after['my_task'] ?? []));

        if (array_key_exists('my_task', $after) && $removed !== []) {
            $taken = Task::query()->whereKey($removed)->open()
                ->where(fn (Builder $query) => $query->whereNull('assigned_to')->orWhere('assigned_to', '!=', $user->id))
                ->count();

            if ($taken > 0) {
                $alerts[] = [
                    'kind' => 'task_removed', 'sound' => 'soft', 'urgent' => false,
                    'title' => $taken === 1 ? 'A task was moved off your list' : "{$taken} tasks were moved off your list",
                    'body' => 'Someone else has it now.',
                    'url' => $this->taskUrl($panel),
                ];
            }
        }

        usort($alerts, fn (array $a, array $b): int => array_search($a['sound'], self::SOUNDS, true) <=> array_search($b['sound'], self::SOUNDS, true));

        return $alerts;
    }

    /**
     * @param  array<string, list<string>>  $snapshot
     */
    public function guestsWaiting(array $snapshot): bool
    {
        foreach (self::GUEST_KINDS as $kind) {
            if (($snapshot[$kind] ?? []) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function kindsFor(User $user): array
    {
        $kinds = [];

        if ($user->hasAnyRole([StaffRole::Administrator->value, StaffRole::Owner->value, StaffRole::Manager->value, StaffRole::Receptionist->value])) {
            array_push($kinds, 'guest_request', 'guest_message', 'checkout_request', 'escalated', 'channel_problem', 'booking_confirmed', 'new_email', 'payment_check');
        }

        if ($user->hasAnyRole([StaffRole::Administrator->value, StaffRole::Owner->value, StaffRole::Manager->value])) {
            $kinds[] = 'room_problem';
        }

        if ($user->hasRole(StaffRole::KitchenStaff->value)) {
            $kinds[] = 'kitchen_order';
        }

        array_push($kinds, 'my_task', 'staff_message', 'my_schedule');

        return $kinds;
    }

    /**
     * @return list<string>
     */
    private function idsFor(string $kind, User $user): array
    {
        $ids = match ($kind) {
            'guest_request' => GuestRequest::query()->where('status', GuestRequestStatus::New)->where('type', '!=', GuestRequestType::Checkout)->latest('id')->limit(self::LIMIT)->pluck('id'),
            'checkout_request' => GuestRequest::query()->where('status', GuestRequestStatus::New)->where('type', GuestRequestType::Checkout)->latest('id')->limit(self::LIMIT)->pluck('id'),
            'guest_message' => $this->unreadGuestMessages()->latest('id')->limit(self::LIMIT)->pluck('id'),
            // The level is part of the key, so a request that escalates again alerts again.
            'escalated' => GuestRequest::query()->open()->where('escalation_level', '>', 0)->latest('id')->limit(self::LIMIT)->get(['id', 'escalation_level'])
                ->map(fn (GuestRequest $request): string => "r{$request->id}:{$request->escalation_level}")
                ->concat($this->unreadGuestMessages()->where('escalation_level', '>', 0)->latest('id')->limit(self::LIMIT)->get(['id', 'escalation_level'])
                    ->map(fn (GuestMessage $message): string => "m{$message->id}:{$message->escalation_level}")),
            'channel_problem' => ChannelException::query()->open()->latest('id')->limit(self::LIMIT)->pluck('id'),
            // Bookings confirmed by someone else in the last day (website, channel, a colleague).
            'booking_confirmed' => BookingStatusHistory::query()->where('to_status', BookingStatus::Confirmed->value)
                ->where('created_at', '>=', now()->subDay())
                ->where(fn (Builder $query) => $query->whereNull('changed_by')->orWhere('changed_by', '!=', $user->id))
                ->latest('id')->limit(self::LIMIT)->pluck('id'),
            'new_email' => MailMessage::query()
                ->whereIn('mailbox_id', MailboxAccess::mailboxesFor($user)->select('id'))
                ->where('location', MailFolderRole::Inbox)->where('is_read', false)->where('is_outgoing', false)
                ->where('created_at', '>=', now()->subDays(2))
                ->latest('id')->limit(self::LIMIT)->pluck('id'),
            'payment_check' => Payment::query()->where('status', PaymentRecordStatus::PendingVerification)->latest('id')->limit(self::LIMIT)->pluck('id'),
            'room_problem' => RoomProblem::query()->overdue()->latest('id')->limit(self::LIMIT)->pluck('id'),
            'kitchen_order' => KitchenTicket::query()->where('status', KitchenTicketStatus::New)->latest('id')->limit(self::LIMIT)->pluck('id'),
            // Tasks I gave myself do not alert.
            'my_task' => Task::query()->open()->assignedTo($user)
                ->where(fn (Builder $query) => $query->whereNull('assigned_by')->orWhere('assigned_by', '!=', $user->id))
                ->latest('id')->limit(self::LIMIT)->pluck('id'),
            'staff_message' => StaffMessage::query()->where('recipient_id', $user->id)->whereNull('read_at')->latest('id')->limit(self::LIMIT)->pluck('id'),
            'my_schedule' => $this->scheduleChanges($user),
            default => collect(),
        };

        return $ids->map(fn (mixed $id): string => (string) $id)->values()->all();
    }

    /**
     * @return Builder<GuestMessage>
     */
    private function unreadGuestMessages(): Builder
    {
        return GuestMessage::query()->where('direction', GuestMessage::IN)->whereNull('read_at');
    }

    /**
     * Duty handovers, roster changes and leave answers for me in the last week, made by someone else.
     *
     * @return Collection<int, string>
     */
    private function scheduleChanges(User $user): Collection
    {
        $employeeIds = Employee::query()->where('user_id', $user->id)->pluck('id');

        if ($employeeIds->isEmpty()) {
            return collect();
        }

        $notMine = fn (Builder $query) => $query->whereNull('created_by')->orWhere('created_by', '!=', $user->id);
        $since = now()->subWeek();

        return DutyTransfer::query()->whereIn('employee_id', $employeeIds)->where('created_at', '>=', $since)->where($notMine)->latest('id')->limit(20)->pluck('id')
            ->map(fn (int $id): string => "d{$id}")
            ->concat(RosterChange::query()->whereIn('employee_id', $employeeIds)->where('created_at', '>=', $since)->where($notMine)->latest('id')->limit(20)->pluck('id')
                ->map(fn (int $id): string => "r{$id}"))
            ->concat(LeaveRequest::query()->whereIn('employee_id', $employeeIds)->whereIn('status', [LeaveStatus::Approved, LeaveStatus::Declined])
                ->where('updated_at', '>=', $since)->latest('id')->limit(20)->get(['id', 'status'])
                ->map(fn (LeaveRequest $leave): string => "l{$leave->id}:{$leave->status->value}"));
    }

    /**
     * @param  list<string>  $new
     * @return array{kind: string, sound: string, title: string, body: string, url: string|null, urgent: bool}
     */
    private function describe(string $kind, array $new, User $user, string $panel): array
    {
        $count = count($new);
        $one = $count === 1;

        return match ($kind) {
            'guest_request' => $this->alert($kind, 'guest', $one ? 'New guest request' : "{$count} new guest requests", 'A guest is waiting for reception.', GuestRequestResource::getUrl(panel: 'admin')),
            'checkout_request' => $this->alert($kind, 'guest', 'A guest wants to check out', 'Open the request to check the bill and the room.', GuestRequestResource::getUrl(panel: 'admin')),
            'guest_message' => $this->alert($kind, 'guest', $one ? 'New guest message' : "{$count} new guest messages", 'A guest wrote to reception from their stay page.', GuestMessageResource::getUrl(panel: 'admin')),
            'escalated' => $this->alert($kind, 'urgent', 'A guest has been waiting too long', 'A request or message was not answered in time.', GuestRequestResource::getUrl(panel: 'admin'), urgent: true),
            'channel_problem' => $this->alert($kind, 'urgent', 'A channel booking needs attention', 'Check it before the room is sold twice.', ChannelExceptionResource::getUrl(panel: 'admin'), urgent: true),
            'booking_confirmed' => $this->alert($kind, 'booking', $one ? 'New confirmed booking' : "{$count} new confirmed bookings", $this->bookingDetail($new), BookingResource::getUrl(panel: 'admin')),
            'new_email' => $this->alert($kind, 'email', $one ? 'New email' : "{$count} new emails", 'In the Email Centre inbox.', EmailCentre::getUrl(panel: 'admin')),
            'payment_check' => $this->alert($kind, 'payment', 'A payment needs checking', 'Proof of payment is waiting to be verified.', PaymentResource::getUrl(panel: 'admin')),
            'room_problem' => $this->alert($kind, 'urgent', $one ? 'A room problem is not fixed' : "{$count} room problems are not fixed", 'Found at a room inspection. See Rooms needing attention.', RoomProblemResource::getUrl(panel: 'admin'), urgent: true),
            'kitchen_order' => $this->alert($kind, 'kitchen', $one ? 'New kitchen order' : "{$count} new kitchen orders", 'On the kitchen screen.', KitchenTicketResource::getUrl(panel: 'staff')),
            'my_task' => $this->taskAlert($new, $panel),
            'staff_message' => $this->alert($kind, 'message', $one ? 'New message' : "{$count} new messages", $this->messageDetail($new), $panel === 'staff' ? StaffMessages::getUrl(panel: 'staff') : AdminMessages::getUrl(panel: 'admin')),
            default => $this->alert($kind, 'soft', 'Your duties, shifts or leave changed', 'Have a look at your shifts.', $panel === 'staff' ? MyShifts::getUrl(panel: 'staff') : null),
        };
    }

    /**
     * @return array{kind: string, sound: string, title: string, body: string, url: string|null, urgent: bool}
     */
    private function alert(string $kind, string $sound, string $title, string $body, ?string $url, bool $urgent = false): array
    {
        return ['kind' => $kind, 'sound' => $sound, 'title' => $title, 'body' => $body, 'url' => $url, 'urgent' => $urgent];
    }

    /**
     * @param  list<string>  $new
     * @return array{kind: string, sound: string, title: string, body: string, url: string|null, urgent: bool}
     */
    private function taskAlert(array $new, string $panel): array
    {
        $tasks = Task::query()->whereKey($new)->get(['id', 'title', 'priority']);
        $urgent = $tasks->contains(fn (Task $task): bool => in_array($task->priority, [TaskPriority::Urgent, TaskPriority::High], true));
        $title = $tasks->count() === 1 ? ($urgent ? 'Urgent task for you' : 'New task for you') : $tasks->count().' new tasks for you';

        return $this->alert('my_task', $urgent ? 'urgent' : 'task', $title, $tasks->count() === 1 ? (string) $tasks->first()?->title : 'Open your task list.', $this->taskUrl($panel), $urgent);
    }

    private function taskUrl(string $panel): string
    {
        return $panel === 'staff' ? MyTaskResource::getUrl('index', panel: 'staff') : TaskResource::getUrl(panel: 'admin');
    }

    /**
     * @param  list<string>  $new
     */
    private function bookingDetail(array $new): string
    {
        if (count($new) > 1) {
            return 'Open the bookings list.';
        }

        $reference = BookingStatusHistory::query()->with('booking:id,reference')->find((int) $new[0])?->booking?->reference;

        return $reference !== null ? "Booking {$reference}." : 'Open the bookings list.';
    }

    /**
     * @param  list<string>  $new
     */
    private function messageDetail(array $new): string
    {
        $senders = StaffMessage::query()->whereKey($new)->with('sender:id,name')->get()->pluck('sender.name')->filter()->unique();

        return $senders->isEmpty() ? 'Open your messages.' : 'From '.$senders->join(', ', ' and ').'.';
    }
}
