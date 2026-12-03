<?php

declare(strict_types=1);

namespace App\Enums;

enum TaskStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Paused = 'paused';
    case Blocked = 'blocked';
    case AwaitingMaterials = 'awaiting_materials';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'To do',
            self::InProgress => 'In progress',
            self::Paused => 'Paused',
            self::Blocked => 'Blocked',
            self::AwaitingMaterials => 'Waiting for materials',
            self::Done => 'Done',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::InProgress => 'info',
            self::Paused => 'gray',
            self::Blocked => 'danger',
            self::AwaitingMaterials => 'warning',
            self::Done => 'success',
            self::Cancelled => 'gray',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, self::openCases(), true);
    }

    /**
     * Unfinished work (WFM-10: paused, blocked and waiting for materials still count as open).
     *
     * @return list<self>
     */
    public static function openCases(): array
    {
        return [self::Open, self::InProgress, self::Paused, self::Blocked, self::AwaitingMaterials];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
