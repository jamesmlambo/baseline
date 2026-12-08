<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test copy of the site and nothing else: it is switched on only by STAGING_SITE=true in the hosting settings,
 * which only the staging environment has. Everywhere else this does nothing at all. (It deliberately does not go
 * by APP_ENV, which a live site may also have set to "staging".)
 *
 * On staging: every page asks for the staging password first, search engines are told to stay away, and every
 * page carries a banner saying it is a test copy. The JSON APIs for the staff app and the TV are left to their
 * own device tokens, exactly as on the live site, because those apps cannot answer a password prompt.
 */
class StagingEnvironment
{
    public const BANNER = 'STAGING — TEST ENVIRONMENT';

    public static function active(): bool
    {
        return config('operations.staging.enabled') === true;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::active()) {
            return $next($request);
        }

        if ($this->needsPassword($request) && ! $this->passwordGiven($request)) {
            return response('This is a private test site.', 401, [
                'WWW-Authenticate' => 'Basic realm="Staging", charset="UTF-8"',
                'X-Robots-Tag' => 'noindex, nofollow',
            ]);
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $this->withBanner($response);
    }

    private function needsPassword(Request $request): bool
    {
        // The health check is asked by the hosting platform; the APIs are guarded by device tokens.
        return ! $request->is('up', 'api/*');
    }

    /**
     * Refused when no staging password has been set at all: the test site is never open by accident.
     */
    private function passwordGiven(Request $request): bool
    {
        $expected = (string) config('operations.staging.access_password');

        return $expected !== ''
            && $request->getUser() === 'staging'
            && hash_equals($expected, (string) $request->getPassword());
    }

    private function withBanner(Response $response): Response
    {
        $content = $response->getContent();

        if (! is_string($content) || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }

        $banner = '<div data-staging-banner style="position:fixed;left:0;right:0;bottom:0;z-index:2147483647;'
            .'background:#b45309;color:#fff;font:700 14px/1.2 system-ui,sans-serif;letter-spacing:.08em;'
            .'text-align:center;padding:8px 12px;pointer-events:none">'.self::BANNER.'</div>';

        $withBanner = preg_replace('/<body\b[^>]*>/i', '$0'.$banner, $content, 1);

        if (is_string($withBanner)) {
            $response->setContent($withBanner);
        }

        return $response;
    }
}
