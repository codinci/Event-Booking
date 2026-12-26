<?php

namespace App\Reports;

use App\Models\Event;
use App\Models\Withdrawal;
use App\Payments\LedgerFilter;
use App\Payments\RevenueLedger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Chart data, from the same ledger as the totals. Periods without any money are
 * included as zero, so a chart never hides a quiet month.
 *
 * @phpstan-type Point array{label: string, value: int}
 */
class Trends
{
    public const WEEKS = 12;

    public const MONTHS = 6;

    public function __construct(private readonly RevenueLedger $ledger) {}

    /** @return list<Point> What the organizer earned per week, in cents. */
    public function weeklyEarnings(int $organizerId): array
    {
        $first = CarbonImmutable::now()->startOfWeek()->subWeeks(self::WEEKS - 1);

        return $this->fill(
            $this->earnings($organizerId, $first), self::WEEKS,
            fn (int $i) => $first->addWeeks($i),
            fn (CarbonImmutable $day) => $day->startOfWeek(),
            'j M',
        );
    }

    /** @return list<Point> */
    public function monthlyEarnings(int $organizerId): array
    {
        $first = $this->firstMonth();

        return $this->fill($this->earnings($organizerId, $first), self::MONTHS,
            fn (int $i) => $first->addMonths($i), fn (CarbonImmutable $day) => $day->startOfMonth(), 'M Y');
    }

    /** @return list<Point> Money that has actually been paid out. */
    public function monthlyWithdrawals(int $organizerId): array
    {
        $first = $this->firstMonth();
        /** @var array<string, int|string> $byDay */
        $byDay = Withdrawal::where('organizer_id', $organizerId)->where('status', 'completed')
            ->where('completed_at', '>=', $first)
            ->selectRaw('date(completed_at) as day, sum(amount) as total')->groupByRaw('date(completed_at)')
            ->pluck('total', 'day')->all();

        return $this->fill($byDay, self::MONTHS,
            fn (int $i) => $first->addMonths($i), fn (CarbonImmutable $day) => $day->startOfMonth(), 'M Y');
    }

    /**
     * The organizer's most recent and next events that have sold tickets.
     *
     * @return list<array{id: int, title: string, starts_at: mixed, issued: int, checked_in: int}>
     */
    public function attendance(int $organizerId): array
    {
        return array_values(Event::query()->where('organizer_id', $organizerId)
            ->whereHas('tickets', fn ($query) => $query->valid())
            ->withCount([
                'tickets as issued' => fn ($query) => $query->valid(),
                'tickets as checked_in' => fn ($query) => $query->valid()->whereNotNull('checked_in_at'),
            ])
            ->where('starts_at', '<', now()->addDays(30))
            ->latest('starts_at')->limit(6)->get()
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'title' => $event->title,
                'starts_at' => $event->starts_at,
                'issued' => (int) $event->getAttribute('issued'),
                'checked_in' => (int) $event->getAttribute('checked_in'),
            ])->all());
    }

    private function firstMonth(): CarbonImmutable
    {
        return CarbonImmutable::now()->startOfMonth()->subMonths(self::MONTHS - 1);
    }

    /** @return array<string, int|string> Cents by day. */
    private function earnings(int $organizerId, CarbonImmutable $from): array
    {
        return DB::query()->fromSub($this->ledger->lines(new LedgerFilter($organizerId, $from), includeLate: false), 'lines')
            ->where('state', 'earned')
            ->selectRaw('date(paid_at) as day, sum(refundable) as total')->groupByRaw('date(paid_at)')
            ->pluck('total', 'day')->all();
    }

    /**
     * @param  array<string, int|string>  $byDay
     * @param  callable(int): CarbonImmutable  $period
     * @param  callable(CarbonImmutable): CarbonImmutable  $periodOf
     * @return list<Point>
     */
    private function fill(array $byDay, int $count, callable $period, callable $periodOf, string $format): array
    {
        $totals = [];

        foreach ($byDay as $day => $total) {
            $key = $periodOf(CarbonImmutable::parse($day))->toDateString();
            $totals[$key] = ($totals[$key] ?? 0) + (int) $total;
        }

        return array_map(fn (int $i) => [
            'label' => $period($i)->format($format),
            'value' => $totals[$period($i)->toDateString()] ?? 0,
        ], range(0, $count - 1));
    }
}
