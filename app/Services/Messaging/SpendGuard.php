<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Models\AiCall;
use App\Models\Message;
use App\Models\Setting;
use App\Services\Ai\AiSettings;
use App\Support\Money;

/**
 * Monthly spend cap per channel (MSG-06): owner alert at 80%, and at 100% only critical
 * messages (e.g. payment confirmations, guest-portal codes) still go out.
 * MAIL-06: the same for the Email Centre's AI assistant, in millionths of a US dollar (the provider bills in
 * dollars): owner alert at 80%, and no call that could go over the cap is made.
 */
class SpendGuard
{
    public function cap(MessageChannel $channel): ?Money
    {
        $cap = Setting::get($channel->capSettingKey());

        return is_numeric($cap) && (int) $cap > 0 ? Money::cents((int) $cap) : null;
    }

    public function spentThisMonth(MessageChannel $channel): Money
    {
        return Money::cents((int) Message::query()
            ->where('channel', $channel)
            ->whereIn('status', [MessageStatus::Queued, MessageStatus::Sent, MessageStatus::Delivered])
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('cost_cents'));
    }

    public function percentUsed(MessageChannel $channel): ?int
    {
        $cap = $this->cap($channel);

        return $cap === null ? null : intdiv($this->spentThisMonth($channel)->cents * 100, $cap->cents);
    }

    /**
     * Would one more message of this estimated cost go over the cap?
     */
    public function blocks(MessageChannel $channel, Money $estimate, bool $isCritical): bool
    {
        $cap = $this->cap($channel);

        if ($cap === null || $isCritical) {
            return false;
        }

        return $this->spentThisMonth($channel)->add($estimate)->cents > $cap->cents;
    }

    public function shouldAlert(MessageChannel $channel): bool
    {
        $percent = $this->percentUsed($channel);

        return $percent !== null && $percent >= (int) config('messaging.cap_alert_percent', 80);
    }

    public function aiCapMicroUsd(): ?int
    {
        $cents = app(AiSettings::class)->monthlyCapUsdCents();

        return $cents === null ? null : $cents * 10_000;
    }

    public function aiSpentThisMonthMicroUsd(): int
    {
        return (int) AiCall::query()->where('created_at', '>=', now()->startOfMonth())->sum('cost_micro_usd');
    }

    public function aiPercentUsed(): ?int
    {
        $cap = $this->aiCapMicroUsd();

        return $cap === null ? null : intdiv($this->aiSpentThisMonthMicroUsd() * 100, $cap);
    }

    /**
     * Could one more AI call costing at most this much go over the cap? Without a cap, every call is blocked.
     */
    public function aiBlocks(int $worstCaseMicroUsd): bool
    {
        $cap = $this->aiCapMicroUsd();

        return $cap === null || $this->aiSpentThisMonthMicroUsd() + $worstCaseMicroUsd > $cap;
    }

    public function aiShouldAlert(): bool
    {
        $percent = $this->aiPercentUsed();

        return $percent !== null && $percent >= (int) config('ai.cap_alert_percent', 80);
    }
}
