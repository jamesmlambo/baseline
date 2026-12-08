<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EmployeeStatus;
use App\Enums\RoomFeature;
use App\Enums\TaskType;
use App\Models\ActivityType;
use App\Models\Department;
use App\Models\DutyAssignment;
use App\Models\Employee;
use App\Models\Room;
use App\Models\TaskCategory;
use App\Models\TaskDefinition;
use App\Services\Workforce\RoomResponsibilities;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * WFM-08/11..15: the task catalogue, the "What I Am Doing" buttons and the duties supplied by the client
 * on 2 Dec 2026. Idempotent: definitions and activity types are matched by name, duties are only added
 * once (matched by definition, employee, room/location). Everything stays editable in the admin.
 *
 * Supplied facts only. No frequencies were supplied for Thabo's maintenance or Isaac's pressure washing,
 * so those duties are created switched OFF (nothing is generated) until management sets how often.
 * Rooms that cannot be matched exactly to the room list are reported and left for management.
 */
class WorkforceCatalogueSeeder extends Seeder
{
    /**
     * Thabo's 19 maintenance duties (supplied wording) with the room feature each one needs, if any.
     *
     * @var list<array{0: string, 1: string, 2: ?RoomFeature}>
     */
    public const MAINTENANCE = [
        ['Inspect room lighting', 'Ensure all lights are working.', null],
        ['Service and spray air conditioners', 'Ensure air conditioners are serviced and sprayed appropriately.', RoomFeature::AirConditioner],
        ['Inspect walls, skirting and doors', 'Check wall paint, skirting condition and cleanliness of doors.', null],
        ['Inspect entrance sliding door wheels', 'Ensure the wheels are working properly.', RoomFeature::EntranceSlidingDoor],
        ['Clean and inspect shower heads', 'Clean shower roses and check for leaks.', RoomFeature::Shower],
        ['Inspect shower drains', 'Check shower drainage.', RoomFeature::Shower],
        ['Inspect basin drains', 'Check basin drainage.', null],
        ['Inspect water supply and pressure', 'Ensure both hot and cold water are running with adequate pressure.', null],
        ['Inspect and secure toilet seats', 'Ensure toilet seats are securely fastened.', null],
        ['Inspect bath pop-up plugs and drains', 'Check their operation and drainage.', RoomFeature::Bath],
        ['Inspect shower doors', 'Ensure shower doors move smoothly.', RoomFeature::ShowerDoor],
        ['Inspect freestanding shower hot water supply', 'Ensure freestanding shower spouts dispense hot water.', RoomFeature::FreestandingShower],
        ['Inspect freestanding shower roses', 'Ensure they are not leaking.', RoomFeature::FreestandingShower],
        ['Inspect Family Luxury Room and Vista sliding door alignment', 'Ensure glass sliding doors are aligned with rubber seals.', RoomFeature::GlassSlidingDoor],
        ['Inspect kitchenette water supply', 'Ensure kitchenettes have both hot and cold water.', RoomFeature::Kitchenette],
        ['Inspect kitchen basin drains', 'Check drainage.', RoomFeature::Kitchenette],
        ['Inspect and secure towel rails', 'Ensure towel rails are securely fastened.', RoomFeature::TowelRail],
        ['Clean air conditioner remotes and holders', 'Clean and inspect remotes and holders.', RoomFeature::AirConditioner],
        ['Inspect basin pop-up plugs', 'Ensure proper operation.', null],
    ];

    /**
     * Supplied room groups. Labels are as given; each is matched to one room in the room list.
     *
     * @var array<string, list<string>>
     */
    public const ROOM_GROUPS = [
        'Keneuoe' => ['Room 6', 'Room 3', 'Room 2', 'Room 11', 'Room 9', 'Room 12', 'Villa', 'Room 18'],
        'Thato' => ['Room 4', 'Room 5', 'Room 7', 'Room 16', 'Room 1', 'Room 8', 'Room 10', 'Honeymoon'],
    ];

    /** @var list<string> */
    public array $unmatchedRooms = [];

    /** @var list<string> First names that fit more than one employee, so their duties were not attached. */
    public array $ambiguousPeople = [];

    /** @var list<string> First names that fit no active employee, so their duties were not created. */
    public array $missingPeople = [];

