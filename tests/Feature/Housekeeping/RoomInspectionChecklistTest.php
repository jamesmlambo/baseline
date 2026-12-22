<?php

declare(strict_types=1);

require_once __DIR__.'/HousekeepingTestHelpers.php';

use App\Enums\StaffRole;
use App\Filament\Pages\RoomInspectionChecklist as ChecklistPage;
use App\Filament\Resources\RoomInspections\Pages\ListRoomInspections;
use App\Filament\Resources\RoomProblems\Pages\ListRoomProblems;
use App\Models\Room;
use App\Models\RoomInspection;
use App\Models\RoomProblem;
use App\Notifications\StaffAlert;
use App\Services\Housekeeping\RoomInspections;
use App\Services\Notifications\StaffAlerts;
use App\Support\RoomInspectionChecklist;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    seedFinanceSettings();
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-06-10 14:00', 'Africa/Johannesburg'));
});

/**
 * Every item OK, except those given.
 *
 * @param  array<string, array{result: string, note?: string, urgent?: bool}>  $except
 * @return array<string, array{result: string, note?: string, urgent?: bool}>
 */
function roomAnswers(array $except = []): array
{
    return $except + array_map(fn (): array => ['result' => RoomInspectionChecklist::OK], RoomInspectionChecklist::items());
}

it('RIC-01 has the 39 items of the paper checklist in its five sections', function (): void {
    expect(array_map('count', RoomInspectionChecklist::SECTIONS))->toBe([
        'Floor' => 5, 'Bedsheets' => 4, 'Tea and coffee station' => 11, 'Bathroom and toiletries' => 8, 'Clean towels' => 11,
    ])->and(RoomInspectionChecklist::items())->toHaveCount(39);
});

it('RIC-02 lets an inspector choose a room on the staff site, answer the checklist and save it with the date', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('staff'));
    $inspector = staffUser(StaffRole::Inspector);
    $room = Room::factory()->create();
    $this->actingAs($inspector);

    $page = Livewire::test(ChecklistPage::class)
        ->assertDontSee('Kettle is clean')
        ->fillForm(['room_id' => $room->id])
        ->assertSee('Kettle is clean, inside and out')
        ->call('save')
        ->assertHasFormErrors(['answers.kettle.result']);

    $page->set('data.answers.kettle', ['result' => 'attention', 'note' => 'Limescale', 'urgent' => false]);

    foreach (array_keys(RoomInspectionChecklist::SECTIONS) as $section) {
        $page->call('markRestOk', $section);
    }

    $page->call('save')->assertHasNoFormErrors()->assertNotified("Inspection of {$room->name} saved");

    $inspection = RoomInspection::query()->sole();
    expect($inspection->room_id)->toBe($room->id)
        ->and($inspection->inspector_id)->toBe($inspector->id)
        ->and($inspection->inspected_at->equalTo(now()))->toBeTrue()
        ->and($inspection->attention_count)->toBe(1)
        ->and(RoomProblem::query()->sole()->only(['item_key', 'note', 'fixed_at']))->toBe(['item_key' => 'kettle', 'note' => 'Limescale', 'fixed_at' => null]);
});

it('RIC-03 refuses an inspection with an item left out, or by someone who may not inspect', function (): void {
    $room = Room::factory()->create();
    $answers = roomAnswers();
    unset($answers['taps']);

    expect(fn () => app(RoomInspections::class)->record($room, staffUser(StaffRole::Inspector), $answers))->toThrow(InvalidArgumentException::class, 'Taps wiped and shiny')
        ->and(fn () => app(RoomInspections::class)->record($room, staffUser(StaffRole::HousekeepingWorker), roomAnswers()))->toThrow(AuthorizationException::class)
        ->and(RoomInspection::query()->count())->toBe(0);
});

it('RIC-04 keeps every past inspection to look back at', function (): void {
    $room = Room::factory()->create();
    $inspector = staffUser(StaffRole::Inspector);
    $first = app(RoomInspections::class)->record($room, $inspector, roomAnswers(['mirror' => ['result' => 'attention', 'note' => 'Cracked']]));
    $this->travel(7)->days();
    $second = app(RoomInspections::class)->record($room, $inspector, roomAnswers());
    $other = RoomInspection::factory()->create();

    $this->actingAs(staffUser(StaffRole::Receptionist));
    Livewire::test(ListRoomInspections::class)
        ->filterTable('room_id', $room->id)
        ->assertCanSeeTableRecords([$second, $first], inOrder: true)
        ->assertCanNotSeeTableRecords([$other])
        ->filterTable('dates', ['from' => '2027-06-10', 'until' => '2027-06-10'])
        ->assertCanSeeTableRecords([$first])
        ->assertCanNotSeeTableRecords([$second])
        ->mountTableAction('open', $first)
        ->assertMountedActionModalSee('Mirror is clean and shiny: needs attention, Cracked');

    expect(staffUser(StaffRole::Owner)->can('delete', $first))->toBeFalse();
});

