<?php

declare(strict_types=1);

namespace App\Services\Staff\Screens;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Staff\LeaveManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * MP-08 / EMP-03: the person's own leave, asking for leave and cancelling it, as on the staff website's My leave, with
 * the same LeaveManager rules.
 */
final class MyLeaveScreen extends StaffAppScreen
{
    public function __construct(private readonly LeaveManager $leave) {}

    public function key(): string
    {
        return 'my-leave';
    }

    public function build(User $user): StaffScreen
    {
        $requests = $this->requestsOf($user)->orderByDesc('starts_on')->limit(50)->get();
        $waiting = $requests->where('status', LeaveStatus::Pending)->count();

        $screen = new StaffScreen('My leave', $waiting > 0 ? "{$waiting} waiting for approval" : null);

        return $screen
            ->list($requests->map(fn (LeaveRequest $request): array => [
                'id' => (string) $request->getKey(),
                'title' => $request->type->label(),
                'subtitle' => collect([
                    $this->days($request),
                    $request->decision_note,
                ])->filter()->implode(' · '),
                'badge' => ['label' => $request->status->label(), 'tone' => self::tone($request->status->color())],
                'icon' => 'sun',
                'muted' => in_array($request->status, [LeaveStatus::Declined, LeaveStatus::Cancelled], true),
                'actions' => $this->canCancel($request)
                    ? [StaffScreen::button('cancel', 'Cancel', style: 'secondary', confirm: 'Cancel this leave?')]
                    : [],
            ])->all(), empty: 'You have not asked for leave yet.')
            ->action('request', 'Ask for leave', [
                StaffScreen::field('type', 'Type', 'select', required: true, options: LeaveType::options()),
                StaffScreen::field('starts_on', 'First day', 'date', required: true),
                StaffScreen::field('ends_on', 'Last day', 'date', required: true),
                StaffScreen::field('reason', 'Reason', 'textarea'),
            ]);
    }

    public function handle(User $user, string $action, ?string $item, array $values): string
    {
        return match ($action) {
            'request' => $this->request($user, $values),
            'cancel' => $this->cancel($user, $item),
            default => $this->refuse(),
        };
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function request(User $user, array $values): string
    {
        $data = $this->validate($values, [
            'type' => ['required', Rule::enum(LeaveType::class)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        return $this->attempt(fn () => $this->leave->request(
            $user->employee()->firstOrFail(),
            LeaveType::from($data['type']),
            CarbonImmutable::parse($data['starts_on'], 'Africa/Johannesburg'),
            CarbonImmutable::parse($data['ends_on'], 'Africa/Johannesburg'),
            filled($data['reason'] ?? null) ? $data['reason'] : null,
            $user,
        ), 'Sent — a manager will reply');
    }

    private function cancel(User $user, ?string $item): string
    {
        $request = $this->requestsOf($user)->find($item) ?? $this->refuse('That leave request was not found.');

        return $this->attempt(fn () => $this->leave->cancel($request, $user), 'Leave cancelled');
    }

    /**
     * @return Builder<LeaveRequest>
     */
    private function requestsOf(User $user): Builder
    {
        return LeaveRequest::query()->whereHas('employee', fn ($query) => $query->where('user_id', $user->getKey()));
    }

    /** Same rule as the web's Cancel button. */
    private function canCancel(LeaveRequest $request): bool
    {
        return $request->status === LeaveStatus::Pending || ($request->status === LeaveStatus::Approved && $request->starts_on->isFuture());
    }

    private function days(LeaveRequest $request): string
    {
        $from = $request->starts_on->format('D j M Y');

        return $request->starts_on->isSameDay($request->ends_on) ? $from : $from.' – '.$request->ends_on->format('D j M Y');
    }
}
