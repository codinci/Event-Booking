<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRequest;
use App\Models\User;
use App\Payments\OrganizerWallet;
use App\Payments\RevenueLedger;
use App\Reports\Csv;
use App\Reports\Money;
use App\Reports\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What the platform earned across all events, and where the rest of the money is. */
class CommissionController extends Controller
{
    public function __construct(private readonly RevenueLedger $ledger) {}

    public function index(ReportRequest $request, OrganizerWallet $wallet): Response
    {
        $filter = $request->filter();

        return Inertia::render('Admin/Commission', [
            'filters' => $request->dates(),
            'totals' => $this->ledger->totals($filter),
            'events' => $this->ledger->byEvent($filter)->paginate(20)->withQueryString()
                ->through(fn (stdClass $row) => [
                    'id' => (int) $row->event_id,
                    'title' => $row->event_title,
                    'organizer_id' => (int) $row->organizer_id,
                    'organizer_name' => $row->organizer_name,
                    'ends_at' => CarbonImmutable::parse($row->event_ends_at),
                    ...RevenueLedger::castTotals($row),
                ]),
            'shortfalls' => $this->shortfalls($wallet),
        ]);
    }

    public function csv(ReportRequest $request): StreamedResponse
    {
        $rows = (function () use ($request) {
            foreach ($this->ledger->byEvent($request->filter())->lazy() as $row) {
                $totals = RevenueLedger::castTotals($row);

                yield [
                    $row->event_title, (int) $row->event_id, $row->organizer_name, (int) $row->organizer_id, $totals['payments'],
                    ...array_map(Money::decimal(...), array_slice(array_values($totals), 1)),
                ];
            }
        })();

        return Csv::download('gather-commission-'.now()->format('Y-m-d').'.csv', [
            'Event', 'Event ID', 'Organizer', 'Organizer ID', 'Payments', 'Collected (KES)', 'Organizer earnings (KES)',
            'Platform commission (KES)', 'Refunds in progress (KES)', 'Refunded (KES)', 'Refund rounding (KES)',
            'Declined refunds held (KES)', 'Other held (KES)',
        ], $rows);
    }

    public function pdf(ReportRequest $request): HttpResponse
    {
        $filter = $request->filter();

        return Pdf::download('gather-commission-'.now()->format('Y-m-d').'.pdf', 'reports.commission', [
            'period' => $filter->label(),
            'totals' => $this->ledger->totals($filter),
            'events' => $this->ledger->byEvent($filter)->limit(Pdf::MAX_ROWS)->get(),
            'eventCount' => $this->ledger->byEvent($filter)->getCountForPagination(),
        ]);
    }

    /** @return list<array{organizer_id: int, name: string, amount: int}> */
    private function shortfalls(OrganizerWallet $wallet): array
    {
        $amounts = array_filter(array_map(fn (array $balance) => $balance['shortfall'], $wallet->balances()));
        $names = User::whereKey(array_keys($amounts))->pluck('name', 'id');
        arsort($amounts);

        $rows = [];
        foreach ($amounts as $id => $amount) {
            $rows[] = ['organizer_id' => $id, 'name' => (string) $names[$id], 'amount' => $amount];
        }

        return $rows;
    }
}
