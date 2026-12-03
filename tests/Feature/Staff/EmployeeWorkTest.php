<?php

declare(strict_types=1);

require_once __DIR__.'/StaffTestHelpers.php';

use App\Enums\StaffRole;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Filament\Resources\Employees\Pages\EmployeeWork;
use App\Models\DutyAssignment;
use App\Models\Employee;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\TaskDefinition;
use App\Services\Housekeeping\TaskManager;
use App\Services\Staff\EmployeeProfiles;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    Notification::fake();
    $this->travelTo(sast('2027-06-14 09:00')); // a Monday
});

// --- My details (WFM-01) --------------------------------------------------------------------

it('WFM-01 lets staff give their ID number, physical address, email, phone and next of kin, kept encrypted', function (): void {
    $user = staffUser(StaffRole::HousekeepingWorker);
    $employee = activeEmployee($user, 'Valencia');

    app(EmployeeProfiles::class)->submit($employee, [
        'id_number' => '9001015009087',
        'residential_address' => '12 Example Road',
        'email' => 'valencia@example.test',
        'phone' => '0821234567',
        'emergency_contact_name' => 'Mary Example',
        'next_of_kin_relationship' => 'Mother',
        'emergency_contact_phone' => '0827654321',
    ], null, $user);

    expect(DB::table('employees')->where('id', $employee->id)->value('pending_changes'))->not->toContain('9001015009087');

    app(EmployeeProfiles::class)->approve($employee->fresh(), staffUser(StaffRole::Administrator));
    $employee = $employee->fresh();
    $stored = DB::table('employees')->where('id', $employee->id)->first(['id_number', 'email', 'next_of_kin_relationship']);

    expect($employee->id_number)->toBe('9001015009087')
        ->and($employee->email)->toBe('valencia@example.test')
        ->and($employee->next_of_kin_relationship)->toBe('Mother')
        ->and($stored->id_number)->not->toContain('9001015009087')
        ->and($stored->email)->not->toContain('valencia')
        ->and($stored->next_of_kin_relationship)->not->toContain('Mother')
        ->and($employee->missingProfileDetails())->not->toContain('ID or passport number', 'Next of kin relationship', 'Email address');
});

it('WFM-01 lists the new details as missing and refuses an invalid email', function (): void {
    $user = staffUser(StaffRole::HousekeepingWorker);
    $employee = activeEmployee($user);

    expect($employee->missingProfileDetails())->toContain('ID or passport number', 'Physical address', 'Email address', 'Next of kin', 'Next of kin relationship')
        ->and(fn () => app(EmployeeProfiles::class)->submit($employee, ['email' => 'not-an-email'], null, $user))
        ->toThrow(InvalidArgumentException::class, 'valid email');
});

// --- Work page (WFM-20) ---------------------------------------------------------------------

function workPageFor(Employee $employee): mixed
{
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    return Livewire::test(EmployeeWork::class, ['record' => $employee->getRouteKey()]);
}

/**
 * @param  array<string, mixed>  $values
 */
function employeeTask(Employee $employee, string $title, array $values = []): Task
{
    $task = new Task;
    $task->forceFill($values + [
        'type' => TaskType::General, 'title' => $title, 'source' => Task::SOURCE_MANUAL,
        'assigned_to' => $employee->user_id, 'status' => TaskStatus::Open, 'priority' => 'normal',
    ])->save();

    return $task;
}

it('WFM-20 shows management what a person is doing now, what is coming up and what they have done', function (): void {
    $employee = activeEmployee(staffUser(StaffRole::HousekeepingWorker), 'Valencia');
    rosterOn($employee, dayShift());
    $today = employeeTask($employee, 'Fold towels', ['due_at' => sast('2027-06-14 12:00')]);
    $later = employeeTask($employee, 'Wash curtains', ['due_at' => sast('2027-06-18 10:00')]);
    $done = employeeTask($employee, 'Laundry last week', ['status' => TaskStatus::Done, 'completed_by' => $employee->user_id, 'completed_at' => sast('2027-06-10 15:00')]);
    $someoneElse = employeeTask(activeEmployee(staffUser(StaffRole::HousekeepingWorker)), 'Not hers');
    $definition = TaskDefinition::query()->create(['name' => 'Laundry', 'task_type' => TaskType::Laundry, 'task_category_id' => TaskCategory::query()->create(['name' => 'Laundry'])->id]);
    DutyAssignment::query()->create(['task_definition_id' => $definition->id, 'employee_id' => $employee->id, 'starts_on' => '2027-06-01', 'frequency' => 'weekdays', 'weekdays' => [4]]);

    $this->actingAs(staffUser(StaffRole::Administrator));

    workPageFor($employee)
        ->assertOk()
        ->assertSee('08:00')
        ->assertSee('Thu 17 Jun')
        ->assertCanSeeTableRecords([$today])
        ->assertCanNotSeeTableRecords([$later, $done, $someoneElse])
        ->filterTable('period', EmployeeWork::UPCOMING)
        ->assertCanSeeTableRecords([$later])
        ->assertCanNotSeeTableRecords([$today, $done])
        ->filterTable('period', EmployeeWork::HISTORY)
        ->assertCanSeeTableRecords([$done])
        ->assertCanNotSeeTableRecords([$today, $later]);
});

it('WFM-20 lets management edit an open task and add a note to a finished one without rewriting it', function (): void {
    $employee = activeEmployee(staffUser(StaffRole::HousekeepingWorker), 'Valencia');
    $open = employeeTask($employee, 'Fold towels', ['due_at' => sast('2027-06-14 12:00')]);
    $done = employeeTask($employee, 'Laundry', ['status' => TaskStatus::Done, 'completed_by' => $employee->user_id, 'completed_at' => now(), 'completion_notes' => 'All done']);
    $this->actingAs(staffUser(StaffRole::Manager));

    workPageFor($employee)
        ->callTableAction('edit', $open, ['title' => 'Fold and pack towels', 'priority' => 'high', 'due_at' => '2027-06-14 15:30:00', 'checklist' => ['Bath towels'], 'notes' => 'Use the new shelves'])
        ->assertHasNoTableActionErrors()
        ->filterTable('period', EmployeeWork::HISTORY)
        ->assertTableActionHidden('edit', $done)
        ->callTableAction('note', $done, ['note' => 'Good work'])
        ->assertHasNoTableActionErrors();

    $open->refresh();

    expect($open->title)->toBe('Fold and pack towels')
        ->and($open->priority->value)->toBe('high')
        ->and($open->due_at->setTimezone('Africa/Johannesburg')->format('H:i'))->toBe('15:30')
        ->and(array_column($open->checklistItems(), 'label'))->toBe(['Bath towels'])
        ->and($done->fresh()->completion_notes)->toBe('All done')
        ->and($done->fresh()->notes)->toContain('Good work');
});

it('WFM-20 keeps the work page and task edits away from staff', function (): void {
    $employee = activeEmployee(staffUser(StaffRole::HousekeepingWorker), 'Valencia');
    $task = employeeTask($employee, 'Fold towels');
    $this->actingAs($employee->user);

    workPageFor($employee)->assertForbidden();

    expect(fn () => app(TaskManager::class)->edit($task, ['title' => 'Mine now'], $employee->user))->toThrow(AuthorizationException::class)
        ->and(fn () => app(TaskManager::class)->addNote($task, 'Hi', $employee->user))->toThrow(AuthorizationException::class);
});
