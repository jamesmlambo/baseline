<?php

declare(strict_types=1);

use App\Models\Mailbox;
use App\Services\MailCentre\Server\FakeMailServer;
use Carbon\CarbonImmutable;

/**
 * A sample email from tests/Fixtures/mail, optionally with its Date header moved.
 */
function eml(string $name, ?CarbonImmutable $date = null): string
{
    $raw = (string) file_get_contents(__DIR__.'/../../Fixtures/mail/'.$name.'.eml');

    if ($date !== null) {
        $raw = (string) preg_replace('/^Date: .*$/m', 'Date: '.$date->toRfc2822String()."\r", $raw, 1);
    }

    return $raw;
}

/**
 * A test mailbox on a Gmail-like in-memory server (never a real one).
 *
 * @param  array<string, mixed>  $attributes
 */
function testMailbox(array $attributes = []): Mailbox
{
    $mailbox = Mailbox::factory()->gmail()->create(['address' => 'lodge@mail.example.test', ...$attributes]);
    FakeMailServer::gmail($mailbox->address);

    return $mailbox;
}
