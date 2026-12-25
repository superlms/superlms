{{-- Ledger → Export, the Super Admin's and a school's (App\Support\AccountStatement):
     the money as a bank prints an account statement — the platform's or the school's details beside the statement's, then a
     ruled line per transaction (narration, reference, debit, credit, running
     balance with Cr / Dr) and a summary. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Statement of Account</title>
    @php
        $money = fn ($v) => number_format((float) $v, 2);
        $side  = fn ($v) => $money(abs((float) $v)) . ((float) $v < 0 ? ' Dr' : ' Cr');
        $debits  = $rows->where('type', 'expense')->count();
        $credits = $rows->where('type', 'credit')->count();
        $first = $start ?? ($rows->first()['date'] ?? $generatedAt);
        $last  = $end && $end->lt($generatedAt) ? $end : $generatedAt;
        $last  = $last->lt($first) ? $first : $last;
    @endphp
    <style>
        {!! $fontCss ?? '' !!}
        @page { margin: 26pt 24pt 44pt 24pt; }
        * { box-sizing: border-box; }
        body { font-family: 'Poppins', 'DejaVu Sans', sans-serif; font-size: 7.5pt; color: #1a1a1a; line-height: 1.2; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; font-weight: normal; }
        .semi, th { font-family: 'Poppins SemiBold', 'Poppins', 'DejaVu Sans', sans-serif; }
        .num { text-align: right; white-space: nowrap; }

        .head td { vertical-align: middle; }
        .head .logo { width: 42pt; }
        .head img { height: 34pt; }
        .head .name { font-family: 'Poppins Bold', 'Poppins', sans-serif; font-size: 16pt; line-height: 1; }
        .head .company { font-size: 8pt; }
        .head .title { font-family: 'Poppins Bold', 'Poppins', sans-serif; font-size: 12pt; text-align: right; color: #0f766e; line-height: 1; }
        .head .period { text-align: right; font-size: 8pt; }
        .rule { height: 2pt; background: #0f766e; margin: 8pt 0 9pt; }

        .details { border: 0.7pt solid #9aa5a3; margin-bottom: 9pt; }
        .details > tbody > tr > td { width: 50%; padding: 6pt 8pt; }
        .details > tbody > tr > td.right { border-left: 0.7pt solid #9aa5a3; }
        .details table td { padding: 1.6pt 0; }
        .details .k { width: 78pt; color: #555; }

        .stmt th { background: #0f766e; color: #fff; padding: 5pt; border: 0.7pt solid #0f766e; font-size: 7.5pt; }
        .stmt th.num { text-align: right; }
        .stmt td { padding: 4.5pt 5pt; border: 0.5pt solid #b9c2c0; }
        .stmt tr { page-break-inside: avoid; }
        .stmt .small { font-size: 6.2pt; color: #555; }
        .stmt .band td { background: #eef5f4; font-family: 'Poppins SemiBold', 'Poppins', sans-serif; }

        .summary { margin-top: 11pt; page-break-inside: avoid; }
        .summary th { background: #eef5f4; padding: 4.5pt 5pt; border: 0.5pt solid #b9c2c0; text-align: right; font-size: 7pt; }
        .summary td { padding: 5pt; border: 0.5pt solid #b9c2c0; text-align: right; font-family: 'Poppins SemiBold', 'Poppins', sans-serif; }

        .end { text-align: center; margin: 11pt 0 7pt; letter-spacing: 0.5pt; }
        .note { font-size: 6.8pt; color: #444; line-height: 1.3; }
        .footer { position: fixed; bottom: -23pt; left: 0; right: 0; font-size: 7pt; color: #555; }
    </style>
</head>
<body>
    <div class="footer">{{ implode('  |  ', array_filter([$platform['name'], $platform['email'], $platform['website']])) }}</div>

    <table class="head">
        <tr>
            @if ($logoSrc)<td class="logo"><img src="{{ $logoSrc }}" alt=""></td>@endif
            <td>
                <div class="name">{{ $platform['name'] }}</div>
                @if ($platform['company'] !== '')<div class="company">{{ $platform['company'] }}</div>@endif
            </td>
            <td>
                <div class="title">STATEMENT OF ACCOUNT</div>
                <div class="period">{{ $first->format('d M Y') }} to {{ $last->format('d M Y') }}</div>
            </td>
        </tr>
    </table>
    <div class="rule"></div>

    <table class="details">
        <tr>
            <td>
                <table>
                    @foreach (['Account Name' => $platform['company'] ?: $platform['name'], 'Address' => $platform['address'], 'Email' => $platform['email'],
                               'Mobile' => $platform['mobile'], 'Website' => $platform['website'], 'GSTIN' => $platform['gstin'], 'CIN' => $platform['cin']] + ($platform['bank'] ?? []) as $label => $value)
                        @if ($value !== '')
                            <tr><td class="k">{{ $label }}</td><td class="{{ $loop->first ? 'semi' : '' }}">{{ $value }}</td></tr>
                        @endif
                    @endforeach
                </table>
            </td>
            <td class="right">
                <table>
                    @foreach (['Statement Date' => $generatedAt->format('d M Y, g:i A'),
                               'Statement Period' => $overall ? 'All transactions to date' : $start->format('d M Y') . ' to ' . $end->format('d M Y'),
                               'Currency' => 'INR (Indian Rupee)', 'Transactions' => $rows->count(),
                               'Opening Balance' => $side($opening), 'Closing Balance' => $side($closing)] as $label => $value)
                        <tr><td class="k">{{ $label }}</td><td class="{{ $loop->last ? 'semi' : '' }}">{{ $value }}</td></tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    <table class="stmt">
        <thead>
            <tr>
                <th style="width: 50pt;">Date</th>
                <th>Particulars</th>
                <th style="width: 78pt;">Ref. No.</th>
                <th class="num" style="width: 62pt;">Debit</th>
                <th class="num" style="width: 62pt;">Credit</th>
                <th class="num" style="width: 74pt;">Balance</th>
            </tr>
        </thead>
        <tbody>
            <tr class="band">
                <td>{{ $first->format('d M Y') }}</td>
                <td colspan="4">Opening Balance</td>
                <td class="num">{{ $side($opening) }}</td>
            </tr>
            @forelse ($rows as $row)
                @php
                    $in    = $row['type'] === 'credit';
                    $other = $in ? $row['from'] : $row['to'];
                    // The name on one line: smaller when long, and only past 5.6pt does it wrap.
                    $size  = min(7.5, max(5.6, round(150 / \App\Support\OneLine::em($other), 2)));
                @endphp
                <tr>
                    <td style="white-space: nowrap;">{{ $row['date']->format('d M Y') }}@if (!empty($row['time']))<div class="small">{{ $row['time'] }}</div>@endif</td>
                    <td>
                        <div class="semi" style="font-size: {{ $size }}pt;">{{ $other }}</div>
                        <div class="small">{{ implode(' / ', array_filter([$row['mode'] ?? null, str_replace(' · ', ' / ', $row['reason'])])) }}</div>
                    </td>
                    <td class="small">{{ $row['receipt'] ?: '-' }}</td>
                    <td class="num">{{ $in ? '' : $money($row['amount']) }}</td>
                    <td class="num">{{ $in ? $money($row['amount']) : '' }}</td>
                    <td class="num">{{ $side($row['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align: center; padding: 16pt;">No transactions in this period.</td></tr>
            @endforelse
            <tr class="band">
                <td>{{ $last->format('d M Y') }}</td>
                <td colspan="2">Closing Balance</td>
                <td class="num">{{ $money($totalExpense) }}</td>
                <td class="num">{{ $money($totalCredit) }}</td>
                <td class="num">{{ $side($closing) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="summary">
        <tr><th>Opening Balance</th><th>Debit Count</th><th>Total Debits</th><th>Credit Count</th><th>Total Credits</th><th>Closing Balance</th></tr>
        <tr>
            <td>{{ $side($opening) }}</td><td>{{ $debits }}</td><td>{{ $money($totalExpense) }}</td>
            <td>{{ $credits }}</td><td>{{ $money($totalCredit) }}</td><td>{{ $side($closing) }}</td>
        </tr>
    </table>

    <div class="end semi">*** End of Statement ***</div>
    <div class="note">
        Amounts are in Indian Rupees. Cr is a credit balance, Dr a debit balance. {{ $footNote }}
        This is a system-generated statement and does not require a signature.
    </div>
</body>
</html>
