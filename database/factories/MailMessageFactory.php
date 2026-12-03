<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MailFolderRole;
use App\Models\MailConversation;
use App\Models\MailMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MailMessage>
 */
class MailMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $from = fake()->unique()->userName().'@guest.example.test';

        return [
            'mailbox_id' => fn (array $attributes) => MailConversation::query()->findOrFail($attributes['mail_conversation_id'])->mailbox_id,
            'mail_conversation_id' => MailConversation::factory(),
            'location' => MailFolderRole::Inbox,
            'message_id' => '<'.fake()->unique()->uuid().'@guest.example.test>',
            'from_address' => $from,
            'from_name' => fake()->name(),
            'from_hash' => MailMessage::addressHash($from),
            'to_addresses' => [['email' => 'lodge@mail.example.test', 'name' => null]],
            'subject' => fake()->sentence(4),
            'snippet' => fake()->sentence(),
            'text_body' => fake()->paragraph(),
            'is_read' => false,
            'sent_at' => now(),
        ];
    }
}
