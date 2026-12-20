<?php

namespace App\Domain\Seo;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Small WebP copies of the photos on the public disk, for pages and API
 * payloads that show them smaller than they were uploaded (a 900 px menu
 * photo drawn at 112 px, a phone's 4000 px cover drawn 1280 px wide). A copy is made the first time a page asks for it and kept under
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
    public const WIDTHS = [240, 480, 720, 1280];

    /** A brand cover: full width on a phone, the store header on the web. */
    public const COVER = 1280;

    /** A dish photo: the item sheet's full-width picture is its largest use. */
    public const DISH = 720;

    private const QUALITY = 78;

    /** 16 MP (a 4900×3300 photo): about 80 MB while it is decoded. */
    private const MAX_PIXELS = 16_000_000;

    public function __construct(private readonly SiteUrls $urls) {}

    /**
     * The URL of a $width-wide copy of a public-disk image URL, or null. The
     * URL may itself be a copy (the API links those): it starts from the
     * original.
     */
    public function forUrl(?string $url, int $width): ?string
    {
        $path = $this->diskPath($url);

        return $path === null ? null : $this->forPath($path, $width);
    }

    /** The original behind a copy's URL; any other URL as it is. */
    public function originalUrl(?string $url): ?string
    {
        $path = $this->diskPath($url);

        return $path === null ? $url : $this->urls->storage($path);
    }

    /** The public-disk path of the original a /storage/ URL shows, or null. */
    private function diskPath(?string $url): ?string
    {
        $path = $url === null ? null : parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || ! str_starts_with($path, '/storage/')) {
            return null;
        }
        $path = rawurldecode(substr($path, strlen('/storage/')));

        return preg_match('#^'.self::DIR.'/\d+/(.+)\.webp$#', $path, $m) === 1 ? $m[1] : $path;
    }

    /** The URL of a $width-wide copy of a file on the public disk, or null. */
    public function forPath(string $path, int $width): ?string
    {
        $thumb = $this->ensure($path, $width);

        return $thumb === null ? null : $this->urls->storage($thumb);
    }

    /**
     * For an API payload: a $width-wide copy of a public-disk file, else the
     * file itself, as the API linked it before (null for no file).
     */
    public function asset(?string $path, int $width): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return asset('storage/'.($this->ensure($path, $width) ?? $path));
    }

    /** The copy's path on the public disk, made if missing or stale; null if it can't be. */
    private function ensure(string $path, int $width): ?string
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

        return $thumb;
    }

    private function make(Filesystem $disk, string $path, string $thumb, int $width): bool
    {
        try {
            $bytes = $disk->get($path);
            // Decoding takes ~5 bytes a pixel and running out of memory is
            // fatal, not catchable: a photo too large to shrink safely keeps
            // its original.
            $size = is_string($bytes) ? @getimagesizefromstring($bytes) : false;
            if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
                return false;
            }
            $source = @imagecreatefromstring($bytes);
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
