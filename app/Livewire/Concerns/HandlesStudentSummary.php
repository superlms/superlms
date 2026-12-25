<?php

namespace App\Livewire\Concerns;

use App\Models\Admin\ExamCopy;
use App\Models\Student\StudentAttendance;
use App\Models\Student\StudentDetail;
use App\Services\GradingService;
use App\Support\CustomFee;

/**
 * The foot of a student's View panel — the school admin's and, since
 * 2026-12-25, the Super Admin's: attendance, marks, fee and performance.
 *
 * The host must provide `orgId(): int` (the student's school) and use
 * HandlesStudentFeeView.
 */
trait HandlesStudentSummary
{
    /**
     * The foot of the View panel: attendance, marks and fee, each overall as
     * "done / out of (percent)", or "-" when there is nothing to count yet.
     * Attendance and marks are counted as the report card and the export count
     * them (present = status 1; every exam copy with its marks); the fee is the
     * View Fee screen's own ledger, net of concession. A figure that can't be
     * worked out shows "-" rather than keeping the panel from opening.
     * Performance is all the marks together as the Performance screen has it:
     * the percentage and its grade.
     */
    private function studentSummary(StudentDetail $detail): array
    {
        $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
        $pct = fn ($done, $of) => rtrim(rtrim(number_format($done / $of * 100, 1), '0'), '.') . '%';
        $out = ['attendance' => '-', 'marks' => '-', 'fee' => '-', 'performance' => '-'];

        try {
            $att = StudentAttendance::where('student_detail_id', $detail->id)
                ->selectRaw('COUNT(*) as total, SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as present')
                ->first();
            $total   = (int) ($att->total ?? 0);
            $present = (int) ($att->present ?? 0);
            if ($total > 0) {
                $out['attendance'] = "{$present} / {$total} (" . $pct($present, $total) . ')';
            }
        } catch (\Throwable $e) {
            logger()->warning('Student view attendance summary failed: ' . $e->getMessage());
        }

        try {
            $marks = ExamCopy::where('organization_id', $this->orgId())
                ->where('student_detail_id', $detail->id)
                ->whereNotNull('marks_obtained')
                ->whereNotNull('max_marks')
                ->selectRaw('SUM(marks_obtained) as o, SUM(max_marks) as m, COUNT(*) as papers')
                ->first();
            $max = (float) ($marks->m ?? 0);
            if ($max > 0) {
                $obtained = (float) ($marks->o ?? 0);
                $out['marks'] = $num($obtained) . ' / ' . $num($max) . ' (' . $pct($obtained, $max) . ')';
                $papers = (int) $marks->papers;
                $out['performance'] = $pct($obtained, $max)
                    . ' · Grade ' . (app(GradingService::class)->gradeLetter(round($obtained / $max * 100, 2)) ?? 'F')
                    . ' · ' . $papers . ($papers === 1 ? ' paper' : ' papers');
            }
        } catch (\Throwable $e) {
            logger()->warning('Student view marks summary failed: ' . $e->getMessage());
        }

        try {
            if (CustomFee::enabled($this->orgId())) {
                // A school on Custom Fee: the student's own fee, not the class's.
                $own    = CustomFee::forStudent($this->orgId(), (int) $detail->id);
                $totals = ['net' => $own['total'], 'paid' => $own['paid']];
            } else {
                $totals = $this->buildStudentFeeView($detail->id)['totals'] ?? null;
            }
            $net    = (float) ($totals['net'] ?? 0);
            $paid   = (float) ($totals['paid'] ?? 0);
            if ($net > 0) {
                $out['fee'] = '₹' . $num($paid) . ' / ₹' . $num($net) . ' (' . $pct($paid, $net) . ')';
            } elseif ($paid > 0) {
                $out['fee'] = '₹' . $num($paid) . ' / ₹0';
            }
        } catch (\Throwable $e) {
            logger()->warning('Student view fee summary failed: ' . $e->getMessage());
        }

        return $out;
    }
}
