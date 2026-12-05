@php
    /** @var \App\Events\UseCases\Responses\StatementDocument $s */
    $rs = fn (int $cents) => \App\Foundation\Entities\Money::fromCents($cents)->format();
    $st = $s->statement;
@endphp
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $s->event }}: statement</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1c1917; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        h2 { font-size: 13px; margin: 18px 0 6px; }
        .muted { color: #57534e; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 5px 6px; border-bottom: 1px solid #e7e5e4; text-align: left; }
        th { font-size: 10px; color: #57534e; font-weight: bold; }
        td.n, th.n { text-align: right; }
        tr.total td { font-weight: bold; border-top: 1.5px solid #1c1917; }
        .result { margin-top: 14px; padding: 10px; border: 1.5px solid #1c1917; }
        .result strong { font-size: 15px; }
        .foot { margin-top: 26px; font-size: 9px; color: #78716c; }
    </style>
</head>
<body>
    <p class="muted">Past Pupils' Association, Senanayake Central College, Madampe</p>
    <h1>{{ $s->event }}: statement</h1>
    <p class="muted">{{ $s->when }}@if ($s->venue), {{ $s->venue }}@endif · {{ $s->status }} · {{ $s->people }} people, {{ $s->admitted }} came</p>

    @foreach (['income' => 'Income', 'expenses' => 'Expenses'] as $side => $title)
        <h2>{{ $title }}</h2>
        <table>
            <thead><tr><th>Category</th><th class="n">Budget</th><th class="n">Actual</th><th class="n">Difference</th></tr></thead>
            <tbody>
                @forelse ($st[$side]['rows'] as $row)
                    <tr>
                        <td>{{ $row['label'] }}@if (($row['unverified_cents'] ?? 0) > 0) <span class="muted">({{ $rs($row['unverified_cents']) }} not verified)</span>@endif</td>
                        <td class="n">{{ $rs($row['budget_cents']) }}</td>
                        <td class="n">{{ $rs($row['actual_cents']) }}</td>
                        <td class="n">{{ $rs($row['actual_cents'] - $row['budget_cents']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">None</td></tr>
                @endforelse
                <tr class="total">
                    <td>Total {{ strtolower($title) }}</td>
                    <td class="n">{{ $rs($st[$side]['budget_cents']) }}</td>
                    <td class="n">{{ $rs($st[$side]['actual_cents']) }}</td>
                    <td class="n">{{ $rs($st[$side]['actual_cents'] - $st[$side]['budget_cents']) }}</td>
                </tr>
            </tbody>
        </table>
    @endforeach

    <div class="result">
        {{ $st['result']['actual_cents'] >= 0 ? 'Surplus' : 'Deficit' }}:
        <strong>{{ $rs(abs($st['result']['actual_cents'])) }}</strong>
        <span class="muted">(budgeted {{ $rs($st['result']['budget_cents']) }})</span>
        @if ($st['outstanding_cents'] > 0)
            <br><span class="muted">Still to come in: {{ $rs($st['outstanding_cents']) }} (online orders {{ $rs($st['outstanding']['orders_cents']) }}, sponsorship pledges {{ $rs($st['outstanding']['pledges_cents']) }})</span>
        @endif
        @if ($st['expenses']['unverified_cents'] > 0)
            <br><span class="muted">{{ $rs($st['expenses']['unverified_cents']) }} of the expenses are not verified yet.</span>
        @endif
    </div>

    @if ($s->support['pledged_cents'] > 0 || $s->support['sponsorship_cents'] > 0 || $s->support['donation_cents'] > 0)
        <h2>Sponsorship and donations</h2>
        <table>
            <tbody>
                <tr><td>Sponsorship pledged</td><td class="n">{{ $rs($s->support['pledged_cents']) }}</td></tr>
                <tr><td>Sponsorship received ({{ $s->support['sponsors'] }} sponsors)</td><td class="n">{{ $rs($s->support['sponsorship_cents']) }}</td></tr>
                <tr><td>Pledged but not yet received</td><td class="n">{{ $rs($s->support['owed_cents']) }}</td></tr>
                <tr><td>Donations ({{ $s->support['donors'] }} donors)</td><td class="n">{{ $rs($s->support['donation_cents']) }}</td></tr>
                @if ($s->support['benefits'] > 0)
                    <tr><td>Sponsor benefits given</td><td class="n">{{ $s->support['benefits_given'] }} of {{ $s->support['benefits'] }}</td></tr>
                @endif
            </tbody>
        </table>
    @endif

    <p class="foot">Prepared by {{ $s->preparedBy }} on {{ $s->preparedAt }} from the records in the members' platform.</p>
</body>
</html>
