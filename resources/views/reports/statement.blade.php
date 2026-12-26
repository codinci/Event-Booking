@use('App\Payments\RevenueLedger')
@use('App\Reports\Money')
@use('App\Reports\Pdf')
@use('Carbon\CarbonImmutable')
@extends('reports.layout')
@section('title', 'Organizer statement')
@section('content')
    <div>{{ $organizer->name }}</div>

    <h2>Wallet when generated</h2>
    <table class="summary">
        <tr><th class="right">Available</th><th class="right">Pending</th><th class="right">Being paid out</th><th class="right">Withdrawn</th><th class="right">Shortfall</th></tr>
        <tr>
            <td class="right">{{ Money::format($balance['available']) }}</td>
            <td class="right">{{ Money::format($balance['pending']) }}</td>
            <td class="right">{{ Money::format($balance['reserved']) }}</td>
            <td class="right">{{ Money::format($balance['withdrawn']) }}</td>
            <td class="right">{{ Money::format($balance['shortfall']) }}</td>
        </tr>
    </table>

    <h2>Revenue by event</h2>
    <table>
        <thead><tr>
            <th style="width: 26%">Event</th><th class="right">Payments</th><th class="right">Paid by customers</th><th class="right">Platform fee</th>
            <th class="right">Refunded</th><th class="right">Refund in progress</th><th class="right">Refund rounding</th><th class="right">Held by platform</th><th class="right">Your earnings</th>
        </tr></thead>
        <tbody>
        @foreach($events as $row)
            @php($money = RevenueLedger::castTotals($row))
            <tr>
                <td>{{ $row->event_title }}</td>
                @include('reports.organizer-amounts')
            </tr>
        @endforeach
        @php($money = $totals)
        <tr class="total"><td>Total</td>@include('reports.organizer-amounts')</tr>
        </tbody>
    </table>
    @if($eventCount > Pdf::MAX_ROWS)<p>The latest {{ Pdf::MAX_ROWS }} of {{ $eventCount }} events are listed. The total covers all of them.</p>@endif

    <h2>Payments</h2>
    <table>
        <thead><tr><th>Date</th><th style="width: 34%">Event</th><th>Booking</th><th>Status</th><th class="right">Paid by customer</th><th class="right">Platform fee</th><th class="right">Your earnings</th></tr></thead>
        <tbody>
        @forelse($lines as $line)
            @php($money = RevenueLedger::breakdown($line))
            <tr>
                <td>{{ CarbonImmutable::parse($line->paid_at)->format('j M Y') }}</td>
                <td>{{ $line->event_title }}</td>
                <td>{{ $line->booking_reference }}</td>
                <td>{{ $states[$line->state] }}</td>
                <td class="right">{{ Money::format($money['gross']) }}</td>
                <td class="right">{{ Money::format($money['platform_fee']) }}</td>
                <td class="right">{{ Money::format($money['organizer']) }}</td>
            </tr>
        @empty
            <tr><td colspan="7">No payments in this period.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if($lineCount > Pdf::MAX_ROWS)<p>The latest {{ Pdf::MAX_ROWS }} of {{ $lineCount }} payments are listed. Download the CSV for all of them.</p>@endif

    <h2>Withdrawals</h2>
    <table>
        <thead><tr><th>Date</th><th>Reference</th><th>Paid to</th><th>Status</th><th class="right">Amount</th></tr></thead>
        <tbody>
        @forelse($withdrawals as $withdrawal)
            <tr>
                <td>{{ $withdrawal['date']->format('j M Y') }}</td>
                <td>{{ $withdrawal['number'] }}</td>
                <td>{{ $withdrawal['phone'] }}</td>
                <td>{{ $withdrawal['status'] }}</td>
                <td class="right">{{ Money::format($withdrawal['amount']) }}</td>
            </tr>
        @empty
            <tr><td colspan="5">No withdrawals in this period.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if($withdrawalCount > Pdf::MAX_ROWS)<p>The latest {{ Pdf::MAX_ROWS }} of {{ $withdrawalCount }} withdrawals are listed. Download the CSV for all of them.</p>@endif
@endsection
