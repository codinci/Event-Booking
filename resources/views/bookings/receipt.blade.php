<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gather · {{ $attempt->receipt_number }}</title>
    <style>
        @page { margin: 24pt; }
        body { margin: 0; color: #2d211c; font: 10pt/1.45 "DejaVu Sans", sans-serif; }
        main { background: white; border: 1pt solid #eadfd4; border-top: 5pt solid #e9784f; }
        .section { padding: 16pt 20pt; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td, th { padding: 0; text-align: left; vertical-align: middle; overflow-wrap: anywhere; word-wrap: break-word; }
        .right { text-align: right; }
        .brand { font-size: 17pt; font-weight: bold; letter-spacing: -0.7pt; }
        .sun { color: #d9653d; font-size: 21pt; }
        .label, th { font-size: 8pt; font-weight: bold; color: #80503d; letter-spacing: 1pt; text-transform: uppercase; }
        .tag { background: #f4ebe3; padding: 4pt 8pt; border-radius: 8pt; color: #76432f; font-size: 9pt; font-weight: bold; }
        .summary { background: #fff2e8; border-left: 3pt solid #e9784f; }
        h1 { margin: 0; font-size: 12pt; font-weight: normal; color: #80412b; }
        .amount { font-weight: bold; font-size: 22pt; letter-spacing: -0.8pt; margin: 3pt 0; }
        .muted { color: #705e55; font-size: 9pt; }
        h2 { font-size: 14pt; line-height: 1.3; margin: 4pt 0; word-wrap: break-word; }
        .items { margin-top: 15pt; }
        .items td, .items th { padding: 6pt 0; border-bottom: 1pt solid #eadfd4; }
        .refs { border-top: 1pt dashed #d6b6a7; background: #fffaf5; page-break-inside: avoid; }
        .refs td { padding: 3pt 0; }
        .note { margin: 12pt 0 0; color: #80503d; font-size: 8.5pt; }
        @media screen {
            body { padding: 20px 12px; background: #fffaf5; font-family: system-ui, sans-serif; font-size: 15px; }
            main, nav { max-width: 560px; margin: auto; }
            main { border-radius: 16px; overflow: hidden; box-shadow: 0 10px 35px #7040250d; }
            nav { display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; }
            a { color: #8b4028; }
            button { background: #e9784f; border: 0; padding: 10px 14px; border-radius: 9px; color: #29150c; font-weight: bold; cursor: pointer; }
            button:hover { background: #d9653d; }
            .section { padding: 20px clamp(14px, 5vw, 30px); }
        }
        @media print { nav { display: none; } body { print-color-adjust: exact; } }
    </style>
</head>
<body>
@isset($backUrl)
    <nav>
        <a href="{{ $backUrl }}">&larr; Back to booking</a>
        <button type="button" onclick="window.print()">Print receipt</button>
    </nav>
@endisset
<main>
    <div class="section">
        <table role="presentation">
            <tr>
                <td class="brand"><span class="sun">&#9788;</span> Gather</td>
                <td class="right"><span class="tag">Sandbox</span></td>
            </tr>
        </table>
    </div>
    <div class="section summary">
        <h1>Payment receipt</h1>
        <div class="amount">{{ $attempt->currency }} {{ number_format($attempt->amount / 100, 2) }}</div>
        <div class="muted">&#10003; Paid via {{ $attempt->gateway === 'daraja' ? 'M-PESA' : 'simulated payment' }}</div>
    </div>
    <div class="section">
        <div class="label">Event</div>
        <h2>{{ $booking->event->title }}</h2>
        <div class="muted">{{ $booking->event->venue }}</div>
        <table class="items">
            <thead><tr>
                <th style="width: 48%">Ticket</th>
                <th class="right" style="width: 14%">Qty</th>
                <th class="right" style="width: 38%">Total ({{ $attempt->currency }})</th>
            </tr></thead>
            <tbody>
            @foreach($booking->items as $item)
                <tr>
                    <td>{{ $item->ticketType?->name ?? 'Admission' }}</td>
                    <td class="right">{{ $item->quantity }}</td>
                    <td class="right">{{ number_format((float) $item->total, 2) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="section refs">
        <table role="presentation">
            <tr><td class="muted" style="width: 36%">Receipt no.</td><td class="right">{{ $attempt->receipt_number }}</td></tr>
            <tr><td class="muted">Booking ref.</td><td class="right">{{ $booking->reference }}</td></tr>
        </table>
        <p class="note">Sandbox transaction only. No real money was transferred.</p>
    </div>
</main>
</body>
</html>
