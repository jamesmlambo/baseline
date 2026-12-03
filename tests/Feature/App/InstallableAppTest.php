<?php

declare(strict_types=1);

use App\Enums\StaffRole;

it('APP-01 sends a signed-out person to sign in and back to the app afterwards', function (): void {
    $this->get(route('app.start'))->assertRedirect('/staff/login');

    expect(session('url.intended'))->toBe(route('app.start'));
});

it('APP-01 opens the admin app for front-desk and management roles and the staff app for everyone else', function (StaffRole $role, string $path): void {
    $this->actingAs(staffUser($role))->get(route('app.start'))->assertRedirect($path);
})->with([
    'receptionist' => [StaffRole::Receptionist, '/admin'],
    'manager' => [StaffRole::Manager, '/admin'],
    'housekeeper' => [StaffRole::HousekeepingWorker, '/staff'],
    'kitchen' => [StaffRole::KitchenStaff, '/staff'],
]);

it('APP-01 offers the app with its icon on both sign-in pages', function (string $login): void {
    $this->get($login)
        ->assertOk()
        ->assertSee('app.webmanifest', false)
        ->assertSee('Install the Lodge@Nyala app');
})->with(['/admin/login', '/staff/login']);

it('APP-01 describes the installed app with the Lodge@Nyala icons', function (): void {
    $manifest = json_decode((string) file_get_contents(public_path('app.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest['start_url'])->toBe('/app')
        ->and($manifest['display'])->toBe('standalone')
        ->and(collect($manifest['icons'])->pluck('sizes')->unique()->values()->all())->toBe(['192x192', '512x512']);

    foreach ($manifest['icons'] as $icon) {
        [$width, $height] = getimagesize(public_path(ltrim($icon['src'], '/')));

        expect("{$width}x{$height}")->toBe($icon['sizes']);
    }
});
