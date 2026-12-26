<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Gather tickets · {{ $booking->reference }}</title>
    <style>
        @page { margin: 24pt; }
        body { margin: 0; color: #2d211c; font: 10pt/1.45 "DejaVu Sans", sans-serif; }
        .ticket { border: 1pt solid #eadfd4; border-top: 5pt solid #e9784f; page-break-inside: avoid; }
        .next { page-break-before: always; }
        .section { padding: 12pt 20pt; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td { padding: 0; vertical-align: middle; word-wrap: break-word; }
        .right { text-align: right; }
        .brand { font-size: 17pt; font-weight: bold; letter-spacing: -0.7pt; }
        .sun { color: #d9653d; font-size: 21pt; }
        .tag { background: #f4ebe3; padding: 4pt 8pt; border-radius: 8pt; color: #76432f; font-size: 9pt; font-weight: bold; }
        .summary { background: #fff2e8; border-left: 3pt solid #e9784f; }
        h1 { margin: 0 0 3pt; font-size: 15pt; line-height: 1.3; }
        .label { font-size: 8pt; font-weight: bold; color: #80503d; letter-spacing: 1pt; text-transform: uppercase; }
        .muted { color: #705e55; font-size: 9pt; }
        .qr { text-align: center; }
        .qr img { width: 190pt; height: 190pt; }
        .code { font-family: "DejaVu Sans Mono", monospace; font-size: 14pt; font-weight: bold; letter-spacing: 1.5pt; }
        .foot { border-top: 1pt dashed #d6b6a7; background: #fffaf5; }
    </style>
</head>
<body>
@foreach($tickets as $ticket)
<div class="ticket {{ $loop->first ? '' : 'next' }}">
    <div class="section">
        <table role="presentation">
            <tr>
                <td class="brand"><span class="sun">&#9788;</span> Gather</td>
                <td class="right"><span class="tag">Sandbox ticket</span></td>
            </tr>
        </table>
    </div>
    <div class="section summary">
        <h1>{{ $booking->event->title }}</h1>
        <div>{{ $booking->event->starts_at->setTimezone('Africa/Nairobi')->format('l, j F Y · H:i') }} EAT</div>
        <div class="muted">{{ collect([$booking->event->venue, $booking->event->location])->filter()->implode(' · ') }}</div>
    </div>
    <div class="section">
        <table role="presentation">
            <tr>
                <td><div class="label">Admits one</div><strong>{{ $ticket['type'] }}</strong></td>
                <td class="right"><div class="label">Ticket</div>{{ $ticket['sequence'] }} of {{ $ticket['quantity'] }}</td>
            </tr>
        </table>
    </div>
    <div class="section qr">
        <img src="{{ $ticket['qr'] }}" alt="Ticket QR code">
        <div class="code">{{ $ticket['code'] }}</div>
        <div class="muted">Show this at the entrance. If it won't scan, read out the code.</div>
    </div>
    <div class="section foot muted">
        Booking {{ $booking->reference }}. Works once. Anyone with this page can use the ticket, so keep it private.
    </div>
</div>
@endforeach
</body>
</html>
