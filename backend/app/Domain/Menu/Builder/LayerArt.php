<?php

namespace App\Domain\Menu\Builder;

use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The pictures a choice adds to a built dish, on the public disk: transparent
 * PNG, WebP or SVG. The app lays them out from their shape (height ÷ width)
 * before they load, so it is measured once, when the picture is saved.
 */
final class LayerArt
{
    /** Height ÷ width, or null when the file is missing or unreadable. */
    public static function aspect(?string $path): ?float
    {
        if ($path === null || $path === '' || str_contains($path, '..')) {
            return null;
        }

        try {
            $disk = Storage::disk('public');
            if (! $disk->exists($path)) {
                return null;
            }

            $size = str_ends_with(strtolower($path), '.svg')
                ? self::svgSize((string) $disk->get($path))
                : self::rasterSize($disk->path($path));
        } catch (Throwable) {
            return null;
        }

        if ($size === null || $size[0] <= 0 || $size[1] <= 0) {
            return null;
        }

        return round($size[1] / $size[0], 4);
    }

    /** The public address of a layer picture. */
    public static function url(?string $path): ?string
    {
        return $path === null || $path === '' ? null : asset('storage/'.$path);
    }

    /** @return array{0: float, 1: float}|null */
    private static function svgSize(string $svg): ?array
    {
        if (preg_match('/viewBox\s*=\s*"\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*"/i', $svg, $box) === 1) {
            return [(float) $box[1], (float) $box[2]];
        }

        if (preg_match('/<svg[^>]*\swidth\s*=\s*"([\d.]+)/i', $svg, $width) === 1
            && preg_match('/<svg[^>]*\sheight\s*=\s*"([\d.]+)/i', $svg, $height) === 1) {
            return [(float) $width[1], (float) $height[1]];
        }

        return null;
    }

    /** @return array{0: float, 1: float}|null */
    private static function rasterSize(string $file): ?array
    {
        $size = @getimagesize($file);

        return $size === false ? null : [(float) $size[0], (float) $size[1]];
    }
}