    public function run(): void
    {
        $category = fn (string $name, int $order): TaskCategory => TaskCategory::query()->firstOrCreate(['name' => $name], ['sort_order' => $order]);
        $department = fn (string $name): ?int => Department::query()->where('name', $name)->value('id');

        $housekeeping = $category('Housekeeping', 10);
        $laundry = $category('Laundry', 20);
        $maintenance = $category('Maintenance', 30);
        $grounds = $category('Grounds and cleaning', 40);
        $general = $category('General', 90);

        $define = fn (TaskCategory $category, string $name, TaskType $type, array $extra = []): TaskDefinition => TaskDefinition::query()->firstOrCreate(
            ['name' => $name],
            ['task_category_id' => $category->id, 'task_type' => $type] + $extra,
        );

        $roomCleaning = $define($housekeeping, 'Room cleaning', TaskType::DailyClean, [
            'description' => 'Cleaning a guest room. Whether a room needs a full clean comes from check-outs, stay-overs, deep cleans and management.',
            'applies_to' => TaskDefinition::APPLIES_TO_ROOM, 'department_id' => $department('Housekeeping'),
        ]);
        $massageRoom = $define($housekeeping, 'Massage room cleaning', TaskType::MassageRoom, [
            'description' => 'Clean the massage room before the first treatment of the day.',
            'applies_to' => TaskDefinition::APPLIES_TO_LOCATION, 'department_id' => $department('Housekeeping and Laundry'),
        ]);
        $generalHousekeeping = $define($housekeeping, 'Housekeeping duties', TaskType::General, [
            'description' => 'General housekeeping for the day, as directed by management.',
            'department_id' => $department('Housekeeping and Laundry'),
        ]);
        $laundryDuty = $define($laundry, 'Laundry', TaskType::Laundry, [
            'description' => 'Washing, drying and folding linen and towels.',
            'department_id' => $department('Housekeeping and Laundry'),
        ]);
        $pressureWashing = $define($grounds, 'Pressure washing', TaskType::PressureWashing, [
            'description' => 'Pressure washing at the chosen location.',
            'applies_to' => TaskDefinition::APPLIES_TO_LOCATION, 'department_id' => $department('General Services'),
            'requires_photo' => true,
        ]);
        $define($general, 'Other duties', TaskType::General, ['description' => 'Any other work, described when it is given.']);

        $maintenanceDepartment = $department('Maintenance');

        foreach (self::MAINTENANCE as [$name, $description, $feature]) {
            $define($maintenance, $name, TaskType::MaintenanceInspection, [
                'description' => $description,
                'applies_to' => TaskDefinition::APPLIES_TO_ROOM,
                'room_feature' => $feature,
                'department_id' => $maintenanceDepartment,
                'checklist' => [$description],
            ]);
        }

        $roomInspection = $define($maintenance, 'Room maintenance inspection', TaskType::MaintenanceInspection, [
            'description' => 'All maintenance checks for one room. Checks that do not fit the room (e.g. kitchenette in a room without one) are left out.',
            'applies_to' => TaskDefinition::APPLIES_TO_ROOM,
            'department_id' => $maintenanceDepartment,
            'checklist' => array_map(fn (array $item): array => ['label' => $item[0], 'feature' => $item[2]?->value], self::MAINTENANCE),
        ]);

        $this->activityTypes($roomCleaning, $massageRoom, $laundryDuty, $pressureWashing);
        $this->duties($roomCleaning, $massageRoom, $generalHousekeeping, $laundryDuty, $pressureWashing, $roomInspection);
    }

    private function activityTypes(TaskDefinition $roomCleaning, TaskDefinition $massageRoom, TaskDefinition $laundry, TaskDefinition $pressureWashing): void
    {
        $types = [
            ['Cleaning', 'work', 'room', $roomCleaning->id, RoomResponsibilities::cleaningTypes(), 'heroicon-o-sparkles', 10],
            ['Laundry', 'work', 'none', $laundry->id, ['laundry'], 'heroicon-o-swatch', 20],
            ['Massage room cleaning', 'work', 'none', $massageRoom->id, ['massage_room'], 'heroicon-o-heart', 30],
            ['Maintenance', 'work', 'task', null, ['maintenance', 'maintenance_inspection', 'repairs', 'painting'], 'heroicon-o-wrench-screwdriver', 40],
            ['Pressure washing', 'work', 'location', $pressureWashing->id, ['pressure_washing'], 'heroicon-o-beaker', 50],
            ['Inspection', 'work', 'room', null, ['maintenance_inspection'], 'heroicon-o-clipboard-document-check', 60],
            ['Lunch break', 'break', 'none', null, null, 'heroicon-o-cake', 70],
            ['Other duties', 'work', 'description', null, ['general'], 'heroicon-o-ellipsis-horizontal-circle', 80],
        ];

        foreach ($types as [$name, $kind, $needs, $definitionId, $taskTypes, $icon, $order]) {
            ActivityType::query()->firstOrCreate(['name' => $name], [
                'kind' => $kind, 'needs' => $needs, 'task_definition_id' => $definitionId, 'task_types' => $taskTypes, 'icon' => $icon, 'sort_order' => $order,
            ]);
        }
    }

