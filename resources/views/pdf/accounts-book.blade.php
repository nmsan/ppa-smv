@php
    /** @var \App\Accounts\UseCases\Responses\BookDocument $b */
    $rs = fn (int $cents) => number_format($cents / 100, 2);
@endphp
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $b->title }}: {{ $b->subtitle }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1c1917; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        .muted { color: #57534e; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { padding: 4px 5px; border-bottom: 1px solid #e7e5e4; text-align: left; vertical-align: top; }
        th { font-size: 9px; color: #57534e; font-weight: bold; }
        td.n, th.n { text-align: right; white-space: nowrap; }
        tr.bd td { font-style: italic; }
        tr.total td { font-weight: bold; border-top: 1.5px solid #1c1917; }
        .foot { margin-top: 22px; font-size: 8px; color: #78716c; }
    </style>
</head>
<body>
    <p class="muted">Past Pupils' Association, Senanayake Central College, Madampe</p>
    <h1>{{ $b->title }}</h1>
    <p class="muted">{{ $b->subtitle }} · amounts in rupees</p>

    <table>
        <thead>
            <tr><th>Date</th><th>No.</th><th>Description</th><th class="n">{{ $b->inLabel }}</th><th class="n">{{ $b->outLabel }}</th><th class="n">Balance</th></tr>
        </thead>
        <tbody>
            <tr class="bd"><td></td><td></td><td>Balance b/d</td><td></td><td></td><td class="n">{{ $rs($b->broughtDownCents) }}</td></tr>
            @forelse ($b->rows as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td>{{ $row['number'] }}</td>
                    <td>{{ $row['description'] }}</td>
                    <td class="n">{{ $row['in_cents'] > 0 ? $rs($row['in_cents']) : '' }}</td>
                    <td class="n">{{ $row['out_cents'] > 0 ? $rs($row['out_cents']) : '' }}</td>
                    <td class="n">{{ $rs($row['balance_cents']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">Nothing entered.</td></tr>
            @endforelse
            <tr class="total"><td></td><td></td><td>Totals</td><td class="n">{{ $rs($b->totalInCents) }}</td><td class="n">{{ $rs($b->totalOutCents) }}</td><td></td></tr>
            <tr class="bd"><td></td><td></td><td>Balance c/d</td><td></td><td></td><td class="n">{{ $rs($b->carriedDownCents) }}</td></tr>
        </tbody>
    </table>

    <p class="foot">Prepared by {{ $b->preparedBy }} on {{ $b->preparedAt }} from the association's books.</p>
</body>
</html>
