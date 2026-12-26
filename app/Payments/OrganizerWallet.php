<?php

namespace App\Payments;

use App\Enums\WithdrawalStatus;
use App\Models\PayoutDestination;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * An organizer's balance: earnings from the revenue ledger minus withdrawals.
 *
 * @phpstan-type Balance array{pending: int, settled: int, refund_pending: int, reserved: int, withdrawn: int, available: int, shortfall: int}
 */
class OrganizerWallet
{
    public function __construct(
        private readonly RevenueLedger $ledger,
        private readonly PayoutManager $gateways,
    ) {}

    /** @return Balance */
    public function balance(int $organizerId): array
    {
        return $this->balances($organizerId)[$organizerId] ?? self::summarize(null, null);
    }

    /**
     * Balances of everyone with earnings or withdrawals, keyed by organizer.
     *
     * @return array<int, Balance>
     */
    public function balances(?int $organizerId = null): array
    {
        $earnings = $this->ledger->lines(new LedgerFilter($organizerId), includeLate: false)
            ->select('organizer_id')
            ->selectRaw("sum(case when state = 'earned' and available_at <= ? then refundable else 0 end) as settled", [now()])
            ->selectRaw("sum(case when state = 'earned' and available_at > ? then refundable else 0 end) as pending", [now()])
            ->selectRaw("sum(case when state = 'refund_pending' then refundable else 0 end) as refund_pending")
            ->groupBy('organizer_id')
            ->get()->keyBy('organizer_id');

        $reserved = array_column(WithdrawalStatus::reserved(), 'value');
        $placeholders = implode(',', array_fill(0, count($reserved), '?'));

        $withdrawals = DB::table('withdrawals')
            ->when($organizerId !== null, fn ($query) => $query->where('organizer_id', $organizerId))
            ->select('organizer_id')
            ->selectRaw("sum(case when status in ({$placeholders}) then amount else 0 end) as reserved", $reserved)
            ->selectRaw("sum(case when status = 'completed' then amount else 0 end) as withdrawn")
            ->groupBy('organizer_id')
            ->get()->keyBy('organizer_id');

        $balances = [];
        foreach ($earnings->keys()->merge($withdrawals->keys())->unique() as $id) {
            $balances[(int) $id] = self::summarize($earnings->get($id), $withdrawals->get($id));
        }

        return $balances;
    }

    /**
     * Reserve part of the available balance for a payout. Submitting the same
     * form again returns the first withdrawal instead of making another.
     */
    public function withdraw(User $organizer, int $amount, string $idempotencyKey): Withdrawal
    {
        if (! $this->gateways->enabled()) {
            throw ValidationException::withMessages(['amount' => 'Withdrawals are only available in the sandbox.']);
        }

        return DB::transaction(function () use ($organizer, $amount, $idempotencyKey) {
            // Everything that reserves this organizer's money takes this lock first,
            // so two requests can never spend the same balance.
            User::query()->whereKey($organizer->id)->lockForUpdate()->firstOrFail();

            $existing = Withdrawal::where('organizer_id', $organizer->id)->where('idempotency_key', $idempotencyKey)->first();

            if ($existing) {
                if ($existing->amount !== $amount) {
                    throw ValidationException::withMessages(['amount' => 'This form was already submitted. Refresh the page to make another withdrawal.']);
                }

                return $existing;
            }

            $destination = PayoutDestination::where('user_id', $organizer->id)->first();

            if (! $destination) {
                throw ValidationException::withMessages(['amount' => 'Verify the M-PESA number you want to be paid on first.']);
            }

            $minimum = config()->integer('payments.payouts.minimum');
            $maximum = config()->integer('payments.payouts.maximum');

            if ($amount % 100 !== 0 || $amount < $minimum || $amount > $maximum) {
                throw ValidationException::withMessages(['amount' => sprintf(
                    'Enter a whole number of shillings between KES %s and KES %s.',
                    number_format(intdiv($minimum, 100)),
                    number_format(intdiv($maximum, 100)),
                )]);
            }

            if ($amount > $this->balance($organizer->id)['available']) {
                throw ValidationException::withMessages(['amount' => 'That is more than your available balance.']);
            }

            $withdrawal = Withdrawal::create([
                'organizer_id' => $organizer->id,
                'reference' => (string) Str::uuid(),
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'currency' => 'KES',
                'phone' => $destination->phone,
                'status' => WithdrawalStatus::Requested,
            ]);
            $withdrawal->events()->create(['actor_id' => $organizer->id, 'to_status' => WithdrawalStatus::Requested]);

            return $withdrawal;
        }, 3);
    }

    /** @return Balance */
    private static function summarize(?object $earnings, ?object $withdrawals): array
    {
        $earnings = (array) $earnings;
        $withdrawals = (array) $withdrawals;
        $settled = (int) ($earnings['settled'] ?? 0);
        $reserved = (int) ($withdrawals['reserved'] ?? 0);
        $withdrawn = (int) ($withdrawals['withdrawn'] ?? 0);
        $net = $settled - $reserved - $withdrawn;

        return [
            'pending' => (int) ($earnings['pending'] ?? 0),
            'settled' => $settled,
            'refund_pending' => (int) ($earnings['refund_pending'] ?? 0),
            'reserved' => $reserved,
            'withdrawn' => $withdrawn,
            'available' => max(0, $net),
            // Paid out more than is now earned, e.g. the event was cancelled after a
            // withdrawal. Later earnings cover this before anything is available again.
            'shortfall' => max(0, -$net),
        ];
    }
}
