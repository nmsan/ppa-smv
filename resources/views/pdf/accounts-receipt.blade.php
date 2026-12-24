@php
    /** @var \App\Accounts\UseCases\Responses\ReceiptDocument $r */
    $rs = fn (int $cents) => \App\Foundation\Entities\Money::fromCents($cents)->format();
@endphp
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>Receipt {{ $r->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1c1917; }
        h1 { font-size: 17px; margin: 0; }
        .muted { color: #57534e; }
        .head { width: 100%; }
        .head td { vertical-align: top; }
        .no { text-align: right; font-size: 13px; font-weight: bold; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 12px; }
        table.lines td { padding: 4px 5px; border-bottom: 1px solid #e7e5e4; }
        td.n { text-align: right; white-space: nowrap; }
        tr.total td { font-weight: bold; border-top: 1.5px solid #1c1917; }
        .words { margin-top: 8px; font-style: italic; }
        .sign { margin-top: 34px; width: 40%; border-top: 1px solid #1c1917; padding-top: 3px; font-size: 9px; }
        .cancelled { position: absolute; top: 40%; left: 15%; font-size: 60px; color: #dc2626; opacity: .25; transform: rotate(-20deg); }
    </style>
</head>
<body>
    @if ($r->reversed)<div class="cancelled">CANCELLED</div>@endif
    <table class="head">
        <tr>
            <td>
                <p class="muted" style="margin:0">Past Pupils' Association</p>
                <h1>Senanayake Central College, Madampe</h1>
                <p class="muted" style="margin:2px 0 0">Official receipt</p>
            </td>
            <td class="no">{{ $r->number }}<br><span class="muted" style="font-size:10px;font-weight:normal">{{ $r->date }}</span></td>
        </tr>
    </table>

    <p>Received from <strong>{{ $r->receivedFrom }}</strong> the sum of <strong>{{ $rs($r->totalCents) }}</strong>, for {{ $r->description }}.</p>

    <table class="lines">
        @foreach ($r->lines as $line)
            <tr><td>{{ $line['what'] }}</td><td class="n">{{ $rs($line['amount_cents']) }}</td></tr>
        @endforeach
        <tr class="total"><td>Total</td><td class="n">{{ $rs($r->totalCents) }}</td></tr>
    </table>
    <p class="words">{{ $r->amountInWords }}</p>
    <p class="muted">Received into {{ $r->receivedInto }}@if ($r->reference) · ref. {{ $r->reference }}@endif @if ($r->paperReceiptNumber) · paper receipt {{ $r->paperReceiptNumber }}@endif</p>

    <div class="sign">{{ $r->issuedBy }}, for the Treasurer</div>
</body>
</html>
