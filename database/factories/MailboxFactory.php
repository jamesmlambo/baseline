<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Mailbox;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test mailboxes use the in-memory test server and example.test addresses only.
 *
 * @extends Factory<Mailbox>
 */
class MailboxFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $address = 'lodge'.fake()->unique()->numberBetween(1, 99999).'@mail.example.test';

        return [
            'name' => 'Lodge@Nyala (test)',
            'address' => $address,
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_security' => 'ssl',
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 587,
            'smtp_security' => 'starttls',
            'username' => $address,
            'password' => 'not-a-real-password',
            'is_active' => true,
            'import_days' => 30,
            'save_sent_copy' => false,
            'driver' => Mailbox::DRIVER_FAKE,
        ];
    }

    public function gmail(): static
    {
        return $this->state(['imap_host' => 'imap.gmail.com', 'smtp_host' => 'smtp.gmail.com']);
    }
}
