<?php

namespace App\Domain\Branding;

use App\Domain\Branches\Models\Brand;
use App\Domain\Notifications\WhatsApp\EntryLinks;
use App\Domain\Seo\SiteUrls;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * What a brand prints for its counters and packaging: the storefront link
 * (and the WhatsApp ordering link, once a number is set) as QR codes.
 *
 * The codes use high error correction with a blank square in the middle,
 * where the sheet draws the Sufra mark: a scanner still reads them when that
 * square is covered, a corner is creased or a sticker is a little worn.
 */
final class PrintKit
{
    /** The blank square in the middle, in modules (about 9% of a short link's code). */
    private const LOGO_MODULES = 9;

    public function __construct(private readonly SiteUrls $urls) {}

    /**
     * @return array{
     *     brand: Brand,
     *     link: string,
     *     display_link: string,
     *     qr: string,
     *     whatsapp: ?string,
     *     whatsapp_qr: ?string,
     *     logo: ?string,
     *     primary: string,
     * }
     */
    public function for(Brand $brand): array
    {
        $link = $this->urls->to('b/'.$brand->slug);
        $whatsapp = EntryLinks::url($brand, 'ar');

        return [
            'brand' => $brand,
            'link' => $link,
            'display_link' => preg_replace('#^https?://(www\.)?#', '', $link) ?? $link,
            'qr' => $this->symbol('qr-store', $link),
            'whatsapp' => $whatsapp,
            // Long (it carries the greeting), so no logo square: every module counts at its size.
            'whatsapp_qr' => $whatsapp === null ? null : $this->symbol('qr-whatsapp', $whatsapp, logoSpace: false),
            'logo' => $this->urls->storage($brand->logo_path),
            'primary' => self::printableColour($brand->colors['primary'] ?? null),
        ];
    }

    /** The QR code as an inline SVG; its modules take the text colour (`currentColor`). */
    public function svg(string $data, bool $logoSpace = true): string
    {
        return (new QRCode($this->options(QRMarkupSVG::class, $logoSpace)))->render($data);
    }

    /**
     * The same code as an SVG `<symbol>`, so a sheet of stickers draws it once
     * and repeats it with `<use href="#id">`.
     */
    public function symbol(string $id, string $data, bool $logoSpace = true): string
    {
        $svg = $this->svg($data, $logoSpace);
        preg_match('/viewBox="([^"]+)"/', $svg, $box);
        $inner = preg_replace('/^.*?<svg[^>]*>|<\/svg>\s*$/s', '', $svg) ?? '';

        return sprintf('<symbol id="%s" viewBox="%s">%s</symbol>', e($id), e($box[1] ?? '0 0 1 1'), trim($inner));
    }

    /**
     * The options for one output class. Tests render the same code as a
     * picture and read it back.
     *
     * @param  class-string  $outputInterface
     */
    public function options(string $outputInterface, bool $logoSpace = true): QROptions
    {
        return new QROptions([
            'outputType' => QROutputInterface::CUSTOM,
            'outputInterface' => $outputInterface,
            'outputBase64' => false,
            // High correction only where the mark covers the middle; otherwise fewer, bigger modules.
            'eccLevel' => $logoSpace ? EccLevel::H : EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'addLogoSpace' => $logoSpace,
            'logoSpaceWidth' => self::LOGO_MODULES,
            'logoSpaceHeight' => self::LOGO_MODULES,
            'drawLightModules' => false,
            'svgUseFillAttributes' => false,
            'connectPaths' => true,
            'svgAddXmlHeader' => false,
            'moduleValues' => [],
            'cssClass' => 'qr',
            'scale' => 10,
        ]);
    }

    /**
     * The brand colour for the print accents, or Sufra maroon when the brand
     * colour is missing or too light to read on white paper.
     */
    public static function printableColour(mixed $hex): string
    {
        $fallback = '#8A1538';
        if (! is_string($hex) || preg_match('/^#?([0-9a-f]{6})$/i', $hex, $m) !== 1) {
            return $fallback;
        }

        $channel = static function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        $luminance = 0.2126 * $channel(substr($m[1], 0, 2)) + 0.7152 * $channel(substr($m[1], 2, 2)) + 0.0722 * $channel(substr($m[1], 4, 2));

        // 4.5:1 against white, the WCAG contrast for body text.
        return 1.05 / ($luminance + 0.05) >= 4.5 ? '#'.strtoupper($m[1]) : $fallback;
    }
}
