<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * MAIL-06: what staff can ask the AI assistant to do. Each is a button pressed by a person, except Sort, which
 * also runs on new mail when the Administrator turns on "sort new emails".
 */
enum AiFeature: string
{
    case Summarise = 'summarise';
    case DraftReply = 'draft_reply';
    case PickDetails = 'pick_details';
    case Sort = 'sort';
    case ImproveWording = 'improve_wording';

    public function label(): string
    {
        return match ($this) {
            self::Summarise => 'Summarise',
            self::DraftReply => 'Draft a reply',
            self::PickDetails => 'Pick out details',
            self::Sort => 'Sort',
            self::ImproveWording => 'Improve wording',
        };
    }

    /**
     * Drafting and rewriting use the writing model; the rest the quick, cheap model.
     */
    public function usesWritingModel(): bool
    {
        return in_array($this, [self::DraftReply, self::ImproveWording], true);
    }

    public function maxTokens(): int
    {
        return match ($this) {
            self::Summarise, self::Sort, self::PickDetails => 2000,
            self::DraftReply, self::ImproveWording => 6000,
        };
    }
}
