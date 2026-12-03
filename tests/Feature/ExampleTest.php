<?php

declare(strict_types=1);

it('shows the public homepage with the Lodge@Nyala name', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('Lodge@Nyala')
        ->assertSee('We will never ask for your card details by WhatsApp, SMS or chat.');
});

it('shows no demo-content banner (client asked for all demo references to go)', function (): void {
    $this->get('/')->assertDontSee('placeholders. Replace before launch');
});
