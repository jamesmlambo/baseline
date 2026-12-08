<?php

declare(strict_types=1);

namespace App\Support;

/**
 * SEC-08: reads a picture file's own structure, without opening the picture, to say whether it carries anything
 * besides the picture itself (EXIF, XMP, IPTC, comments, text, unknown or trailing blocks: where GPS location and
 * other hidden details live) and whether it has more than one frame. Used to confirm a cleaned picture really is
 * clean before it is stored.
 *
 * It works from a list of what a clean file may contain, not a list of what is known to be bad: a block it does
 * not recognise, a file that ends early, and bytes after the end of the picture all count as carrying data.
 */
final class PictureInspector
{
    private const CARRIES_DATA = ['metadata' => true, 'animated' => false];

    /** PNG blocks that describe only how the pixels are drawn. */
    private const PNG_PICTURE_CHUNKS = ['IHDR', 'PLTE', 'IDAT', 'tRNS', 'gAMA', 'cHRM', 'sRGB', 'sBIT', 'bKGD', 'pHYs', 'hIST'];

    private const PNG_ANIMATION_CHUNKS = ['acTL', 'fcTL', 'fdAT'];

    /** WebP blocks that describe only how the pixels are drawn. */
    private const WEBP_PICTURE_CHUNKS = ['VP8 ', 'VP8L', 'VP8X', 'ALPH'];

    /** R4-03: a moving picture with more frames than this is refused rather than read to the end. */
    private const GIF_MAX_FRAMES = 150;

    /** JPEG blocks that hold the picture itself: frame headers, tables, restart interval, start of scan. */
    private const JPEG_PICTURE_MARKERS = [0xC0, 0xC1, 0xC2, 0xC3, 0xC4, 0xC5, 0xC6, 0xC7, 0xC9, 0xCA, 0xCB, 0xCC, 0xCD, 0xCE, 0xCF, 0xDA, 0xDB, 0xDD];

    /** The only application blocks a GIF may keep: they say how often a moving picture repeats. */
    private const GIF_LOOP_BLOCKS = ['NETSCAPE2.0', 'ANIMEXTS1.0'];

