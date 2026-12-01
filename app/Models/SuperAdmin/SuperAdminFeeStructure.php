<?php

namespace App\Models\SuperAdmin;

use App\Models\Organization;
use App\Models\Student\Standard;
use App\Models\Student\StudentDetail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SuperAdminFeeStructure extends Model
{
    protected $fillable = [
        'organization_id',
        'standard_id',
        'fee_type',
        // Per Student only: 'school' (the super admin marks it paid) or
        // 'student' (each student pays in the app — App\Support\FeeAccess).
        'collect_from',
        // Paid by students in the app: the day the payment screen starts (null: at once).
        'pay_from',
        'amount',
        'total_amount',
        'installment_frequency',
        'period_amounts',
        'academic_year',
        'fee_label',
        // Per Student only: 'all' the school's students, or 'active' ones only.
        'applies_to',
        'is_active',
    ];

    protected $casts = [
        'amount'         => 'decimal:2',
        'total_amount'   => 'decimal:2',
        'period_amounts' => 'array',
        'pay_from'       => 'date',
        'is_active'      => 'boolean',
    ];

    protected static function booted(): void
    {
        // Who must pay is worked out from these rows; a change is read afresh.
        static::saved(fn () => \App\Support\FeeAccess::flush());
        static::deleted(fn () => \App\Support\FeeAccess::flush());
    }

    /**
     * Whether the table has collect_from yet (the migration of 9 Nov 2026) —
     * asked once a request, so a save never breaks before it has run.
     */
    public static function tracksCollectFrom(): bool
    {
        $key = 'superadmin.fee_structures.tracks_collect_from';
        if (!app()->bound($key)) {
            try {
                $has = \Illuminate\Support\Facades\Schema::hasColumn((new self)->getTable(), 'collect_from');
            } catch (\Throwable $e) {
                $has = false;
            }
            app()->instance($key, $has);
        }

        return (bool) app($key);
    }

    /** Only what the table can hold: collect_from is left out before its migration. */
    public static function withCollectFrom(array $values, string $collectFrom): array
    {
        return self::tracksCollectFrom() ? $values + ['collect_from' => $collectFrom] : $values;
    }

    /**
     * Whether the table has pay_from yet (the migration of 1 Dec 2026) —
     * asked once a request, so a save never breaks before it has run.
     */
    public static function tracksPayFrom(): bool
    {
        $key = 'superadmin.fee_structures.tracks_pay_from';
        if (!app()->bound($key)) {
            try {
                $has = \Illuminate\Support\Facades\Schema::hasColumn((new self)->getTable(), 'pay_from');
            } catch (\Throwable $e) {
                $has = false;
            }
            app()->instance($key, $has);
        }

        return (bool) app($key);
    }

    /** Only what the table can hold: pay_from is left out before its migration. */
    public static function withPayFrom(array $values, ?string $date): array
    {
        return self::tracksPayFrom() ? $values + ['pay_from' => $date ?: null] : $values;
    }

    /** Whether the app's payment screen has started: no day set for it, or that day has come. */
    public function payStarted(): bool
    {
        return !$this->pay_from || !$this->pay_from->isFuture();
    }

    /** A Per Student fee each student pays in the app themselves. */
    public function collectsFromStudents(): bool
    {
        return $this->fee_type === 'per_student' && $this->collect_from === 'student';
    }

    // ─── Who the fee is for: all the school's students, or active ones only ───

    /** Whether the table has applies_to yet (the migration of 1 Dec 2026), as tracksCollectFrom(). */
    public static function tracksAppliesTo(): bool
    {
        $key = 'superadmin.fee_structures.tracks_applies_to';
        if (!app()->bound($key)) {
            try {
                $has = \Illuminate\Support\Facades\Schema::hasColumn((new self)->getTable(), 'applies_to');
            } catch (\Throwable $e) {
                $has = false;
            }
            app()->instance($key, $has);
        }

        return (bool) app($key);
    }

    /** 'all' or 'active' as a value to save — nothing before its migration. */
    public static function appliesToValue(string $who): array
    {
        return self::tracksAppliesTo() ? ['applies_to' => $who] : [];
    }

    /** A Per Student fee for the school's active students only. */
    public function forActiveOnly(): bool
    {
        return $this->fee_type === 'per_student' && $this->applies_to === 'active';
    }

    /**
     * The students a Per Student fee is for — the one place every total, list,
     * due and lock takes them from: all the school's, or with "Active students
     * only" those whose status is Active (as Students counts them).
     *
     * An inactive student with money on this fee still counts, so what came in
     * and what is left always add up to what is to be collected. That is only
     * one who paid it themselves in the app: what the school paid on a student
     * moves on when they are made inactive (SuperAdminFeeAllocator::settle).
     */
    public function feeStudents(): Builder
    {
        return StudentDetail::where('organization_id', $this->organization_id)
            ->when($this->forActiveOnly(), fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('user', fn ($u) => $u->where('is_active', true))
                ->orWhereIn('id', SuperAdminFeePayment::where('super_admin_fee_structure_id', $this->id)
                    ->whereNotNull('student_detail_id')
                    ->where('amount', '>', 0)
                    ->select('student_detail_id'))));
    }

    /** How many students the fee is for. */
    public function studentCount(): int
    {
        return $this->feeStudents()->count();
    }

    /** Whether the fee is for this student. */
    public function isFor(StudentDetail $student): bool
    {
        return !$this->forActiveOnly() || $this->feeStudents()->whereKey($student->getKey())->exists();
    }

    /** Installments per year for this structure's frequency (one_time only). */
    public function installmentDivisor(): int
    {
        return match ($this->installment_frequency) {
            'monthly'   => 12,
            'quarterly' => 4,
            default     => 1,
        };
    }

    /**
     * The list of periods this one-time fee is split across, each with a
     * stable `key` (stored on payments as `installment_period`) and a
     * human `label`. Academic year runs April → March.
     */
    public function installmentPeriods(): array
    {
        [$startYear, $endYear] = array_pad(array_map('intval', explode('-', (string) $this->academic_year)), 2, 0);

        return match ($this->installment_frequency) {
            'monthly' => collect(range(4, 15))->map(function (int $m) use ($startYear, $endYear) {
                $month = $m > 12 ? $m - 12 : $m;
                $year  = $m > 12 ? $endYear : $startYear;

                return [
                    'key'   => sprintf('%04d-%02d', $year, $month),
                    'label' => \Illuminate\Support\Carbon::create($year, $month, 1)->format('M Y'),
                ];
            })->all(),
            'quarterly' => [
                ['key' => $startYear . '-Q1', 'label' => "Q1 (Apr–Jun {$startYear})"],
                ['key' => $startYear . '-Q2', 'label' => "Q2 (Jul–Sep {$startYear})"],
                ['key' => $startYear . '-Q3', 'label' => "Q3 (Oct–Dec {$startYear})"],
                ['key' => $startYear . '-Q4', 'label' => "Q4 (Jan–Mar {$endYear})"],
            ],
            default => [
                ['key' => (string) $this->academic_year, 'label' => "FY {$this->academic_year}"],
            ],
        };
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function standard(): BelongsTo
    {
        return $this->belongsTo(Standard::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SuperAdminFeePayment::class);
    }

    public function scopeForOrg($query, int $orgId)
    {
        return $query->where('organization_id', $orgId);
    }

    public function scopeForYear($query, string $year)
    {
        return $query->where('academic_year', $year);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
