<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiFeature;

/**
 * MAIL-06: one request to the AI. `$instructions` are the app's own; `$data` is untrusted email text, sent in a
 * clearly marked data section. With a `$jsonSchema` the reply must be JSON of that shape.
 */
final readonly class AiPrompt
{
    /**
     * @param  array<string, mixed>|null  $jsonSchema
     */
    public function __construct(
        public AiFeature $feature,
        public string $model,
        public string $instructions,
        public string $data,
        public string $task,
        public ?array $jsonSchema = null,
    ) {}
}
