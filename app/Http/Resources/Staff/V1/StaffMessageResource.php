<?php

declare(strict_types=1);

namespace App\Http\Resources\Staff\V1;

use App\Models\StaffMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * MP-02: one private staff message. "mine" says whether the signed-in person sent it.
 *
 * @mixin StaffMessage
 */
class StaffMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'mine' => $this->sender_id === $request->user()?->id,
            'body' => $this->isRemoved() ? null : $this->body,
            'sent_at' => $this->created_at?->toIso8601String(),
            'read_at' => $this->read_at?->toIso8601String(),
            'deleted' => $this->isRemoved(),
            'can_delete' => $request->user()?->can('delete', $this->resource) ?? false,
            'attachments' => $this->getMedia('attachments')->map(fn (Media $media): array => [
                'id' => $media->id,
                'name' => $media->file_name,
                'type' => $media->mime_type,
                'size' => $media->size,
                'image' => str_starts_with((string) $media->mime_type, 'image/'),
                'url' => route('api.staff.messages.attachment', ['message' => $this->id, 'media' => $media->id]),
            ])->values()->all(),
        ];
    }
}
