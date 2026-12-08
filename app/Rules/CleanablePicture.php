<?php

declare(strict_types=1);

namespace App\Rules;

use App\Listeners\StripImageMetadata;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * SEC-08 / OPS-MEM: a chosen picture is checked by its dimensions, read from the file's header, before anything
 * opens it. One that could not be cleaned safely is refused here with a plain reason.
 */
final class CleanablePicture implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! in_array($value->getMimeType(), StripImageMetadata::IMAGE_TYPES, true)) {
            return;
        }

        $size = method_exists($value, 'dimensions') ? $value->dimensions() : @getimagesize((string) $value->getRealPath());
        $refusal = StripImageMetadata::refusal(is_array($size) ? (int) $size[0] * (int) $size[1] : 0);

        if ($refusal !== null) {
            $fail($refusal);
        }
    }
}
