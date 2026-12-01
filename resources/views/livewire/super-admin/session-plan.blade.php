{{-- Super Admin → Session → Fee Plan (App\Livewire\SuperAdmin\SessionPlan): each
     school's fee in the live session and the ones after it, in the Session
     page's look — its styles (ss-*) and the home-skin are on that page. --}}
<div data-fee-plan>
    <style>
        .fp-table { --fp-first: 250px; --fp-col: 208px; table-layout: fixed; min-width: calc(var(--fp-first) + var(--fp-n) * var(--fp-col)); }
        .fp-table thead th.fp-col, .fp-table tbody td.fp-col { width: var(--fp-col); }
        .fp-table thead th:first-child, .fp-table tbody td:first-child { width: var(--fp-first); position: sticky; left: 0; z-index: 1; background: #fff; }
        .fp-table thead th:first-child { background: #fafbfb; }
        .fp-table tbody tr:hover td:first-child { background: inherit; }
        /* Phones: the school's name stays beside the session being read, with room for both. */
        @media (max-width: 767px) {
            .fp-table { --fp-first: 124px; --fp-col: 192px; }
            .fp-table thead th:first-child, .fp-table tbody td:first-child { padding-left: 14px; padding-right: 6px; box-shadow: 1px 0 0 #eef1f0; }
            .fp-table .fp-logo { display: none; }
            .fp-table .fp-name { white-space: normal; overflow: visible; font-size: 12.5px; line-height: 1.3; overflow-wrap: anywhere; }
        }
        .fp-table thead .fp-sub { display: block; margin-top: 2px; font-size: 11px; font-weight: 500; letter-spacing: 0; text-transform: none; color: #95a39e; }
        .fp-cell { display: block; width: 100%; min-height: 62px; padding: 8px 12px; border-radius: 14px; border: 1px solid #eef1f0; background: #fff; text-align: left; transition: border-color .15s, background .15s; }
        button.fp-cell:hover, button.fp-cell:focus-visible { border-color: var(--sk-teal); background: var(--sk-teal-50); outline: none; }
        .fp-cell.live { background: #f7f9f8; }
        .fp-cell.none { border-style: dashed; border-color: #d6dedb; }
        .fp-rate { display: block; font-size: 13.5px; font-weight: 600; color: var(--sk-ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-variant-numeric: tabular-nums; }
        .fp-exp { display: block; margin-top: 1px; font-size: 12px; color: #6b7c76; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-variant-numeric: tabular-nums; }
        .fp-tags { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 6px; }
        .fp-tags .an-tag { height: 19px; padding: 0 7px; font-size: 10.5px; }
        .fp-seg { display: grid; gap: 4px; padding: 4px; border-radius: 999px; background: #f3f6f5; }
        .fp-seg button { height: 32px; padding: 0 10px; border-radius: 999px; font-size: 13px; font-weight: 500; color: #44544f; white-space: nowrap; transition: background .15s, color .15s; }
        .fp-seg button.on { background: #fff; color: var(--sk-teal-700); font-weight: 600; box-shadow: 0 1px 2px rgba(12,38,32,.12); }
        .fp-label { display: block; margin-bottom: 6px; font-size: 13.5px; font-weight: 500; color: #374151; }
        .fp-note { width: 100%; min-height: 84px; padding: 10px 16px; border-radius: 18px; border: 1px solid #d6dedb; font-size: 14px; color: var(--sk-ink); outline: none; resize: vertical; }
        .fp-note:focus { border-color: var(--sk-teal); box-shadow: 0 0 0 4px rgba(13,148,136,.12); }
        .fp-err { margin-top: 5px; font-size: 12px; color: #e11d48; }
    </style>

    @php
        $inr       = fn ($v) => '₹' . number_format((float) $v, 0);
        $liveName  = $live?->name ?? 'the live session';
        $coming    = $sessions->filter(fn ($s) => $s->id !== $live?->id)->values();
        $plans     = \App\Support\FeePlanner::PLANS;
        $statuses  = \App\Models\SuperAdmin\SchoolSession::STATUSES;
        $statusTone = ['continuing' => 'green', 'leaving' => 'rose'];
        $closeIcon = '<svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>';
    @endphp

    <div class="p-4 sm:p-6 space-y-5">
        @if ($coming->isEmpty())
            <div class="sa-card p-5 flex flex-wrap items-center justify-between gap-3" data-fp-no-next>
                <div>
                    <h3 class="sa-card-title">No session to plan yet</h3>
                    <p class="sa-card-sub">Add the next session with Add Session above. Each one you add gets its own column here.</p>
                </div>
            </div>
        @endif

        {{-- ── What each session should bring in ── --}}
        <div class="sa-card p-5" data-fp-totals>
            <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                <div class="min-w-0">
                    <h3 class="sa-card-title">Fee by Session</h3>
                    <p class="sa-card-sub">A Per Student fee is counted on today's students, so a coming session's figure is an estimate</p>
                </div>
                <span class="sa-chip">{{ number_format($schools) }} {{ $schools === 1 ? 'school' : 'schools' }}</span>
            </div>
            <dl class="sd-figs mt-4" style="--c: {{ max(1, min(5, $sessions->count())) }}">
                @foreach ($sessions as $s)
                    @php $t = $totals[$s->id]; $isLive = $s->id === $live?->id; @endphp
                    <div wire:key="fp-total-{{ $s->id }}">
                        <dt>{{ $s->name }}{{ $isLive ? ' · Live' : '' }}</dt>
                        <dd>{{ $inr($t['expected']) }}</dd>
                        <p class="text-xs text-gray-400 mt-1">{{ $t['set'] }} of {{ $schools }} set</p>
                        @if ($t['received'] > 0)
                            <p class="text-xs text-emerald-700">{{ $inr($t['received']) }} {{ $isLive ? 'received' : 'in advance' }}</p>
                        @endif
                        @if ($t['leaving'] > 0)
                            <p class="text-xs text-rose-600">{{ $inr($t['leaving']) }} of it not continuing</p>
                        @endif
                    </div>
                @endforeach
            </dl>
        </div>

        {{-- ── Every school against every session ── --}}
        <div class="sa-card overflow-hidden" data-fp-table>
            <div class="px-5 pt-5 pb-4 flex flex-wrap items-center justify-between gap-3 border-b border-gray-100">
                <div class="min-w-0">
                    <h3 class="sa-card-title">Every School's Fee</h3>
                    <p class="sa-card-sub">Click a coming session to set its fee — it starts by itself when that session is live. {{ $liveName }}'s is changed on Fees.</p>
                </div>
                <div class="flex items-center gap-2">
                    <div class="sk-search" style="max-width: 220px">
                        <x-icon name="magnifying-glass" />
                        <input wire:model.live.debounce.300ms="search" type="text" placeholder="Search name or code…" aria-label="Search schools">
                    </div>
                    @if ($coming->isNotEmpty())
                        <button type="button" wire:click="openMove" wire:loading.attr="disabled" wire:target="openMove" class="sk-cta flex-shrink-0">
                            <x-icon name="arrow-right" class="w-4 h-4" /> Move Schools
                        </button>
                    @endif
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="sk-table fp-table" style="--fp-n: {{ $sessions->count() }}">
                    <thead>
                        <tr>
                            <th>School</th>
                            @foreach ($sessions as $s)
                                <th class="fp-col">
                                    {{ $s->name }}
                                    <span class="fp-sub">{{ $s->id === $live?->id ? 'Live' : 'From ' . $s->starts_on->format('d M Y') }}</span>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            @php $org = $row['org']; @endphp
                            <tr wire:key="fp-row-{{ $org->id }}">
                                <td>
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        @if ($org->logo)
                                            <img src="{{ $org->logo }}" loading="lazy" alt="" class="fp-logo w-8 h-8 rounded-full object-cover border border-gray-200 flex-shrink-0">
                                        @else
                                            <span class="fp-logo w-8 h-8 rounded-full bg-gray-100 text-gray-600 text-[11px] font-semibold flex items-center justify-center flex-shrink-0">{{ strtoupper(mb_substr($org->name, 0, 1)) }}</span>
                                        @endif
                                        <div class="min-w-0">
                                            <p class="fp-name font-semibold text-gray-900 truncate" title="{{ $org->name }}">{{ $org->name }}</p>
                                            <p class="text-xs text-gray-400 truncate">{{ number_format($row['students']) }} {{ $row['students'] === 1 ? 'student' : 'students' }}</p>
                                        </div>
                                    </div>
                                </td>
                                @foreach ($sessions as $s)
                                    @php
                                        $cell   = $row['cells'][$s->id];
                                        $isLive = $s->id === $live?->id;
                                        $tag    = $isLive ? 'div' : 'button';
                                    @endphp
                                    <td class="fp-col" wire:key="fp-cell-{{ $org->id }}-{{ $s->id }}">
                                        <{{ $tag }} class="fp-cell {{ $isLive ? 'live' : '' }} {{ $cell['plan'] ? '' : 'none' }}"
                                            @if (!$isLive) type="button" wire:click="open({{ $org->id }}, {{ $s->id }})" aria-label="{{ $org->name }}, {{ $s->name }}: {{ $cell['rate'] ?? 'set fee' }}" @endif>
                                            @if ($cell['plan'])
                                                <span class="fp-rate">{{ $cell['rate'] }}</span>
                                                <span class="fp-exp">{{ $cell['kind'] === 'per_student' && !$isLive ? '≈ ' : '' }}{{ $inr($cell['expected']) }}{{ $cell['received'] > 0 ? ' · ' . $inr($cell['received']) . ($isLive ? ' received' : ' advance') : '' }}</span>
                                            @else
                                                <span class="fp-rate" style="color: {{ $isLive ? '#95a39e' : 'var(--sk-teal-700)' }}">{{ $isLive ? 'No fee' : '+ Set fee' }}</span>
                                            @endif
                                            @if ($cell['students_pay'] || (!$isLive && ($cell['status'] !== 'undecided' || $cell['note'])))
                                                <span class="fp-tags">
                                                    @if (!$isLive && $cell['status'] !== 'undecided')
                                                        <span class="an-tag {{ $statusTone[$cell['status']] ?? '' }}">{{ $statuses[$cell['status']] ?? $cell['status'] }}</span>
                                                    @endif
                                                    @if ($cell['students_pay'])
                                                        <span class="an-tag blue">Students pay{{ $cell['pay_from'] ? ' from ' . $cell['pay_from']->format('d M') : '' }}</span>
                                                    @endif
                                                    @if (!$isLive && $cell['note'])
                                                        <span class="an-tag" title="{{ $cell['note'] }}">Note</span>
                                                    @endif
                                                </span>
                                            @endif
                                        </{{ $tag }}>
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $sessions->count() + 1 }}" class="text-center text-sm text-gray-400" style="padding: 56px 20px; position: static">
                                    {{ $search !== '' ? 'No school matches “' . $search . '”.' : 'No schools yet.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ══════════ ONE SCHOOL IN ONE SESSION ══════════ --}}
    @if ($open)
        @php
            $oOrg = $open['org']; $oSession = $open['session']; $oPlan = $open['plan'];
            $paid = $open['received'] > 0;
        @endphp
        <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden" data-fp-panel>
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closePanels"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col" style="border-radius: 22px 0 0 22px" wire:key="fp-panel-{{ $oOrg->id }}-{{ $oSession->id }}">
                <div class="flex items-center justify-between gap-3 px-6 py-5 border-b border-gray-100 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="sk-display text-lg font-extrabold truncate">{{ $oOrg->name }}</h2>
                        <p class="text-xs text-gray-500 mt-0.5">Fee in {{ $oSession->name }} · starts {{ $oSession->starts_on->format('d M Y') }}</p>
                    </div>
                    <button type="button" wire:click="closePanels" aria-label="Close" class="sk-back">{!! $closeIcon !!}</button>
                </div>

                <div class="flex-1 overflow-y-auto">
                    <div class="px-6 py-6 space-y-5">
                        <p class="rounded-2xl px-4 py-3 text-sm" style="background: var(--sk-teal-50); color: var(--sk-teal-700)">
                            The school and its app see none of this until {{ $oSession->name }} is live.
                        </p>

                        <div>
                            <span class="fp-label">Fee</span>
                            <div class="fp-seg grid-cols-2 sm:grid-cols-4" style="border-radius: 22px" role="group" aria-label="Fee type">
                                @foreach (['' => 'Not set'] + $plans as $value => $name)
                                    @if ($value !== '' || !$oPlan)
                                        <button type="button" wire:click="$set('kind', '{{ $value }}')" class="{{ $kind === $value ? 'on' : '' }}" aria-pressed="{{ $kind === $value ? 'true' : 'false' }}">{{ $name }}</button>
                                    @endif
                                @endforeach
                            </div>
                            @error('kind')<p class="fp-err">{{ $message }}</p>@enderror
                            @if ($paid)
                                <p class="text-xs text-gray-500 mt-2">₹{{ number_format($open['received'], 2) }} has come in on this plan, so its type stays; its amount can change.</p>
                            @endif
                        </div>

                        @if ($kind === 'per_student' || $kind === 'one_time')
                            <div>
                                <label class="fp-label" for="fp-amount">{{ $kind === 'per_student' ? 'Fee for each student (₹)' : 'Fee for the whole session (₹)' }} <span class="text-rose-500">*</span></label>
                                <input id="fp-amount" type="number" inputmode="decimal" min="0" step="0.01" wire:model.live.debounce.400ms="amount" class="ss-field" placeholder="e.g. {{ $kind === 'per_student' ? '90' : '60000' }}">
                                @error('amount')<p class="fp-err">{{ $message }}</p>@enderror
                                @if ($kind === 'per_student' && is_numeric($amount))
                                    <p class="text-xs text-gray-500 mt-2 tabular-nums">≈ {{ $inr((float) $amount * ($open['students'][$appliesTo] ?? $open['students']['all'])) }} on today's {{ number_format(($open['students'][$appliesTo] ?? $open['students']['all'])) }} {{ $appliesTo === 'active' ? 'active students' : 'students' }}</p>
                                @endif
                            </div>
                            @if ($kind === 'per_student' && \App\Models\SuperAdmin\SuperAdminFeeStructure::tracksAppliesTo())
                                <div>
                                    <span class="fp-label">Fee applies to</span>
                                    <div class="fp-seg grid-cols-2" role="group" aria-label="Fee applies to">
                                        @foreach (['all' => 'All students', 'active' => 'Active only'] as $value => $name)
                                            <button type="button" wire:click="$set('appliesTo', '{{ $value }}')" class="{{ $appliesTo === $value ? 'on' : '' }}" aria-pressed="{{ $appliesTo === $value ? 'true' : 'false' }}">{{ $name }} · {{ number_format($open['students'][$value]) }}</button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @elseif ($kind === 'monthly')
                            <div>
                                <span class="fp-label">Fee each month (₹) <span class="text-rose-500">*</span></span>
                                <div class="flex items-center gap-2 mb-3">
                                    <input type="number" inputmode="decimal" min="0" step="0.01" wire:model="everyMonth" wire:keydown.enter.prevent="fillMonths" class="ss-field" placeholder="Same amount every month" aria-label="Same amount every month">
                                    <button type="button" wire:click="fillMonths" class="sk-pill flex-shrink-0" style="height: 42px; padding: 0 16px">Fill all</button>
                                </div>
                                @error('everyMonth')<p class="fp-err mb-2">{{ $message }}</p>@enderror
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                    @foreach ($open['periods'] as $period)
                                        <div wire:key="fp-month-{{ $period['key'] }}">
                                            <label class="block text-xs text-gray-500 mb-1" for="fp-m-{{ $period['key'] }}">{{ $period['label'] }}</label>
                                            <input id="fp-m-{{ $period['key'] }}" type="number" inputmode="decimal" min="0" step="0.01" wire:model.live.debounce.500ms="months.{{ $period['key'] }}" class="ss-field" placeholder="No fee">
                                            @error('months.' . $period['key'])<p class="fp-err">{{ $message }}</p>@enderror
                                        </div>
                                    @endforeach
                                </div>
                                @error('months')<p class="fp-err">{{ $message }}</p>@enderror
                                <p class="text-xs text-gray-500 mt-3 tabular-nums">{{ $inr(array_sum(array_map(fn ($v) => is_numeric($v) ? (float) $v : 0, $months))) }} in the session</p>
                            </div>
                        @endif

                        @if ($kind !== '')
                            <div>
                                <label class="fp-label" for="fp-label">Name of the fee <span class="text-rose-500">*</span></label>
                                <input id="fp-label" type="text" maxlength="100" wire:model="label" class="ss-field">
                                @error('label')<p class="fp-err">{{ $message }}</p>@enderror
                            </div>
                        @endif

                        @if ($kind === 'per_student')
                            <div>
                                <span class="fp-label">Who pays</span>
                                <div class="fp-seg grid-cols-2" role="group" aria-label="Who pays">
                                    @foreach (['school' => 'The school', 'student' => 'Students, in the app'] as $value => $name)
                                        <button type="button" wire:click="$set('collectFrom', '{{ $value }}')" class="{{ $collectFrom === $value ? 'on' : '' }}" aria-pressed="{{ $collectFrom === $value ? 'true' : 'false' }}">{{ $name }}</button>
                                    @endforeach
                                </div>
                            </div>
                            @if ($collectFrom === 'student')
                                <div>
                                    <label class="fp-label" for="fp-pay-from">Payment screen starts on</label>
                                    <input id="fp-pay-from" type="date" wire:model="payFrom" min="{{ $oSession->starts_on->toDateString() }}" max="{{ $oSession->ends_on->toDateString() }}" class="ss-field">
                                    @error('payFrom')<p class="fp-err">{{ $message }}</p>@enderror
                                    <p class="text-xs text-gray-500 mt-2">Blank: {{ $oSession->starts_on->format('d M Y') }}. From that day, a student who has not paid sees only the payment screen, and the school can't take their fee or mark their attendance.</p>
                                </div>
                            @endif
                        @endif

                        <div class="pt-5 border-t border-gray-100">
                            <span class="fp-label">Does the school go on in {{ $oSession->name }}?</span>
                            <div class="fp-seg grid-cols-1 sm:grid-cols-3" style="border-radius: 22px" role="group" aria-label="Does the school go on">
                                @foreach ($statuses as $value => $name)
                                    <button type="button" wire:click="$set('status', '{{ $value }}')" class="{{ $status === $value ? 'on' : '' }}" aria-pressed="{{ $status === $value ? 'true' : 'false' }}">{{ $name }}</button>
                                @endforeach
                            </div>
                            <p class="text-xs text-gray-500 mt-2">For your record only: it never switches a school off.</p>
                        </div>

                        <div>
                            <label class="fp-label" for="fp-note">Note</label>
                            <textarea id="fp-note" wire:model="note" maxlength="1000" class="fp-note" placeholder="What was agreed, who you spoke to…"></textarea>
                            @error('note')<p class="fp-err">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </div>

                <div class="px-6 py-4 border-t border-gray-100 flex flex-wrap items-center justify-end gap-2 flex-shrink-0">
                    @if ($oPlan && !$paid)
                        <button type="button" wire:click="removePlan" wire:confirm="Remove this fee? {{ $oOrg->name }} will have no fee in {{ $oSession->name }}."
                            class="mr-auto text-sm font-semibold text-rose-600 hover:text-rose-700">Remove fee</button>
                    @endif
                    <button type="button" wire:click="closePanels" class="sk-pill" style="height: 38px; padding: 0 18px; font-size: 13.5px">Cancel</button>
                    <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" class="sk-cta" style="height: 38px">
                        <span wire:loading.remove wire:target="save">Save</span>
                        <span wire:loading wire:target="save">Saving…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════ MOVE SCHOOLS ══════════ --}}
    @if ($moving)
        @php
            $toSession = $later->firstWhere('id', (int) $moveTo);
            $canMove   = collect($moveRows)->where('can', true);
            $ticked    = $canMove->filter(fn ($r) => in_array((string) $r['org']->id, $moveIds, true));
            $sum       = $ticked->sum(fn ($r) => $r['next']['expected'] ?? 0);
        @endphp
        <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden" data-fp-move>
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closePanels"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-2xl bg-white shadow-2xl flex flex-col" style="border-radius: 22px 0 0 22px">
                <div class="flex items-center justify-between gap-3 px-6 py-5 border-b border-gray-100 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="sk-display text-lg font-extrabold">Move Schools</h2>
                        <p class="text-xs text-gray-500 mt-0.5">Give schools their fee in a coming session — they see nothing until it is live</p>
                    </div>
                    <button type="button" wire:click="closePanels" aria-label="Close" class="sk-back">{!! $closeIcon !!}</button>
                </div>

                <div class="flex-1 overflow-y-auto">
                    <div class="px-6 py-6 space-y-5">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="fp-label" for="fp-from">From</label>
                                <select id="fp-from" wire:model.live="moveFrom" class="ss-field">
                                    @foreach ($sessions as $s)
                                        @if (!$loop->last)
                                            <option value="{{ $s->id }}">{{ $s->name }}{{ $s->id === $live?->id ? ' · Live' : '' }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="fp-label" for="fp-to">To</label>
                                <select id="fp-to" wire:key="fp-to-{{ $moveFrom }}" wire:model.live="moveTo" class="ss-field">
                                    @foreach ($later as $s)
                                        <option value="{{ $s->id }}">{{ $s->name }}</option>
                                    @endforeach
                                </select>
                                @error('moveTo')<p class="fp-err">{{ $message }}</p>@enderror
                            </div>
                        </div>

                        <div>
                            <span class="fp-label">Their fee</span>
                            <div class="fp-seg grid-cols-2 sm:grid-cols-4" style="border-radius: 22px" role="group" aria-label="Their fee">
                                @foreach (['same' => 'Same', 'rupees' => '₹ more', 'percent' => '% more', 'new' => 'New fee'] as $value => $name)
                                    <button type="button" wire:click="$set('moveHow', '{{ $value }}')" class="{{ $moveHow === $value ? 'on' : '' }}" aria-pressed="{{ $moveHow === $value ? 'true' : 'false' }}">{{ $name }}</button>
                                @endforeach
                            </div>
                        </div>

                        @if ($moveHow === 'rupees' || $moveHow === 'percent')
                            <div>
                                <label class="fp-label" for="fp-by">{{ $moveHow === 'percent' ? 'How many % more' : 'How many ₹ more' }} <span class="text-rose-500">*</span></label>
                                <input id="fp-by" type="number" inputmode="decimal" min="0" step="0.01" wire:model.live.debounce.400ms="moveBy" class="ss-field" placeholder="e.g. 10">
                                @error('moveBy')<p class="fp-err">{{ $message }}</p>@enderror
                                <p class="text-xs text-gray-500 mt-2">{{ $moveHow === 'percent' ? 'On' : 'Added to' }} the fee for each student, each month, or the one sum, as the school's plan is. Rounded to a rupee.</p>
                            </div>
                        @elseif ($moveHow === 'new')
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="fp-label" for="fp-new-kind">Type</label>
                                    <select id="fp-new-kind" wire:model.live="moveKind" class="ss-field">
                                        @foreach ($plans as $value => $name)
                                            <option value="{{ $value }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="fp-label" for="fp-new-amount">{{ ['per_student' => '₹ for each student', 'monthly' => '₹ each month'][$moveKind] ?? '₹ for the session' }} <span class="text-rose-500">*</span></label>
                                    <input id="fp-new-amount" type="number" inputmode="decimal" min="0" step="0.01" wire:model.live.debounce.400ms="moveAmount" class="ss-field">
                                    @error('moveAmount')<p class="fp-err">{{ $message }}</p>@enderror
                                </div>
                            </div>
                            <p class="text-xs text-gray-500" style="margin-top: 8px">The same fee for every school ticked, paid by the school.</p>
                        @endif

                        <div>
                            <div class="flex items-center justify-between gap-3 mb-2">
                                <span class="fp-label" style="margin: 0">Schools</span>
                                <span class="flex items-center gap-3 text-xs font-semibold" style="color: var(--sk-teal-700)">
                                    <button type="button" wire:click="tickAll">Select all</button>
                                    <button type="button" wire:click="untickAll">Clear</button>
                                </span>
                            </div>
                            @error('moveIds')<p class="fp-err mb-2">{{ $message }}</p>@enderror
                            <div class="rounded-2xl border border-gray-100 divide-y divide-gray-100 overflow-hidden">
                                @forelse ($moveRows as $row)
                                    <label class="flex items-center gap-3 px-4 py-3 {{ $row['can'] ? 'cursor-pointer hover:bg-gray-50' : 'opacity-60' }}" wire:key="fp-move-{{ $row['org']->id }}">
                                        <input type="checkbox" wire:model.live="moveIds" value="{{ $row['org']->id }}" @disabled(!$row['can']) class="rounded border-gray-300" style="accent-color: #0d9488; color: #0d9488">
                                        <span class="flex-1 min-w-0">
                                            <span class="flex items-center gap-2 min-w-0">
                                                <span class="text-sm font-semibold text-gray-900 truncate">{{ $row['org']->name }}</span>
                                                @if ($row['status'] === 'leaving')<span class="an-tag rose flex-shrink-0">{{ $statuses['leaving'] }}</span>@endif
                                            </span>
                                            <span class="block text-xs text-gray-500 truncate">{{ $row['why'] ?? ($row['now'] ? 'Now ' . $row['now'] : 'No fee now') }} · {{ number_format($row['students']) }} students</span>
                                        </span>
                                        @if ($row['can'] && $row['next'])
                                            <span class="text-right flex-shrink-0 tabular-nums">
                                                <span class="block text-sm font-semibold" style="color: var(--sk-teal-700)">{{ $row['next']['rate'] }}</span>
                                                <span class="block text-xs text-gray-400">{{ $row['plan']['kind'] === 'per_student' ? '≈ ' : '' }}{{ $inr($row['next']['expected']) }}</span>
                                            </span>
                                        @endif
                                    </label>
                                @empty
                                    <p class="px-4 py-8 text-center text-sm text-gray-400">No schools yet.</p>
                                @endforelse
                            </div>
                            <p class="text-xs text-gray-500 mt-2">A school that already has a fee in {{ $toSession?->name ?? 'that session' }} keeps it; change it in the table.</p>
                        </div>
                    </div>
                </div>

                <div class="px-6 py-4 border-t border-gray-100 flex flex-wrap items-center justify-end gap-2 flex-shrink-0">
                    <p class="mr-auto text-sm text-gray-600 tabular-nums">{{ $ticked->count() }} of {{ $canMove->count() }} ticked · about <strong class="text-gray-900">{{ $inr($sum) }}</strong></p>
                    <button type="button" wire:click="closePanels" class="sk-pill" style="height: 38px; padding: 0 18px; font-size: 13.5px">Cancel</button>
                    <button type="button" wire:click="move" wire:loading.attr="disabled" wire:target="move" @disabled($ticked->isEmpty()) class="sk-cta disabled:opacity-50" style="height: 38px">
                        <span wire:loading.remove wire:target="move">Move to {{ $toSession?->name ?? 'session' }}</span>
                        <span wire:loading wire:target="move">Moving…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
