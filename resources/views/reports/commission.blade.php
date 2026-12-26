@use('App\Payments\RevenueLedger')
@use('App\Reports\Pdf')
@extends('reports.layout')
@section('title', 'Platform commission')
@section('content')
    <h2>By event</h2>
    <table>
        <thead><tr>
            <th style="width: 22%">Event</th><th style="width: 14%">Organizer</th><th class="right">Payments</th><th class="right">Collected</th><th class="right">Commission</th>
            <th class="right">Refunded</th><th class="right">Refund in progress</th><th class="right">Refund rounding</th><th class="right">Held by platform</th><th class="right">Organizer earnings</th>
        </tr></thead>
        <tbody>
        @foreach($events as $row)
            @php($money = RevenueLedger::castTotals($row))
            <tr>
                <td>{{ $row->event_title }}</td>
                <td>{{ $row->organizer_name }}</td>
                @include('reports.organizer-amounts')
            </tr>
        @endforeach
        @php($money = $totals)
        <tr class="total"><td colspan="2">Total</td>@include('reports.organizer-amounts')</tr>
        </tbody>
    </table>
    @if($eventCount > Pdf::MAX_ROWS)<p>The latest {{ Pdf::MAX_ROWS }} of {{ $eventCount }} events are listed. The total covers all of them; download the CSV for every event.</p>@endif
@endsection
