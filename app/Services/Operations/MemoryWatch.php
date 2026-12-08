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

    /**
     * What the operating system says this whole process holds now and at its highest (resident memory). PHP's own
     * figures leave out image libraries and other native code, so both are logged where the system reports them
     * (Linux; nothing on Windows). Neither figure covers other processes on the server: for that, see Cloud's
     * own memory graph.
     *
     * @return array{rss_mb?: float, rss_peak_mb?: float}
     */
    public static function processMemory(?string $status = null): array
    {
        $status ??= is_readable('/proc/self/status') ? (string) @file_get_contents('/proc/self/status') : '';
        $found = [];

        foreach (['rss_mb' => 'VmRSS', 'rss_peak_mb' => 'VmHWM'] as $key => $field) {
            if (preg_match('/^'.$field.':\s+(\d+)\s+kB/mi', $status, $match) === 1) {
                $found[$key] = round((int) $match[1] / 1024, 1);
            }
        }

        return $found;
    }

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
        ] + self::processMemory());

        return true;
    }

    /**
     * For a process that never ends (the mail listener): reports its size once an hour and says when it has
     * grown past the limit, so it can stop cleanly and be started fresh instead of taking the server down.
     */
    public function longRunningShouldRecycle(string $label): bool
    {
        // PHP's own figure decides. The system's figure is logged beside it but not used here: it can count memory
        // shared with other processes, and a limit it crossed at start-up would restart the listener for ever.
        $bytes = memory_get_usage(true);
        $limit = (int) config('operations.memory.recycle_mb');

        if ($limit > 0 && $bytes >= $limit * 1048576) {
            Log::warning('Memory: long-running process is restarting itself', ['process' => $label, 'mb' => self::megabytes($bytes), 'limit_mb' => $limit] + self::processMemory());

            return true;
        }

        if (microtime(true) - $this->lastReportAt >= (int) config('operations.memory.report_minutes') * 60) {
            $this->lastReportAt = microtime(true);
            gc_collect_cycles();
            Log::info('Memory: long-running process', ['process' => $label, 'mb' => self::megabytes(memory_get_usage(true)), 'peak_mb' => self::megabytes(memory_get_peak_usage(true))] + self::processMemory());
        }

        return false;
    }
}
