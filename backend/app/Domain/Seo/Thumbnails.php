<?php

namespace App\Domain\Seo;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Small WebP copies of the photos on the public disk, for pages that show
 * them far smaller than they were uploaded (a 900 px menu photo drawn at
 * 112 px). A copy is made the first time a page asks for it and kept under
 * _thumbs/{width}/ beside the originals, where the web server then serves it
 * as a plain file; a newer original makes it again.
 *
 * Anything it cannot shrink (another host, a missing file, an unknown type,
 * a GD failure) answers null, and the caller keeps the original.
 */
final class Thumbnails
{
    public const DIR = '_thumbs';

    /** The widths a page may ask for, so a path can never fill the disk. */
    public const WIDTHS = [240, 480];

    private const QUALITY = 78;

    public function __construct(private readonly SiteUrls $urls) {}

    /** The URL of a $width-wide copy of a public-disk image URL, or null. */
    public function forUrl(?string $url, int $width): ?string
    {
        $path = $url === null ? null : parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || ! str_starts_with($path, '/storage/')) {
            return null;
        }

        return $this->forPath(rawurldecode(substr($path, strlen('/storage/'))), $width);
    }

    /** The URL of a $width-wide copy of a file on the public disk, or null. */
    public function forPath(string $path, int $width): ?string
    {
        if (! in_array($width, self::WIDTHS, true)
            || str_contains($path, '..')
            || str_starts_with($path, self::DIR.'/')
            || preg_match('/\.(jpe?g|png|webp)$/i', $path) !== 1) {
            return null;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        $thumb = self::DIR.'/'.$width.'/'.$path.'.webp';
        if (! $disk->exists($thumb) || $disk->lastModified($thumb) < $disk->lastModified($path)) {
            if (! $this->make($disk, $path, $thumb, $width)) {
                return null;
            }
        }

        return $this->urls->storage($thumb);
    }

    private function make(Filesystem $disk, string $path, string $thumb, int $width): bool
    {
        try {
            $bytes = $disk->get($path);
            $source = is_string($bytes) ? @imagecreatefromstring($bytes) : false;
            if ($source === false) {
                return false;
            }

            $w = imagesx($source);
            $h = imagesy($source);
            // Never enlarge: a photo already this small is only re-encoded.
            $tw = max(1, min($width, $w));
            $th = max(1, (int) round($h * $tw / $w));

            $out = imagecreatetruecolor($tw, $th);
            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagecopyresampled($out, $source, 0, 0, 0, 0, $tw, $th, $w, $h);

            ob_start();
            $ok = imagewebp($out, null, self::QUALITY);
            $webp = (string) ob_get_clean();

            return $ok && $webp !== '' && $disk->put($thumb, $webp);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
