@use('App\Reports\Money')
<td class="right">{{ number_format($money['payments']) }}</td>
<td class="right">{{ Money::format($money['gross']) }}</td>
<td class="right">{{ Money::format($money['platform_fee']) }}</td>
<td class="right">{{ Money::format($money['refunded']) }}</td>
<td class="right">{{ Money::format($money['refund_pending']) }}</td>
<td class="right">{{ Money::format($money['rounding']) }}</td>
<td class="right">{{ Money::format($money['retained'] + $money['held']) }}</td>
<td class="right">{{ Money::format($money['organizer']) }}</td>
