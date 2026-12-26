<?php

namespace App\Support;

/**
 * Bundles our display/body fonts (Poppins + PT Serif) into dompdf as
 * base64 @font-face rules so generated PDFs render with proper typography
 * instead of dompdf's default DejaVu Sans.
 *
 * dompdf collapses font-weight down to normal/bold per family, so each weight
 * is registered under its OWN family name (e.g. "Poppins SemiBold") and the
 * PDF stylesheet references those names directly rather than font-weight.
 */
class PdfFonts
{
    /** @var array<string,string> family name => font file (in resources/fonts) */
    private const FACES = [
        'Poppins'          => 'Poppins-Regular.ttf',
        'Poppins SemiBold' => 'Poppins-SemiBold.ttf',
        'Poppins Bold'     => 'Poppins-Bold.ttf',
        'PT Serif'         => 'PT_Serif-Web-Regular.ttf',
        'PT Serif Bold'    => 'PT_Serif-Web-Bold.ttf',
        'Merriweather'      => 'Merriweather-Regular.ttf',
        'Merriweather Bold' => 'Merriweather-Bold.ttf',
    ];

    /** The website's own faces, only for the PDFs that ask for them (siteCss). */
    private const SITE_FACES = [
        'Geist'          => 'Geist-Regular.ttf',
        'Geist SemiBold' => 'Geist-SemiBold.ttf',
        'Geist Bold'     => 'Geist-Bold.ttf',
        'Jakarta Bold'   => 'PlusJakartaSans-Bold.ttf',
        'Jakarta Heavy'  => 'PlusJakartaSans-ExtraBold.ttf',
    ];

    private static ?string $css = null;

    /**
     * dompdf's font cache directory, created if it isn't there yet.
     *
     * dompdf writes the metrics for every embedded face here; if the directory
     * is missing the render dies rather than falling back, so every PDF that
     * uses these fonts should point at this.
     */
    public static function cacheDir(): string
    {
        $dir = storage_path('fonts');

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /**
     * @font-face CSS (data-URI embedded) for the bundled fonts. Memoised for
     * the request; missing files are skipped so a render never hard-fails.
     */
    public static function faceCss(): string
    {
        if (self::$css !== null) {
            return self::$css;
        }

        return self::$css = self::embed(self::FACES);
    }

    /** The website's fonts: Geist for text, Plus Jakarta Sans for headings. */
    public static function siteCss(): string
    {
        return self::embed(self::SITE_FACES);
    }

    private static function embed(array $faces): string
    {
        $css = '';
        foreach ($faces as $family => $file) {
            $path = resource_path('fonts/' . $file);
            if (!is_file($path)) {
                continue;
            }
            $b64 = base64_encode((string) file_get_contents($path));
            $css .= "@font-face{font-family:'{$family}';font-weight:normal;font-style:normal;"
                . "src:url(data:font/truetype;charset=utf-8;base64,{$b64}) format('truetype');}\n";
        }

        return $css;
    }

    private static ?string $devanagariCss = null;

    /**
     * @font-face CSS for the face a shaped Hindi word falls back to
     * (App\Support\Pdf\Devanagari::FAMILY): Poppins Regular, and Poppins Bold
     * for bold text — both carry the Private Use code points the shaper
     * writes. Italic is given too, so no element's style leaves it unfound.
     */
    public static function devanagariCss(): string
    {
        if (self::$devanagariCss !== null) {
            return self::$devanagariCss;
        }

        $family = \App\Support\Pdf\Devanagari::FAMILY;
        $css = '';
        foreach (['normal' => 'Poppins-Regular.ttf', 'bold' => 'Poppins-Bold.ttf'] as $weight => $file) {
            $path = resource_path('fonts/' . $file);
            if (!is_file($path)) {
                continue;
            }
            $src = 'url(data:font/truetype;charset=utf-8;base64,' . base64_encode((string) file_get_contents($path)) . ") format('truetype')";
            foreach (['normal', 'italic'] as $style) {
                $css .= "@font-face{font-family:'{$family}';font-weight:{$weight};font-style:{$style};src:{$src};}\n";
            }
        }

        return self::$devanagariCss = $css;
    }
}
