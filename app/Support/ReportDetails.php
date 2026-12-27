<?php

namespace App\Support;

use App\Models\Admin\ContactSuperAdmin;
use App\Models\Admin\Fee\FeePayment;
use App\Models\Student\StudentDetail;
use App\Models\Organization;
use App\Models\SuperAdmin\SuperAdminFeeReceipt;
use App\Models\User;
use App\Models\WebsiteContact;
use App\Models\WebsiteDemo;
use Carbon\Carbon;

/**
 * The deeper figures of Super Admin → Reports, beside the ones the page
 * already counts: each section's own figures against the same days of the
 * month before, six months side by side, the weeks and weekdays, school by
 * school, and the latest records. Read when the page opens or its month
 * changes, never on a refresh. A table or column that is not there gives
 * nothing instead of an error, as on the page itself.
 */
class ReportDetails
{
    /** How many months stand side by side. */
    private const MONTHS = 6;

    /** How many records a list of the latest shows. */
    private const LATEST = 8;

    private const COUNTED = ['students', 'teachers', 'schools', 'support', 'enquiries'];

    /**
     * @param  array{0: Carbon, 1: Carbon}  $now     the chosen month
     * @param  array{0: Carbon, 1: Carbon}  $before  what it is set against
     * @param  array  $rows    the month day by day (Reports::$rows)
     * @param  array  $months  the months Reports offers, 'Y-m' => label
     */
    public static function build(array $now, array $before, array $rows, array $months): array
    {
        $gone = array_values(array_filter($rows, fn ($r) => !$r['isFuture']));

        return [
            'months'        => self::months($now[0]->format('Y-m'), $months),
            'weeks'         => self::weeks($gone),
            'weekdays'      => self::weekdays($gone),
            'schools'       => self::schools(...$now),
            'fees'          => self::fees($now, $before),
            'revenue'       => self::revenue($now, $before),
            'registrations' => self::registrations($now, $before),
            'support'       => self::support($now, $before),
        ];
    }

    // ── Time ──────────────────────────────────────────────────────────────────

    /** Every figure for up to six months: those up to the chosen one, or the first six while there are no more before it. */
    private static function months(string $chosen, array $offered): array
    {
        $keys = array_keys($offered);
        $at   = array_search($chosen, $keys, true);
        $at   = $at === false ? count($keys) - 1 : $at;
        $keys = array_slice($keys, max(0, $at - self::MONTHS + 1), self::MONTHS);
        if (!$keys) {
            return [];
        }

        $from = Carbon::parse($keys[0] . '-01')->startOfMonth();
        $to   = Carbon::parse(end($keys) . '-01')->endOfMonth();
        $sum  = function ($query, string $col, string $agg) use ($from, $to): array {
            $out = [];
            foreach (self::list(fn () => self::between($query, $col, $from, $to)
                ->selectRaw("DATE($col) as bkt, $agg as agg")->groupBy('bkt')->pluck('agg', 'bkt')->all()) as $day => $v) {
                $m       = substr((string) $day, 0, 7);
                $out[$m] = ($out[$m] ?? 0) + (float) $v;
            }

            return $out;
        };

        $demos = $sum(WebsiteDemo::query(), 'created_at', 'COUNT(*)');
        $notes = $sum(WebsiteContact::query(), 'created_at', 'COUNT(*)');
        $data  = [
            'revenue'  => $sum(SuperAdminFeeReceipt::query(), 'payment_date', 'SUM(amount)'),
            'fees'     => $sum(FeePayment::query(), 'payment_date', 'SUM(amount)'),
            'students' => $sum(User::where('role', 'user'), 'created_at', 'COUNT(*)'),
            'teachers' => $sum(User::where('role', 'teacher'), 'created_at', 'COUNT(*)'),
            'schools'  => $sum(Organization::query(), 'created_at', 'COUNT(*)'),
            'support'  => $sum(ContactSuperAdmin::query(), 'created_at', 'COUNT(*)'),
        ];

        return array_map(function ($m) use ($data, $demos, $notes, $offered) {
            $row = ['key' => $m, 'label' => $offered[$m]];
            foreach ($data as $k => $list) {
                $row[$k] = $list[$m] ?? 0;
            }

            return $row + ['enquiries' => ($demos[$m] ?? 0) + ($notes[$m] ?? 0)];
        }, $keys);
    }

