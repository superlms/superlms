<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\PaymentTransaction;
use App\Models\Student\Standard;
use App\Models\Student\StudentDetail;
use App\Models\SuperAdmin\SuperAdminFeePayment;
use App\Models\SuperAdmin\SuperAdminFeeReceipt;
use App\Models\SuperAdmin\SuperAdminFeeStructure;
use App\Services\ActivityNotifier;
use Illuminate\Support\Facades\DB;

/**
 * One amount received from a school, put against what it still owes on its
 * fee structure, in order:
 *   - Per Student: the first class's students (section by section, A–Z), then
 *     the next class's, and so on;
 *   - Monthly: April first, then May, … (a month with no fee is skipped);
 *   - One Time: the year's single fee.
 * Each student / month keeps the one payment row the Fees screen already
 * reads (amount = everything collected on it so far), so Record / Edit / Mark
 * Paid on that row keep working as before.
 */
class SuperAdminFeeAllocator
{
    /**
     * What is still due, in the order money goes against it. One item per
     * student or period with something left to pay:
     * kind, student_id, section_id, key, label, group, fee, collected, due, payment_id.
     */
    public static function dues(SuperAdminFeeStructure $structure): array
    {
        return $structure->fee_type === 'per_student'
            ? self::studentDues($structure)
            : self::periodDues($structure);
    }

    /**
     * The students the fee is for, in the order money goes to them: class
     * order, then section, A–Z inside a section. [$students, $classNames by id].
     */
    private static function studentsInOrder(SuperAdminFeeStructure $structure): array
    {
        $orgId   = $structure->organization_id;
        $classes = Standard::where('organization_id', $orgId)->inClassOrder()->pluck('name', 'id');
        $rank    = array_flip(array_keys($classes->all()));

        $students = $structure->feeStudents()
            ->with('section:id,name')
            ->tap(fn ($q) => NameOrder::students($q))
            ->get(['id', 'standard_id', 'section_id', 'full_name'])
            ->all();

        // Class order, then section; A–Z inside a section stays (the sort is stable).
        usort($students, fn ($a, $b) => [$rank[$a->standard_id] ?? PHP_INT_MAX, mb_strtolower((string) $a->section?->name)]
            <=> [$rank[$b->standard_id] ?? PHP_INT_MAX, mb_strtolower((string) $b->section?->name)]);

        return [$students, $classes];
    }

    /** A period's fee: its own amount when set, else the structure's (the Fees screen's loadInstallments rule). */
    private static function periodFee(SuperAdminFeeStructure $structure, ?string $key): float
    {
        $periodAmounts = (array) ($structure->period_amounts ?? []);

        return round($key !== null && array_key_exists($key, $periodAmounts)
            ? (float) $periodAmounts[$key]
            : (float) $structure->amount, 2);
    }

    /** The full fee one payment row is for (a student's, or its period's). */
    private static function rowFee(SuperAdminFeeStructure $structure, SuperAdminFeePayment $row): float
    {
        return $row->student_detail_id
            ? round((float) $structure->amount, 2)
            : self::periodFee($structure, $row->installment_period);
    }

    private static function studentDues(SuperAdminFeeStructure $structure): array
    {
        $fee = round((float) $structure->amount, 2);
        [$students, $classes] = self::studentsInOrder($structure);

        $payments = SuperAdminFeePayment::where('super_admin_fee_structure_id', $structure->id)
            ->whereNotNull('student_detail_id')
            ->get(['id', 'student_detail_id', 'amount'])
            ->keyBy('student_detail_id');

        $dues = [];
        foreach ($students as $s) {
            $payment   = $payments->get($s->id);
            $collected = round((float) ($payment?->amount ?? 0), 2);
            $due       = round(max(0, $fee - $collected), 2);
            if ($due <= 0.005) {
                continue;
            }

            $dues[] = [
                'kind'       => 'student',
                'student_id' => $s->id,
                'section_id' => $s->section_id,
                'key'        => null,
                'label'      => $s->full_name ?: '—',
                'group'      => $classes[$s->standard_id] ?? 'No class',
                'fee'        => $fee,
                'collected'  => $collected,
                'due'        => $due,
                'payment_id' => $payment?->id,
            ];
        }

        return $dues;
    }

    private static function periodDues(SuperAdminFeeStructure $structure): array
    {
        $payments = SuperAdminFeePayment::where('super_admin_fee_structure_id', $structure->id)
            ->whereNotNull('installment_period')
            ->get(['id', 'installment_period', 'amount'])
            ->keyBy('installment_period');

        $dues = [];
        foreach ($structure->installmentPeriods() as $period) {
            // The Fees screen's own rule for a period's amount (loadInstallments).
            $fee       = self::periodFee($structure, $period['key']);
            $payment   = $payments->get($period['key']);
            $collected = round((float) ($payment?->amount ?? 0), 2);
            $due       = round(max(0, $fee - $collected), 2);
            if ($due <= 0.005) {
                continue;
            }

            $dues[] = [
                'kind'       => 'period',
                'student_id' => null,
                'section_id' => null,
                'key'        => $period['key'],
                'label'      => $period['label'],
                'group'      => $period['label'],
                'fee'        => $fee,
                'collected'  => $collected,
                'due'        => $due,
                'payment_id' => $payment?->id,
            ];
        }

        return $dues;
    }

    /**
     * Spread $amount over $dues in order: each item takes what it still owes
     * until the money runs out; the last one may be left part paid. Every item
     * gains take (put on it now), after (collected once saved) and full.
     */
    public static function plan(array $dues, float $amount): array
    {
        $left = round($amount, 2);
        $plan = [];

        foreach ($dues as $due) {
            if ($left <= 0.005) {
                break;
            }
            $take  = round(min($left, $due['due']), 2);
            $left  = round($left - $take, 2);
            $after = round($due['collected'] + $take, 2);

            $plan[] = $due + [
                'take'  => $take,
                'after' => $after,
                'full'  => $due['fee'] > 0 && $after + 0.01 >= $due['fee'],
            ];
        }

        return $plan;
    }

