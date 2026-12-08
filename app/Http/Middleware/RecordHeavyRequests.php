<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Operations\MemoryWatch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * OPS-MEM: after the response has gone, notes a page or API call that used a lot of memory or ran long.
 * Only the route pattern is logged, never the address typed or anything a person entered.
 */
class RecordHeavyRequests
{
    public function __construct(private readonly MemoryWatch $watch) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $startedAt = defined('LARAVEL_START') ? (float) LARAVEL_START : (float) $request->server('REQUEST_TIME_FLOAT', microtime(true));

        $this->watch->note('Memory: heavy request', memory_get_peak_usage(true), microtime(true) - $startedAt, (int) config('operations.memory.web_warn_mb'), [
            'method' => $request->method(),
            'route' => $request->route()?->uri() ?? 'unmatched',
            'status' => $response->getStatusCode(),
        ]);
    }
}
