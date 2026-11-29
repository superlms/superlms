<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * The files sent with a school website's Online Admission form
 * (App\Http\Controllers\SchoolAdmissionController), as the admin's Admissions
 * and Website Enquiries link to them. The photo and signature are in admin/,
 * which the media CDN serves; a Class 10 marksheet is kept under boards/,
 * which is private, and opens on a signed link that runs out.
 */
class AdmissionFile
{
    /** The marksheets' private folder on S3; each school has its own in it. */
    public const MARKSHEETS = 'boards/marksheets';

    public static function url(string $path, int $minutes = 120): string
    {
        if (str_starts_with($path, 'http')) {
            return $path;
        }

        $disk = Storage::disk('s3');
        if (! str_starts_with($path, self::MARKSHEETS . '/')) {
            return $disk->url($path);
        }

        try {
            return $disk->temporaryUrl($path, now()->addMinutes($minutes));
        } catch (\Throwable $e) {
            return $disk->url($path);
        }
    }

    /** Whether a path, or a link made from one, is of a picture. */
    public static function isImage(string $file): bool
    {
        return (bool) preg_match('/\.(jpe?g|png|webp)$/i', self::path($file));
    }

    /** Whether a path, or a link made from one, is of a PDF. */
    public static function isPdf(string $file): bool
    {
        return (bool) preg_match('/\.pdf$/i', self::path($file));
    }

    /** A signed link's own path, without its signature. */
    private static function path(string $file): string
    {
        return explode('?', $file, 2)[0];
    }
}
