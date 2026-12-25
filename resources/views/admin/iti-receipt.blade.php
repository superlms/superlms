<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ITI Fee Receipt — {{ $payment->receipt_number }}</title>
    @include('admin.partials.receipt-style')
</head>
<body>
@php
    $yearName = fn ($y) => \App\Models\Admin\Iti\ItiStudent::YEARS[$y] ?? 'Year ' . $y;
    $owed     = array_sum(array_column($years, 'fee'));
    $paidAll  = (float) $paidThrough->sum();
@endphp
<div class="sheet">
    <div class="masthead">
        @if ($iti?->logo)<img src="{{ $iti->logo }}" class="logo" alt="">@endif
        <div class="school">{{ $iti?->name ?? $org->name }}</div>
        @if ($iti?->code)<div class="addr">ITI Code: {{ $iti->code }}</div>@endif
        @if ($org->address)<div class="addr">{{ $org->address }}</div>@endif
        @if ($org->mobile_number)<div class="contact">{{ $org->mobile_number }}</div>@endif
    </div>

    <div class="sec">Student</div>
    <table class="kv">
        <tr><td class="k">Name</td><td class="v">{{ $student->name }}</td><td class="k">Trade</td><td class="v">{{ $student->trade?->name ?? '—' }}</td></tr>
        <tr><td class="k">Father</td><td class="v">{{ $student->father_name }}</td><td class="k">Fee Of</td><td class="v">{{ $yearName($payment->year) }}</td></tr>
        <tr><td class="k">Mother</td><td class="v">{{ $student->mother_name }}</td><td class="k">Reg. No.</td><td class="v">{{ $student->registration_no ?: '—' }}</td></tr>
        <tr><td class="k">Phone</td><td class="v">{{ $student->mobile ?: '—' }}</td><td class="k">PNR No.</td><td class="v">{{ $student->pnr_no ?: '—' }}</td></tr>
        @include('admin.partials.receipt-submitted')
    </table>

    <div class="sec">This Payment</div>
    <div class="payinfo">
        <div class="cell"><div class="lbl">Date</div><div class="val">{{ $payment->payment_date->format('d M Y') }}</div></div>
        <div class="cell"><div class="lbl">Mode</div><div class="val">{{ $payment->modeLabel() }}</div></div>
        <div class="cell"><div class="lbl">Collected By</div><div class="val">{{ $payment->submitted_by ?: '—' }}</div></div>
    </div>
    @if ($payment->remark)<div class="remark-line"><strong>Remark —</strong> {{ $payment->remark }}</div>@endif
    <div class="payamt">
        <div class="payamt-row">
            <span class="chip">{{ $yearName($payment->year) }} Fee</span>
            <span class="grand">₹{{ number_format((float) $payment->amount, 2) }}</span>
        </div>
        <div class="words"><span class="words-lbl">Amount in Words</span>{{ \App\Support\NumberToWords::rupees((float) $payment->amount) }}</div>
    </div>

    {{-- As it stood with this receipt: paid up to and with it. --}}
    <div class="sec">Fee</div>
    <table class="dt">
        <thead><tr><th>Year</th><th class="num">Fee</th><th class="num">Paid</th><th class="num">Balance</th></tr></thead>
        <tbody>
            @foreach ($years as $y => $row)
                @php $got = (float) ($paidThrough[$y] ?? 0); @endphp
                <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['fee'], 2) }}</td><td class="num">{{ number_format($got, 2) }}</td><td class="num">{{ number_format(max(0, $row['fee'] - $got), 2) }}</td></tr>
            @endforeach
            <tr class="sum"><td>Total</td><td class="num">{{ number_format($owed, 2) }}</td><td class="num">{{ number_format($paidAll, 2) }}</td><td class="num">{{ number_format(max(0, $owed - $paidAll), 2) }}</td></tr>
        </tbody>
    </table>

    <div class="foot">
        <p class="note">All amounts in INR. Fees once paid are not refundable. This is a computer-generated receipt and is valid without a physical signature.</p>
        <div class="sign"><div class="line"></div><div class="role">Authorised Signatory</div></div>
    </div>
    <div class="foot-num">Receipt No. {{ $payment->receipt_number }}</div>
</div>
<div class="toolbar"><button onclick="window.print()">Print / Save as PDF</button></div>
</body>
</html>
