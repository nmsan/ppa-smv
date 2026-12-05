@php /** @var \App\Events\UseCases\Responses\RunSheetDocument $r */ @endphp
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $r->event }}: run sheet</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1c1917; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        h2 { font-size: 13px; margin: 20px 0 6px; }
        .muted { color: #57534e; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 6px; border-bottom: 1px solid #e7e5e4; text-align: left; vertical-align: top; }
        th { font-size: 10px; color: #57534e; }
        td.time { width: 80px; font-weight: bold; white-space: nowrap; }
        td.lead { width: 160px; }
        .notes { color: #57534e; margin-top: 2px; }
        .tick { width: 18px; }
        .box { display: inline-block; width: 10px; height: 10px; border: 1px solid #57534e; }
        .foot { margin-top: 26px; font-size: 9px; color: #78716c; }
    </style>
</head>
<body>
    <p class="muted">Past Pupils' Association, Senanayake Central College, Madampe</p>
    <h1>{{ $r->event }}: run sheet</h1>
    <p class="muted">{{ $r->date }}@if ($r->venue) · {{ $r->venue }}@endif</p>

    <table>
        <thead><tr><th class="tick"></th><th>Time</th><th>What happens</th><th>Who</th></tr></thead>
        <tbody>
            @forelse ($r->items as $item)
                <tr>
                    <td class="tick"><span class="box"></span></td>
                    <td class="time">{{ $item['starts_at'] }}@if ($item['ends_at'])–{{ $item['ends_at'] }}@endif</td>
                    <td>
                        {{ $item['title'] }}
                        @if ($item['notes'])<div class="notes">{{ $item['notes'] }}</div>@endif
                    </td>
                    <td class="lead">
                        {{ $item['lead'] ?? '' }}
                        @if ($item['phone'])<div class="notes">{{ $item['phone'] }}</div>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">Nothing on the run sheet yet.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if (count($r->committee) > 0)
        <h2>Committee</h2>
        <table>
            <tbody>
                @foreach ($r->committee as $person)
                    <tr>
                        <td>{{ $person['name'] }}</td>
                        <td class="muted">{{ $person['responsibility'] ?? '' }}</td>
                        <td>{{ $person['phone'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="foot">Printed {{ $r->printedAt }}. For the committee only: it has phone numbers on it.</p>
</body>
</html>
