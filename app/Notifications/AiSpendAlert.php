<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * MAIL-06: tells the owner when the AI assistant has used the alert share of its monthly cap.
 */
class AiSpendAlert extends Notification
{
    public function __construct(public readonly int $spentMicroUsd, public readonly int $capMicroUsd) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $dollars = fn (int $micro): string => 'US$'.number_format($micro / 1_000_000, 2);

        return (new MailMessage)
            ->subject("AI assistant spend is nearing this month's limit — Lodge@Nyala")
            ->line("The Email Centre's AI assistant has used {$dollars($this->spentMicroUsd)} of its {$dollars($this->capMicroUsd)} limit this month.")
            ->line('When the limit is reached the assistant stops until next month; email itself keeps working.')
            ->action('AI assistant settings', url('/admin/ai-assistant'));
    }
}
