<?php

declare(strict_types=1);

namespace App\Services\SmartTv;

use App\Actions\Reception\CheckOut;
use App\Enums\BookingStatus;
use App\Enums\GuestRequestStatus;
use App\Enums\GuestRequestType;
use App\Enums\PaymentRecordStatus;
use App\Enums\ReviewStatus;
use App\Enums\TvCheckoutMode;
use App\Models\Booking;
use App\Models\GuestRequest;
use App\Models\Review;
use App\Models\TvDevice;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * TV-14, TV-15: checking out from the room TV. The server decides: in automatic mode a stay that owes nothing, has
 * no payment being checked and no food order still open is checked out at once through the same CheckOut action as
 * reception and the portal (room to Dirty, cleaning task, farewell message, portal access ends). Otherwise, and
 * always in reception-approved mode, reception is asked and checks the guest out as usual. The booking row is
 * locked while deciding, and the answer to a press is kept, so a double press never checks out twice. Optional
 * stars and a comment are saved as the stay's Review and never stop the checkout.
 */
final class TvCheckout
{
    public const MAX_COMMENT_LENGTH = 500;

    public function __construct(
        private readonly TvSettings $settings,
        private readonly CheckOut $checkOut,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function payload(Booking $stay): array
    {
        $mode = $this->settings->checkoutModeFor($stay);
        $blockers = $this->blockers($stay);

        return [
            'mode' => $mode->value,
            'can_check_out_now' => $mode === TvCheckoutMode::Automatic && $blockers === [],
            'reasons' => $blockers,
            'balance' => Money::cents(max(0, $stay->balanceDue()->cents))->format(),
            'requested' => $this->openRequest($stay) !== null,
            'keys_to_return' => CheckOut::keysOutstanding($stay),
            'can_review' => ! $stay->review()->exists(),
            'farewell' => $this->farewell(),
        ];
    }

    /**
     * The answer already given to this press, if the TV is sending it again.
     *
     * @return array<string, mixed>|null
     */
    public function replay(TvDevice $device, string $key): ?array
    {
        $answer = Cache::get($this->pressKey($device, $key));

        return is_array($answer) ? $answer : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function checkOut(TvDevice $device, Booking $stay, string $key, ?int $rating, ?string $comment): array
    {
        if ($rating !== null) {
            $this->saveReview($stay, $rating, $comment);
        }

        $answer = DB::transaction(function () use ($device, $stay, $key): array {
            /** @var Booking $locked */
            $locked = Booking::query()->whereKey($stay->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== BookingStatus::CheckedIn) {
                return ['checked_out' => true, 'message' => $this->settings->farewellText(), 'farewell' => $this->farewell()];
            }

            $blockers = $this->blockers($locked);

            if ($this->settings->checkoutModeFor($locked) === TvCheckoutMode::Automatic && $blockers === []) {
                $this->checkOut->byGuest($locked, 'Checked out by the guest on the room TV'.($device->room !== null ? " ({$device->room->name})" : ''));

                return ['checked_out' => true, 'message' => $this->settings->farewellText(), 'farewell' => $this->farewell()];
            }

            $this->askReception($device, $locked, $blockers, $key);

            return [
                'checked_out' => false,
                'requested' => true,
                'message' => $blockers === []
                    ? 'Reception has your checkout and will finish it shortly. Please leave your keys at reception.'
                    : 'Reception has been told you would like to check out. '.implode(' ', $blockers),
            ];
        });

        Cache::put($this->pressKey($device, $key), $answer, now()->addDay());

        return $answer;
    }

    /**
     * Why the TV cannot check this stay out by itself.
     *
     * @return list<string>
     */
    public function blockers(Booking $stay): array
    {
        $blockers = [];
        $balance = $stay->balanceDue();

        if ($balance->cents > 0) {
            $blockers[] = "There is {$balance->format()} still to pay.";
        }

        if ($stay->payments()->where('status', PaymentRecordStatus::PendingVerification)->exists()) {
            $blockers[] = 'A payment is still being checked.';
        }

        if (GuestRequest::query()->where('booking_id', $stay->id)->where('type', GuestRequestType::Meal)->open()->exists()) {
            $blockers[] = 'A food order is still on its way.';
        }

        return $blockers;
    }

    /**
     * @param  list<string>  $blockers
     */
    private function askReception(TvDevice $device, Booking $stay, array $blockers, string $key): void
    {
        if ($this->openRequest($stay) !== null) {
            return;
        }

        GuestRequest::query()->create([
            'booking_id' => $stay->id,
            'room_id' => $device->room_id,
            'type' => GuestRequestType::Checkout,
            'status' => GuestRequestStatus::New,
            'details' => trim('Guest asked to check out on the TV. '.implode(' ', $blockers)),
            'source' => GuestRequest::SOURCE_TV,
            'tv_device_id' => $device->id,
            'idempotency_key' => 'tv-'.$device->id.'-'.$key,
        ]);
    }

    private function openRequest(Booking $stay): ?GuestRequest
    {
        return GuestRequest::query()->where('booking_id', $stay->id)->where('type', GuestRequestType::Checkout)->open()->first();
    }

    /**
     * TV-15: optional feedback, kept for moderation like a portal review and never published without consent.
     */
    private function saveReview(Booking $stay, int $rating, ?string $comment): void
    {
        try {
            if ($stay->review()->exists()) {
                return;
            }

            Review::query()->create([
                'booking_id' => $stay->id,
                'rating' => max(1, min(5, $rating)),
                'comment' => $comment !== null && trim($comment) !== '' ? mb_substr(trim($comment), 0, self::MAX_COMMENT_LENGTH) : null,
                'consent_to_publish' => false,
                'status' => ReviewStatus::Pending,
            ]);
        } catch (Throwable $exception) {
            // Feedback never stops the checkout.
            report($exception);
        }
    }

    /**
     * @return array{text: string, seconds: int}
     */
    private function farewell(): array
    {
        return ['text' => $this->settings->farewellText(), 'seconds' => $this->settings->farewellSeconds()];
    }

    private function pressKey(TvDevice $device, string $key): string
    {
        return 'tv-checkout:'.$device->id.':'.$key;
    }
}
