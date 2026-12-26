<?php

namespace App\Payments;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Where every collected cent currently is, worked out from the stored payment
 * shares and refund records. Nothing here is written anywhere, so a payment
 * can't be counted twice or drift from its source.
 *
 * Each payment is in exactly one state:
 *  - earned:          the organizer keeps their share
 *  - held:            paid, but the booking or event is cancelled with no refund on record
 *  - refund_pending:  a refund is open (including failed and in review)
 *  - refunded:        the customer got their money back
 *  - refund_rejected: an admin declined the refund; the platform holds the money
 *
 * The platform keeps its share except on late payments, which are never sales.
 * So for any set of payments:
 *   gross = organizer + platform_fee + refund_pending + refunded + rounding + retained + held
 *
 * @phpstan-type Totals array{payments: int, gross: int, organizer: int, platform_fee: int, refund_pending: int, refunded: int, rounding: int, retained: int, held: int}
 */
class RevenueLedger
{
    /** One row per collected payment. */
    public function lines(LedgerFilter $filter = new LedgerFilter, bool $includeLate = true): Builder
    {
        $rows = DB::table('payment_attempts as p')
            ->join('bookings as b', 'b.id', '=', 'p.booking_id')
            ->join('events as e', 'e.id', '=', 'b.event_id')
            // The organizer recorded with the payment, not the event's current one.
            ->join('users as u', 'u.id', '=', 'p.organizer_id')
            ->leftJoin('refunds as r', 'r.payment_attempt_id', '=', 'p.id')
            ->whereIn('p.status', $includeLate ? ['succeeded', 'late_success'] : ['succeeded'])
            ->when($filter->organizerId !== null, fn (Builder $query) => $query->where('p.organizer_id', $filter->organizerId))
            ->select([
                'p.id', 'p.organizer_id', 'u.name as organizer_name', 'p.amount', 'p.platform_share',
                'e.id as event_id', 'e.title as event_title', 'e.ends_at as event_ends_at',
                'b.reference as booking_reference', 'r.amount as refund_amount', 'p.status as payment_status',
            ])
            ->selectRaw('coalesce(p.paid_at, p.created_at) as paid_at')
            ->selectRaw('case when p.event_ends_at > e.ends_at then p.event_ends_at else e.ends_at end as available_at')
            // What the customer is owed if the payment is refunded.
            ->selectRaw("case when p.status = 'late_success' then p.amount else p.organizer_share end as refundable")
            ->selectRaw("case when p.status = 'late_success' then 0 else p.platform_share end as platform_fee")
            ->selectRaw("case
                when r.status = 'completed' then 'refunded'
                when r.status = 'rejected' then 'refund_rejected'
                when r.id is not null or p.status = 'late_success' then 'refund_pending'
                when b.status = 'confirmed' and e.status <> 'cancelled' then 'earned'
                else 'held' end as state");

        return DB::query()->fromSub($rows, 'ledger')
            ->when($filter->from, fn (Builder $query, $from) => $query->where('paid_at', '>=', $from))
            ->when($filter->to, fn (Builder $query, $to) => $query->where('paid_at', '<', $to->addDay()));
    }

    /** @return Totals */
    public function totals(LedgerFilter $filter = new LedgerFilter, bool $includeLate = true): array
    {
        return self::castTotals($this->sums($this->lines($filter, $includeLate))->first());
    }

    /** Totals per event, one row for each event with a collected payment. */
    public function byEvent(LedgerFilter $filter = new LedgerFilter, bool $includeLate = true): Builder
    {
        return $this->sums($this->lines($filter, $includeLate))
            ->addSelect(['event_id', 'event_title', 'event_ends_at', 'organizer_id', 'organizer_name'])
            ->groupBy(['event_id', 'event_title', 'event_ends_at', 'organizer_id', 'organizer_name'])
            ->orderByDesc('event_ends_at')->orderByDesc('event_id')->orderBy('organizer_id');
    }

    /** @return Totals */
    public static function castTotals(?object $row): array
    {
        $values = (array) $row;
        $value = fn (string $key): int => (int) ($values[$key] ?? 0);

        return [
            'payments' => $value('payments'),
            'gross' => $value('gross'),
            'organizer' => $value('organizer'),
            'platform_fee' => $value('platform_fee'),
            'refund_pending' => $value('refund_pending'),
            'refunded' => $value('refunded'),
            'rounding' => $value('rounding'),
            'retained' => $value('retained'),
            'held' => $value('held'),
        ];
    }

    /**
     * Where one payment's money is, in the same terms as the totals.
     *
     * @return Totals
     */
    public static function breakdown(object $line): array
    {
        $values = (array) $line;
        $refundable = (int) $values['refundable'];
        $refunded = (int) $values['refund_amount'];
        $in = fn (string $state): int => $values['state'] === $state ? $refundable : 0;

        return [
            'payments' => 1,
            'gross' => (int) $values['amount'],
            'organizer' => $in('earned'),
            'platform_fee' => (int) $values['platform_fee'],
            'refund_pending' => $in('refund_pending'),
            'refunded' => $values['state'] === 'refunded' ? $refunded : 0,
            'rounding' => $values['state'] === 'refunded' ? $refundable - $refunded : 0,
            'retained' => $in('refund_rejected'),
            'held' => $in('held'),
        ];
    }

    private function sums(Builder $lines): Builder
    {
        return $lines
            ->selectRaw('count(*) as payments, sum(amount) as gross, sum(platform_fee) as platform_fee')
            ->selectRaw("sum(case when state = 'earned' then refundable else 0 end) as organizer")
            ->selectRaw("sum(case when state = 'refund_pending' then refundable else 0 end) as refund_pending")
            ->selectRaw("sum(case when state = 'refunded' then refund_amount else 0 end) as refunded")
            // B2C pays whole shillings only. The cents it can't send are shown, not hidden.
            ->selectRaw("sum(case when state = 'refunded' then refundable - refund_amount else 0 end) as rounding")
            ->selectRaw("sum(case when state = 'refund_rejected' then refundable else 0 end) as retained")
            ->selectRaw("sum(case when state = 'held' then refundable else 0 end) as held");
    }
}