    /**
     * A file that cannot be read as its type counts as carrying data, so it is never passed as clean.
     *
     * @return array{metadata: bool, animated: bool, frames?: int} frames is given for a GIF that passed
     */
    public static function inspect(string $path, string $mime): array
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            return self::CARRIES_DATA;
        }

        try {
            $size = (int) (fstat($file)['size'] ?? 0);

            return match ($mime) {
                'image/jpeg' => self::jpeg($file),
                'image/png' => self::png($file),
                'image/webp' => self::webp($file, $size),
                'image/gif' => self::gif($file),
                default => self::CARRIES_DATA,
            };
        } finally {
            fclose($file);
        }
    }

    /**
     * @param  resource  $file
     * @return array{metadata: bool, animated: bool}
     */
    private static function jpeg($file): array
    {
        $found = ['metadata' => false, 'animated' => false];

        if (fread($file, 2) !== "\xFF\xD8") {
            return self::CARRIES_DATA;
        }

        // The blocks before the picture data.
        while (true) {
            $start = fread($file, 4);

            if (! is_string($start) || strlen($start) < 4 || $start[0] !== "\xFF") {
                return self::CARRIES_DATA;
            }

            $verdict = self::jpegBlock($file, ord($start[1]), unpack('n', substr($start, 2))[1] - 2);

            if ($verdict === null) {
                return self::CARRIES_DATA;
            }

            $found['metadata'] = $found['metadata'] || $verdict;

            if (ord($start[1]) === 0xDA) {
                break;
            }
        }

        // The picture data itself. A picture saved in several passes has further blocks between the passes, so
        // those are read too, and nothing may follow the end-of-picture mark.
        $carry = '';

        while (true) {
            $position = ftell($file) - strlen($carry);
            $part = fread($file, 65536);

            if (! is_string($part) || ($part === '' && $carry === '')) {
                return self::CARRIES_DATA;
            }

            $data = $carry.$part;
            $carry = '';
            $offset = 0;

            while (($at = strpos($data, "\xFF", $offset)) !== false) {
                if ($at === strlen($data) - 1) {
                    if ($part === '') {
                        return self::CARRIES_DATA;
                    }

                    $carry = "\xFF";
                    break;
                }

                $marker = ord($data[$at + 1]);
                $offset = $at + 2;

                // A stuffed byte, a filler byte or a restart mark: still picture data.
                if ($marker === 0x00 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                    continue;
                }

                if ($marker === 0xFF) {
                    $offset = $at + 1;

                    continue;
                }

                if (fseek($file, $position + $at + 2) !== 0) {
                    return self::CARRIES_DATA;
                }

                if ($marker === 0xD9) {
                    // End of the picture: anything after it is not part of the picture.
                    return fread($file, 1) === '' ? $found : self::CARRIES_DATA;
                }

                $length = fread($file, 2);

                if (! is_string($length) || strlen($length) < 2) {
                    return self::CARRIES_DATA;
                }

                $verdict = self::jpegBlock($file, $marker, unpack('n', $length)[1] - 2);

                if ($verdict === null) {
                    return self::CARRIES_DATA;
                }

                $found['metadata'] = $found['metadata'] || $verdict;

                // Carry on reading from just after this block.
                continue 2;
            }

            if ($part === '') {
                // The file ended without an end-of-picture mark.
                return self::CARRIES_DATA;
            }
        }
    }

    /**
     * Reads past one JPEG block. True when it carries something besides the picture, false when it does not,
     * null when the file is broken.
     *
     * @param  resource  $file
     */
    private static function jpegBlock($file, int $marker, int $length): ?bool
    {
        if ($length < 0) {
            return null;
        }

        $head = $length > 0 ? (string) fread($file, min($length, 96)) : '';

        if (strlen($head) < min($length, 96) || fseek($file, $length - strlen($head), SEEK_CUR) !== 0) {
            return null;
        }

        // R4-03: a block is part of the picture only in the exact shape the picture tools write it. A block that
        // merely starts like an allowed one, or has room for more than it should hold, counts as carrying data.
        return ! match (true) {
            // The plain JFIF header: 14 bytes, no thumbnail inside it.
            $marker === 0xE0 => $length === 14 && str_starts_with($head, "JFIF\0") && substr($head, 12, 2) === "\0\0",
            // Adobe's colour note: 12 bytes.
            $marker === 0xEE => $length === 12 && str_starts_with($head, 'Adobe'),
            // The one line the picture library writes about itself, whole and nothing after it.
            $marker === 0xFE => $length <= 96 && preg_match('/\ACREATOR: gd-jpeg v[0-9.]{1,8} \(using IJG JPEG v[0-9]{1,4}\), (quality = [0-9]{1,3}|default quality)\n\z/', $head) === 1,
            // EXIF and XMP (APP1), a colour profile (APP2), IPTC (APP13) and every other application block.
            $marker >= 0xE0 && $marker <= 0xEF => false,
            default => in_array($marker, self::JPEG_PICTURE_MARKERS, true),
        };
    }

    /**
     * @param  resource  $file
     * @return array{metadata: bool, animated: bool}
     */
    private static function png($file): array
    {
        $found = ['metadata' => false, 'animated' => false];

        if (fread($file, 8) !== "\x89PNG\r\n\x1A\n") {
            return self::CARRIES_DATA;
        }

        $first = true;

        while (true) {
            $start = fread($file, 8);

            if (! is_string($start) || strlen($start) < 8) {
                return self::CARRIES_DATA;
            }

            $length = unpack('N', substr($start, 0, 4))[1];
            $type = substr($start, 4);

            // R4-03: the header block comes first, once, and is 13 bytes; the end block is empty.
            if (($first !== ($type === 'IHDR')) || ($type === 'IHDR' && $length !== 13) || ($type === 'IEND' && $length !== 0)) {
                return self::CARRIES_DATA;
            }

            $first = false;

            if (in_array($type, self::PNG_ANIMATION_CHUNKS, true)) {
                $found['animated'] = true;
            } elseif ($type !== 'IEND' && ! in_array($type, self::PNG_PICTURE_CHUNKS, true)) {
                // Text, EXIF, a date, or anything not known to be part of the picture.
                $found['metadata'] = true;
            }

            // The chunk must really be there, and its four-byte check value must be right for what is in it.
            $check = hash_init('crc32b');
            hash_update($check, $type);

            for ($left = $length; $left > 0; $left -= strlen($part)) {
                $part = fread($file, min($left, 65536));

                if (! is_string($part) || $part === '') {
                    return self::CARRIES_DATA;
                }

                hash_update($check, $part);
            }

            if (fread($file, 4) !== hash_final($check, true)) {
                return self::CARRIES_DATA;
            }

            if ($type === 'IEND') {
                // Nothing may follow the end of the picture.
                return fread($file, 1) === '' ? $found : self::CARRIES_DATA;
            }
        }
    }

    /**
     * @param  resource  $file
     * @return array{metadata: bool, animated: bool}
     */
    private static function webp($file, int $size): array
    {
        $found = ['metadata' => false, 'animated' => false];
        $start = (string) fread($file, 12);

        if (strlen($start) < 12 || ! str_starts_with($start, 'RIFF') || substr($start, 8) !== 'WEBP') {
            return self::CARRIES_DATA;
        }

        // The size the file states for itself must be the size it is: no hidden tail, no missing end.
        $stated = unpack('V', substr($start, 4, 4))[1] + 8;

        if ($stated !== $size) {
            return self::CARRIES_DATA;
        }

        $position = 12;

        while ($position < $stated) {
            $chunk = fread($file, 8);

            if (! is_string($chunk) || strlen($chunk) < 8) {
                return self::CARRIES_DATA;
            }

            $type = substr($chunk, 0, 4);
            $length = unpack('V', substr($chunk, 4))[1];

            if ($type === 'ANIM' || $type === 'ANMF') {
                $found['animated'] = true;
            } elseif (! in_array($type, self::WEBP_PICTURE_CHUNKS, true)) {
                // EXIF, XMP, or anything not known to be part of the picture.
                $found['metadata'] = true;
            }

            // Chunks are padded to an even length with a zero byte, and must fit inside the file exactly.
            $position += 8 + $length;

            if ($position > $stated || fseek($file, $position) !== 0) {
                return self::CARRIES_DATA;
            }

            if ($length % 2 === 1) {
                if (fread($file, 1) !== "\0") {
                    return self::CARRIES_DATA;
                }

                $position++;
            }
        }

        return $position === $stated ? $found : self::CARRIES_DATA;
    }

    /**
     * A GIF is not re-encoded, so every block in it is read: a comment, a text block, an application block other
     * than the repeat count, a broken block or anything after the end all count as carrying data.
     *
     * @param  resource  $file
     * @return array{metadata: bool, animated: bool}
     */
    private static function gif($file): array
    {
        $header = (string) fread($file, 13);

        if (strlen($header) < 13 || ! in_array(substr($header, 0, 6), ['GIF87a', 'GIF89a'], true)) {
            return self::CARRIES_DATA;
        }

        if (! self::skipGifColours($file, ord($header[10]))) {
            return self::CARRIES_DATA;
        }

        $frames = 0;

        while (true) {
            $block = fread($file, 1);

            if (! is_string($block) || $block === '') {
                return self::CARRIES_DATA;
            }

            if ($block === ';') {
                // The end mark: nothing may follow it.
                return fread($file, 1) === ''
                    ? ['metadata' => false, 'animated' => $frames > 1, 'frames' => $frames]
                    : self::CARRIES_DATA;
            }

            if ($block === ',') {
                $descriptor = (string) fread($file, 9);

                // The frame's own colours, then one byte of settings, then the picture data.
                if (strlen($descriptor) < 9 || ! self::skipGifColours($file, ord($descriptor[8])) || fread($file, 1) === '' || self::gifData($file) === null) {
                    return self::CARRIES_DATA;
                }

                if (++$frames > self::GIF_MAX_FRAMES) {
                    return self::CARRIES_DATA;
                }

                continue;
            }

            if ($block !== '!') {
                return self::CARRIES_DATA;
            }

            $label = fread($file, 1);

            // Timing and transparency for the next frame: part of the picture.
            if ($label === "\xF9") {
                if (self::gifData($file) === null) {
                    return self::CARRIES_DATA;
                }

                continue;
            }

            if ($label === "\xFF") {
                // R4-03: the repeat count in its exact shape and nothing else: an 11-byte name, one 3-byte block
                // (the byte 1 and the count), then the end of the run. Extra blocks here could carry anything.
                $name = (string) fread($file, 12);
                $count = (string) fread($file, 5);

                if (strlen($name) < 12 || $name[0] !== "\x0B" || ! in_array(substr($name, 1), self::GIF_LOOP_BLOCKS, true)
                    || strlen($count) < 5 || $count[0] !== "\x03" || $count[1] !== "\x01" || $count[4] !== "\0") {
                    return self::CARRIES_DATA;
                }

                continue;
            }

            // A comment, a text block, or anything else.
            return self::CARRIES_DATA;
        }
    }

    /**
     * @param  resource  $file
     */
    private static function skipGifColours($file, int $flags): bool
    {
        if (($flags & 0x80) === 0) {
            return true;
        }

        return fseek($file, 3 * (2 ** (($flags & 0x07) + 1)), SEEK_CUR) === 0;
    }

    /**
     * Reads past a run of GIF data blocks. Returns the first bytes of the run (up to $keep), or null when the file
     * ends before the run does.
     *
     * @param  resource  $file
     */
    private static function gifData($file, int $keep = 0): ?string
    {
        $kept = '';

        while (true) {
            $size = fread($file, 1);

            if (! is_string($size) || $size === '') {
                return null;
            }

            $length = ord($size);

            if ($length === 0) {
                return $kept;
            }

            $data = (string) fread($file, $length);

            if (strlen($data) < $length) {
                return null;
            }

            if (strlen($kept) < $keep) {
                $kept .= substr($data, 0, $keep - strlen($kept));
            }
        }
    }
}
