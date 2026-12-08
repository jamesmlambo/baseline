<?php

declare(strict_types=1);

namespace App\Services\Messaging\Providers;

use App\Enums\MessageChannel;
use App\Services\Messaging\Contracts\MessageProvider;
use App\Services\Messaging\ProviderReceipt;
use App\Support\Money;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Writes messages to the application log instead of sending them (MSG-01). Costs nothing.
 *
 * On a developer's machine the full text is logged (that is how portal codes are read there).
 * Anywhere else the number is masked and digit runs (codes, references) are blanked, so a
 * forgotten log driver never leaves sign-in codes or phone numbers in the logs (PRIV-01).
 */
class LogProvider implements MessageProvider
{
    public function __construct(private readonly MessageChannel $channel) {}

    public function name(): string
    {
        return 'log';
    }

    public function channel(): MessageChannel
    {
        return $this->channel;
    }

    public function send(string $to, string $body, ?string $providerTemplateId = null): ProviderReceipt
    {
        if (app()->environment('local')) {
            Log::info("[{$this->channel->label()} NOT SENT — log driver] to {$to}: {$body}");
        } else {
            // Away from a developer's own machine the log never holds what was written or who it was for:
            // a message carries the guest's name, stay dates and their private booking link.
            Log::info("[{$this->channel->label()} NOT SENT — log driver]", [
                'to' => Str::mask($to, '•', 0, max(0, mb_strlen($to) - 3)),
                'characters' => mb_strlen($body),
                'template' => $providerTemplateId,
            ]);
        }

        return new ProviderReceipt('log_'.Str::lower(Str::random(16)), Money::zero(), delivered: true);
    }
}
