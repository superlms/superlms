{{-- Payroll → Attendance for one day (2026-12-27): how many of every status,
     then a card for each person, two to a row: photo, name, status, and the
     machine's punch in and out; a day marked by hand has a dash there. Opens
     on today; a card opens that person's calendar. --}}
@include('livewire.super-admin.partials.payroll-styles')
@php
    $names  = ['present' => ['Present', 'ok', '#0d9488'], 'absent' => ['Absent', 'bad', '#ef4444'], 'half_day' => ['Half day', 'warn', '#f59e0b'], 'leave' => ['Leave', '', '#3b82f6'], 'holiday' => ['Holiday', '', '#818cf8']];
    $rules  = \App\Support\StaffBiometric::settings();
    $on     = \Carbon\Carbon::parse($date);
    $off    = in_array($on->dayOfWeek, $rules['weekly_offs'], true);
    $dayOver = $on->isBefore(now()->startOfDay()) || now()->format('H:i') >= $rules['punch_out'];
    $clock  = fn ($t) => \Carbon\Carbon::parse($t)->format('h:i A');
    $count  = $people->countBy(fn ($p) => ($marks[$p->id]['status'] ?? null) ?: 'none');
@endphp
<div class="pr space-y-4">
    <h3 class="text-[17px] font-bold" style="color:#0c2620">{{ $on->format('l, d M Y') }}@if ($on->isToday()) <span class="font-medium text-[13.5px]" style="color:#6b7c76">Today</span>@endif</h3>
    <div class="pr-day6">
        @foreach ($names as $key => [$text, , $dot])<div><span style="--dot: {{ $dot }}">{{ $text }}</span><b>{{ $count[$key] ?? 0 }}</b></div>@endforeach
        <div><span style="--dot: #cbd5d1">{{ $off ? 'Weekly off' : 'Not marked' }}</span><b>{{ $count['none'] ?? 0 }}</b></div>
    </div>
    @if ($people->isEmpty())
        <p class="pr-card pr-none">No employees found</p>
    @else
        <div class="pr-duo">
            @foreach ($people as $p)
                @php
                    $k = $marks[$p->id] ?? ['status' => null, 'remark' => '', 'in' => '', 'out' => ''];
                    [$text, $tone] = $names[$k['status'] ?? ''] ?? [$k['status'] ? ucfirst($k['status']) : ($off ? 'Weekly off' : 'Not marked'), ''];
                @endphp
                <button type="button" class="pr-card pr-today" wire:key="att-{{ $date }}-{{ $p->id }}" wire:click="$set('attEmpId', '{{ $p->id }}')" aria-label="Open {{ $p->name }}'s attendance">
                    <div class="flex items-center gap-3 min-w-0 w-full">
                        @include('livewire.super-admin.partials.payroll-face', ['of' => $p, 'size' => 'sm'])
                        <div class="min-w-0 flex-1"><h4 class="truncate">{{ $p->name }}</h4> <p class="role truncate">{{ $payRole($p) }}</p></div>
                        <span class="pr-tag {{ $tone }}">{{ $text }}</span>
                    </div>
                    @if ($k['remark'] !== '' && !preg_match('/^(In \d|No punch)/', $k['remark']))<p class="note">{{ $k['remark'] }}</p>@endif
                    <dl>
                        <div><dt>Punch in</dt><dd>{{ $k['in'] !== '' ? $clock($k['in']) : '—' }} @if ($k['in'] !== '' && substr($k['in'], 0, 5) > $rules['late_after'])<small>Late</small>@endif</dd></div>
                        <div><dt>Punch out</dt><dd>{{ $k['out'] !== '' ? $clock($k['out']) : '—' }} @if ($k['out'] !== '' && $dayOver && substr($k['out'], 0, 5) < $rules['punch_out'])<small>Left early</small>@endif</dd></div>
                    </dl>
                </button>
            @endforeach
        </div>
    @endif
</div>
