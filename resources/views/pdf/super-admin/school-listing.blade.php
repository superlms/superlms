{{-- Super Admin → Listing → Export (App\Support\SchoolListingPdf): the listed
     schools on the Ledger statement's paper (pdf.super-admin.ledger-statement),
     lying down for its columns. Remark is left empty on purpose — it is written
     in by hand; a remark already saved shows under Status, as on the page. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>School Listing</title>
    @php
        $count = fn (string $status) => number_format($schools->where('status', $status)->count());
        $money = fn ($v) => number_format((float) $v);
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
        .stmt td { padding: 4.5pt 5pt; border: 0.5pt solid #b9c2c0; word-wrap: break-word; }
        .stmt tr { page-break-inside: avoid; }
        /* Room to write in, however long the other columns' words are. */
        .stmt .remark { width: 150pt; height: 1pt; }
        .stmt .small { font-size: 6.2pt; color: #555; }

        .end { text-align: center; margin: 11pt 0 7pt; letter-spacing: 0.5pt; }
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
                <div class="title">SCHOOL LISTING</div>
                <div class="period">{{ $generatedAt->format('d M Y') }}</div>
            </td>
        </tr>
    </table>
    <div class="rule"></div>

    <table class="details">
        <tr>
            <td>
                <table>
                    @foreach (['Company' => $platform['company'] ?: $platform['name'], 'Address' => $platform['address'], 'Email' => $platform['email'],
                               'Mobile' => $platform['mobile'], 'Website' => $platform['website']] as $label => $value)
                        @if ($value !== '')
                            <tr><td class="k">{{ $label }}</td><td class="{{ $loop->first ? 'semi' : '' }}">{{ $value }}</td></tr>
                        @endif
                    @endforeach
                </table>
            </td>
            <td class="right">
                <table>
                    @foreach (['List Date' => $generatedAt->format('d M Y, g:i A')] + ($filters ?: ['Schools Shown' => 'All schools'])
                              + ['Approved' => $count('approved'), 'Pending' => $count('pending'), 'Remarked' => $count('rejected'),
                                 'Total Schools' => number_format($schools->count())] as $label => $value)
                        <tr><td class="k">{{ $label }}</td><td class="{{ $loop->last ? 'semi' : '' }}">{{ $value }}</td></tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    <table class="stmt">
        <thead>
            <tr>
                <th style="width: 4%;">S.No</th>
                <th style="width: 18%;">School</th>
                <th style="width: 9%;">Location</th>
                <th style="width: 17%;">Contact</th>
                <th style="width: 8%;">Classes</th>
                <th class="num" style="width: 6%;">Students</th>
                <th class="num" style="width: 7%;">Avg Fee</th>
                <th style="width: 11%;">Status</th>
                <th style="width: 20%;">Remark</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($schools as $school)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>
                        <div class="semi">{{ $school->name }}</div>
                        @if ($school->email)<div class="small">{!! implode('<br>', array_map('e', mb_str_split($school->email, 40))) !!}</div>@endif
                    </td>
                    <td>{{ $school->location ?: '-' }}</td>
                    <td>
                        <div>{{ $school->mobile ?: '-' }}</div>
                        @if ($school->address)<div class="small">{{ $school->address }}</div>@endif
                    </td>
                    <td>{{ $school->classes ?: '-' }}</td>
                    <td class="num">{{ $school->no_of_students !== null ? $money($school->no_of_students) : '-' }}</td>
                    <td class="num">{{ $school->avg_fee !== null ? $money($school->avg_fee) : '-' }}</td>
                    <td>
                        @if ($school->status === 'approved')
                            <div>Approved</div>
                            @if ($school->payment_type)
                                <div class="small">{{ $school->payment_type_label }}@if ($school->payment_amount !== null) / {{ $money($school->payment_amount) }}@endif</div>
                            @endif
                        @elseif ($school->status === 'rejected')
                            <div>Remarked</div>
                            @if ($school->remark)<div class="small">{{ $school->remark }}</div>@endif
                        @else
                            <div>Pending</div>
                        @endif
                    </td>
                    <td><div class="remark"></div></td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align: center; padding: 16pt;">No schools to show.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="end semi">*** End of List ***</div>
</body>
</html>