    /** The days gone by, seven at a time from the 1st: "1–7 Dec". */
    private static function weeks(array $gone): array
    {
        return array_map(function ($days) {
            $first = Carbon::parse($days[0]['date']);
            $last  = Carbon::parse(end($days)['date']);

            return ['label' => ($first->day === $last->day ? '' : $first->format('j') . '–') . $last->format('j M')] + self::added($days);
        }, array_chunk($gone, 7));
    }

    /** What came on the month's Mondays, Tuesdays … together. */
    private static function weekdays(array $gone): array
    {
        return array_map(
            fn ($d) => ['label' => $d] + self::added(array_filter($gone, fn ($r) => $r['sub'] === $d)),
            ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
        );
    }

    private static function added(array $days): array
    {
        $out = [];
        foreach (['revenue', 'fees', ...self::COUNTED] as $m) {
            $out[$m] = array_sum(array_column($days, $m));
        }

        return $out;
    }

    // ── Schools ───────────────────────────────────────────────────────────────

    /** Every school with its month, and what it has in all. */
    private static function schools(Carbon $from, Carbon $to): array
    {
        $per = fn ($query, string $select) => self::list(fn () => $query->whereNotNull('organization_id')
            ->selectRaw("organization_id as org, $select")->groupBy('organization_id')->get()->keyBy('org')->all());
        $in  = fn ($query, string $col, string $select) => $per(self::between($query, $col, $from, $to), $select);

        $fees     = $in(FeePayment::query(), 'payment_date', 'SUM(amount) as v, COUNT(*) as n');
        $revenue  = $in(SuperAdminFeeReceipt::query(), 'payment_date', 'SUM(amount) as v, COUNT(*) as n');
        $students = $in(User::where('role', 'user'), 'created_at', 'COUNT(*) as v');
        $teachers = $in(User::where('role', 'teacher'), 'created_at', 'COUNT(*) as v');
        $tickets  = $in(ContactSuperAdmin::query(), 'created_at', 'COUNT(*) as v');
        $paid     = $per(SuperAdminFeeReceipt::query(), 'SUM(amount) as v, MAX(payment_date) as last_on');
        $people   = $per(User::where('role', 'user'), 'COUNT(*) as v');
        $staff    = $per(User::where('role', 'teacher'), 'COUNT(*) as v');

        $rows = [];
        foreach (self::list(fn () => Organization::orderBy('name')->pluck('name', 'id')->all()) as $id => $name) {
            $v = fn (array $list, string $k = 'v') => (float) ($list[$id]->$k ?? 0);
            $rows[] = [
                'name'     => (string) $name,
                'fees'     => $v($fees), 'payments' => (int) $v($fees, 'n'),
                'revenue'  => $v($revenue), 'receipts' => (int) $v($revenue, 'n'),
                'students' => (int) $v($students), 'teachers' => (int) $v($teachers), 'support' => (int) $v($tickets),
                'paidAll'  => $v($paid),
                'lastPaid' => !empty($paid[$id]->last_on) ? Carbon::parse($paid[$id]->last_on)->format('d M Y') : null,
                'studentsAll' => (int) $v($people), 'teachersAll' => (int) $v($staff),
            ];
        }

        return $rows;
    }

    // ── Fees ──────────────────────────────────────────────────────────────────

