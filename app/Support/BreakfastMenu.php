<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * The custom breakfast menu as supplied by the client on 22 Dec 2026: one choice from each of sections 1–4 and two
 * from section 5, per guest. A plate is stored as the chosen labels, so an order still reads correctly if the menu
 * later changes.
 */
final class BreakfastMenu
{
    /**
     * @var array<string, array{title: string, choose: int, options: list<string>}>
     */
    public const SECTIONS = [
        'starter' => ['title' => 'Starter / Cereal', 'choose' => 1, 'options' => ['Muesli and yoghurt', 'Oats', 'Cornflakes', 'Weetbix']],
        'bread' => ['title' => 'Bread', 'choose' => 1, 'options' => ['Brown toast', 'White toast']],
        'eggs' => ['title' => 'Eggs', 'choose' => 1, 'options' => ['Sunny-side up (well done)', 'Sunny-side up (medium done)', 'Scrambled eggs', 'Omelette']],
        'fruit' => ['title' => 'Fruits', 'choose' => 1, 'options' => ['Banana', 'Apple']],
        'meats' => ['title' => 'Meats', 'choose' => 2, 'options' => ['Chicken patty', 'Bacon bits', 'Beef patty', 'Bacon strip', 'Pork vienna', 'Chicken vienna', 'Pork bangers']],
    ];

    public const INSTRUCTION = 'Choose one option from each of sections 1–4 and two from section 5.';

    /**
     * Check one guest's plate and return it in menu order: one label per single-choice section, a list for meats.
     *
     * @param  array<string, mixed>  $plate
     * @return array<string, string|list<string>>
     */
    public static function plate(array $plate, int $number): array
    {
        $clean = [];

        foreach (self::SECTIONS as $key => $section) {
            $chosen = array_values(array_unique(array_filter(array_map('strval', (array) ($plate[$key] ?? [])), fn (string $value): bool => $value !== '')));

            if (count($chosen) !== $section['choose'] || array_diff($chosen, $section['options']) !== []) {
                $what = $section['choose'] === 1 ? 'one option' : "{$section['choose']} options";

                throw new InvalidArgumentException("Guest {$number}: please choose {$what} under {$section['title']}.");
            }

            $clean[$key] = $section['choose'] === 1 ? $chosen[0] : $chosen;
        }

        return $clean;
    }

    /**
     * One line per plate for reception and the kitchen, e.g. "Oats · Brown toast · Omelette · Apple · Bacon strip + Pork vienna".
     *
     * @param  array<string, string|list<string>>  $plate
     */
    public static function summary(array $plate): string
    {
        return collect(array_keys(self::SECTIONS))
            ->map(fn (string $key): string => is_array($plate[$key] ?? null) ? implode(' + ', $plate[$key]) : (string) ($plate[$key] ?? '—'))
            ->implode(' · ');
    }
}
