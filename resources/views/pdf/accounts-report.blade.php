@php
    /** @var string $title */
    /** @var list<\App\Accounts\UseCases\Responses\Report> $reports */
    use App\Accounts\UseCases\Responses\ReportTable;
    $rs = fn (int $cents) => $cents < 0 ? '('.number_format(-$cents / 100, 2).')' : number_format($cents / 100, 2);
    $show = function ($value, string $kind) use ($rs): string {
        if ($value === null) {
            return '';
        }
        return match ($kind) {
            ReportTable::MONEY => $rs((int) $value),
            ReportTable::DATE => \Carbon\CarbonImmutable::parse((string) $value)->format('j M Y'),
            default => (string) $value,
        };
    };
@endphp
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #1c1917; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        h2 { font-size: 11px; margin: 14px 0 0; }
        .muted { color: #57534e; }
        .report + .report { page-break-before: always; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { padding: 3px 5px; border-bottom: 1px solid #e7e5e4; text-align: left; vertical-align: top; }
        th { font-size: 8.5px; color: #57534e; font-weight: bold; }
        td.n, th.n { text-align: right; white-space: nowrap; }
        tr.heading td { font-weight: bold; padding-top: 8px; border-bottom: none; }
        tr.detail td { font-style: italic; color: #57534e; }
        tr.detail td:first-child { padding-left: 16px; }
        tr.subtotal td { font-weight: bold; }
        tr.total td { font-weight: bold; border-top: 1.5px solid #1c1917; }
        ul.policies { list-style: none; padding: 0; }
        ul.policies li { margin-bottom: 6px; }
        .draft { color: #b91c1c; font-weight: bold; letter-spacing: 1px; }
        .foot { margin-top: 18px; font-size: 8px; color: #78716c; }
    </style>
</head>
<body>
@foreach ($reports as $report)
    <div class="report">
        <p class="muted">Past Pupils' Association, Senanayake Central College, Madampe</p>
        @if (str_starts_with($title, 'Draft'))
            <p class="draft">DRAFT: the year has not been closed</p>
        @endif
        <h1>{{ $report->title }}</h1>
        <p class="muted">{{ $report->period }} · amounts in rupees</p>

        @foreach ($report->tables as $table)
            @if ($table->heading !== null)
                <h2>{{ $table->heading }}</h2>
            @endif
            @if ($report->key === 'policies')
                <ul class="policies">
                    @foreach ($table->rows as $row)
                        <li><strong>{{ $row->cells[0] }}.</strong> {{ $row->cells[1] }}</li>
                    @endforeach
                </ul>
            @else
                <table>
                    <thead>
                        <tr>
                            @foreach ($table->columns as $column)
                                <th class="{{ $column['kind'] === ReportTable::MONEY ? 'n' : '' }}">{{ $column['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($table->rows as $row)
                            <tr class="{{ $row->style }}">
                                @foreach ($table->columns as $i => $column)
                                    <td class="{{ $column['kind'] === ReportTable::MONEY ? 'n' : '' }}">{{ $show($row->cells[$i] ?? null, $column['kind']) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        @if ($table->rows === [])
                            <tr><td colspan="{{ count($table->columns) }}" class="muted">Nothing to show.</td></tr>
                        @endif
                    </tbody>
                </table>
            @endif
        @endforeach

        @foreach ($report->notes as $note)
            <p class="foot">{{ $note }}</p>
        @endforeach
    </div>
@endforeach
<p class="foot">Printed {{ now()->format('j M Y, g:i a') }}. Amounts in brackets are negative.</p>
</body>
</html>
