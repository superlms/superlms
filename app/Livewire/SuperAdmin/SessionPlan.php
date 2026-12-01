<?php

namespace App\Livewire\SuperAdmin;

use App\Models\AcademicSession;
use App\Models\Organization;
use App\Models\Student\StudentDetail;
use App\Models\SuperAdmin\SchoolSession;
use App\Models\SuperAdmin\SuperAdminFeeStructure;
use App\Support\FeeAccess;
use App\Support\FeePlanner;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use WireUi\Traits\WireUiActions;

/**
 * Super Admin → Session → Fee Plan: every school against the live session and
 * the ones after it. A coming session's cell opens the school's fee in it —
 * the plan, who pays, the day the app's payment screen starts, whether the
 * school goes on, and a note. Move Schools gives many schools their fee in
 * the next session at once: the same, ₹ or % more, or a new one.
 *
 * Nothing here reaches a school before its session is live (FeePlanner). The
 * live session's fee is only shown; it is changed on Fees.
 */
class SessionPlan extends Component
{
    use WireUiActions;

    public string $search = '';

    // ─── One school in one session ───────────────────────────────────────────

    #[Locked]
    public ?int $orgId = null;

    #[Locked]
    public ?int $sessionId = null;

    /** '' (no fee yet) or one of FeePlanner::PLANS. */
    public string $kind = '';

    public string $amount = '';

    /** Monthly: period key → amount ('' for none that month). */
    public array $months = [];

    /** Monthly: one amount to put on every month. */
    public string $everyMonth = '';

    public string $label       = FeePlanner::LABEL;
    public string $collectFrom = FeeAccess::FROM_SCHOOL;

    /** Per Student: 'all' the school's students, or its 'active' ones only. */
    public string $appliesTo   = 'all';
    public string $payFrom     = '';
    public string $status      = 'undecided';
    public string $note        = '';

    // ─── Move Schools ────────────────────────────────────────────────────────

    public bool   $moving   = false;
    public string $moveFrom = '';
    public string $moveTo   = '';

    /** same | rupees | percent | new */
    public string $moveHow    = 'same';
    public string $moveBy     = '';
    public string $moveKind   = 'per_student';
    public string $moveAmount = '';

    /** School ids ticked (as strings). */
    public array $moveIds = [];

    /** Who may open Session and Fees both: it shows what each school pays. */
    public static function allowed(): bool
    {
        $user = Auth::user();

        return $user !== null
            && $user->canAccessSuperAdminRoute('super-admin.sessions')
            && $user->canAccessSuperAdminRoute('super-admin.fees');
    }

    /** Every request, not only the first: a permission taken away counts at once. */
    public function boot(): void
    {
        abort_unless(self::allowed(), 403);
    }

    /** A session was added, changed or made current. */
    #[On('academic-session-changed')]
    public function refreshSessions(): void
    {
        // Re-rendering is all it takes.
    }

    // ─── One school in one session ───────────────────────────────────────────

    public function open(int $orgId, int $sessionId): void
    {
        $org     = Organization::find($orgId);
        $session = AcademicSession::find($sessionId);

        if (!$org || !FeePlanner::canPlan($session)) {
            $this->notification()->info('Change it on Fees', 'Only the coming sessions are set here.');
            return;
        }

        $this->closePanels();

        $plan = FeePlanner::plan($org->id, $session->feeYear());
        $note = SchoolSession::where('organization_id', $org->id)->where('academic_session_id', $session->id)->first();

        $this->orgId     = $org->id;
        $this->sessionId = $session->id;
        $this->status    = $note?->status ?? 'undecided';
        $this->note      = (string) $note?->note;
        $this->months    = $this->blankMonths($session);

        if (!$plan) {
            return;
        }

        $this->kind  = FeePlanner::kind($plan);
        $this->label = $plan->fee_label ?: FeePlanner::LABEL;

        if ($this->kind === 'per_student') {
            $this->amount      = $this->plain($plan->amount);
            $this->collectFrom = FeeAccess::collectFrom($plan);
            $this->appliesTo   = $plan->forActiveOnly() ? 'active' : 'all';
            $this->payFrom     = $plan->pay_from?->toDateString() ?? '';
        } elseif ($this->kind === 'monthly') {
            foreach ((array) $plan->period_amounts as $key => $value) {
                if (array_key_exists($key, $this->months)) {
                    $this->months[$key] = $this->plain($value);
                }
            }
        } else {
            $this->amount = $this->plain(!empty($plan->period_amounts) ? array_sum($plan->period_amounts) : ($plan->total_amount ?? $plan->amount));
        }
    }

