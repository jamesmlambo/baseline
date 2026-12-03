<?php

declare(strict_types=1);

namespace App\Enums;

enum MessageChannel: string
{
    case Sms = 'sms';
    case WhatsApp = 'whatsapp';

    /** MAIL-02: wording staff insert into emails in the Email Centre (free, no spend cap). */
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::Sms => 'SMS',
            self::WhatsApp => 'WhatsApp',
            self::Email => 'Email',
        };
    }

    /**
     * Setting holding this channel's monthly spend cap in cents (MSG-06).
     */
    public function capSettingKey(): string
    {
        return 'messaging.monthly_cap_'.$this->value.'_cents';
    }

    /**
     * Channels sent through a paid provider (spend cap, automations).
     *
     * @return list<self>
     */
    public static function paid(): array
    {
        return [self::WhatsApp, self::Sms];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [self::WhatsApp->value => self::WhatsApp->label(), self::Sms->value => self::Sms->label()];
    }
}
