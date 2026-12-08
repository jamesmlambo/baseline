<?php

declare(strict_types=1);

namespace App\Services\Operations;

use Illuminate\Support\Facades\Log;

/**
 * OPS-MEM: a light record of what uses memory, so an out-of-memory restart can be traced to a page, a
 * scheduled task or the mail listener. It only writes a log line when something is heavy or slow; ordinary
 * work costs two function calls and writes nothing.
 */
final class MemoryWatch
{
    private float $lastReportAt = 0.0;

    public static function megabytes(int $bytes): float
    {
        return round($bytes / 1048576, 1);
    }

    /**
     * Runs one piece of background work and notes it if it was heavy or slow.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $work
     * @return TResult
     */
    public function measure(string $label, callable $work): mixed
    {
        memory_reset_peak_usage();
        $before = memory_get_usage(true);
        $startedAt = microtime(true);

        try {
            return $work();
        } finally {
            $this->note('Memory: scheduled task', memory_get_peak_usage(true), microtime(true) - $startedAt, (int) config('operations.memory.console_warn_mb'), [
                'task' => $label,
                'started_at_mb' => self::megabytes($before),
            ]);
        }
    }

    /**
     * Writes one warning when the peak reached the limit, or the work ran long enough to overlap the next
     * scheduler minute. Returns whether it wrote.
     *
     * @param  array<string, scalar|null>  $context
     */
    public function note(string $message, int $peakBytes, float $seconds, int $warnAtMegabytes, array $context = []): bool
    {
        $heavy = $warnAtMegabytes > 0 && $peakBytes >= $warnAtMegabytes * 1048576;
        $slow = $seconds >= (int) config('operations.memory.slow_seconds');

        if (! $heavy && ! $slow) {
            return false;
        }

        Log::warning($message, $context + [
            'peak_mb' => self::megabytes($peakBytes),
            'seconds' => round($seconds, 2),
            'reason' => $heavy ? 'heavy' : 'slow',
        ]);

        return true;
    }

    /**
     * For a process that never ends (the mail listener): reports its size once an hour and says when it has
     * grown past the limit, so it can stop cleanly and be started fresh instead of taking the server down.
     */
    public function longRunningShouldRecycle(string $label): bool
    {
        $bytes = memory_get_usage(true);
        $limit = (int) config('operations.memory.recycle_mb');

        if ($limit > 0 && $bytes >= $limit * 1048576) {
            Log::warning('Memory: long-running process is restarting itself', ['process' => $label, 'mb' => self::megabytes($bytes), 'limit_mb' => $limit]);

            return true;
        }

        if (microtime(true) - $this->lastReportAt >= (int) config('operations.memory.report_minutes') * 60) {
            $this->lastReportAt = microtime(true);
            gc_collect_cycles();
            Log::info('Memory: long-running process', ['process' => $label, 'mb' => self::megabytes(memory_get_usage(true)), 'peak_mb' => self::megabytes(memory_get_peak_usage(true))]);
        }

        return false;
    }
}
