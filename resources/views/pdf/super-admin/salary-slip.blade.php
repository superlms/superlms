{{-- Payroll's salary slip (App\Support\StaffPayroll::slip), one A4 page: the
     platform, its company and contacts, the employee's details, the month's
     attendance in the same box, earnings beside deductions, and what was paid: the amount on top is
     what went out, in the website's fonts. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Salary Slip</title>
    @php
        $money = fn ($v) => number_format((float) $v, 2);
        $rows  = max(count($f['earnings']), count($f['deductions']), 5);
        $paid  = (float) $payments->sum('amount');
        $left  = round($f['net'] - $paid, 2);
        $modes = ['bank_transfer' => 'Bank Transfer', 'online' => 'UPI / Online', 'cash' => 'Cash', 'cheque' => 'Cheque'];
        $who   = [
            ['Employee Name', $person['name'], 'Employee ID', $person['code']],
            ['Designation', $person['designation'] ?: $person['type'], 'Date of Joining', $person['joining']],
            ['Bank', $person['bank'], 'Account No.', $person['account']],
            ['IFSC', $person['ifsc'], 'PAN', $person['pan']],
        ];
        if ($person['uan'] !== '') {
            $who[] = ['UAN', $person['uan'], 'Department', $person['type']];
        }
        $days = [
            ['Total Working Days', (string) $workDays, 'Present', (string) $f['present']],
            ['Absent', (string) $f['absent'], 'Half Days', (string) $f['half']],
        ];
    @endphp
    <style>
        {!! $fontCss ?? '' !!}
        @page { margin: 30pt 32pt; }
        * { box-sizing: border-box; }
        body { font-family: 'Geist', 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: #1f2d2a; line-height: 1.25; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: middle; text-align: left; font-weight: normal; }
        .semi { font-family: 'Geist SemiBold', 'Geist', 'DejaVu Sans', sans-serif; }
        .bold { font-family: 'Geist Bold', 'Geist', 'DejaVu Sans', sans-serif; }
        .num { text-align: right; white-space: nowrap; }
        .k { color: #66756f; }

        .head .logo { width: 56pt; } .head img { height: 44pt; }
        .head .name { font-family: 'Jakarta Heavy', 'Geist', 'DejaVu Sans', sans-serif; font-size: 19pt; line-height: 1; letter-spacing: -0.4pt; color: #0c2620; }
        .head .co { font-size: 10pt; line-height: 1.1; padding-top: 4pt; color: #22352f; }
        .head .small { font-size: 8pt; line-height: 1.2; padding-top: 2.5pt; color: #55645f; }
        .rule { height: 2pt; background: #0f766e; margin: 10pt 0 0; }
        .title { text-align: center; font-family: 'Jakarta Bold', 'Geist', 'DejaVu Sans', sans-serif; font-size: 12pt; color: #0f766e; padding: 9pt 0; }

        .box { border: 0.7pt solid #b9c7c3; }
        .who td { padding: 5pt 9pt; border-bottom: 0.5pt solid #e1e8e6; width: 32%; }
        .who td.k { width: 18%; } .who tr.last td { border-bottom: 0; } .who.next { margin-top: 10pt; }

        .pay { margin-top: 10pt; }
        .pay th { background: #0f766e; color: #fff; padding: 6pt 9pt; }
        .pay td { padding: 5pt 9pt; } .pay .mid { border-left: 0.7pt solid #b9c7c3; }
        .pay .sum td { background: #eef5f4; border-top: 0.7pt solid #b9c7c3; padding: 6.5pt 9pt; }

        .net { margin-top: 10pt; background: #eef7f5; border: 0.7pt solid #0f766e; } .net td { padding: 9pt 11pt; }
        .net .amount { font-size: 15pt; color: #0f766e; }
        .paid { margin-top: 12pt; } .paid th { background: #f3f7f6; padding: 5pt 9pt; border: 0.5pt solid #d5dedb; font-size: 7.6pt; } .paid td { padding: 5pt 9pt; border: 0.5pt solid #d5dedb; }
        .note { margin-top: 22pt; text-align: center; font-size: 7.3pt; color: #66756f; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            @if ($logoSrc)<td class="logo"><img src="{{ $logoSrc }}" alt=""></td>@endif
            <td>
                <div class="name">{{ $platform['name'] }}</div>
                @if ($platform['company'] !== '')<div class="co semi">{{ $platform['company'] }}</div>@endif
                @if ($platform['cin'] !== '')<div class="small">CIN: {{ $platform['cin'] }}</div>@endif
                <div class="small">{{ implode('   |   ', array_filter([$platform['email'], $platform['mobile'], $platform['website']])) }}</div>
            </td>
        </tr>
    </table>
    <div class="rule"></div>
    <div class="title">Salary Slip for {{ $month->format('F Y') }}</div>

    @foreach ([$who, $days] as $lines)
        <table class="box who {{ $loop->first ? '' : 'next' }}">
            @foreach ($lines as $row)
                <tr class="{{ $loop->last ? 'last' : '' }}">
                    <td class="k">{{ $row[0] }}</td><td class="semi">{{ $row[1] !== '' ? $row[1] : '-' }}</td>
                    <td class="k">{{ $row[2] }}</td><td class="semi">{{ $row[3] !== '' ? $row[3] : '-' }}</td>
                </tr>
            @endforeach
        </table>
    @endforeach

    <table class="box pay">
        <tr><th class="semi">Earnings</th><th class="semi num">Amount (₹)</th><th class="semi mid">Deductions</th><th class="semi num">Amount (₹)</th></tr>
        @for ($i = 0; $i < $rows; $i++)
            @php $a = $f['earnings'][$i] ?? null; $b = $f['deductions'][$i] ?? null; @endphp
            <tr>
                <td style="width: 30%;">{{ $a['label'] ?? '' }}</td><td class="num" style="width: 20%;">{!! $a ? e($money($a['amount'])) : '&nbsp;' !!}</td>
                <td class="mid" style="width: 30%;">{{ $b['label'] ?? '' }}</td><td class="num" style="width: 20%;">{{ $b ? $money($b['amount']) : '' }}</td>
            </tr>
        @endfor
        <tr class="sum">
            <td class="semi">Gross Earnings</td><td class="num semi">{{ $money($f['gross']) }}</td>
            <td class="mid semi">Total Deductions</td><td class="num semi">{{ $money($f['cut']) }}</td>
        </tr>
    </table>

    {{-- What the payout was; the month's net pay only while nothing is paid. --}}
    @php $shown = $paid > 0 ? $paid : (float) $f['net']; @endphp
    <table class="net"><tr>
        <td><div class="k">{{ $paid > 0 ? 'Salary Paid' : 'Net Pay (not paid yet)' }}</div><div class="semi">{{ \App\Support\NumberToWords::rupees($shown) }}</div></td>
        <td class="num amount bold">₹ {{ $money($shown) }}</td>
    </tr></table>

    @if ($payments->isNotEmpty())
        <table class="paid">
            <tr><th class="semi">Paid On</th><th class="semi">Paid Through</th><th class="semi">Reference</th><th class="semi num">Amount (₹)</th></tr>
            @foreach ($payments as $p)
                <tr><td>{{ $p->payment_date?->format('d M Y') ?? '-' }}</td><td>{{ $modes[$p->payment_mode] ?? ucfirst((string) $p->payment_mode) }}</td><td>{{ $p->transaction_id ?: ($p->receipt_number ?: '-') }}</td><td class="num">{{ $money($p->amount) }}</td></tr>
            @endforeach
            @if ($left != 0)
                <tr><td colspan="3">Net pay for the month</td><td class="num">{{ $money($f['net']) }}</td></tr>
                <tr><td colspan="3" class="semi">{{ $left > 0 ? 'Balance to be paid' : 'Paid over the net pay' }}</td><td class="num semi">{{ $money(abs($left)) }}</td></tr>
            @endif
        </table>
    @endif

    <div class="note">Slip No. {{ $number }}. This is a computer-generated salary slip and does not need a signature.</div>
</body>
</html>