    private static function fees(array $now, array $before): array
    {
        $figures = function (Carbon $from, Carbon $to): array {
            $r = self::one(fn () => self::between(FeePayment::query(), 'payment_date', $from, $to)
                ->selectRaw('SUM(amount) as s, COUNT(*) as n, COUNT(DISTINCT student_detail_id) as p, COUNT(DISTINCT organization_id) as o, MAX(amount) as top')->first());
            $extra = self::one(fn () => self::between(FeePayment::query(), 'payment_date', $from, $to)
                ->selectRaw('SUM(waiver_amount) as w, SUM(penalty_amount) as f')->first());

            return [
                'amount'   => (float) ($r->s ?? 0),
                'count'    => (int) ($r->n ?? 0),
                'average'  => ($r->n ?? 0) > 0 ? (float) $r->s / $r->n : 0,
                'students' => (int) ($r->p ?? 0),
                'schools'  => (int) ($r->o ?? 0),
                'biggest'  => (float) ($r->top ?? 0),
                'waived'   => (float) ($extra->w ?? 0),
                'late'     => (float) ($extra->f ?? 0),
            ];
        };

        return [
            'now'    => $figures(...$now),
            'before' => $figures(...$before),
            'types'  => self::merged(self::list(fn () => self::between(FeePayment::query(), 'payment_date', ...$now)
                ->selectRaw('fee_type, applies_to, SUM(amount) as v, COUNT(*) as n')->groupBy('fee_type', 'applies_to')->get()
                ->map(fn ($r) => ['name' => self::feeType($r->fee_type, $r->applies_to), 'value' => (float) $r->v, 'count' => (int) $r->n])->all())),
            // The same class of every school together.
            'classes' => self::list(fn () => self::between(FeePayment::query(), 'fee_payments.payment_date', ...$now)
                ->join('standards', 'standards.id', '=', 'fee_payments.standard_id')
                ->selectRaw('standards.name as cls, SUM(fee_payments.amount) as v, COUNT(*) as n')->groupBy('standards.name')
                ->orderByDesc('v')->limit(6)->get()
                ->map(fn ($r) => ['name' => self::className($r->cls), 'value' => (float) $r->v, 'count' => (int) $r->n])->all()),
            'latest' => self::list(fn () => self::between(FeePayment::query(), 'payment_date', ...$now)
                ->with(['organization:id,name', 'studentDetail:id,full_name', 'standard:id,name'])
                ->orderByDesc('payment_date')->orderByDesc('id')->limit(self::LATEST)->get()
                ->map(fn ($p) => [
                    'who'    => $p->studentDetail?->full_name ?? 'Unknown student',
                    'school' => $p->organization?->name ?? '—',
                    'class'  => $p->standard ? self::className($p->standard->name) : '—',
                    'mode'   => self::mode($p->payment_mode),
                    'no'     => $p->receipt_number ?: '—',
                    'date'   => $p->payment_date?->format('d M'),
                    'amount' => (float) $p->amount,
                ])->all()),
        ];
    }

    private static function feeType(?string $type, ?string $for): string
    {
        if ($for === 'dues') {
            return 'Last Year Dues';
        }

        return match (strtolower(trim((string) $type))) {
            '', 'academic' => 'School Fees',
            default        => ucwords(str_replace(['_', '-'], ' ', strtolower(trim((string) $type)))),
        };
    }

    // ── Revenue ───────────────────────────────────────────────────────────────

    private static function revenue(array $now, array $before): array
    {
        $figures = function (Carbon $from, Carbon $to): array {
            $r = self::one(fn () => self::between(SuperAdminFeeReceipt::query(), 'payment_date', $from, $to)
                ->selectRaw('SUM(amount) as s, COUNT(*) as n, COUNT(DISTINCT organization_id) as o, MAX(amount) as top')->first());

            return [
                'amount'  => (float) ($r->s ?? 0),
                'count'   => (int) ($r->n ?? 0),
                'average' => ($r->n ?? 0) > 0 ? (float) $r->s / $r->n : 0,
                'schools' => (int) ($r->o ?? 0),
                'biggest' => max(0, (float) ($r->top ?? 0)),
            ];
        };

        return [
            'now'    => $figures(...$now),
            'before' => $figures(...$before),
            'plans'  => self::merged(self::list(fn () => self::between(SuperAdminFeeReceipt::query(), 'super_admin_fee_receipts.payment_date', ...$now)
                ->leftJoin('super_admin_fee_structures as plan', 'plan.id', '=', 'super_admin_fee_receipts.super_admin_fee_structure_id')
                ->selectRaw('plan.fee_type as t, SUM(super_admin_fee_receipts.amount) as v, COUNT(*) as n')->groupBy('plan.fee_type')->get()
                ->map(fn ($r) => ['name' => $r->t ? ucwords(str_replace('_', ' ', $r->t)) : 'Other', 'value' => (float) $r->v, 'count' => (int) $r->n])->all())),
            'latest' => self::list(fn () => self::between(SuperAdminFeeReceipt::query(), 'payment_date', ...$now)
                ->with('organization:id,name')->orderByDesc('payment_date')->orderByDesc('id')->limit(self::LATEST)->get()
                ->map(fn ($r) => [
                    'who'    => $r->organization?->name ?? 'Unknown school',
                    'for'    => $r->label ?: '—',
                    'mode'   => self::mode($r->payment_mode),
                    'no'     => $r->receipt_number ?: '—',
                    'date'   => $r->payment_date?->format('d M'),
                    'amount' => (float) $r->amount,
                ])->all()),
        ];
    }

