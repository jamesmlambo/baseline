<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Mailbox;
use App\Models\MailConversation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MailConversation>
 */
class MailConversationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mailbox_id' => Mailbox::factory(),
            'subject' => fake()->sentence(4),
            'last_message_at' => now(),
        ];
    }
}
