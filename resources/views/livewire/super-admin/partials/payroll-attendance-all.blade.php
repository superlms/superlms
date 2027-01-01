{{-- Payroll → Attendance for one day (2026-12-27), as the school's Teacher
     Attendance: one card with the date, how many of every status, then everyone
     in two columns with the machine's punch in and out; a day marked by hand
     has a dash there. Opens on today; a row opens that person's calendar. --}}
@include('livewire.super-admin.partials.payroll-styles')
@php
    $names  = ['present' => ['Present', '#0d9488'], 'absent' => ['Absent', '#ef4444'], 'half_day' => ['Half day', '#f59e0b'], 'leave' => ['Leave', '#3b82f6'], 'holiday' => ['Holiday', '#818cf8']];
    $rules  = $P::clock() + ['weekly_offs' => $P::weeklyOffs()];
    $on     = \Carbon\Carbon::parse($date);
    $off    = in_array($on->dayOfWeek, $rules['weekly_offs'], true);
    $dayOver = $on->isBefore(now()->startOfDay()) || now()->format('H:i') >= $rules['punch_out'];
    $clock  = fn ($t) => \Carbon\Carbon::parse($t)->format('h:i A');
    $offDays = array_map(fn ($d) => ['Sundays', 'Mondays', 'Tuesdays', 'Wednesdays', 'Thursdays', 'Fridays', 'Saturdays'][$d], $rules['weekly_offs']);
    $count  = $people->countBy(fn ($p) => ($marks[$p->id]['status'] ?? null) ?: 'none');
    $n      = fn ($k) => (int) ($count[$k] ?? 0);
    $worked = $n('present') + $n('half_day') + $n('absent') + $n('leave');
    $figs   = [['Total', $people->count(), '']];
    foreach ($names as $key => [$text, $dot]) {
        $figs[] = [$text, $n($key), $dot];
    }
    $figs[] = [$off ? 'Weekly off' : 'Not marked', $n('none'), '#cbd5d1'];
    $figs[] = ['Attendance', $worked ? round(($n('present') + 0.5 * $n('half_day')) / $worked * 100, 1) . '%' : '—', ''];
    $two    = $people->count() > 1;
@endphp
<div class="pr pr-card overflow-hidden">
    <div class="px-5 pt-4 pb-3">
        <h3 class="text-[15px] font-semibold" style="color:#0c2620">Staff Attendance · {{ $on->format('l, d M Y') }}</h3>
        <p class="text-xs" style="color:#7b8b85">{{ $offDays ? implode(', ', $offDays) . ' off' : 'No weekly off' }}</p>
    </div>
    <dl class="pr-figs">
        @foreach ($figs as [$text, $value, $dot])<div><dt @if ($dot) class="pr-spot" style="--dot: {{ $dot }}" @endif>{{ $text }}</dt><dd>{{ $value }}</dd></div>@endforeach
    </dl>
    @if ($people->isEmpty())
        <p class="pr-none">No employees found</p>
    @else
        <div class="overflow-x-auto">
            <div class="pr-roll {{ $two ? 'two' : '' }}">
                @foreach ($two ? [0, 1] : [0] as $side)
                    <div class="row head {{ $side ? 'second' : '' }}"><span>#</span><span>Employee</span><span>Status</span><span>Punch in</span><span>Punch out</span></div>
                @endforeach
                @foreach ($people->values() as $i => $p)
                    @php
                        $k = $marks[$p->id] ?? ['status' => null, 'remark' => ''];
                        $k += ['in' => '', 'out' => ''];
                        $text = $names[$k['status'] ?? ''][0] ?? ($k['status'] ? ucfirst($k['status']) : ($off ? 'Weekly off' : 'Not marked'));
                        $said = $k['remark'] !== '' && !preg_match('/^(In \d|No punch)/', $k['remark']) ? $k['remark'] : '';
                    @endphp
                    <button type="button" class="row" wire:key="att-{{ $date }}-{{ $p->id }}" wire:click="$set('attEmpId', '{{ $p->id }}')" aria-label="Open {{ $p->name }}'s attendance">
                        <span class="no">{{ $i + 1 }}</span>
                        <span class="flex items-center gap-3">
                            @include('livewire.super-admin.partials.payroll-face', ['of' => $p, 'size' => 'sm'])
                            <span class="min-w-0"><b class="block truncate">{{ $p->name }}</b> <small class="block truncate" title="{{ $said }}">{{ $payRole($p) }}{{ $said !== '' ? ' · ' . $said : '' }}</small></span>
                        </span>
                        <span class="{{ $k['status'] === 'absent' ? 'bad' : '' }}">{{ $text }}</span>
                        <span>{{ $k['in'] !== '' ? $clock($k['in']) : '—' }}@if ($k['in'] !== '' && $rules['late_after'] && substr($k['in'], 0, 5) > $rules['late_after'])<small class="block late">Late</small>@endif</span>
                        <span>{{ $k['out'] !== '' ? $clock($k['out']) : '—' }}@if ($k['out'] !== '' && $rules['punch_out'] && $dayOver && substr($k['out'], 0, 5) < $rules['punch_out'])<small class="block late">Left early</small>@endif</span>
                    </button>
                @endforeach
                @if ($two && $people->count() % 2 === 1)<div class="row still"></div>@endif
            </div>
        </div>
    @endif
</div>
