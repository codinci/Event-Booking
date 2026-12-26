<?php

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRequest;
use App\Models\Withdrawal;
use App\Payments\LedgerFilter;
use App\Payments\OrganizerWallet;
use App\Payments\PhoneNumber;
use App\Payments\RevenueLedger;
use App\Reports\Csv;
use App\Reports\Money;
use App\Reports\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Revenue and statements for the signed-in organizer's own events. Late
 * payments were never sales and are refunded in full, so they are left out.
 */
class ReportController extends Controller
{
    public const STATES = [
        'earned' => 'Earned',
        'held' => 'Held',
        'refund_pending' => 'Refund in progress',
        'refunded' => 'Refunded',
        'refund_rejected' => 'Refund declined',
    ];

    public function __construct(private readonly RevenueLedger $ledger) {}

    public function index(ReportRequest $request): Response
    {
        $filter = $request->filter($request->user()->id);

        return Inertia::render('Organizer/Reports', [
            'filters' => $request->dates(),
            'totals' => $this->ledger->totals($filter, includeLate: false),
            'events' => $this->ledger->byEvent($filter, includeLate: false)->paginate(20)->withQueryString()
                ->through(fn (stdClass $row) => [
                    'id' => (int) $row->event_id,
                    'title' => $row->event_title,
                    'ends_at' => CarbonImmutable::parse($row->event_ends_at),
                    ...RevenueLedger::castTotals($row),
                ]),
        ]);
    }

    public function csv(ReportRequest $request): StreamedResponse
    {
        $filter = $request->filter($request->user()->id);

        $rows = (function () use ($filter) {
            foreach ($this->ledger->lines($filter, includeLate: false)->orderBy('id')->lazy() as $line) {
                $money = RevenueLedger::breakdown($line);

                yield [
                    'Payment', CarbonImmutable::parse($line->paid_at)->toDateTimeString(), $line->event_title, $line->booking_reference,
                    self::STATES[$line->state],
                    ...array_map(Money::decimal(...), [
                        $money['gross'], $money['platform_fee'], $money['refunded'], $money['refund_pending'],
                        $money['rounding'], $money['retained'] + $money['held'], $money['organizer'],
                    ]),
                    '',
                ];
            }

            foreach ($this->withdrawals($filter)->lazyById() as $withdrawal) {
                yield [
                    'Withdrawal', $withdrawal->created_at->toDateTimeString(), '', $withdrawal->number(),
                    ucfirst($withdrawal->status->value), '', '', '', '', '', '', '', Money::decimal($withdrawal->amount),
                ];
            }
        })();

        return Csv::download('gather-statement-'.now()->format('Y-m-d').'.csv', [
            'Type', 'Date (UTC)', 'Event', 'Reference', 'Status', 'Paid by customer (KES)', 'Platform fee (KES)',
            'Refunded (KES)', 'Refund in progress (KES)', 'Refund rounding (KES)', 'Held by platform (KES)',
            'Your earnings (KES)', 'Withdrawal (KES)',
        ], $rows);
    }

    public function pdf(ReportRequest $request, OrganizerWallet $wallet): HttpResponse
    {
        $organizer = $request->user();
        $filter = $request->filter($organizer->id);
        $lines = $this->ledger->lines($filter, includeLate: false);
        $withdrawals = $this->withdrawals($filter);

        return Pdf::download('gather-statement-'.now()->format('Y-m-d').'.pdf', 'reports.statement', [
            'organizer' => $organizer,
            'period' => $filter->label(),
            'balance' => $wallet->balance($organizer->id),
            'totals' => $this->ledger->totals($filter, includeLate: false),
            'events' => $this->ledger->byEvent($filter, includeLate: false)->limit(Pdf::MAX_ROWS)->get(),
            'eventCount' => $this->ledger->byEvent($filter, includeLate: false)->getCountForPagination(),
            'lines' => (clone $lines)->orderByDesc('paid_at')->orderByDesc('id')->limit(Pdf::MAX_ROWS)->get(),
            'lineCount' => $lines->count(),
            'withdrawals' => (clone $withdrawals)->latest('id')->limit(Pdf::MAX_ROWS)->get()
                ->map(fn (Withdrawal $withdrawal) => [
                    'date' => $withdrawal->created_at,
                    'number' => $withdrawal->number(),
                    'phone' => PhoneNumber::mask($withdrawal->phone),
                    'status' => ucfirst($withdrawal->status->value),
                    'amount' => $withdrawal->amount,
                ]),
            'withdrawalCount' => $withdrawals->count(),
            'states' => self::STATES,
        ]);
    }

    /** @return Builder<Withdrawal> */
    private function withdrawals(LedgerFilter $filter): Builder
    {
        return Withdrawal::query()->where('organizer_id', $filter->organizerId)
            ->when($filter->from, fn (Builder $query, $from) => $query->where('created_at', '>=', $from))
            ->when($filter->to, fn (Builder $query, $to) => $query->where('created_at', '<', $to->addDay()));
    }
}
