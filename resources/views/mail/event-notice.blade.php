<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $notice->subject }}</title>
</head>
<body style="margin:0;padding:0;background:#f5f5f4;font-family:Arial,Helvetica,sans-serif;color:#1c1917;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f5f4;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden;">
                <tr>
                    <td style="background:#4a0e17;padding:24px;">
                        <p style="margin:0;color:#f0d27a;font-size:13px;">Past Pupils' Association · Senanayake Central College, Madampe</p>
                        <h1 style="margin:8px 0 0;color:#ffffff;font-family:Georgia,serif;font-size:24px;">{{ $notice->eventName }}</h1>
                        <p style="margin:6px 0 0;color:#f0d27a;font-size:14px;">
                            {{ $notice->startsAt->format('l j F Y, g:i a') }}@if ($notice->venue) · {{ $notice->venue }}@endif
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px;font-size:15px;line-height:1.5;">
                        <p style="margin:0 0 12px;">Dear {{ $notice->name }},</p>
                        @foreach ($notice->paragraphs as $paragraph)
                            <p style="margin:0 0 12px;">{{ $paragraph }}</p>
                        @endforeach
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
