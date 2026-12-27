<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * The bank-style account statement PDF (pdf.super-admin.ledger-statement): the
 * Super Admin's Ledger → Export and, since 2026-12-25, every school's — one
 * paper for both, each with its own details on top.
 */
class AccountStatement
{
    /** The PDF's bytes for the view's data (the School Listing's list prints on the same paper, lying down). */
    public static function pdf(array $data, string $view = 'pdf.super-admin.ledger-statement', string $orientation = 'portrait'): string
    {
        $fontCache = storage_path('fonts');
        if (!is_dir($fontCache)) {
            @mkdir($fontCache, 0775, true);
        }
        $load = fn (string $fontCss) => Pdf::loadView($view, $data + compact('fontCss'))
            ->setPaper('a4', $orientation)
            ->setOption('dpi', 96)
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', true)
            ->setOption('isFontSubsettingEnabled', true)
            ->setOption('fontDir', $fontCache)
            ->setOption('fontCache', $fontCache)
            ->setOption('defaultFont', 'DejaVu Sans');

        // "Page 1 of 3" at the foot: the total is known only once the pages are laid out.
        $draw = function (string $fontCss) use ($load): string {
            $pdf = $load($fontCss);
            $pdf->render();
            $dompdf = $pdf->getDomPDF();
            $canvas = $dompdf->getCanvas();
            $font   = $dompdf->getFontMetrics()->getFont($fontCss !== '' ? 'Poppins' : 'DejaVu Sans');
            $width  = $dompdf->getFontMetrics()->getTextWidth('Page 10 of 10', $font, 7);
            $canvas->page_text($canvas->get_width() - 24 - $width, $canvas->get_height() - 34.5, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7, [0.33, 0.33, 0.33]);

            return $pdf->output();
        };

        try {
            return $draw(PdfFonts::faceCss());
        } catch (\Throwable $e) {
            logger()->warning('Ledger statement fonts failed: ' . $e->getMessage());

            return $draw('');
        }
    }
}
