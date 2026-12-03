<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiFeature;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MAIL-06: one call to the AI provider, with its tokens and cost in millionths of a US dollar. No email text
 * is stored here.
 */
#[Fillable(['user_id', 'mail_conversation_id', 'feature', 'model', 'status', 'input_tokens', 'output_tokens', 'cost_micro_usd', 'error'])]
class AiCall extends Model
{
    public const STATUS_OK = 'ok';

    public const STATUS_FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'feature' => AiFeature::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cost_micro_usd' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<MailConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(MailConversation::class, 'mail_conversation_id');
    }
}