    // ── Registrations ─────────────────────────────────────────────────────────

    private static function registrations(array $now, array $before): array
    {
        // Students by when their login was made, as everywhere on the page.
        $joined = fn (array $range) => self::between(StudentDetail::query()
            ->join('users', 'users.id', '=', 'student_details.user_id')->where('users.role', 'user'), 'users.created_at', ...$range);

        $figures = function (array $range) use ($joined): array {
            $roles  = self::list(fn () => self::between(User::whereIn('role', ['user', 'teacher', 'sub-admin', 'driver']), 'created_at', ...$range)
                ->selectRaw('role, COUNT(*) as n')->groupBy('role')->pluck('n', 'role')->all());
            $gender = ['boys' => 0, 'girls' => 0];
            foreach (self::list(fn () => $joined($range)->selectRaw("LOWER(TRIM(COALESCE(student_details.gender, ''))) as g, COUNT(*) as n")
                ->groupBy('g')->pluck('n', 'g')->all()) as $g => $n) {
                $key = match (true) {
                    in_array($g, ['male', 'm', 'boy'], true)     => 'boys',
                    in_array($g, ['female', 'f', 'girl'], true)  => 'girls',
                    default                                      => null,
                };
                if ($key) {
                    $gender[$key] += (int) $n;
                }
            }

            return [
                'students' => (int) ($roles['user'] ?? 0),
                'teachers' => (int) ($roles['teacher'] ?? 0),
                'staff'    => (int) ($roles['sub-admin'] ?? 0),
                'drivers'  => (int) ($roles['driver'] ?? 0),
                'schools'  => self::number(fn () => self::between(Organization::query(), 'created_at', ...$range)->count()),
            ] + $gender;
        };

        return [
            'now'     => $figures($now),
            'before'  => $figures($before),
            'classes' => self::list(fn () => $joined($now)->join('standards', 'standards.id', '=', 'student_details.standard_id')
                ->selectRaw('standards.name as cls, COUNT(*) as v')->groupBy('standards.name')->orderByDesc('v')->limit(6)->get()
                ->map(fn ($r) => ['name' => self::className($r->cls), 'value' => (float) $r->v, 'count' => (int) $r->v])->all()),
            'latest'  => self::list(fn () => self::between(User::whereIn('role', ['user', 'teacher']), 'created_at', ...$now)
                ->with('organization:id,name')->orderByDesc('created_at')->orderByDesc('id')->limit(self::LATEST)->get()
                ->map(fn ($u) => [
                    'who'    => $u->name ?: '—',
                    'type'   => $u->role === 'teacher' ? 'Teacher' : 'Student',
                    'school' => $u->organization?->name ?? 'Unknown school',
                    'date'   => $u->created_at?->format('d M · h:i A'),
                ])->all()),
        ];
    }

    // ── Support & enquiries ───────────────────────────────────────────────────

