<?php

declare(strict_types=1);

namespace App\Http\Requests\Staff;

use App\Models\StaffMessage;
use App\Services\Messaging\StaffMessages;
use Illuminate\Foundation\Http\FormRequest;

/**
 * MP-02, MSG-07: the same limits as the web page: text up to the message length, PDF files and pictures only.
 */
class SendStaffMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:'.StaffMessages::MAX_LENGTH],
            'attachments' => ['sometimes', 'array', 'max:'.StaffMessage::MAX_ATTACHMENTS],
            'attachments.*' => ['file', 'mimes:'.implode(',', StaffMessage::ATTACHMENT_EXTENSIONS), 'mimetypes:'.implode(',', StaffMessage::ATTACHMENT_TYPES), 'max:'.StaffMessage::MAX_ATTACHMENT_KB],
        ];
    }
}
