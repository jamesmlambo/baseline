<?php

declare(strict_types=1);

use App\Enums\StaffRole;
use App\Models\StaffDevice;
use App\Services\Notifications\AppPush\AppPushSender;
use App\Services\Notifications\AppPush\FcmAppPushSender;
use App\Services\Notifications\AppPush\LogAppPushSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

/**
 * A throwaway service account made for this test run (never a real key).
 *
 * @return array{json: string, public_key: string}
 */
function fakeServiceAccount(): array
{
    $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    $herdConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
    $key = openssl_pkey_new($options) ?: openssl_pkey_new($options + (is_file($herdConfig) ? ['config' => $herdConfig] : []));
    openssl_pkey_export($key, $privateKey, null, is_file($herdConfig) ? ['config' => $herdConfig] : []);

    return [
        'json' => (string) json_encode([
            'type' => 'service_account',
            'project_id' => 'lodge-test',
            'client_email' => 'push@lodge-test.iam.gserviceaccount.com',
            'private_key' => $privateKey,
            'token_uri' => 'https://attacker.example.test/token',
        ]),
        'public_key' => openssl_pkey_get_details($key)['key'],
    ];
}

function fcmSender(string $json): FcmAppPushSender
{
    return FcmAppPushSender::fromConfig(['credentials_base64' => base64_encode($json)], app('cache.store'));
}

function phoneWithPush(): StaffDevice
{
    return StaffDevice::factory()->create(['user_id' => staffUser(StaffRole::HousekeepingWorker)->id, 'push_token' => 'phone-token-1']);
}

it('MP-04 PEND-19 sends through Firebase with a signed Google sign-in, reusing the access token', function (): void {
    $account = fakeServiceAccount();
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-access', 'expires_in' => 3600]),
        'fcm.googleapis.com/*' => Http::response(['name' => 'projects/lodge-test/messages/1']),
    ]);
    $sender = fcmSender($account['json']);
    $device = phoneWithPush();

    expect($sender->isLive())->toBeTrue()
        ->and($sender->send($device, 'Guest request', 'Room 4 wants towels', ['kind' => 'guest_request', 'url' => '/staff', 'urgent' => '1']))->toBeTrue()
        ->and($sender->send($device, 'Second', 'Again', ['urgent' => '0']))->toBeTrue();

    $tokenRequests = Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'oauth2.googleapis.com'));
    expect($tokenRequests)->toHaveCount(1);

    [$header, $claims, $signature] = explode('.', $tokenRequests->first()[0]['assertion']);
    $decode = fn (string $part): string => base64_decode(strtr($part, '-_', '+/'));
    expect(json_decode($decode($claims), true))->toMatchArray([
        'iss' => 'push@lodge-test.iam.gserviceaccount.com',
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => 'https://oauth2.googleapis.com/token',
    ])->and(openssl_verify("{$header}.{$claims}", $decode($signature), $account['public_key'], OPENSSL_ALGO_SHA256))->toBe(1);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://fcm.googleapis.com/v1/projects/lodge-test/messages:send'
        && $request->hasHeader('Authorization', 'Bearer google-access')
        && $request['message']['token'] === 'phone-token-1'
        && (array) $request['message']['data'] === ['kind' => 'guest_request', 'url' => '/staff', 'urgent' => '1']
        && $request['message']['android']['priority'] === 'high'
        && $request['message']['android']['notification']['tag'] === 'guest_request'
        && $request['message']['apns']['headers']['apns-priority'] === '10');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'fcm.googleapis.com') && $request['message']['android']['priority'] === 'normal'
        && ! isset($request['message']['android']['notification']));
});

it('MP-04 PEND-19 reports a phone token Firebase no longer knows, so it is forgotten', function (): void {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-access']),
        'fcm.googleapis.com/*' => Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
    ]);

    expect(fcmSender(fakeServiceAccount()['json'])->send(phoneWithPush(), 'Hi', 'There'))->toBeFalse();
});

it('MP-04 PEND-19 gets a fresh access token once when Google says the old one ran out', function (): void {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::sequence()->push(['access_token' => 'old'])->push(['access_token' => 'new']),
        'fcm.googleapis.com/*' => Http::sequence()->push(['error' => ['status' => 'UNAUTHENTICATED']], 401)->push(['name' => 'ok']),
    ]);

    expect(fcmSender(fakeServiceAccount()['json'])->send(phoneWithPush(), 'Hi', 'There'))->toBeTrue();
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'fcm.googleapis.com') && $request->hasHeader('Authorization', 'Bearer new'));
});

it('MP-04 PEND-19 fails loudly when Firebase refuses the push', function (): void {
    $account = fakeServiceAccount();
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-access']),
        'fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'INTERNAL']], 500),
    ]);

    expect(fn () => fcmSender($account['json'])->send(phoneWithPush(), 'Hi', 'There'))
        ->toThrow(RuntimeException::class, 'Firebase refused the push (HTTP 500, INTERNAL).');
});

it('MP-04 PEND-19 reports a refused service account without showing the key', function (): void {
    $account = fakeServiceAccount();
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    try {
        fcmSender($account['json'])->send(phoneWithPush(), 'Hi', 'There');
        $this->fail('Expected the Google refusal to be reported.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toContain('Google did not accept the Firebase service account (HTTP 400)')
            ->not->toContain('PRIVATE KEY');
    }
});

it('MP-04 PEND-19 uses Firebase only when a usable key is configured, and the log driver otherwise', function (): void {
    config(['services.fcm' => ['project_id' => null, 'credentials_path' => null, 'credentials_base64' => null]]);
    expect(app(AppPushSender::class))->toBeInstanceOf(LogAppPushSender::class);

    config(['services.fcm.credentials_base64' => 'not base64 json!']);
    expect(app(AppPushSender::class))->toBeInstanceOf(LogAppPushSender::class);

    config(['services.fcm.credentials_base64' => base64_encode(fakeServiceAccount()['json'])]);
    expect(app(AppPushSender::class))->toBeInstanceOf(FcmAppPushSender::class);
});
