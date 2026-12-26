{{-- Payroll → Attendance for one day, everyone in a list (2026-12-26): photo,
     name, status, and the machine's punch in and out; a day marked by hand has
     a dash there. Opens on today; a row opens that person's calendar. --}}
@include('livewire.super-admin.partials.payroll-styles')
@php
    $names  = ['present' => ['Present', 'ok'], 'absent' => ['Absent', 'bad'], 'half_day' => ['Half day', 'warn'], 'leave' => ['Leave', ''], 'holiday' => ['Holiday', '']];
    $rules  = \App\Support\StaffBiometric::settings();
    $on     = \Carbon\Carbon::parse($date);
    $off    = in_array($on->dayOfWeek, $rules['weekly_offs'], true);
    $dayOver = $on->isBefore(now()->startOfDay()) || now()->format('H:i') >= $rules['punch_out'];
    $clock  = fn ($t) => \Carbon\Carbon::parse($t)->format('h:i A');
    $count  = $people->countBy(fn ($p) => ($marks[$p->id]['status'] ?? null) ?: 'none');
@endphp
<div class="pr pr-card overflow-hidden">
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-4 py-3.5" style="border-bottom: 1px solid #eef2f0">
        <h3 class="text-[15px] font-bold" style="color:#0c2620">{{ $on->format('l, d M Y') }}</h3>
        <p class="text-[13px] tabular-nums" style="color:#6b7c76">
            @foreach ($names as $key => [$text]) @if (in_array($key, ['present', 'absent', 'half_day'], true) || ($count[$key] ?? 0)){{ $text }} <b style="color:#0c2620">{{ $count[$key] ?? 0 }}</b> · @endif @endforeach
            {{ $off ? 'Weekly off' : 'Not marked' }} <b style="color:#0c2620">{{ $count['none'] ?? 0 }}</b>
        </p>
    </div>
    @if ($people->isEmpty())
        <p class="pr-none">No employees found</p>
    @else
        <div class="pr-list">
            <table>
                <thead><tr><th>Employee</th><th>Status</th><th>Punch in</th><th>Punch out</th></tr></thead>
                <tbody>
                    @foreach ($people as $p)
                        @php
                            $k = $marks[$p->id] ?? ['status' => null, 'remark' => '', 'in' => '', 'out' => ''];
                            [$text, $tone] = $names[$k['status'] ?? ''] ?? [$k['status'] ? ucfirst($k['status']) : ($off ? 'Weekly off' : 'Not marked'), ''];
                        @endphp
                        <tr wire:key="att-{{ $date }}-{{ $p->id }}" wire:click="$set('attEmpId', '{{ $p->id }}')" title="{{ $k['remark'] }}">
                            <td><div class="flex items-center gap-3">
                                @include('livewire.super-admin.partials.payroll-face', ['of' => $p, 'size' => 'sm'])
                                <div class="min-w-0"><b>{{ $p->name }}</b> <small>{{ $payRole($p) }}</small></div>
                            </div></td>
                            <td><span class="pr-tag {{ $tone }}">{{ $text }}</span> @if ($k["remark"] !== "" && !preg_match("/^(In \\d|No punch)/", $k["remark"]))<small class="mt-1">{{ $k["remark"] }}</small>@endif</td>
                            <td>@if ($k['in'] !== ''){{ $clock($k['in']) }} @if (substr($k['in'], 0, 5) > $rules['late_after'])<small style="color:#b45309">Late</small>@endif @else<span class="no">—</span>@endif</td>
                            <td>@if ($k['out'] !== ''){{ $clock($k['out']) }} @if ($dayOver && substr($k['out'], 0, 5) < $rules['punch_out'])<small style="color:#b45309">Left early</small>@endif @else<span class="no">—</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
