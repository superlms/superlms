<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\OrganizationModule;
use App\Models\OrganizationPaymentSetting;
use App\Services\SchoolWhatsApp;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin → Schools → a school → Other: the school's own tools, listed in
 * the Modules tab's look. A ticked one has an arrow to its page; an unticked
 * one is its name alone.
 *
 * What a tick is:
 *   import        Import (classes, students, teachers, and Super LMS AI) — on/off of its own
 *   custom_fee    Custom Fee — its own switch (App\Support\CustomFee), a code emailed first
 *   second_name   Second Name & Logo — its page here (App\Support\SchoolBrand)
 *   biometric     Biometric — its own switch (App\Support\Biometric), a code emailed first
 *   bank          Bank Details — its page here
 *   payment       Online Payment — its page here (the school's own PhonePe)
 *   credentials   Send Credentials — the WhatsApp switch (App\Services\SchoolWhatsApp)
 *   fee_delete    Delete Fee — the module of that name (config/modules.php), off by default
 *   iti           ITI — the module of that name, off by default: More → ITI in the school
 *   multi_exam    Multi Exam — the exam form asks for the classes first (App\Support\ExamClasses)
 *
 * The pages' ticks (and Import's) are rows of module_organization under keys
 * of their own — not of config('modules'), so they never hide a school's page
 * or block a route — the way App\Support\FeeSubmittedDate keeps its switch.
 * A school that already had something saved on such a page has it ticked.
 */
class SchoolTools
{
    /** key => label, in the order the tab lists them. */
    public const ITEMS = [
        'import'      => 'Import',
        'custom_fee'  => 'Custom Fee',
        'second_name' => 'Second Name & Logo',
        'biometric'   => 'Biometric',
        'bank'        => 'Bank Details',
        'payment'     => 'Online Payment',
        'credentials' => 'Send Credentials',
        'fee_delete'  => 'Delete Fee',
        'iti'         => 'ITI',
        'multi_exam'  => 'Multi Exam',
    ];

    /** The ones that are modules of the same key (config/modules.php). */
    private const MODULES = ['fee_delete', 'iti'];

    /** The ones whose arrow opens a page inside the school's view (its detailTab). */
    public const PAGES = ['import', 'custom_fee', 'second_name', 'biometric', 'bank', 'payment'];

    /** The ticks kept in module_organization, by item. */
    private const FLAGS = [
        'import'      => 'sa_import',
        'second_name' => 'sa_second_name',
        'bank'        => 'sa_bank',
        'payment'     => 'sa_payment',
        'multi_exam'  => 'sa_multi_exam',
    ];

    /** Whether each item is ticked for this school. */
    public static function states(Organization $org): array
    {
        $id    = (int) $org->id;
        $saved = self::saved($id);

        return [
            'import'      => (bool) ($saved[self::FLAGS['import']] ?? false),
            'custom_fee'  => CustomFee::enabled($id),
            'second_name' => (bool) ($saved[self::FLAGS['second_name']] ?? filled($org->second_name)),
            'biometric'   => Biometric::enabled($id),
            'bank'        => (bool) ($saved[self::FLAGS['bank']] ?? filled($org->bank_name)),
            'payment'     => (bool) ($saved[self::FLAGS['payment']] ?? rescue(fn () => (bool) OrganizationPaymentSetting::forOrg($id), false, false)),
            'credentials' => SchoolWhatsApp::credentialsOn($id),
            'fee_delete'  => (bool) ($saved['fee_delete'] ?? (config('modules.fee_delete.default') ?? false)),
            'iti'         => (bool) ($saved['iti'] ?? (config('modules.iti.default') ?? false)),
            'multi_exam'  => (bool) ($saved[self::FLAGS['multi_exam']] ?? false),
        ];
    }

    public static function on(Organization $org, string $item): bool
    {
        return (bool) (self::states($org)[$item] ?? false);
    }

    /** Import is on for this school (the Super Admin's Import page and what it adds). */
    public static function importOn(?int $orgId): bool
    {
        return $orgId > 0 && (bool) (self::saved((int) $orgId)[self::FLAGS['import']] ?? false);
    }

    /** Multi Exam is on for this school: an exam is added for the classes picked. */
    public static function multiExamOn(?int $orgId): bool
    {
        return $orgId > 0 && (bool) (self::saved((int) $orgId)[self::FLAGS['multi_exam']] ?? false);
    }

    /** Whether this item can be ticked here at all (its tables are there). */
    public static function available(string $item): bool
    {
        return match ($item) {
            'custom_fee'  => CustomFee::tracked(),
            'biometric'   => Biometric::tracked(),
            'credentials' => SchoolWhatsApp::tracked(),
            'multi_exam'  => ExamClasses::ready(),
            default       => array_key_exists($item, self::ITEMS),
        };
    }

    /** Tick or untick one kept in module_organization (Import, the pages, Delete Fee, ITI, Multi Exam). */
    public static function setFlag(int $orgId, string $item, bool $on): void
    {
        $key = in_array($item, self::MODULES, true) ? $item : (self::FLAGS[$item] ?? null);
        if ($key === null) {
            return;
        }

        OrganizationModule::updateOrCreate(
            ['organization_id' => $orgId, 'module_key' => $key],
            ['enabled' => $on],
        );
    }

    /** @return array<string, bool> module_key => enabled, as saved (fresh, never a cached map) */
    private static function saved(int $orgId): array
    {
        if (!app()->bound('school_tools.tracked')) {
            app()->instance('school_tools.tracked', (bool) rescue(fn () => Schema::hasTable('module_organization'), false, false));
        }
        if ($orgId <= 0 || !app('school_tools.tracked')) {
            return [];
        }

        return OrganizationModule::where('organization_id', $orgId)
            ->whereIn('module_key', [...array_values(self::FLAGS), ...self::MODULES])
            ->pluck('enabled', 'module_key')
            ->map(fn ($v) => (bool) $v)
            ->all();
    }
}
