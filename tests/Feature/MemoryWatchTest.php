<?php

declare(strict_types=1);

use App\Services\Operations\MemoryWatch;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;

/**
 * @return array<string, Event>
 */
function scheduledTasks(): array
{
    return collect(app(Schedule::class)->events())
        ->mapWithKeys(fn (Event $event): array => [(string) ($event->description ?? $event->command) => $event])
        ->all();
}

it('OPS-MEM runs the frequent scheduled tasks inside the scheduler instead of starting a second copy of the app', function (string $task): void {
    $event = scheduledTasks()[$task] ?? null;

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        ->and($event->command)->toBeNull()
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
})->with(['alerts:push', 'portal:escalate', 'bookings:release-expired-holds', 'reports:daily', 'mail:sync', 'messages:run-automations', 'channels:sync']);

it('OPS-MEM keeps backups in their own process', function (): void {
    $backups = collect(app(Schedule::class)->events())->filter(fn (Event $event): bool => str_contains((string) $event->command, 'backup:run'));

    expect($backups)->toHaveCount(2)
        ->and($backups->every(fn (Event $event): bool => ! $event instanceof CallbackEvent))->toBeTrue();
});

it('OPS-MEM runs the command a scheduled task names and hands back its result', function (): void {
    Log::spy();
    config(['operations.memory.console_warn_mb' => 100000]);

    expect(app(MemoryWatch::class)->measure('workforce:flag-long-activities', fn (): int => Artisan::call('workforce:flag-long-activities')))->toBe(0);

    // The scheduled task itself, exactly as the scheduler runs it.
    scheduledTasks()['workforce:flag-long-activities']->run(app());

    expect(Artisan::output())->toContain('long-running');
    Log::shouldNotHaveReceived('warning');
});

it('OPS-MEM logs a scheduled task that was heavy, by name', function (): void {
    Log::spy();
    config(['operations.memory.console_warn_mb' => 1]);

    app(MemoryWatch::class)->measure('reports:daily', fn (): int => 0);

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => $message === 'Memory: scheduled task' && $context['task'] === 'reports:daily' && $context['reason'] === 'heavy' && $context['peak_mb'] >= 1,
    );
});

it('OPS-MEM logs work that ran long enough to overlap the next scheduler minute', function (): void {
    Log::spy();
    config(['operations.memory.slow_seconds' => 45]);

    $watch = app(MemoryWatch::class);

    expect($watch->note('Memory: scheduled task', 10 * 1048576, 44.0, 96))->toBeFalse()
        ->and($watch->note('Memory: scheduled task', 10 * 1048576, 61.0, 96, ['task' => 'mail:sync']))->toBeTrue();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['reason'] === 'slow' && $context['task'] === 'mail:sync');
});

it('OPS-MEM logs a heavy page by its route pattern only, and stays quiet for ordinary pages', function (): void {
    Log::spy();
    config(['operations.memory.web_warn_mb' => 100000]);

    $this->get('/up?guest=someone@example.test')->assertOk();
    Log::shouldNotHaveReceived('warning');

    config(['operations.memory.web_warn_mb' => 1]);
    $this->get('/up?guest=someone@example.test')->assertOk();

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => $message === 'Memory: heavy request' && $context['route'] === 'up' && $context['method'] === 'GET' && $context['status'] === 200,
    );
});

it('OPS-MEM tells a never-ending process to restart itself once it has grown past the limit', function (): void {
    Log::spy();
    $watch = app(MemoryWatch::class);

    config(['operations.memory.recycle_mb' => 100000]);
    expect($watch->longRunningShouldRecycle('mail:listen'))->toBeFalse();
    Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $context['process'] === 'mail:listen' && $context['mb'] > 0);

    // Reported once an hour, not on every check.
    expect($watch->longRunningShouldRecycle('mail:listen'))->toBeFalse();
    Log::shouldHaveReceived('info')->once();

    config(['operations.memory.recycle_mb' => 1]);
    expect($watch->longRunningShouldRecycle('mail:listen'))->toBeTrue();
    Log::shouldHaveReceived('warning')->once();

    config(['operations.memory.recycle_mb' => 0]);
    expect($watch->longRunningShouldRecycle('mail:listen'))->toBeFalse();
});

it('REVIEW M-03 reads what the whole process holds from the system, beside PHP\'s own figure', function (): void {
    $status = "Name:\tphp\nVmPeak:\t  412000 kB\nVmHWM:\t  204800 kB\nVmRSS:\t  102400 kB\nThreads:\t1\n";

    expect(MemoryWatch::processMemory($status))->toBe(['rss_mb' => 100.0, 'rss_peak_mb' => 200.0])
        ->and(MemoryWatch::processMemory('nothing useful'))->toBe([]);
});
