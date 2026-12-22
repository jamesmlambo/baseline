<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The lodge's paper "Housekeeping: Room Inspection Checklist" (client, 22 Dec 2026), in its own words and order.
 * The keys are stored with every inspection and problem: a label may be reworded, a key must not change.
 */
final class RoomInspectionChecklist
{
    public const OK = 'ok';

    public const ATTENTION = 'attention';

    public const NOT_APPLICABLE = 'na';

    /** @var array<string, string> */
    public const RESULTS = [
        self::OK => 'OK',
        self::ATTENTION => 'Needs attention',
        self::NOT_APPLICABLE => 'N/A',
    ];

    /** @var array<string, array<string, string>> */
    public const SECTIONS = [
        'Floor' => [
            'under_bed' => 'Under the bed',
            'windows' => 'Windows are clean',
            'sliding_door' => 'Sliding door is clean',
            'carpets' => 'Carpets are clean',
            'curtains' => 'Curtains are clean',
        ],
        'Bedsheets' => [
            'sheets_clean' => 'Clean',
            'sheets_ironed' => 'Properly ironed',
            'pillows' => 'Pillows are clean',
            'bed_made' => 'Bed is neatly made',
        ],
        'Tea and coffee station' => [
            'coffee' => 'Coffee is available',
            'creamer' => 'Creamer is available',
            'sugar' => 'Sugar is available',
            'rooibos' => 'Rooibos tea',
            'enough_cups' => 'Enough clean cups',
            'cups_2' => '2 cups for 2 guests',
            'cups_4' => '4 cups for 4 guests',
            'glasses_2' => '2 glasses for two guests',
            'glasses_4' => '4 glasses for 4 guests',
            'teaspoons' => 'Teaspoons are clean and available',
            'kettle' => 'Kettle is clean, inside and out',
        ],
        'Bathroom and toiletries' => [
            'toilet_bowl' => 'Inside of toilet bowl is clean',
            'toilet_flush' => 'Toilet flushes properly',
            'toilet_handle' => 'Toilet handle is wiped clean',
            'bathtub' => 'Bathtub is clean and shiny',
            'shower' => 'Shower is clean and shiny',
            'toilet_seat' => 'Toilet seat wiped',
            'bathroom_floor' => 'Bathroom floor is clean',
            'bathroom_mat' => 'Bathroom mat is clean',
        ],
        'Clean towels' => [
            'towels_2' => 'Two towels for 2 people',
            'towels_4' => '4 towels for 4 people',
            'towels_6' => '6 towels for 6 people',
            'toilet_paper' => 'Enough toilet paper',
            'hand_wash' => 'Hand wash is enough',
            'toiletries' => 'Body lotion, shower gel, soap',
            'shower_cap' => 'Shower cap',
            'mirror' => 'Mirror is clean and shiny',
            'taps' => 'Taps wiped and shiny',
            'basin' => 'Basin clean and shiny',
            'dust_bin' => 'Dust bin empty',
        ],
    ];

    /**
     * @return array<string, array{section: string, label: string}>
     */
    public static function items(): array
    {
        $items = [];

        foreach (self::SECTIONS as $section => $labels) {
            foreach ($labels as $key => $label) {
                $items[$key] = ['section' => $section, 'label' => $label];
            }
        }

        return $items;
    }
}
