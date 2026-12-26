{{-- Payroll's salary slip (App\Support\StaffPayroll::slip), one A4 page: the
     company, the employee's details, the month's days, earnings beside
     deductions, the net pay in figures and words, and how it was paid. --}}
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
        $days = ['Days in Month' => $f['days'], 'Present' => $f['present'], 'Half Days' => $f['half'], 'Absent' => $f['absent'],
                 'Paid Leave' => $f['paid_leave'] + $f['leave'], 'Loss of Pay' => \App\Support\StaffPayroll::days($f['cut_days']), 'Paid Days' => \App\Support\StaffPayroll::days($f['paid_days'])];
    @endphp
    <style>
        {!! $fontCss ?? '' !!}
        @page { margin: 30pt 32pt; }
        * { box-sizing: border-box; }
        body { font-family: 'Poppins', 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: #1f2d2a; line-height: 1.25; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: middle; text-align: left; font-weight: normal; }
        .semi { font-family: 'Poppins SemiBold', 'Poppins', 'DejaVu Sans', sans-serif; }
        .bold { font-family: 'Poppins Bold', 'Poppins', 'DejaVu Sans', sans-serif; }
        .num { text-align: right; white-space: nowrap; }
        .k { color: #66756f; }

        .head .logo { width: 48pt; } .head img { height: 38pt; }
        .head .name { font-size: 15pt; line-height: 1.05; }
        .head .small { font-size: 7.3pt; color: #55645f; }
        .rule { height: 2pt; background: #0f766e; margin: 10pt 0 0; }
        .title { text-align: center; font-size: 11pt; color: #0f766e; padding: 9pt 0; }

        .box { border: 0.7pt solid #b9c7c3; }
        .who td { padding: 5pt 9pt; border-bottom: 0.5pt solid #e1e8e6; width: 32%; }
        .who td.k { width: 18%; } .who tr.last td { border-bottom: 0; }

        .days { margin-top: 10pt; } .days td { text-align: center; padding: 5pt 3pt; border: 0.5pt solid #d5dedb; width: 14.28%; }
        .days .k { font-size: 7pt; } .days .v { font-size: 10pt; }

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
                <div class="name bold">{{ $platform['company'] ?: $platform['name'] }}</div>
                <div class="small">{{ $platform['address'] }}</div>
                <div class="small">{{ implode('  |  ', array_filter([$platform['email'], $platform['mobile'], $platform['website'], $platform['cin'] !== '' ? 'CIN ' . $platform['cin'] : ''])) }}</div>
            </td>
        </tr>
    </table>
    <div class="rule"></div>
    <div class="title semi">Salary Slip for {{ $month->format('F Y') }}</div>

    <table class="box who">
        @foreach ($who as $row)
            <tr class="{{ $loop->last ? 'last' : '' }}">
                <td class="k">{{ $row[0] }}</td><td class="semi">{{ $row[1] !== '' ? $row[1] : '-' }}</td>
                <td class="k">{{ $row[2] }}</td><td class="semi">{{ $row[3] !== '' ? $row[3] : '-' }}</td>
            </tr>
        @endforeach
    </table>

    <table class="days"><tr>
        @foreach ($days as $label => $value)<td><div class="k">{{ $label }}</div><div class="v semi">{{ $value }}</div></td>@endforeach
    </tr></table>

    <table class="box pay">
        <tr><th class="semi">Earnings</th><th class="semi num">Amount (Rs.)</th><th class="semi mid">Deductions</th><th class="semi num">Amount (Rs.)</th></tr>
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

    <table class="net"><tr>
        <td><div class="k">Net Pay (Gross Earnings - Total Deductions)</div><div class="semi">{{ \App\Support\NumberToWords::rupees((float) $f['net']) }}</div></td>
        <td class="num amount bold">Rs. {{ $money($f['net']) }}</td>
    </tr></table>

    @if ($payments->isNotEmpty())
        <table class="paid">
            <tr><th class="semi">Paid On</th><th class="semi">Paid Through</th><th class="semi">Reference</th><th class="semi num">Amount (Rs.)</th></tr>
            @foreach ($payments as $p)
                <tr><td>{{ $p->payment_date?->format('d M Y') ?? '-' }}</td><td>{{ $modes[$p->payment_mode] ?? ucfirst((string) $p->payment_mode) }}</td><td>{{ $p->transaction_id ?: ($p->receipt_number ?: '-') }}</td><td class="num">{{ $money($p->amount) }}</td></tr>
            @endforeach
            @if ($left > 0)<tr><td colspan="3" class="semi">Balance to be paid</td><td class="num semi">{{ $money($left) }}</td></tr>@endif
        </table>
    @endif

    <div class="note">Slip No. {{ $number }}. This is a computer-generated salary slip and does not need a signature.</div>
</body>
</html>
