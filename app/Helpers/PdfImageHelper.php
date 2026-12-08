<?php

namespace App\Helpers;

use App\Models\Media;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PdfImageHelper
{
    /**
     * Resolve the local path of an uploaded image so mPDF can embed it, or null if it can't be used safely.
     *
     * mPDF divides by the intrinsic width and height of an image while sizing it. An image it reads as 0x0
     * (corrupt, or not an image at all, e.g. a PDF uploaded as logo) crashes the whole PDF with a
     * DivisionByZeroError, so such files are skipped and logged instead.
     */
    public static function localPath(?Media $media, string $tag): ?string
    {
        if (! $media instanceof Media) {
            return null;
        }

        $disk = Storage::disk($media->disk);
        $diskPath = $media->getDiskPath();

        if (! $disk->exists($diskPath)) {
            static::logSkipped($media, $tag, 'File does not exist on disk');
            return null;
        }

        $path = $disk->path($diskPath);
        $size = @getimagesize($path);

        if ($size === false) {
            static::logSkipped($media, $tag, 'File is not a readable image');
            return null;
        }

        [$width, $height] = $size;
        if ($width <= 0 || $height <= 0) {
            static::logSkipped($media, $tag, "Image has no usable dimensions ({$width}x{$height})");
            return null;
        }

        return $path;
    }

    protected static function logSkipped(Media $media, string $tag, string $reason): void
    {
        Log::warning("PdfImageHelper: Skipped image in PDF: {$reason}", [
            'media_id' => $media->id,
            'tag' => $tag,
            // The pivot is only set when the media is retrieved through its mediable (e.g. firstMedia()).
            'mediable_type' => data_get($media, 'pivot.mediable_type'),
            'mediable_id' => data_get($media, 'pivot.mediable_id'),
            'disk' => $media->disk,
            'disk_path' => $media->getDiskPath(),
            'mime_type' => $media->mime_type,
        ]);
    }
}
