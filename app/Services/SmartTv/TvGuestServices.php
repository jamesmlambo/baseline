<?php

declare(strict_types=1);

namespace App\Services\SmartTv;

use App\Enums\GuestRequestStatus;
use App\Enums\GuestRequestType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Booking;
use App\Models\GuestMessage;
use App\Models\GuestRequest;
use App\Models\Task;
use App\Models\TvDevice;
use App\Models\TvRequestItem;
use App\Services\Housekeeping\TaskManager;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * TV-10, TV-11: requests and messages from a room TV. They become the same GuestRequest and GuestMessage records
 * the guest portal makes, so reception sees and answers them on the screens it already uses. Every action carries
 * an idempotency key: a TV that sends the same action twice (a retry after a dropped connection) gets the first
 * one back, never a second request.
 */
final class TvGuestServices
{
    public const MAX_MESSAGE_LENGTH = 300;

    public const MAX_NOTE_LENGTH = 200;

    public function __construct(private readonly TaskManager $tasks) {}

    /**
     * @return array{request: GuestRequest, created: bool}
     */
    public function placeRequest(TvDevice $device, Booking $stay, TvRequestItem $item, int $quantity, ?string $note, string $key): array
    {
        $idempotencyKey = $this->key($device, $key);
        $existing = GuestRequest::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing !== null) {
            return ['request' => $this->sameStay($existing, $stay), 'created' => false];
        }

        if (! $item->is_enabled) {
            throw new InvalidArgumentException('That is no longer on the menu.');
        }

        $quantity = max(1, min($item->max_quantity, $quantity));
        $note = $note !== null ? mb_substr(trim($note), 0, self::MAX_NOTE_LENGTH) : '';
        $details = $item->name.($item->max_quantity > 1 ? ' × '.$quantity : '').($note !== '' ? ' · '.$note : '');

        try {
            $request = DB::transaction(function () use ($device, $stay, $item, $details, $idempotencyKey): GuestRequest {
                $request = GuestRequest::query()->create([
                    'booking_id' => $stay->id,
                    'room_id' => $device->room_id,
                    'type' => $item->request_type,
                    'status' => GuestRequestStatus::New,
                    'details' => $details,
                    'source' => GuestRequest::SOURCE_TV,
                    'tv_device_id' => $device->id,
                    'idempotency_key' => $idempotencyKey,
                ]);

                // Room cleaning and maintenance also go to the task list, under the usual assignment rules.
                if ($item->task_type !== null) {
                    $task = $this->tasks->createOnce('tv-request-'.$request->id, $item->task_type, Task::SOURCE_GUEST_REQUEST, [
                        'title' => $item->name.' (guest asked on the TV)',
                        'room_id' => $device->room_id,
                        'booking_id' => $stay->id,
                        'priority' => TaskPriority::Normal,
                        'notes' => $details,
                    ]);
                    $request->forceFill(['task_id' => $task->id])->save();
                }

                return $request;
            });
        } catch (QueryException $exception) {
            // Two copies of the same action arrived together: the first one won.
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            return ['request' => $this->sameStay(GuestRequest::query()->where('idempotency_key', $idempotencyKey)->firstOrFail(), $stay), 'created' => false];
        }

        return ['request' => $request, 'created' => true];
    }

    /**
     * @return array{message: GuestMessage, created: bool}
     */
    public function sendMessage(TvDevice $device, Booking $stay, string $body, string $key): array
    {
        $idempotencyKey = $this->key($device, $key);
        $existing = GuestMessage::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing !== null) {
            return ['message' => $this->sameStay($existing, $stay), 'created' => false];
        }

        $body = trim($body);

        if ($body === '') {
            throw new InvalidArgumentException('Please choose or type a message.');
        }

        try {
            $message = GuestMessage::query()->create([
                'booking_id' => $stay->id,
                'direction' => GuestMessage::IN,
                'body' => mb_substr($body, 0, self::MAX_MESSAGE_LENGTH),
                'channel' => GuestMessage::CHANNEL_TV,
                'tv_device_id' => $device->id,
                'idempotency_key' => $idempotencyKey,
            ]);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            return ['message' => $this->sameStay(GuestMessage::query()->where('idempotency_key', $idempotencyKey)->firstOrFail(), $stay), 'created' => false];
        }

        return ['message' => $message, 'created' => true];
    }

    /**
     * The stay's conversation, newest last. Replies are marked as seen on the TV.
     *
     * @return list<array{id: int, from: string, body: string, at: string}>
     */
    public function conversation(Booking $stay): array
    {
        $messages = GuestMessage::query()->where('booking_id', $stay->id)->latest('id')->limit(50)->get()->reverse()->values();

        GuestMessage::query()->where('booking_id', $stay->id)->where('direction', GuestMessage::OUT)->whereNull('guest_seen_at')->update(['guest_seen_at' => now()]);

        return $messages->map(fn (GuestMessage $message): array => $this->messageData($message))->all();
    }

    /**
     * The stay's requests, newest first (meals and checkout have their own screens).
     *
     * @return list<array{id: int, label: string, status: string, open: bool, at: string}>
     */
    public function requests(Booking $stay): array
    {
        return GuestRequest::query()
            ->with('task')
            ->where('booking_id', $stay->id)
            ->whereNotIn('type', [GuestRequestType::Meal, GuestRequestType::Checkout])
            ->latest('id')->limit(20)->get()
            ->map(fn (GuestRequest $request): array => $this->requestData($request))
            ->values()->all();
    }

    /**
     * @return array{id: int, label: string, status: string, open: bool, at: string}
     */
    public function requestData(GuestRequest $request): array
    {
        return [
            'id' => $request->id,
            'label' => $request->details ?: $request->type->label(),
            'status' => $this->statusFor($request),
            'open' => $request->status->isOpen(),
            'at' => $request->created_at->setTimezone(TvHome::TIMEZONE)->format('H:i'),
        ];
    }

    /**
     * @return array{id: int, from: string, body: string, at: string}
     */
    public function messageData(GuestMessage $message): array
    {
        return [
            'id' => $message->id,
            'from' => $message->direction === GuestMessage::OUT ? 'reception' : 'guest',
            'body' => $message->body,
            'at' => $message->created_at->setTimezone(TvHome::TIMEZONE)->format('j M H:i'),
        ];
    }

    /**
     * What the guest sees: Sent, On its way, Being done (the linked task has started), Done or Cancelled.
     */
    public function statusFor(GuestRequest $request): string
    {
        if ($request->status->isOpen() && $request->task?->status === TaskStatus::InProgress) {
            return 'Being done';
        }

        return $request->status->label();
    }

    private function key(TvDevice $device, string $key): string
    {
        return 'tv-'.$device->id.'-'.$key;
    }

    /**
     * @template T of GuestRequest|GuestMessage
     *
     * @param  T  $record
     * @return T
     */
    private function sameStay(GuestRequest|GuestMessage $record, Booking $stay): GuestRequest|GuestMessage
    {
        if ($record->booking_id !== $stay->id) {
            throw new InvalidArgumentException('That action belongs to another stay.');
        }

        return $record;
    }
}