    /**
     * The plan in a few lines for the screen — per class for students
     * ("Class 1 · 30 students paid in full"), per month for periods.
     */
    public static function lines(array $plan): array
    {
        $inr   = fn ($v) => '₹' . number_format((float) $v, 0);
        $lines = [];

        foreach ($plan as $p) {
            if ($p['kind'] === 'period') {
                $lines[] = [
                    'label' => $p['label'],
                    'text'  => $p['full']
                        ? $inr($p['take']) . ' · paid in full'
                        : $inr($p['take']) . ' · ' . $inr($p['after']) . ' of ' . $inr($p['fee']) . ' paid',
                    'full'  => $p['full'],
                ];
                continue;
            }

            $last = array_key_last($lines);
            if ($last === null || $lines[$last]['label'] !== $p['group']) {
                $lines[] = ['label' => $p['group'], 'paid' => 0, 'part' => null, 'full' => true];
                $last    = array_key_last($lines);
            }
            if ($p['full']) {
                $lines[$last]['paid']++;
            } else {
                $lines[$last]['part'] = $p['label'] . ' ' . $inr($p['after']) . ' of ' . $inr($p['fee']);
                $lines[$last]['full'] = false;
            }
        }

        // Student lines read as one sentence each.
        return array_map(function ($line) {
            if (array_key_exists('paid', $line)) {
                $parts = [];
                if ($line['paid'] > 0) {
                    $parts[] = $line['paid'] . ' ' . ($line['paid'] === 1 ? 'student' : 'students') . ' paid in full';
                }
                if ($line['part']) {
                    $parts[] = 'part paid: ' . $line['part'];
                }
                $line['text'] = implode(' · ', $parts);
                unset($line['paid'], $line['part']);
            }

            return $line;
        }, $lines);
    }

    /**
     * Write a plan onto the payment rows, quietly: each student / month's one
     * row gets its new total, the date, mode and (when given) remark; a new row
     * gets a receipt number as SuperAdminFeePayment's creating hook makes them
     * (the hook does not run while the rows are written quietly). Returns the
     * plan with each item's payment_id and receipt_number. New numbers start
     * after $numbersFrom when rows were just taken away (changeFee).
     */
    private static function writePlan(SuperAdminFeeStructure $structure, array $plan, string $mode, string $date, string $remark, int $numbersFrom = 0): array
    {
        $existing = SuperAdminFeePayment::whereIn('id', array_filter(array_column($plan, 'payment_id')))
            ->get()
            ->keyBy('id');
        $receipts = max($numbersFrom, SuperAdminFeePayment::whereYear('created_at', now()->year)->count());

        SuperAdminFeePayment::withoutEvents(function () use (&$plan, $existing, &$receipts, $structure, $mode, $date, $remark) {
            foreach ($plan as $i => $p) {
                $values = [
                    'organization_id' => $structure->organization_id,
                    'amount'          => $p['after'],
                    'academic_year'   => $structure->academic_year,
                    'payment_mode'    => $mode,
                    'payment_date'    => $date,
                    'is_paid'         => $p['full'],
                ];
                if ($remark !== '') {
                    $values['remark'] = $remark;
                }

                $row = $p['payment_id'] ? $existing->get($p['payment_id']) : null;
                if ($row) {
                    if ($p['kind'] === 'student') {
                        $values['section_id'] = $p['section_id'];
                    }
                    $row->fill($values)->save();
                } else {
                    $row = new SuperAdminFeePayment($values + [
                        'super_admin_fee_structure_id' => $structure->id,
                        'student_detail_id'            => $p['student_id'],
                        'installment_period'           => $p['key'],
                        'standard_id'                  => $structure->standard_id,
                        'section_id'                   => $p['section_id'],
                        'receipt_number'               => 'SARC-' . $structure->organization_id
                            . '-' . now()->year
                            . '-' . str_pad(++$receipts, 5, '0', STR_PAD_LEFT),
                    ]);
                    $row->save();
                }
                $plan[$i]['payment_id']     = $row->id;
                $plan[$i]['receipt_number'] = $row->receipt_number;
            }
        });

        return $plan;
    }

