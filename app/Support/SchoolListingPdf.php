<?php

namespace App\Support;

use App\Services\SuperAdminLedgerService;
use Illuminate\Support\Collection;

/**
 * Super Admin → Listing → Export: the listed schools on the Ledger statement's
 * paper (App\Support\AccountStatement), with an empty Remark column at the end
 * to write in by hand.
 */
class SchoolListingPdf
{
    /**
     * @param  Collection  $schools  SchoolListing rows, in the order to print
     * @param  array<string,string>  $filters  the page's filters in use, label => value
     * @return array{0: string, 1: string}  the PDF's bytes and its file name
     */
    public static function file(Collection $schools, array $filters = []): array
    {
        $logo = public_path('admin-image/SuperLMS logo.png');

        $bytes = AccountStatement::pdf([
            'platform'    => SuperAdminLedgerService::platformDetails(),
            'logoSrc'     => is_file($logo) ? $logo : null,
            'schools'     => $schools,
            'filters'     => $filters,
            'generatedAt' => now(),
        ], 'pdf.super-admin.school-listing', 'landscape');

        return [$bytes, 'superlms_school_listing_' . now()->format('Ymd') . '.pdf'];
    }
}
