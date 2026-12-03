<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * TV-05: how the TV greets the guest. Title and surname by default; first name when there is no title.
 */
enum TvGreetingStyle: string
{
    case TitleSurname = 'title_surname';
    case FirstName = 'first_name';
    case NoName = 'none';

    public function label(): string
    {
        return match ($this) {
            self::TitleSurname => 'Title and surname ("Welcome, Mr Smith"); first name when no title',
            self::FirstName => 'First name ("Welcome, John")',
            self::NoName => 'No name ("Welcome to Lodge@Nyala")',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