    /**
     * Record $amount against the structure as planned. Payment rows are written
     * quietly (one row per student / month would otherwise send a notification
     * each) and a single "fee received" notification goes out instead. A
     * per-student school's student left part paid loses app access, as Record
     * Payment does for a part payment.
     */
    public static function apply(SuperAdminFeeStructure $structure, float $amount, string $mode, string $date, ?string $remark = null): array
    {
        $remark = trim((string) $remark);

        $plan = DB::transaction(function () use ($structure, $amount, $mode, $date, $remark) {
            $plan = self::writePlan($structure, self::plan(self::dues($structure), $amount), $mode, $date, $remark);

            // The whole sum is one receipt on the day it came (Reports reads these),
            // with where it went, so it can be edited later (editReceipt).
            if ($plan) {
                $numbers = array_values(array_filter(array_column($plan, 'receipt_number')));
                SuperAdminFeeReceipt::create([
                    'organization_id'              => $structure->organization_id,
                    'super_admin_fee_structure_id' => $structure->id,
                    'amount'                       => round(array_sum(array_column($plan, 'take')), 2),
                    'academic_year'                => $structure->academic_year,
                    'payment_mode'                 => $mode,
                    'payment_date'                 => $date,
                    'receipt_number'               => count($numbers) > 1 ? $numbers[0] . ' – ' . end($numbers) : ($numbers[0] ?? null),
                    'label'                        => SuperAdminFeeReceipt::describe(array_column($plan, 'student_id'), array_column($plan, 'key')),
                    'items'                        => count($plan),
                    'remark'                       => $remark !== '' ? $remark : null,
                ] + (SuperAdminFeeReceipt::tracksAllocation()
                    ? ['allocation' => array_map(fn ($p) => [$p['payment_id'], $p['take']], $plan)]
                    : []));
            }

            return $plan;
        });

        $full    = count(array_filter($plan, fn ($p) => $p['full']));
        $part    = count($plan) - $full;
        $applied = round(array_sum(array_column($plan, 'take')), 2);
        $kind    = $plan[0]['kind'] ?? 'period';

        if ($plan) {
            $what = $kind === 'student'
                ? $full . ' ' . ($full === 1 ? 'student' : 'students') . ' paid in full'
                : $full . ' ' . ($full === 1 ? 'period' : 'periods') . ' paid in full';
            if ($part > 0) {
                $what .= ', ' . $part . ' part paid';
            }

            try {
                ActivityNotifier::toSuperAdmins(
                    'School fee payment recorded',
                    'Fee of ₹' . number_format($applied, 2) . ' received from '
                        . (Organization::find($structure->organization_id)?->name ?? 'a school')
                        . ' — ' . $what
                        . ($structure->academic_year ? " ({$structure->academic_year})" : '') . '.',
                    ['type' => 'school_fee_payment', 'id' => end($plan)['payment_id']]
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return [
            'applied' => $applied,
            'full'    => $full,
            'part'    => $part,
            'kind'    => $kind,
            'rows'    => count($plan),
        ];
    }

    /**
     * Change one payment — a receipt in the school's Payments list on Fees —
     * from the Amount Received form filled in again: its amount, date, mode
     * and remark. More money goes on as Amount Received puts it, this
     * payment's own part paid students / months first; less comes off what
     * this payment paid, last first (a payment saved before 14 Oct 2026 does
     * not know where it went, so it gives back from the last students / months
     * paid in the fee's order). The rows this payment was the last money on
     * take its new date, mode and remark. Rows are written quietly, as apply()
     * writes them, and the receipt carries the change itself, so the receipts
     * still add up to the payment rows.
     *
     * An amount of ₹0 deletes the payment (user's ask, 2026-11-26): all it
     * paid is taken back the same way, the date, mode and remark stay as they
     * were, and the receipt itself is removed — so it leaves the school's
     * Payments, Reports and the Super Admin Ledger as if it never came.
     *
     * Returns ['ok' => true, 'delta' => …, 'deleted' => bool] or ['ok' => false, 'error' => …].
     */
    public static function editReceipt(SuperAdminFeeReceipt $receipt, float $amount, string $mode, string $date, ?string $remark = null): array
    {
        $old       = round((float) $receipt->amount, 2);
        $amount    = round($amount, 2);
        $deleting  = $amount < 0.005;
        $oldDate   = $receipt->payment_date?->toDateString();
        $oldMode   = (string) $receipt->payment_mode;
        $oldRemark = trim((string) $receipt->remark);
        $structure = $receipt->feeStructure;

        if ($deleting) {
            $amount = 0.0;
            $mode   = $oldMode;
            $date   = $oldDate ?? $date;
            $remark = $oldRemark;
        }
        $remark = trim((string) $remark);
        $delta  = round($amount - $old, 2);

        if ($old <= 0) {
            return ['ok' => false, 'error' => 'Only money received can be edited.'];
        }
        if ($deleting && !$structure) {
            // Its fee is gone (and its payment rows with it): only the receipt is left.
            $receipt->delete();
            self::noteDeleted($receipt, $old, $oldDate);

            return ['ok' => true, 'delta' => $delta, 'deleted' => true];
        }
        if (abs($delta) >= 0.005 && !$structure) {
            return ['ok' => false, 'error' => "This payment's fee is no longer set, so only its date, mode and remark can change."];
        }
        if ($delta >= 0.005) {
            $due = round(array_sum(array_column(self::dues($structure), 'due')), 2);
            if ($delta > $due + 0.005) {
                return ['ok' => false, 'error' => 'More than is due — at most ₹' . number_format($old + $due, 0)
                    . ($due > 0.005 ? ' (₹' . number_format($due, 0) . ' more).' : ', the whole fee is paid.')];
            }
        }
        if ($delta <= -0.005 && !$deleting) {
            // (A deleted payment gives back what is still there of it, however little.)
            $collected = round((float) SuperAdminFeePayment::where('super_admin_fee_structure_id', $structure->id)->sum('amount'), 2);
            if (-$delta > $collected + 0.005) {
                return ['ok' => false, 'error' => 'Only ₹' . number_format($collected, 0) . ' has been collected on this fee.'];
            }
        }

        $alloc = DB::transaction(function () use ($receipt, $structure, $delta, $amount, $mode, $date, $remark, $oldDate, $oldMode, $oldRemark, $deleting) {
            // Where this payment's money is: payment id => amount, in the order it went.
            $known = is_array($receipt->allocation);
            $alloc = [];
            foreach ((array) $receipt->allocation as $item) {
                [$pid, $take] = array_values((array) $item) + [null, 0];
                if ($pid) {
                    $alloc[(int) $pid] = round(($alloc[(int) $pid] ?? 0) + (float) $take, 2);
                }
            }

            if ($delta >= 0.005) {
                foreach (self::writePlan($structure, self::plan(self::duesForEdit($receipt, $structure), $delta), $mode, $date, $remark) as $p) {
                    $alloc[$p['payment_id']] = round(($alloc[$p['payment_id']] ?? 0) + $p['take'], 2);
                }
            } elseif ($delta <= -0.005) {
                $back    = round(-$delta, 2);
                $rows    = SuperAdminFeePayment::where('super_admin_fee_structure_id', $structure->id)->get()->keyBy('id');
                $changed = [];

                // From what this payment paid, last first …
                foreach (array_reverse(array_keys($alloc)) as $pid) {
                    $row = $rows->get($pid);
                    if ($back < 0.005 || !$row) {
                        continue;
                    }
                    $take = round(min($back, $alloc[$pid], (float) $row->amount), 2);
                    if ($take < 0.005) {
                        continue;
                    }
                    $row->amount   = round((float) $row->amount - $take, 2);
                    $alloc[$pid]   = round($alloc[$pid] - $take, 2);
                    $back          = round($back - $take, 2);
                    $changed[$pid] = $row;
                }
                // … and what is left (a payment from before, or rows changed since)
                // from the last students / months paid in the fee's order.
                foreach (array_reverse(self::paidRowsInOrder($structure, $rows)) as $row) {
                    if ($back < 0.005) {
                        break;
                    }
                    $take = round(min($back, (float) $row->amount), 2);
                    if ($take < 0.005) {
                        continue;
                    }
                    $row->amount       = round((float) $row->amount - $take, 2);
                    $back              = round($back - $take, 2);
                    $changed[$row->id] = $row;
                }

                SuperAdminFeePayment::withoutEvents(function () use ($changed, $structure) {
                    foreach ($changed as $row) {
                        $fee  = self::rowFee($structure, $row);
                        $full = $fee > 0 && (float) $row->amount + 0.01 >= $fee;
                        if ((float) $row->amount < 0.005) {
                            // Nothing left on it: pending again, as a cleared payment is.
                            $row->delete();
                        } else {
                            $row->is_paid = $full;
                            $row->save();
                        }
                    }
                });

                $alloc = array_filter($alloc, fn ($take) => $take >= 0.005);
            }

            if ($deleting) {
                $receipt->delete();

                return $alloc;
            }

            // The new date, mode and remark on the rows this payment was the last money on.
            if ($oldDate && ($date !== $oldDate || $mode !== $oldMode || $remark !== $oldRemark)) {
                $rows = SuperAdminFeePayment::where('super_admin_fee_structure_id', $receipt->super_admin_fee_structure_id)
                    ->whereDate('payment_date', $oldDate)
                    // A payment from before: only when no other payment of the fee came that day.
                    ->when($known, fn ($q) => $q->whereIn('id', array_keys($alloc) ?: [0]))
                    ->when(!$known && SuperAdminFeeReceipt::where('super_admin_fee_structure_id', $receipt->super_admin_fee_structure_id)
                        ->whereDate('payment_date', $oldDate)->where('amount', '>', 0)->whereKeyNot($receipt->id)->exists(),
                        fn ($q) => $q->whereRaw('1 = 0'))
                    ->get();

                SuperAdminFeePayment::withoutEvents(function () use ($rows, $date, $mode, $remark, $oldRemark) {
                    foreach ($rows as $row) {
                        $row->payment_date = $date;
                        $row->payment_mode = $mode;
                        if ($remark !== $oldRemark && trim((string) $row->remark) === $oldRemark) {
                            $row->remark = $remark !== '' ? $remark : null;
                        }
                        $row->save();
                    }
                });
            }

            $values = [
                'amount'       => $amount,
                'payment_mode' => $mode,
                'payment_date' => $date,
                'remark'       => $remark !== '' ? $remark : null,
            ];
            if ($known && SuperAdminFeeReceipt::tracksAllocation()) {
                $values['allocation'] = array_map(fn ($pid, $take) => [$pid, $take], array_keys($alloc), array_values($alloc));

                // What it covers now: "215 students", "Apr 2026 – Jun 2026", the receipt numbers.
                if (abs($delta) >= 0.005) {
                    $byId    = SuperAdminFeePayment::whereIn('id', array_keys($alloc) ?: [0])->get(['id', 'student_detail_id', 'installment_period', 'receipt_number'])->keyBy('id');
                    $covered = array_values(array_filter(array_map(fn ($pid) => $byId->get($pid), array_keys($alloc))));
                    if ($covered) {
                        $numbers                  = array_values(array_filter(array_map(fn ($r) => $r->receipt_number, $covered)));
                        $values['items']          = count($covered);
                        $values['label']          = SuperAdminFeeReceipt::describe(
                            array_map(fn ($r) => $r->student_detail_id, $covered),
                            array_map(fn ($r) => $r->installment_period, $covered)
                        );
                        $values['receipt_number'] = count($numbers) > 1 ? $numbers[0] . ' – ' . end($numbers) : ($numbers[0] ?? $receipt->receipt_number);
                    }
                }
            }
            $receipt->update($values);

            return $alloc;
        });

        if ($deleting) {
            self::noteDeleted($receipt, $old, $oldDate);

            return ['ok' => true, 'delta' => $delta, 'deleted' => true];
        }

        if (abs($delta) >= 0.005 || $date !== $oldDate) {
            try {
                $on = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d M Y') : '—';
                ActivityNotifier::toSuperAdmins(
                    'School fee payment edited',
                    'A payment from ' . (Organization::find($receipt->organization_id)?->name ?? 'a school')
                        . ' of ₹' . number_format($old, 2) . ' on ' . $on($oldDate)
                        . ' is now ₹' . number_format($amount, 2) . ' on ' . $on($date) . '.',
                    ['type' => 'school_fee_payment'] + ($alloc ? ['id' => array_key_last($alloc)] : [])
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return ['ok' => true, 'delta' => $delta, 'deleted' => false];
    }

    /** Tell the super admins a school's payment was deleted (edited to ₹0). */
    private static function noteDeleted(SuperAdminFeeReceipt $receipt, float $old, ?string $oldDate): void
    {
        try {
            ActivityNotifier::toSuperAdmins(
                'School fee payment deleted',
                'A payment from ' . (Organization::find($receipt->organization_id)?->name ?? 'a school')
                    . ' of ₹' . number_format($old, 2)
                    . ' on ' . ($oldDate ? \Illuminate\Support\Carbon::parse($oldDate)->format('d M Y') : '—')
                    . ' was deleted.',
                ['type' => 'school_fee_payment']
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ─── A student deleted: the school's money stays the school's ──────────────

    /** The remark a row of carried money (no student) has. */
    public const CARRIED = 'Carried from deleted students';

    /** … and of money above the fee, once the fee was changed to a smaller one (changeFee). */
    public const ABOVE_FEE = 'Paid above the fee';

    /** Whether the fee tables are there (asked once a request), so a student is never stopped by them. */
    private static function tracked(): bool
    {
        $key = 'superadmin.fee_payments.tracked';
        if (!app()->bound($key)) {
            try {
                $has = \Illuminate\Support\Facades\Schema::hasTable('super_admin_fee_payments')
                    && \Illuminate\Support\Facades\Schema::hasTable('super_admin_fee_structures');
            } catch (\Throwable $e) {
                $has = false;
            }
            app()->instance($key, $has);
        }

        return (bool) app($key);
    }

    /**
     * A student is being deleted (StudentDetail's deleting event). What the
     * school paid on the student's Per Student fee row was received and stays
     * received: it moves onto the next students still owing on the same fee,
     * in the order Amount Received pays them, so Fees' collected total stays
     * what came in. Before, the database's cascade dropped the row with the
     * student and Fees showed ₹14,860 of a ₹15,000 payment.
     *
     * When nobody owes anything the money is carried on the fee (a row of no
     * student) and goes to the next student added (settleCarried). The rows
     * are written quietly: no money came or went, so no receipt is noted.
     * Never stops the delete.
     */
    public static function studentLeaving(int $studentDetailId): void
    {
        if (!self::tracked()) {
            return;
        }

        try {
            $rows = SuperAdminFeePayment::where('student_detail_id', $studentDetailId)
                ->where('amount', '>', 0)
                ->get();

            foreach ($rows as $row) {
                $structure = SuperAdminFeeStructure::find($row->super_admin_fee_structure_id);
                if (!$structure || $structure->fee_type !== 'per_student') {
                    continue;
                }

                DB::transaction(function () use ($row, $structure, $studentDetailId) {
                    self::passOn(
                        $structure,
                        (float) $row->amount,
                        (string) ($row->payment_mode ?: 'cash'),
                        $row->payment_date?->toDateString() ?? now()->toDateString(),
                        $row->receipt_number,
                        [$studentDetailId],
                    );
                    SuperAdminFeePayment::withoutEvents(fn () => $row->delete());
                });
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Money carried on a school's fees (from students deleted when nobody owed
     * anything, or above a fee changed to a smaller one) goes onto the students
     * or months now owing — run when a student is added. Never stops the add.
     */
    public static function settleCarried(int $orgId): void
    {
        if ($orgId <= 0 || !self::tracked()) {
            return;
        }

        try {
            $carried = SuperAdminFeePayment::where('organization_id', $orgId)
                ->whereNull('student_detail_id')
                ->whereNull('installment_period')
                ->where('amount', '>', 0)
                ->get();

            foreach ($carried as $row) {
                $structure = SuperAdminFeeStructure::find($row->super_admin_fee_structure_id);
                if (!$structure || !in_array($structure->fee_type, ['per_student', 'one_time'], true)) {
                    continue;
                }

                DB::transaction(function () use ($row, $structure) {
                    // Placed once, though two saves may come at the same moment.
                    $row = SuperAdminFeePayment::whereKey($row->id)->lockForUpdate()->first();
                    if (!$row) {
                        return;
                    }

                    $plan = self::writePlan(
                        $structure,
                        self::plan(self::dues($structure), (float) $row->amount),
                        (string) ($row->payment_mode ?: 'cash'),
                        $row->payment_date?->toDateString() ?? now()->toDateString(),
                        '',
                    );
                    $left = round((float) $row->amount - array_sum(array_column($plan, 'take')), 2);

                    SuperAdminFeePayment::withoutEvents(function () use ($row, $left) {
                        if ($left < 0.005) {
                            $row->delete();
                        } else {
                            $row->amount = $left;
                            $row->save();
                        }
                    });
                });
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ─── The fee changed to another type: the school's money stays ────────────

    /**
     * Save a school's fee of a year in place of whichever it had: Per Student,
     * Monthly, One Time or the old class-wise rows. All the school has paid
     * stays paid. Before, the old fee was simply deleted and the database's
     * cascade took its payments and receipts, so the money left Fees, Reports
     * and the Ledger (user's report, 2026-12-28).
     *
     * All of it or none: if the money cannot be moved, the old fee stays.
     */
    public static function changeFee(int $orgId, string $year, string $feeType, array $values): SuperAdminFeeStructure
    {
        $fee = DB::transaction(function () use ($orgId, $year, $feeType, $values) {
            // Two saves at once wait for each other here.
            Organization::whereKey($orgId)->lockForUpdate()->first(['id']);

            $fee = SuperAdminFeeStructure::updateOrCreate(
                ['organization_id' => $orgId, 'academic_year' => $year, 'fee_type' => $feeType],
                $values
            );
            $old = SuperAdminFeeStructure::where('organization_id', $orgId)
                ->where('academic_year', $year)
                ->whereKeyNot($fee->id)
                ->pluck('id')->all();

            self::moveMoney($fee, $old);
            SuperAdminFeeStructure::whereKey($old)->delete();

            return $fee;
        });

        FeeAccess::flush();

        return $fee;
    }

    /**
     * Put what came in on the fees $old (and on $fee itself, when its months
     * became one yearly sum or the other way round) onto $fee, in the order
     * Amount Received pays it. The receipts keep their amount, date, mode and
     * number, so the Ledger and Reports read as before; only the fee and the
     * students / months they are on change. What is above the whole fee is
     * carried on it.
     */
    private static function moveMoney(SuperAdminFeeStructure $fee, array $old): void
    {
        $hasReceipts = \Illuminate\Support\Facades\Schema::hasTable((new SuperAdminFeeReceipt)->getTable());
        if ($old) {
            if ($hasReceipts) {
                SuperAdminFeeReceipt::whereIn('super_admin_fee_structure_id', $old)
                    ->update(['super_admin_fee_structure_id' => $fee->id]);
            }
            // What students paid themselves in the app is known by its fee's id.
            if (\Illuminate\Support\Facades\Schema::hasTable((new PaymentTransaction)->getTable())) {
                PaymentTransaction::where('organization_id', $fee->organization_id)
                    ->where('fee_type', 'platform')
                    ->where('state', PaymentTransaction::STATE_COMPLETED)
                    ->whereIn('meta->structure_id', $old)
                    ->update(['meta->structure_id' => $fee->id]);
            }
        }

        $rows    = SuperAdminFeePayment::whereIn('super_admin_fee_structure_id', [...$old, $fee->id])->orderBy('id')->get();
        $periods = $fee->fee_type === 'one_time' ? array_column($fee->installmentPeriods(), 'key') : [];
        $misfits = $rows->contains(fn ($r) => (int) $r->super_admin_fee_structure_id !== (int) $fee->id
            || ($r->installment_period !== null && !in_array($r->installment_period, $periods, true))
            || ($r->student_detail_id !== null && $fee->fee_type !== 'per_student'));
        if (!$misfits) {
            return;
        }

        $held    = round((float) $rows->sum('amount'), 2);
        $numbers = SuperAdminFeePayment::whereYear('created_at', now()->year)->count();
        // By query: no money came or went, so no receipt is noted.
        SuperAdminFeePayment::whereKey($rows->modelKeys())->delete();

        // Each time money came, less what was taken back since (off the last ones).
        $receipts = $hasReceipts
            ? SuperAdminFeeReceipt::where('super_admin_fee_structure_id', $fee->id)->orderBy('payment_date')->orderBy('id')->get()
            : collect();
        $came  = $receipts->filter(fn ($r) => (float) $r->amount > 0)->values();
        $parts = $came->map(fn ($r) => round((float) $r->amount, 2))->all();
        $over  = round(array_sum($parts) - $held, 2);
        for ($i = count($parts) - 1; $i >= 0 && $over >= 0.005; $i--) {
            $less      = min($over, $parts[$i]);
            $parts[$i] = round($parts[$i] - $less, 2);
            $over      = round($over - $less, 2);
        }

        $sums = [];
        foreach ($came as $i => $r) {
            $sums[] = [
                'receipt' => $r, 'amount' => $parts[$i], 'number' => $r->receipt_number,
                'mode'    => (string) ($r->payment_mode ?: 'cash'),
                'date'    => $r->payment_date?->toDateString() ?? now()->toDateString(),
                'remark'  => trim((string) $r->remark),
            ];
        }
        $rest = round($held - array_sum($parts), 2);
        if ($rest >= 0.005) {
            // Money no receipt tells of (rows from before the receipts).
            $row    = $rows->firstWhere('amount', '>', 0);
            $sums[] = [
                'receipt' => null, 'amount' => $rest, 'number' => $row?->receipt_number,
                'mode'    => (string) ($row?->payment_mode ?: 'cash'),
                'date'    => $row?->payment_date?->toDateString() ?? now()->toDateString(),
                'remark'  => '',
            ];
        }

        $dues  = self::dues($fee);
        $on    = [];   // due => amount put on it, and the last money's mode, date and remark
        $where = [];   // sum => [due => amount]
        $put   = function (int $s, int $d) use (&$sums, &$dues, &$on, &$where) {
            $take = round(min($sums[$s]['amount'], $dues[$d]['due'] - ($on[$d]['take'] ?? 0)), 2);
            if ($take < 0.005) {
                return;
            }
            $sums[$s]['amount'] = round($sums[$s]['amount'] - $take, 2);
            $where[$s][$d]      = round(($where[$s][$d] ?? 0) + $take, 2);
            $on[$d]             = [
                'take' => round(($on[$d]['take'] ?? 0) + $take, 2),
                'mode' => $sums[$s]['mode'], 'date' => $sums[$s]['date'], 'remark' => $sums[$s]['remark'],
            ];
        };

        // A student's own payment in the app goes back on that student …
        foreach ($fee->fee_type === 'per_student' ? self::paidInApp($fee, $sums) : [] as $s => $studentId) {
            $d = array_search($studentId, array_column($dues, 'student_id'), true);
            if ($d !== false) {
                $put($s, $d);
            }
        }
        // … and the rest in the fee's order.
        $d = 0;
        foreach (array_keys($sums) as $s) {
            while ($sums[$s]['amount'] >= 0.005 && $d < count($dues)) {
                $put($s, $d);
                if ($dues[$d]['due'] - ($on[$d]['take'] ?? 0) < 0.005) {
                    $d++;
                }
            }
        }

        ksort($on);
        $written = [];
        foreach (collect($on)->groupBy(fn ($o) => $o['mode'] . '|' . $o['date'] . '|' . $o['remark'], true) as $group) {
            $plan = [];
            foreach ($group as $i => $o) {
                $after    = round($dues[$i]['collected'] + $o['take'], 2);
                $plan[$i] = $dues[$i] + ['take' => $o['take'], 'after' => $after, 'full' => $after + 0.01 >= $dues[$i]['fee']];
            }
            $first    = $group->first();
            $written += self::writePlan($fee, $plan, $first['mode'], $first['date'], $first['remark'], $numbers);
            $numbers += count($plan);
        }

        $above = round(array_sum(array_column($sums, 'amount')), 2);
        if ($above >= 0.005) {
            $last = end($sums);
            self::passOn($fee, $above, $last['mode'], $last['date'], $last['number'], [], self::ABOVE_FEE);
        }

        // Where each payment is now, so it can still be viewed and edited.
        foreach ($sums as $s => ['receipt' => $receipt]) {
            if (!$receipt) {
                continue;
            }
            $covered = array_intersect_key($written, $where[$s] ?? []);
            $values  = SuperAdminFeeReceipt::tracksAllocation()
                ? ['allocation' => array_map(fn ($d) => [$written[$d]['payment_id'], $where[$s][$d]], array_keys($covered))]
                : [];
            if ($covered) {
                $values['items'] = count($covered);
                $values['label'] = count($covered) === 1
                    ? reset($covered)['label']
                    : SuperAdminFeeReceipt::describe(array_column($covered, 'student_id'), array_column($covered, 'key'));
            }
            $receipt->update($values);
        }
    }

    /** Which of these sums a student paid in the app (PlatformFeePayments' remark names the order): sum => student id. */
    private static function paidInApp(SuperAdminFeeStructure $fee, array $sums): array
    {
        $orders = [];
        foreach ($sums as $s => $sum) {
            if (preg_match('/in the app via PhonePe \((.+)\)$/', $sum['remark'], $m)) {
                $orders[$s] = $m[1];
            }
        }
        if (!$orders) {
            return [];
        }

        $students = PaymentTransaction::where('organization_id', $fee->organization_id)
            ->where('fee_type', 'platform')
            ->whereIn('merchant_order_id', array_values($orders))
            ->whereNotNull('student_detail_id')
            ->pluck('student_detail_id', 'merchant_order_id');

        return array_filter(array_map(fn ($order) => (int) ($students[$order] ?? 0), $orders));
    }

    // ─── A fee for active students: a student made inactive, or active again ───

    /**
     * Rows whose money is to move on: of a fee for active students that the
     * school pays, those of students who are not active. What a student paid
     * themselves in the app is their own and never moves (nor does anything
     * while students pay the fee), so it is still theirs if they come back.
     */
    private static function rowsToMove(SuperAdminFeeStructure $structure)
    {
        $rows = SuperAdminFeePayment::where('super_admin_fee_structure_id', $structure->id)
            ->where('amount', '>', 0);

        if (!$structure->forActiveOnly() || $structure->collectsFromStudents()) {
            return $rows->whereRaw('1 = 0');
        }

        return $rows
            ->whereIn('student_detail_id', StudentDetail::where('organization_id', $structure->organization_id)
                ->whereDoesntHave('user', fn ($u) => $u->where('is_active', true))
                ->select('id'))
            ->whereNotIn('student_detail_id', PaymentTransaction::where('organization_id', $structure->organization_id)
                ->where('fee_type', 'platform')
                ->where('state', PaymentTransaction::STATE_COMPLETED)
                ->where('meta->structure_id', $structure->id)
                ->whereNotNull('student_detail_id')
                ->select('student_detail_id'));
    }

    /**
     * Put a fee's money where it is due now — after the fee is
     * saved, a student is made active or inactive, and when its page opens:
     *
     *   - on a fee for active students, what the school paid on a student who
     *     is not active moves onto the active ones still owing, as a deleted
     *     student's does (studentLeaving), or is carried on the fee;
     *   - money carried goes to whoever owes now (a student active again, or
     *     every student once the fee is for all of them; a Monthly / One Time
     *     fee's months, once it is made bigger).
     *
     * The collected total never changes: the rows are written quietly, for no
     * money came or went. Never stops what it is called from.
     */
    public static function settle(?SuperAdminFeeStructure $structure): void
    {
        if (!$structure || !in_array($structure->fee_type, ['per_student', 'one_time'], true) || !self::tracked()) {
            return;
        }

        try {
            if (self::rowsToMove($structure)->exists()) {
                DB::transaction(function () use ($structure) {
                    // Two pages opened at once: the second waits, and finds nothing left to move.
                    SuperAdminFeeStructure::whereKey($structure->id)->lockForUpdate()->first(['id']);
                    $rows = self::rowsToMove($structure)->lockForUpdate()->orderBy('id')->get();

                    // Off these students first, so none of it goes back on them
                    // (the rows go last: receipt numbers are counted from them).
                    SuperAdminFeePayment::whereKey($rows->modelKeys())->update(['amount' => 0]);

                    foreach ($rows->groupBy(fn ($r) => $r->payment_date?->toDateString() . '|' . $r->payment_mode) as $same) {
                        self::passOn(
                            $structure,
                            round((float) $same->sum('amount'), 2),
                            (string) ($same[0]->payment_mode ?: 'cash'),
                            $same[0]->payment_date?->toDateString() ?? now()->toDateString(),
                            $same[0]->receipt_number,
                        );
                    }
                    SuperAdminFeePayment::whereKey($rows->modelKeys())->delete();
                });
            }

            self::settleCarried((int) $structure->organization_id);
        } catch (\Throwable $e) {
            report($e);
        }

        FeeAccess::flush();
    }

    /**
     * A student was made active or inactive: the school's fees for active
     * students follow. Never stops the save.
     */
    public static function studentStatusChanged(int $orgId): void
    {
        if ($orgId <= 0 || !self::tracked() || !SuperAdminFeeStructure::tracksAppliesTo()) {
            return;
        }

        try {
            SuperAdminFeeStructure::where('organization_id', $orgId)
                ->where('fee_type', 'per_student')
                ->where('applies_to', 'active')
                ->where('academic_year', FeeAccess::academicYear())
                ->active()
                ->get()
                ->each(fn (SuperAdminFeeStructure $structure) => self::settle($structure));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** How many students a fee will be for once settle() has run — before it is saved, for the Fee Structure panel. */
    public static function countOnceSettled(SuperAdminFeeStructure $structure): int
    {
        return $structure->studentCount() - self::rowsToMove($structure)->distinct()->count('student_detail_id');
    }

    /**
     * Money received on a Per Student fee that no row holds any more — the
     * students it was on were deleted before studentLeaving() was there, and
     * the database's cascade took their rows. It is what the receipts add up
     * to less what the rows hold; it goes onto the students owing now, as a
     * deleted student's money does. Run once by a migration; returns ₹ placed
     * (or carried) per fee id.
     */
    public static function restoreLost(): array
    {
        if (!self::tracked() || !\Illuminate\Support\Facades\Schema::hasTable((new SuperAdminFeeReceipt)->getTable())) {
            return [];
        }

        $restored = [];
        foreach (SuperAdminFeeStructure::where('fee_type', 'per_student')->get() as $structure) {
            $received = round((float) SuperAdminFeeReceipt::where('super_admin_fee_structure_id', $structure->id)->sum('amount'), 2);
            $held     = round((float) SuperAdminFeePayment::where('super_admin_fee_structure_id', $structure->id)->sum('amount'), 2);
            $lost     = round($received - $held, 2);
            if ($lost < 0.005) {
                continue;
            }

            $last = SuperAdminFeeReceipt::where('super_admin_fee_structure_id', $structure->id)
                ->where('amount', '>', 0)
                ->orderByDesc('payment_date')->orderByDesc('id')
                ->first();

            DB::transaction(fn () => self::passOn(
                $structure,
                $lost,
                (string) ($last?->payment_mode ?: 'cash'),
                $last?->payment_date?->toDateString() ?? now()->toDateString(),
                $last?->receipt_number,
            ));
            $restored[$structure->id] = $lost;
        }

        return $restored;
    }

    /**
     * Put $amount onto a Per Student fee's students still owing (but $skip),
     * in order, quietly; what nobody owes is carried on the fee.
     */
    private static function passOn(SuperAdminFeeStructure $structure, float $amount, string $mode, string $date, ?string $receiptNumber, array $skip = [], string $remark = self::CARRIED): void
    {
        $dues = array_values(array_filter(
            self::dues($structure),
            fn ($d) => !in_array($d['student_id'], $skip, true)
        ));
        $plan = self::writePlan($structure, self::plan($dues, $amount), $mode, $date, '');
        $left = round($amount - array_sum(array_column($plan, 'take')), 2);
        if ($left < 0.005) {
            return;
        }

        SuperAdminFeePayment::withoutEvents(function () use ($structure, $left, $mode, $date, $receiptNumber, $remark) {
            $row = SuperAdminFeePayment::where('super_admin_fee_structure_id', $structure->id)
                ->whereNull('student_detail_id')
                ->whereNull('installment_period')
                ->first();

            if ($row) {
                $row->amount = round((float) $row->amount + $left, 2);
                $row->save();
                return;
            }

            (new SuperAdminFeePayment([
                'organization_id'              => $structure->organization_id,
                'super_admin_fee_structure_id' => $structure->id,
                'student_detail_id'            => null,
                'installment_period'           => null,
                'standard_id'                  => $structure->standard_id,
                'amount'                       => $left,
                'academic_year'                => $structure->academic_year,
                'payment_mode'                 => $mode,
                'payment_date'                 => $date,
                'receipt_number'               => $receiptNumber,
                'remark'                       => $remark,
                'is_paid'                      => false,
            ]))->save();
        });
    }

    /** Money carried on a school's fee for the next student added (₹). */
    public static function carriedFor(int $orgId, ?string $year = null): float
    {
        if (!self::tracked()) {
            return 0.0;
        }

        return round((float) SuperAdminFeePayment::where('organization_id', $orgId)
            ->whereNull('student_detail_id')
            ->whereNull('installment_period')
            ->when($year, fn ($q) => $q->where('academic_year', $year))
            ->sum('amount'), 2);
    }

    /**
     * What is due, in the order more money on an edited payment goes: the
     * payment's own part paid students / months first, then the fee's order
     * (usort is stable). For editReceipt and the edit panel's preview.
     */
    public static function duesForEdit(SuperAdminFeeReceipt $receipt, SuperAdminFeeStructure $structure): array
    {
        $own = [];
        foreach ((array) $receipt->allocation as $item) {
            $pid = array_values((array) $item)[0] ?? null;
            if ($pid) {
                $own[(int) $pid] = true;
            }
        }

        $dues = self::dues($structure);
        usort($dues, fn ($a, $b) => isset($own[$b['payment_id'] ?? 0]) <=> isset($own[$a['payment_id'] ?? 0]));

        return $dues;
    }

    /**
     * A fee's payment rows with money on them, in the order money goes to
     * them (studentsInOrder, or the year's periods); rows of students or
     * periods no longer there come first, so they are given back last.
     */
    private static function paidRowsInOrder(SuperAdminFeeStructure $structure, $rows): array
    {
        $rows    = collect($rows)->filter(fn ($r) => (float) $r->amount >= 0.005);
        $ordered = [];

        if ($structure->fee_type === 'per_student') {
            [$students] = self::studentsInOrder($structure);
            $byStudent  = $rows->filter(fn ($r) => $r->student_detail_id)->keyBy('student_detail_id');
            foreach ($students as $s) {
                if ($row = $byStudent->get($s->id)) {
                    $ordered[$row->id] = $row;
                }
            }
        } else {
            $byPeriod = $rows->filter(fn ($r) => $r->installment_period !== null)->keyBy('installment_period');
            foreach ($structure->installmentPeriods() as $period) {
                if ($row = $byPeriod->get($period['key'])) {
                    $ordered[$row->id] = $row;
                }
            }
        }

        $rest = $rows->reject(fn ($r) => isset($ordered[$r->id]))->values()->all();

        return array_merge($rest, array_values($ordered));
    }
}