    private static function support(array $now, array $before): array
    {
        $count   = fn ($query, array $range) => self::number(fn () => self::between($query, 'created_at', ...$range)->count());
        $figures = fn (array $range) => [
            'tickets'  => $count(ContactSuperAdmin::query(), $range),
            'replied'  => $count(ContactSuperAdmin::where('super_admin_reply', true), $range),
            'schools'  => self::number(fn () => self::between(ContactSuperAdmin::query(), 'created_at', ...$range)->distinct()->count('organization_id')),
            'demos'    => $count(WebsiteDemo::query(), $range),
            'booked'   => $count(WebsiteDemo::whereIn('status', ['booked', 'completed']), $range),
            'contacts' => $count(WebsiteContact::query(), $range),
        ];
        $by = fn ($query, string $col, callable $say) => self::merged(self::list(fn () => self::between($query, 'created_at', ...$now)
            ->selectRaw("$col as k, COUNT(*) as n")->groupBy($col)->get()
            ->map(fn ($r) => ['name' => $say(trim((string) $r->k)), 'value' => (float) $r->n, 'count' => (int) $r->n])->all()), 6);
        $given = fn (string $v) => $v !== '' ? \Illuminate\Support\Str::title($v) : 'Not given';

        // Tickets not answered yet, whichever month they came in.
        $open = fn () => ContactSuperAdmin::where(fn ($q) => $q->where('super_admin_reply', false)->orWhereNull('super_admin_reply'));

        $latest = array_merge(
            self::list(fn () => self::between(WebsiteDemo::query(), 'created_at', ...$now)->latest()->latest('id')->limit(self::LATEST)->get()->map(fn ($d) => [
                'who' => $d->full_name ?: '—', 'type' => 'Demo', 'about' => $d->school_name ?: '—', 'phone' => $d->phone ?: '—',
                'state' => $d->statusLabel(), 'at' => (string) $d->created_at,
            ])->all()),
            self::list(fn () => self::between(WebsiteContact::query(), 'created_at', ...$now)->latest()->latest('id')->limit(self::LATEST)->get()->map(fn ($c) => [
                'who' => $c->full_name ?: '—', 'type' => 'Message', 'about' => $c->school_name ?: ($c->subject ?: '—'), 'phone' => $c->phone_number ?: '—',
                'state' => null, 'at' => (string) $c->created_at,
            ])->all()),
        );
        usort($latest, fn ($a, $b) => strcmp($b['at'], $a['at']));

        return [
            'now'      => $figures($now),
            'before'   => $figures($before),
            'open'     => self::number(fn () => $open()->count()),
            'waiting'  => self::list(fn () => $open()->with('organization:id,name')->oldest()->oldest('id')->limit(6)->get()->map(fn ($t) => [
                'school' => $t->organization?->name ?? 'Unknown school',
                'topic'  => $t->topic ? \Illuminate\Support\Str::headline((string) $t->topic) : 'Query',
                'text'   => \Illuminate\Support\Str::limit(trim(strip_tags((string) $t->admin_query)), 90),
                'date'   => $t->created_at?->format('d M Y'),
                'days'   => $t->created_at ? (int) $t->created_at->copy()->startOfDay()->diffInDays(now()->startOfDay()) : 0,
            ])->all()),
            'statuses' => $by(WebsiteDemo::query(), 'status', fn ($v) => WebsiteDemo::STATUSES[$v] ?? 'Pending'),
            'cities'   => $by(WebsiteDemo::query(), 'city', $given),
            'sizes'    => $by(WebsiteDemo::query(), 'no_of_students', fn ($v) => $v !== '' ? $v . ' students' : 'Not given'),
            'subjects' => $by(WebsiteContact::query(), 'subject', $given),
            'latest'   => array_map(
                fn ($r) => ['at' => Carbon::parse($r['at'])->format('d M · h:i A')] + $r,
                array_slice($latest, 0, self::LATEST),
            ),
        ];
    }

    // ── Small helpers ─────────────────────────────────────────────────────────

    /** payment_date is a date, the rest are moments (as Reports compares them). */
    private static function between($query, string $col, Carbon $from, Carbon $to)
    {
        return str_ends_with($col, 'payment_date')
            ? $query->whereBetween($col, [$from->toDateString(), $to->toDateString()])
            : $query->whereBetween($col, [$from, $to]);
    }

    /** Rows of one name added together, biggest first. */
    private static function merged(array $rows, int $limit = 8): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[$r['name']] ??= ['name' => $r['name'], 'value' => 0, 'count' => 0];
            $out[$r['name']]['value'] += $r['value'];
            $out[$r['name']]['count'] += $r['count'];
        }
        $out = array_values($out);
        usort($out, fn ($a, $b) => $b['value'] <=> $a['value']);

        return array_slice($out, 0, $limit);
    }

    /** "10" → "Class 10"; a named class stays as it is. */
    private static function className(?string $name): string
    {
        $name = trim((string) $name);

        return $name === '' ? 'No class' : (ctype_digit($name) ? 'Class ' . $name : $name);
    }

    /** "cash" → "Cash", "upi" → "UPI", "bank_transfer" → "Bank Transfer". */
    public static function mode(?string $mode): string
    {
        $mode = strtolower(trim((string) $mode));

        return match ($mode) {
            '', 'other' => 'Other',
            'upi', 'neft', 'rtgs', 'imps' => strtoupper($mode),
            default => ucwords(str_replace(['_', '-'], ' ', $mode)),
        };
    }

    private static function list(\Closure $fn): array
    {
        try {
            return $fn() ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function one(\Closure $fn): ?object
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function number(\Closure $fn): int
    {
        try {
            return (int) $fn();
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
