<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $email->eventName }}</title>
</head>
<body style="margin:0;padding:0;background:#f5f5f4;font-family:Arial,Helvetica,sans-serif;color:#1c1917;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f5f4;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden;">
                <tr>
                    <td style="background:#4a0e17;padding:24px;">
                        <p style="margin:0;color:#f0d27a;font-size:13px;">Past Pupils' Association · Senanayake Central College, Madampe</p>
                        <h1 style="margin:8px 0 0;color:#ffffff;font-family:Georgia,serif;font-size:24px;">{{ $email->eventName }}</h1>
                        <p style="margin:6px 0 0;color:#f0d27a;font-size:14px;">
                            {{ $email->startsAt->format('l j F Y, g:i a') }}@if ($email->venue) · {{ $email->venue }}@endif
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px;font-size:15px;line-height:1.5;">
                        <p style="margin:0 0 12px;">Dear {{ $email->buyerName }},</p>
                        <p style="margin:0 0 16px;">
                            Thank you. Your {{ count($email->tickets) === 1 ? 'ticket is' : count($email->tickets).' tickets are' }} below and in the attached PDF.
                            Each person needs their own ticket: open a link and show its QR code at the entrance, or forward it on WhatsApp.
                        </p>
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #e7e5e4;">
                            @foreach ($email->tickets as $ticket)
                                <tr>
                                    <td style="padding:10px 0;border-bottom:1px solid #e7e5e4;font-family:'Courier New',monospace;font-weight:bold;">{{ $ticket->number }}</td>
                                    <td style="padding:10px 8px;border-bottom:1px solid #e7e5e4;">
                                        {{ $ticket->type }}@if ($ticket->of > 1) · {{ $ticket->place }} of {{ $ticket->of }}@endif
                                    </td>
                                    <td align="right" style="padding:10px 0;border-bottom:1px solid #e7e5e4;">
                                        <a href="{{ $ticket->url }}" style="color:#7a1a2a;font-weight:bold;">Open ticket</a>
                                    </td>
                                </tr>
                            @endforeach
                        </table>
                        @if ($email->orderUrl)
                            <p style="margin:16px 0 0;">You can also see all of them on <a href="{{ $email->orderUrl }}" style="color:#7a1a2a;">your order page</a>.</p>
                        @endif
                        <p style="margin:16px 0 0;font-size:13px;color:#57534e;">
                            Keep these links private: anyone with a link can use that ticket, and each ticket lets one person in once.
                        </p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
