<?php

declare(strict_types=1);

require_once __DIR__.'/Staff/StaffTestHelpers.php';

use App\Enums\StaffRole;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Filament\Pages\AttendanceRegister;
use App\Filament\Resources\Departments\Pages\ManageDepartments;
use App\Filament\Resources\Employees\Pages\ManageEmployees;
use App\Filament\Resources\SentEmails\Pages\ListSentEmails;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Models\AttendanceDay;
use App\Models\Booking;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Guest;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SentEmail;
use App\Models\Task;
use App\Support\TableColumnDefaults;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(staffUser(StaffRole::Owner, StaffRole::Administrator));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/**
 * @return list<class-string<resource>>
 */
function adminResources(): array
{
    return array_values(Filament::getPanel('admin')->getResources());
}

it('LIST-01 sorts every admin list by each sortable column and searches it without errors', function (): void {
    $checked = 0;

    foreach (adminResources() as $resource) {
        $pages = $resource::getPages();

        if (! isset($pages['index']) || ! $resource::canViewAny()) {
            continue;
        }

        $page = Livewire::test($pages['index']->getPage())->assertOk();
        $table = $page->instance()->getTable();

        foreach ($table->getColumns() as $column) {
            if ($column instanceof TextColumn && $column->isSortable()) {
                $page->call('sortTable', $column->getName())->assertOk();
            }
        }

        if ($table->isSearchable()) {
            $page->set('tableSearch', 'Lodge')->assertOk();
        }

        $checked++;
    }

    expect($checked)->toBeGreaterThan(40);
});

it('LIST-01 makes names and dates sortable and searchable, but never encrypted fields', function (): void {
    $table = Livewire::test(ManageEmployees::class)->instance()->getTable();

    expect($table->getColumn('full_name')->isSortable())->toBeTrue()
        ->and($table->getColumn('full_name')->isSearchable())->toBeTrue()
        ->and($table->getColumn('department.name')->isSortable())->toBeTrue();

    $sent = Livewire::test(ListSentEmails::class)->instance()->getTable();
    $dated = collect($sent->getColumns())->first(fn ($column): bool => str_ends_with($column->getName(), '_at'));

    expect($dated?->isSortable())->toBeTrue()
        ->and(TableColumnDefaults::field(TextColumn::make('phone')->table(Livewire::test(ManageEmployees::class)->instance()->getTable())))->toBeNull();
});

it('LIST-02 deletes ticked sent emails', function (): void {
    $emails = collect(range(1, 3))->map(fn (int $n): SentEmail => SentEmail::query()->forceCreate([
        'kind' => 'other', 'recipients' => "guest{$n}@example.test", 'subject' => "Test {$n}", 'sent_at' => now(),
    ]));

    Livewire::test(ListSentEmails::class)->callTableBulkAction('delete', $emails->take(2));

    expect(SentEmail::query()->pluck('id')->all())->toBe([$emails->last()->id]);
});

it('LIST-02 keeps finished tasks and departments still in use when they are ticked for deletion', function (): void {
    $user = staffUser(StaffRole::HousekeepingWorker);
    $make = function (string $title, TaskStatus $status) use ($user): Task {
        $task = new Task;
        $task->forceFill(['type' => TaskType::General, 'title' => $title, 'source' => Task::SOURCE_MANUAL, 'assigned_to' => $user->id, 'status' => $status, 'priority' => 'normal']
            + ($status === TaskStatus::Done ? ['completed_by' => $user->id, 'completed_at' => now()] : []))->save();

        return $task;
    };
    $open = $make('Not started', TaskStatus::Open);
    $cancelled = $make('Cancelled', TaskStatus::Cancelled);
    $done = $make('Finished', TaskStatus::Done);

    Livewire::test(ListTasks::class)
        ->filterTable('status', [TaskStatus::Open->value, TaskStatus::Cancelled->value, TaskStatus::Done->value])
        ->callTableBulkAction('delete', [$open, $cancelled, $done]);

    expect(Task::query()->pluck('id')->all())->toBe([$done->id]);

    $used = Department::query()->create(['name' => 'Housekeeping']);
    $empty = Department::query()->create(['name' => 'Old team']);
    activeEmployee()->update(['department_id' => $used->id]);

    Livewire::test(ManageDepartments::class)->callTableBulkAction('delete', [$used, $empty]);

    expect(Department::query()->pluck('id')->all())->toBe([$used->id]);
});

it('LIST-02 never offers tick-box delete for invoices, payments or bookings, nor to staff', function (): void {
    foreach ([Invoice::class, Payment::class, Booking::class, Guest::class] as $model) {
        expect(auth()->user()->can('deleteAny', $model))->toBeFalse();
    }

    expect(auth()->user()->can('delete', new AttendanceDay))->toBeFalse()
        ->and(auth()->user()->can('delete', new Employee))->toBeFalse()
        ->and(staffUser(StaffRole::Receptionist)->can('deleteAny', SentEmail::class))->toBeFalse()
        ->and(staffUser(StaffRole::HousekeepingWorker)->can('deleteAny', Task::class))->toBeFalse();
});

it('LIST-03 keeps the attendance register working at day, week and month', function (string $period, string $label): void {
    Livewire::withQueryParams(['period' => $period, 'date' => '2027-06-09'])
        ->test(AttendanceRegister::class)
        ->assertOk()
        ->assertSee($label);
})->with([
    ['day', 'Wednesday 9 June 2027'],
    ['week', '7 Jun – 13 Jun 2027'],
    ['month', 'June 2027'],
]);