    /** Monthly: the one amount on every month. */
    public function fillMonths(): void
    {
        $this->validate(['everyMonth' => 'required|numeric|min:0.01'], [
            'everyMonth.*' => 'Enter the amount for a month.',
        ]);

        $this->months     = array_map(fn () => $this->plain($this->everyMonth), $this->months);
        $this->everyMonth = '';
        $this->resetValidation();
    }

    public function save(): void
    {
        [$org, $session] = $this->opened();
        if (!$org) {
            return;
        }

        $this->note = trim($this->note);
        $starts     = $session->starts_on->toDateString();
        $ends       = $session->ends_on->toDateString();
        $byStudent  = $this->kind === 'per_student' && $this->collectFrom === FeeAccess::FROM_STUDENT;

        $this->validate([
            'kind'        => 'nullable|in:' . implode(',', array_keys(FeePlanner::PLANS)),
            'amount'      => in_array($this->kind, ['per_student', 'one_time'], true) ? 'required|numeric|min:0.01|max:99999999' : 'nullable',
            'label'       => $this->kind !== '' ? 'required|string|max:100' : 'nullable',
            'collectFrom' => 'required|in:school,student',
            'appliesTo'   => 'required|in:all,active',
            'payFrom'     => $byStudent ? "nullable|date|after_or_equal:{$starts}|before_or_equal:{$ends}" : 'nullable',
            'status'      => 'required|in:' . implode(',', array_keys(SchoolSession::STATUSES)),
            'note'        => 'nullable|string|max:1000',
        ], [
            'amount.*'                => 'Enter the fee.',
            'label.*'                 => 'Give the fee a name.',
            'payFrom.date'            => 'Pick a date, or leave it blank.',
            'payFrom.after_or_equal'  => "It can't start before {$session->name} does.",
            'payFrom.before_or_equal' => "It has to start before {$session->name} ends.",
            'note.max'                => 'Keep the note to 1,000 characters.',
        ]);

        $months = null;
        if ($this->kind === 'monthly' && ($months = $this->monthAmounts($session)) === null) {
            return;
        }

        try {
            DB::transaction(function () use ($org, $session, $months) {
                if ($this->kind !== '') {
                    FeePlanner::save($org->id, $session->feeYear(), [
                        'kind'         => $this->kind,
                        'amount'       => (float) $this->amount,
                        'months'       => $months,
                        'label'        => $this->label,
                        'collect_from' => $this->collectFrom,
                        'applies_to'   => $this->appliesTo,
                        'pay_from'     => $this->payFrom,
                    ]);
                }

                SchoolSession::updateOrCreate(
                    ['organization_id' => $org->id, 'academic_session_id' => $session->id],
                    ['status' => $this->status, 'note' => $this->note !== '' ? $this->note : null]
                );
            });
        } catch (\DomainException $e) {
            $this->addError('kind', $e->getMessage());
            return;
        }

        $this->closePanels();
        $this->notification()->success('Saved', "{$org->name} · {$session->name}. The school sees nothing until {$session->name} is live.");
    }

    /** Take the school's fee in this session away; its status and note stay. */
    public function removePlan(): void
    {
        [$org, $session] = $this->opened();
        if (!$org) {
            return;
        }

        try {
            $removed = FeePlanner::remove($org->id, $session->feeYear());
        } catch (\DomainException $e) {
            $this->addError('kind', $e->getMessage());
            return;
        }

        $this->closePanels();
        $removed
            ? $this->notification()->success('Fee removed', "{$org->name} has no fee in {$session->name}.")
            : $this->notification()->info('Nothing to remove', "{$org->name} had no fee in {$session->name}.");
    }

    /** The school and session the panel is on — while they are still there and still to come. */
    private function opened(): array
    {
        $org     = $this->orgId ? Organization::find($this->orgId) : null;
        $session = $this->sessionId ? AcademicSession::find($this->sessionId) : null;

        if (!$org || !FeePlanner::canPlan($session)) {
            $this->closePanels();
            $this->notification()->error('Not saved', 'This session is live now, or no longer there. Change its fee on Fees.');

            return [null, null];
        }

        return [$org, $session];
    }

    /** Each month's amount as typed (null for none), or null with the error shown. */
    private function monthAmounts(AcademicSession $session): ?array
    {
        $out = [];
        foreach (array_keys($this->blankMonths($session)) as $key) {
            $value = trim((string) ($this->months[$key] ?? ''));
            if ($value !== '' && (!is_numeric($value) || (float) $value < 0 || (float) $value > 99999999)) {
                $this->addError('months.' . $key, 'Enter a valid amount.');
                return null;
            }
            $out[$key] = $value === '' ? null : (float) $value;
        }

        if (array_sum($out) <= 0) {
            $this->addError('months', "Enter at least one month's fee.");
            return null;
        }

        return $out;
    }

