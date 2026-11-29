<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\HtmlString;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Marks a website photo so the shared photo viewer (resources/js/lightbox.js) can open it large.
 * Photos with the same group can be stepped through with the arrows.
 */
final class Lightbox
{
    public static function attributes(Media $media, string $group, ?string $caption = null): HtmlString
    {
        $full = $media->hasGeneratedConversion('hero') ? $media->getUrl('hero') : $media->getUrl();
        $caption ??= $media->getCustomProperty('caption');

        return new HtmlString(sprintf(
            'data-lightbox="%s" data-full="%s"%s',
            e($group),
            e($full),
            filled($caption) ? ' data-caption="'.e($caption).'"' : '',
        ));
    }
}