    private function duties(TaskDefinition $roomCleaning, TaskDefinition $massageRoom, TaskDefinition $generalHousekeeping, TaskDefinition $laundry, TaskDefinition $pressureWashing, TaskDefinition $roomInspection): void
    {
        // Matched like WorkforceSeeder: someone added in the admin with only a full name ("Thato") is the same person.
        // Exactly one approved, active person, or nobody: with two people of the same first name, one who has left
        // or one still waiting for approval, the duties are left for management and the name is reported.
        $person = function (string $first): ?Employee {
            $matches = Employee::query()
                ->where('is_demo', false)
                ->where('status', EmployeeStatus::Active->value)
                ->where(fn ($query) => $query->whereRaw('lower(first_name) = ?', [strtolower($first)])
                    ->orWhereRaw('lower(full_name) = ?', [strtolower($first)])
                    ->orWhereRaw('lower(full_name) like ?', [strtolower($first).' %']))
                ->orderBy('id')
                ->limit(2)
                ->get();

            if ($matches->count() > 1) {
                $this->ambiguousPeople[] = $first;
            }

            if ($matches->isEmpty()) {
                $this->missingPeople[] = $first;
            }

            return $matches->count() === 1 ? $matches->first() : null;
        };
        $start = CarbonImmutable::today('Africa/Johannesburg')->toDateString();

        $duty = function (TaskDefinition $definition, ?Employee $employee, array $values) use ($start): void {
            if ($employee === null) {
                return;
            }

            DutyAssignment::query()->firstOrCreate(
                ['task_definition_id' => $definition->id, 'employee_id' => $employee->id, 'room_id' => $values['room_id'] ?? null, 'location' => $values['location'] ?? null, 'weekdays' => isset($values['weekdays']) ? json_encode($values['weekdays']) : null],
                $values + ['starts_on' => $start],
            );
        };

        $lehlohonolo = $person('Lehlohonolo');
        $valencia = $person('Valencia');

        // Lehlohonolo: massage room at about 07:30 every working day; laundry Wednesday and Saturday.
        $duty($massageRoom, $lehlohonolo, ['location' => 'Massage room', 'frequency' => 'working_days', 'time_of_day' => '07:30', 'when_off' => 'unassigned']);
        $duty($laundry, $lehlohonolo, ['frequency' => 'weekdays', 'weekdays' => [3, 6], 'when_off' => 'unassigned']);
        // Valencia: laundry Thursday, Friday and Saturday.
        $duty($laundry, $valencia, ['frequency' => 'weekdays', 'weekdays' => [4, 5, 6], 'when_off' => 'unassigned']);
        // Sunday and Monday default for management review: Lehlohonolo housekeeping, Valencia laundry (swap with a hand-over).
        $duty($generalHousekeeping, $lehlohonolo, ['frequency' => 'weekdays', 'weekdays' => [1, 7], 'when_off' => 'unassigned', 'notes' => 'Sunday/Monday default: swaps with Valencia when management decides.']);
        $duty($laundry, $valencia, ['frequency' => 'weekdays', 'weekdays' => [1, 7], 'when_off' => 'unassigned', 'notes' => 'Sunday/Monday default: swaps with Lehlohonolo when management decides.']);

        // Room responsibilities (who gets each room's cleans), not daily cleaning.
        foreach (self::ROOM_GROUPS as $first => $labels) {
            foreach ($labels as $label) {
                $room = $this->matchRoom($label);

                if ($room === null) {
                    $this->unmatchedRooms[] = "{$label} ({$first})";

                    continue;
                }

                $duty($roomCleaning, $person($first), ['room_id' => $room->id, 'frequency' => 'working_days', 'when_off' => 'unassigned']);
            }
        }

        // No frequency or locations supplied yet: created switched off, for management to complete.
        $duty($roomInspection, $person('Thabo'), ['frequency' => 'weekly', 'is_active' => false, 'notes' => 'How often and which rooms: to be set by management. Switched off until then.']);
        $duty($pressureWashing, $person('Isaac'), ['frequency' => 'weekly', 'is_active' => false, 'notes' => 'Locations and frequency: to be supplied. Switched off until then.']);

        $this->ambiguousPeople = array_values(array_unique($this->ambiguousPeople));

        if ($this->ambiguousPeople !== [] && $this->command !== null) {
            $this->command->warn('More than one employee fits these names, so their duties were left for management: '.implode(', ', $this->ambiguousPeople));
        }

        $this->missingPeople = array_values(array_unique($this->missingPeople));

        if ($this->missingPeople !== [] && $this->command !== null) {
            $this->command->warn('No active employee fits these names, so their duties were not created: '.implode(', ', $this->missingPeople));
        }

        if ($this->unmatchedRooms !== [] && $this->command !== null) {
            $this->command->warn('Rooms not matched to the room list (left for management): '.implode(', ', $this->unmatchedRooms));
        }
    }

    /**
     * Exactly one room for a supplied label ("Room 6" → code 6; "Villa" / "Honeymoon" → the one room whose
     * code or name starts with it). Anything missing or ambiguous returns null.
     */
    public function matchRoom(string $label): ?Room
    {
        if (preg_match('/^Room\s+(\d+)$/i', $label, $match) === 1) {
            $rooms = Room::query()->where('code', $match[1])->get();
        } else {
            $rooms = Room::query()->where(fn ($query) => $query->whereRaw('lower(code) = ?', [strtolower($label)])
                ->orWhereRaw('lower(name) like ?', [strtolower($label).'%']))->get();
        }

        return $rooms->count() === 1 ? $rooms->first() : null;
    }
}
