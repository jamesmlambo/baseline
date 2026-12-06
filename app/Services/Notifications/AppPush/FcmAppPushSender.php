<?php

declare(strict_types=1);

namespace App\Services\Notifications\AppPush;

use App\Models\StaffDevice;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SensitiveParameter;

/**
 * MP-04, PEND-19 (approved 4 Dec 2026): push to the staff app through Firebase Cloud Messaging (HTTP v1), which
 * reaches Android directly and iPhones through Apple's push service. Uses Laravel's HTTP client and PHP's OpenSSL,
 * no extra package. The service-account key comes from server env only (a file path on the laptop, base64 on
 * Cloud) and is never logged or sent anywhere but Google's token endpoint as a signed request.
 */
final class FcmAppPushSender implements AppPushSender
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /** Always Google's own token endpoint, whatever the key file says. */
    private const TOKEN_URI = 'https://oauth2.googleapis.com/token';

    /**
     * @param  array{client_email: string, private_key: string}  $credentials
     */
    public function __construct(
        private readonly string $projectId,
        #[SensitiveParameter] private readonly array $credentials,
        private readonly Cache $cache,
    ) {}

    /**
     * The FCM sender when a service-account key is configured, otherwise null (the log driver is used).
     *
     * @param  array<string, mixed>  $config  services.fcm
     */
    public static function fromConfig(#[SensitiveParameter] array $config, Cache $cache): ?self
    {
        $json = null;

        if (filled($config['credentials_base64'] ?? null)) {
            $json = base64_decode((string) $config['credentials_base64'], true) ?: null;
        } elseif (filled($config['credentials_path'] ?? null) && is_readable((string) $config['credentials_path'])) {
            $json = file_get_contents((string) $config['credentials_path']) ?: null;
        }

        $credentials = $json === null ? null : json_decode($json, true);

        if (! is_array($credentials) || ! filled($credentials['client_email'] ?? null) || ! filled($credentials['private_key'] ?? null)) {
            return null;
        }

        $projectId = (string) ($config['project_id'] ?? '') ?: (string) ($credentials['project_id'] ?? '');

        return $projectId === '' ? null : new self($projectId, $credentials, $cache);
    }

    public function isLive(): bool
    {
        return true;
    }

    public function send(StaffDevice $device, string $title, string $body, array $data = []): bool
    {
        $token = (string) $device->push_token;

        if ($token === '') {
            return false;
        }

        $response = $this->post($token, $title, $body, $data);

        if ($response->status() === 401) {
            $this->cache->forget($this->cacheKey());
            $response = $this->post($token, $title, $body, $data);
        }

        if ($response->successful()) {
            return true;
        }

        if ($this->tokenIsGone($response)) {
            return false;
        }

        throw new RuntimeException("Firebase refused the push (HTTP {$response->status()}, ".($response->json('error.status') ?? 'no reason given').').');
    }

    /**
     * @param  array<string, string>  $data
     */
    private function post(string $token, string $title, string $body, array $data): Response
    {
        $urgent = ($data['urgent'] ?? '0') === '1';

        return Http::withToken($this->accessToken())->acceptJson()->timeout(10)
            ->post("https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send", [
                'message' => [
                    'token' => $token,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => (object) array_map('strval', $data),
                    'android' => $this->androidOptions($urgent, $data['kind'] ?? null),
                    'apns' => [
                        'headers' => ['apns-priority' => $urgent ? '10' : '5'],
                        'payload' => ['aps' => ['sound' => 'default']],
                    ],
                ],
            ]);
    }

    /**
     * MP-04: a push of the same kind replaces the one before (one "new messages" alert, not a pile), and the app can
     * take it off the phone by its kind once the person has read it in the app.
     *
     * @return array{priority: string, notification?: array{tag: string}}
     */
    private function androidOptions(bool $urgent, ?string $kind): array
    {
        $options = ['priority' => $urgent ? 'high' : 'normal'];

        if ($kind !== null && $kind !== '') {
            $options['notification'] = ['tag' => $kind];
        }

        return $options;
    }

    /**
     * Google says this phone's token is no longer valid: the app was removed, or the token was replaced.
     */
    private function tokenIsGone(Response $response): bool
    {
        $codes = collect((array) $response->json('error.details', []))->pluck('errorCode')->filter()->all();

        return $response->status() === 404
            || in_array('UNREGISTERED', $codes, true)
            || ($response->status() === 400 && str_contains((string) $response->json('error.message'), 'registration token'));
    }

    /**
     * A short-lived Google access token, kept in the cache until shortly before it runs out.
     */
    private function accessToken(): string
    {
        return $this->cache->remember($this->cacheKey(), now()->addMinutes(50), function (): string {
            $response = Http::asForm()->acceptJson()->timeout(10)->post(self::TOKEN_URI, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->signedAssertion(),
            ]);

            $accessToken = $response->json('access_token');

            if (! $response->successful() || ! is_string($accessToken) || $accessToken === '') {
                throw new RuntimeException("Google did not accept the Firebase service account (HTTP {$response->status()}). Check the key in the server settings.");
            }

            return $accessToken;
        });
    }

    private function signedAssertion(): string
    {
        $now = now()->getTimestamp();
        $segments = [
            self::base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            self::base64Url((string) json_encode([
                'iss' => $this->credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => self::TOKEN_URI,
                'iat' => $now,
                'exp' => $now + 3600,
            ])),
        ];

        $key = openssl_pkey_get_private($this->credentials['private_key']);

        if ($key === false || ! openssl_sign(implode('.', $segments), $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The Firebase service-account key could not be read. Check the key in the server settings.');
        }

        $segments[] = self::base64Url($signature);

        return implode('.', $segments);
    }

    private function cacheKey(): string
    {
        return 'fcm.access_token.'.sha1($this->credentials['client_email']);
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
