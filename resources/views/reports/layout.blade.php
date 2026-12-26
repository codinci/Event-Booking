<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Gather · @yield('title')</title>
    <style>
        @page { margin: 32pt; }
        body { margin: 0; color: #2d211c; font: 8.5pt/1.4 "DejaVu Sans", sans-serif; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 4pt 5pt; text-align: left; vertical-align: top; border-bottom: 1pt solid #eadfd4; word-wrap: break-word; }
        th { font-size: 7pt; color: #80503d; text-transform: uppercase; }
        .right { text-align: right; white-space: nowrap; }
        th.right { white-space: normal; }
        .head td { border: 0; padding: 0; }
        .head { border-top: 5pt solid #e9784f; }
        .brand { padding-top: 10pt !important; font-size: 16pt; font-weight: bold; }
        .sun { color: #d9653d; }
        .tag { padding-top: 14pt !important; color: #76432f; font-weight: bold; }
        h1 { margin: 12pt 0 2pt; font-size: 14pt; }
        h2 { margin: 18pt 0 5pt; font-size: 11pt; }
        .muted { color: #705e55; }
        .summary { margin-top: 10pt; background: #fff2e8; }
        .total td { font-weight: bold; background: #fffaf5; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
<table class="head">
    <tr>
        <td class="brand"><span class="sun">&#9788;</span> Gather</td>
        <td class="right tag">Sandbox</td>
    </tr>
</table>
<h1>@yield('title')</h1>
<div class="muted">{{ $period }} · Generated {{ now()->format('j M Y H:i') }} UTC · Amounts in KES</div>
@yield('content')
<p class="muted">
    Covers payments received in this period, shown with their refund status at the time this was generated.
    Sandbox transactions only. No real money was transferred.
</p>
</body>
</html>