it('RIC-05 keeps one open problem per item with its first date, and closes it when a later inspection finds it OK', function (): void {
    $room = Room::factory()->create();
    $inspector = staffUser(StaffRole::Inspector);
    $service = app(RoomInspections::class);
    $service->record($room, $inspector, roomAnswers(['shower' => ['result' => 'attention', 'note' => 'Drips']]));
    $foundAt = now();

    $this->travel(2)->days();
    $service->record($room, $inspector, roomAnswers(['shower' => ['result' => 'attention']]));
    expect(RoomProblem::query()->sole()->found_at->equalTo($foundAt))->toBeTrue()
        ->and(RoomProblem::query()->sole()->note)->toBe('Drips');

    // Not applicable says nothing about the problem, so it stays open.
    $service->record($room, $inspector, roomAnswers(['shower' => ['result' => 'na']]));
    expect(RoomProblem::query()->open()->count())->toBe(1);

    $service->record($room, $inspector, roomAnswers());
    expect(RoomProblem::query()->open()->count())->toBe(0)
        ->and(RoomProblem::query()->sole()->fixed_by)->toBe($inspector->id);
});

it('RIC-06 lists rooms needing attention until someone marks the problem fixed, with who and when', function (): void {
    $problem = RoomProblem::factory()->create();
    $worker = staffUser(StaffRole::MaintenanceWorker);
    Filament::setCurrentPanel(Filament::getPanel('staff'));
    $this->actingAs($worker);

    Livewire::test(ListRoomProblems::class)
        ->assertCanSeeTableRecords([$problem])
        ->assertSee($problem->room->name)
        ->callTableAction('markFixed', $problem, ['fix_note' => 'Replaced'])
        ->assertNotified('Marked as fixed')
        ->assertCanNotSeeTableRecords([$problem]);

    expect($problem->fresh()->only(['fixed_by', 'fix_note']))->toBe(['fixed_by' => $worker->id, 'fix_note' => 'Replaced'])
        ->and($problem->fresh()->fixed_at->equalTo(now()))->toBeTrue()
        ->and(fn () => app(RoomInspections::class)->markFixed($problem, $worker))->toThrow(InvalidArgumentException::class)
        ->and(staffUser(StaffRole::KitchenStaff)->can('viewAny', RoomProblem::class))->toBeFalse();
});

it('RIC-07 warns the owner and managers when a problem is not fixed in time, and again while it stays open', function (): void {
    $owner = staffUser(StaffRole::Owner);
    $manager = staffUser(StaffRole::Manager);
    $receptionist = staffUser(StaffRole::Receptionist);
    $problem = RoomProblem::factory()->create();

    $this->travel(2)->days();
    $this->artisan('rooms:warn-unfixed');
    Notification::assertNothingSent();

    $this->travel(1)->days();
    $this->artisan('rooms:warn-unfixed');
    $this->artisan('rooms:warn-unfixed');
    Notification::assertSentToTimes($owner, StaffAlert::class, 1);
    Notification::assertSentToTimes($manager, StaffAlert::class, 1);
    Notification::assertNotSentTo($receptionist, StaffAlert::class);

    $this->travel(3)->days();
    $this->artisan('rooms:warn-unfixed');
    Notification::assertSentToTimes($owner, StaffAlert::class, 2);

    app(RoomInspections::class)->markFixed($problem, $manager);
    $this->travel(3)->days();
    $this->artisan('rooms:warn-unfixed');
    Notification::assertSentToTimes($owner, StaffAlert::class, 2);
});

it('RIC-08 warns about an urgent problem at once and every day after', function (): void {
    $owner = staffUser(StaffRole::Owner);
    $room = Room::factory()->create();
    app(RoomInspections::class)->record($room, staffUser(StaffRole::Inspector), roomAnswers(['toilet_flush' => ['result' => 'attention', 'urgent' => true]]));

    Notification::assertSentTo($owner, StaffAlert::class, fn (StaffAlert $alert): bool => str_contains($alert->subject, $room->name) && str_contains($alert->line, 'Toilet flushes properly'));
    $this->artisan('rooms:warn-unfixed');
    Notification::assertSentToTimes($owner, StaffAlert::class, 1);

    $this->travel(1)->days();
    $this->artisan('rooms:warn-unfixed');
    Notification::assertSentToTimes($owner, StaffAlert::class, 2);
});

it('RIC-09 sounds an alert for management on open pages and phones once a problem is late', function (): void {
    $owner = staffUser(StaffRole::Owner);
    $alerts = app(StaffAlerts::class);
    $problem = RoomProblem::factory()->create();
    $before = $alerts->snapshot($owner);
    expect($before['room_problem'])->toBe([]);

    $this->travel(3)->days();
    $after = $alerts->snapshot($owner);

    expect($after['room_problem'])->toBe([(string) $problem->id])
        ->and($alerts->newAlerts($before, $after, $owner, 'admin')[0]['title'])->toBe('A room problem is not fixed')
        ->and($alerts->kindsFor(staffUser(StaffRole::Receptionist)))->not->toContain('room_problem');
});