    private function blankMonths(AcademicSession $session): array
    {
        return array_fill_keys(array_column(FeePlanner::periods($session->feeYear(), 'monthly'), 'key'), '');
    }

    /** "90", "90.5" — as it would be typed. */
    private function plain($value): string
    {
        return $value === null || $value === '' ? '' : rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    // ─── Move Schools ────────────────────────────────────────────────────────

    public function openMove(): void
    {
        $sessions = FeePlanner::sessions();
        if ($sessions->count() < 2) {
            $this->notification()->info('No session to move to', 'Add the next session first.');
            return;
        }

        $this->closePanels();
        $this->moveFrom = (string) $sessions[0]->id;
        $this->moveTo   = (string) $sessions[1]->id;
        $this->moving   = true;
        $this->tickAll();
    }

    public function updatedMoveFrom(): void
    {
        // Always a later session: the one right after, unless one is picked.
        $later = $this->laterThanFrom();
        if (!$later->contains('id', (int) $this->moveTo)) {
            $this->moveTo = (string) ($later->first()?->id ?? '');
        }
        $this->tickAll();
    }

    public function updatedMoveTo(): void
    {
        $this->tickAll();
    }

    public function updatedMoveHow(): void
    {
        $this->resetValidation();
        $this->tickAll();
    }

    /** Every school that can be moved, but those noted as not going on. */
    public function tickAll(): void
    {
        $this->moveIds = array_values(array_map(
            fn ($row) => (string) $row['org']->id,
            array_filter($this->moveRows(), fn ($row) => $row['can'] && $row['status'] !== 'leaving')
        ));
    }

    public function untickAll(): void
    {
        $this->moveIds = [];
    }

    public function move(): void
    {
        [, $to] = $this->moveSessions();
        if (!$to) {
            $this->addError('moveTo', 'Pick the session to move the schools to.');
            return;
        }

        $this->validate([
            'moveHow'    => 'required|in:same,rupees,percent,new',
            'moveBy'     => in_array($this->moveHow, ['rupees', 'percent'], true) ? 'required|numeric|min:0.01|max:' . ($this->moveHow === 'percent' ? '500' : '99999999') : 'nullable',
            'moveKind'   => 'required|in:' . implode(',', array_keys(FeePlanner::PLANS)),
            'moveAmount' => $this->moveHow === 'new' ? 'required|numeric|min:0.01|max:99999999' : 'nullable',
        ], [
            'moveBy.*'     => $this->moveHow === 'percent' ? 'Enter how many % more (up to 500).' : 'Enter how many ₹ more.',
            'moveAmount.*' => 'Enter the fee.',
        ]);

        // Worked out again here: only schools that can be moved, whatever was sent.
        $plans = [];
        foreach ($this->moveRows() as $row) {
            if ($row['can'] && in_array((string) $row['org']->id, array_map('strval', $this->moveIds), true)) {
                $plans[$row['org']->id] = $row['plan'];
            }
        }
        if (!$plans) {
            $this->addError('moveIds', 'Tick at least one school.');
            return;
        }

        try {
            $count = FeePlanner::move($to, $plans);
        } catch (\DomainException $e) {
            $this->addError('moveIds', $e->getMessage());
            return;
        }

        $this->closePanels();
        $this->notification()->success(
            $count . ($count === 1 ? ' school' : ' schools') . " moved to {$to->name}",
            "Their fees start when {$to->name} is live. Schools see nothing until then."
        );
    }

    /** [from, to], each null when it isn't a pair that schools can be moved between. */
    private function moveSessions(): array
    {
        $sessions = FeePlanner::sessions();
        $from     = $sessions->firstWhere('id', (int) $this->moveFrom);
        $to       = $from ? $this->laterThanFrom()->firstWhere('id', (int) $this->moveTo) : null;

        return [$from, $to];
    }

    /** The sessions after the one being moved from. */
    private function laterThanFrom()
    {
        $sessions = FeePlanner::sessions();
        $from     = $sessions->firstWhere('id', (int) $this->moveFrom);

        return $from
            ? $sessions->filter(fn ($s) => $s->starts_on->gt($from->starts_on) && FeePlanner::canPlan($s))->values()
            : collect();
    }

    /**
     * Every school: its fee in the session it is moved from, and what it would
     * have in the one it is moved to — or why it can't be moved.
     */
    private function moveRows(): array
    {
        [$from, $to] = $this->moveSessions();
        if (!$from || !$to) {
            return [];
        }

        $year     = $to->feeYear();
        $orgs     = Organization::orderBy('name')->orderBy('id')->get(['id', 'name', 'logo', 'school_code']);
        $students = StudentDetail::whereIn('organization_id', $orgs->pluck('id')->all() ?: [0])
            ->selectRaw('organization_id, COUNT(*) as c')->groupBy('organization_id')->pluck('c', 'organization_id');
        $statuses = SchoolSession::where('academic_session_id', $to->id)->pluck('status', 'organization_id');

        $by  = is_numeric($this->moveBy) ? max(0, (float) $this->moveBy) : 0;
        $new = null;
        if ($this->moveHow === 'new' && is_numeric($this->moveAmount) && (float) $this->moveAmount > 0 && isset(FeePlanner::PLANS[$this->moveKind])) {
            $new = ['kind' => $this->moveKind] + ($this->moveKind === 'monthly'
                ? ['months' => array_fill_keys(array_column(FeePlanner::periods($year, 'monthly'), 'key'), (float) $this->moveAmount)]
                : ['amount' => (float) $this->moveAmount]);
        }

        $rows = [];
        foreach ($orgs as $org) {
            $kids   = (int) ($students[$org->id] ?? 0);
            $now    = FeePlanner::plan($org->id, $from->feeYear());
            $there  = FeePlanner::plan($org->id, $year);
            // A new Per Student fee is for whom the school's fee is for now.
            $fresh  = $new && $this->moveKind === 'per_student' ? $new + ['applies_to' => $now?->forActiveOnly() ? 'active' : 'all'] : $new;
            $plan   = $this->moveHow === 'new' ? $fresh : ($now ? FeePlanner::carry($now, $year, $this->moveHow, $by) : null);
            $why    = match (true) {
                $there !== null                              => 'Already has ' . FeePlanner::rate($there),
                $this->moveHow === 'new'                     => null,   // the amount is asked for above
                $now === null                                => "No fee in {$from->name}",
                $plan === null                               => 'Set it by hand',
                default                                      => null,
            };
            // A new fee not typed yet still lets the schools be ticked.
            $can = $there === null && ($plan !== null || $this->moveHow === 'new');

            $rows[] = [
                'org'      => $org,
                'students' => $kids,
                'now'      => $now ? FeePlanner::rate($now) : null,
                'plan'     => $plan,
                'next'     => $there === null && $plan ? FeePlanner::preview($plan, $year, $org->id, $kids) : null,
                'status'   => $statuses[$org->id] ?? 'undecided',
                'why'      => $why,
                'can'      => $can,
            ];
        }

        return $rows;
    }

    // ─── Panels ──────────────────────────────────────────────────────────────

    public function closePanels(): void
    {
        $this->reset(['orgId', 'sessionId', 'kind', 'amount', 'months', 'everyMonth', 'label', 'collectFrom', 'appliesTo', 'payFrom',
            'status', 'note', 'moving', 'moveFrom', 'moveTo', 'moveHow', 'moveBy', 'moveKind', 'moveAmount', 'moveIds']);
        $this->resetValidation();
    }

    public function render()
    {
        $sessions = FeePlanner::sessions();
        $grid     = FeePlanner::grid($sessions, $this->search);

        $open = null;
        if ($this->orgId && $this->sessionId) {
            $org     = Organization::find($this->orgId);
            $session = $sessions->firstWhere('id', $this->sessionId);
            if ($org && $session && FeePlanner::canPlan($session)) {
                $plan = FeePlanner::plan($org->id, $session->feeYear());
                $open = [
                    'org'      => $org,
                    'session'  => $session,
                    'plan'     => $plan,
                    'received' => $plan ? FeePlanner::received($plan) : 0.0,
                    'students' => [
                        'all'    => StudentDetail::where('organization_id', $org->id)->count(),
                        'active' => (new SuperAdminFeeStructure)->forceFill([
                            'id' => $plan?->id, 'organization_id' => $org->id, 'fee_type' => 'per_student', 'applies_to' => 'active',
                        ])->studentCount(),
                    ],
                    'periods'  => FeePlanner::periods($session->feeYear(), 'monthly'),
                ];
            }
        }

        return view('livewire.super-admin.session-plan', [
            'sessions' => $sessions,
            'live'     => $sessions->first(fn ($s) => !FeePlanner::canPlan($s)),
            'rows'     => $grid['rows'],
            'totals'   => $grid['totals'],
            'schools'  => $grid['schools'],
            'open'     => $open,
            'moveRows' => $this->moving ? $this->moveRows() : [],
            'later'    => $this->moving ? $this->laterThanFrom() : collect(),
        ]);
    }
}
