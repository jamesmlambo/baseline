<?php

declare(strict_types=1);

use App\Exceptions\StaffSyncRefused;
use App\Http\Middleware\CaptureCampaign;
use App\Http\Middleware\RecordHeavyRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\StagingEnvironment;
use App\Listeners\PictureRefused;
use App\Support\AccessDeniedLogger;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Payment providers call these without a session; they are verified by signature instead.
        $middleware->preventRequestForgery(except: ['webhooks/*']);
        $middleware->web(append: [CaptureCampaign::class]);
        // An app that is not signed in gets a plain refusal, never a redirect; a browser goes to the staff sign-in page.
        $middleware->redirectGuestsTo(fn (Request $request): ?string => $request->is('api/*') ? null : route('filament.staff.auth.login'));
        // Does nothing unless APP_ENV is staging: password, no-index and the test-site banner.
        $middleware->prepend(StagingEnvironment::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(RecordHeavyRequests::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // SEC-08: a picture that could not be cleaned is a problem with what was chosen, told to the person as such.
        $exceptions->map(PictureRefused::class, fn (PictureRefused $refused) => ValidationException::withMessages(['photo' => $refused->getMessage()]));

        // MP-01: a missing, wrong or revoked staff token gets the same stable code the apps look for.
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->is('api/staff/*')) {
                return response()->json(['error' => 'signed_out', 'message' => 'This device is signed out. Please sign in again.'], 401);
            }

            return null;
        });

        // MP-02: business refusals (TaskManager, StaffMessages …), refused access and unknown records get the
        // staff apps' {error, message} shape, with the same sentence the web shows.
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/staff/*')) {
                return null;
            }

            AccessDeniedLogger::handle($exception, $request);

            return match (true) {
                $exception instanceof StaffSyncRefused => response()->json(['error' => $exception->error, 'message' => $exception->getMessage()], $exception->status),
                $exception instanceof InvalidArgumentException => response()->json(['error' => 'refused', 'message' => $exception->getMessage()], 422),
                $exception instanceof HttpExceptionInterface && $exception->getStatusCode() === 403 => response()->json(['error' => 'forbidden', 'message' => $exception->getMessage() ?: 'You cannot do that.'], 403),
                $exception instanceof HttpExceptionInterface && $exception->getStatusCode() === 404 => response()->json(['error' => 'not_found', 'message' => 'Not found.'], 404),
                default => null,
            };
        });

        // SEC-02: record refused access attempts by signed-in users; the normal 403 page still renders.
        $exceptions->render(function (Throwable $exception, Request $request) {
            AccessDeniedLogger::handle($exception, $request);

            return null;
        });
    })->create();
