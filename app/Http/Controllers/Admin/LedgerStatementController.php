<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\SchoolInfo;
use App\Models\Organization;
use App\Services\LedgerService;
use App\Support\AccountStatement;
use App\Support\OtpNumbers;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LedgerStatementController extends Controller
{
    /**
     * The ledger as a bank statement — the Super Admin's paper (2026-12-25,
     * App\Support\AccountStatement) with the school's details — for a date range.
     *
     * GET .../ledger/statement?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD
     * Optional ?month=YYYY-MM overrides the range with that whole month.
     */
    public function download(Request $request, $organization)
    {
        $orgId = Auth::user()->organization_id;

        // Resolve the window. ?overall wins (all-time, no window); then ?month;
        // then start/end; otherwise the current calendar month. Guard against
        // reversed ranges.
        $overall = $request->boolean('overall');

        if ($overall) {
            $start = null;
            $end   = null;
        } elseif ($request->filled('month')) {
            try {
                $m     = Carbon::createFromFormat('Y-m', $request->month);
                $start = $m->copy()->startOfMonth();
                $end   = $m->copy()->endOfMonth();
            } catch (\Throwable $e) {
                $start = now()->startOfMonth();
                $end   = now()->endOfMonth();
            }
        } else {
            $start = $request->filled('start_date')
                ? Carbon::parse($request->start_date)->startOfDay()
                : now()->startOfMonth();
            $end = $request->filled('end_date')
                ? Carbon::parse($request->end_date)->endOfDay()
                : now()->endOfDay();
        }

        if ($start && $end && $start->gt($end)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        [$data, $fileName] = $this->statement($orgId, $start, $end, $overall);

        return response(AccountStatement::pdf($data), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $fileName . '"',
        ]);
    }

    /**
     * The same statement as a file — its PDF bytes and its name — for the
     * panel's Export, which downloads it as the Students export does.
     *
     * @return array{0: string, 1: string}
     */
    public function file(int $orgId, ?Carbon $start, ?Carbon $end, bool $overall): array
    {
        if ($start && $end && $start->gt($end)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        [$data, $fileName] = $this->statement($orgId, $start, $end, $overall);

        return [AccountStatement::pdf($data), $fileName];
    }

    /**
     * What the statement view needs for a window, and the file's name.
     *
     * @return array{0: array, 1: string}
     */
    protected function statement(int $orgId, ?Carbon $start, ?Carbon $end, bool $overall): array
    {
        $org      = Organization::find($orgId);
        $entries  = LedgerService::entries($orgId, $start, $end);
        $opening  = LedgerService::openingBalance($orgId, $start);

        // Running balance + period totals.
        $balance = $opening;
        $totalCredit = 0.0;
        $totalExpense = 0.0;
        $rows = $entries->map(function ($row) use (&$balance, &$totalCredit, &$totalExpense) {
            if ($row['type'] === 'credit') {
                $balance += $row['amount'];
                $totalCredit += $row['amount'];
            } else {
                $balance -= $row['amount'];
                $totalExpense += $row['amount'];
            }
            $row['balance'] = round($balance, 2);
            // The receipt has a column of its own.
            $row['receipt'] ??= null;
            // "cash", "bank_transfer" as the Super Admin's prints them.
            $row['mode'] = ($row['mode'] ?? null) ? str_replace(['Upi', 'Qr'], ['UPI', 'QR'], ucwords(str_replace('_', ' ', $row['mode']))) : null;
            if ($row['receipt']) {
                $row['reason'] = str_replace(' · ' . $row['receipt'], '', $row['reason']);
            }
            return $row;
        });

        // Resolve a dompdf-friendly logo source (http URL or local file path).
        $logoSrc = null;
        if (!empty($org?->logo)) {
            if (\Illuminate\Support\Str::startsWith($org->logo, ['http://', 'https://'])) {
                $logoSrc = $org->logo;
            } elseif (file_exists(public_path('storage/' . $org->logo))) {
                $logoSrc = public_path('storage/' . $org->logo);
            }
        }

        $data = [
            'platform'     => $this->schoolDetails($orgId, $org),
            'logoSrc'      => $logoSrc,
            'rows'         => $rows,
            'opening'      => round($opening, 2),
            'closing'      => round($balance, 2),
            'totalCredit'  => round($totalCredit, 2),
            'totalExpense' => round($totalExpense, 2),
            'start'        => $start,
            'end'          => $end,
            'overall'      => $overall,
            'generatedAt'  => now(),
            'footNote'     => 'Credits include academic, transport and admission fee collections and manual credit entries. '
                . 'Debits include paid staff salaries and manual expense entries.',
        ];

        $fileName = $overall
            ? 'ledger_statement_all_' . now()->format('Ymd') . '.pdf'
            : 'ledger_statement_' . $start->format('Ymd') . '_' . $end->format('Ymd') . '.pdf';

        return [$data, $fileName];
    }

    /**
     * Whose account it is, as the statement's head and details print it. The
     * school record is the authority; the website builder's SchoolInfo fills
     * the gaps and is the only place a website address is kept. What is not
     * filled in is left off.
     */
    protected function schoolDetails(int $orgId, ?Organization $org): array
    {
        $info = null;
        try {
            $info = SchoolInfo::where('organization_id', $orgId)->first();
        } catch (\Throwable $e) {
            // school_infos may not exist on an older schema — the head still renders.
        }

        $mobile  = trim((string) ($org?->mobile_number ?: ($info->school_mobile ?? '')));
        $website = trim((string) ($info->website_url ?? ''));
        $bank    = trim((string) ($org?->bank_name ?? ''));

        return [
            'name'    => trim((string) ($org?->name ?? '')) ?: 'School',
            'company' => '',
            'address' => trim((string) preg_replace('/\s*\R\s*/', ', ', (string) ($org?->address ?: ($info->school_address ?? '')))),
            'email'   => trim((string) ($org?->email ?: ($info->school_email ?? ''))),
            'mobile'  => preg_match('/^\d{10}$/', $mobile) ? OtpNumbers::format($mobile) : $mobile,
            'website' => (string) (parse_url($website, PHP_URL_HOST) ?: $website),
            'gstin'   => '',
            'cin'     => '',
            'bank'    => array_filter([
                'Account No.' => trim((string) ($org?->bank_account_no ?? '')),
                'Bank'        => $bank . ($bank !== '' && !empty($org?->bank_branch) ? ', ' . $org->bank_branch : ''),
                'IFSC'        => trim((string) ($org?->bank_ifsc ?? '')),
            ]),
        ];
    }
}
