<?php

namespace App\Payments;

use App\Enums\WithdrawalStatus;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sends requested withdrawals and settles their outcome.
 *
 * A withdrawal is submitted at most once. Only a failure before anything was
 * sent is retried; an unclear outcome keeps the money reserved until a verified
 * callback or a person settles it.
 */
class WithdrawalPayouts
{
    public function __construct(
        private readonly PayoutManager $gateways,
        private readonly OrganizerWallet $wallet,
    ) {}

    public function processDue(): void
    {
        if (! $this->gateways->enabled()) {
            return;
        }

        Withdrawal::where('status', WithdrawalStatus::Requested)
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')->limit(20)->get()
            ->each(fn (Withdrawal $withdrawal) => $this->process($withdrawal));

        $this->flagStale();
    }

    public function process(Withdrawal $withdrawal): void
    {
        if (! $this->claim($withdrawal)) {
            return;
        }

        try {
            $conversationId = $this->gateways->driver($withdrawal->gateway)->send($withdrawal);
        } catch (PayoutNotSubmitted $exception) {
            $this->retryLater($withdrawal, $exception->getMessage());

            return;
        } catch (PayoutRejected $exception) {
            $withdrawal->transition([WithdrawalStatus::Sending], WithdrawalStatus::Failed, [
                'result_code' => $exception->resultCode === null ? null : mb_substr($exception->resultCode, 0, 255),
                'result_desc' => mb_substr($exception->getMessage(), 0, 255),
            ], 'Refused by the gateway. The money is available again.');

            return;
        } catch (Throwable $exception) {
            // Timeouts, server errors and unreadable replies: it may have been paid.
            report($exception);
            $this->needsReview($withdrawal, [WithdrawalStatus::Sending], 'No clear answer from the gateway.');

            return;
        }

        if ($conversationId === null) {
            $withdrawal->transition([WithdrawalStatus::Sending], WithdrawalStatus::Completed, [
                'completed_at' => now(),
                'transaction_id' => 'SIM-'.$withdrawal->number(),
            ], 'Simulated payout. No money moved.');

            return;
        }

        $withdrawal->transition([WithdrawalStatus::Sending], WithdrawalStatus::Sent, [
            'conversation_id' => $conversationId,
            'sent_at' => now(),
        ]);
    }

    /** The organizer changed their mind before the payout was picked up. */
    public function cancel(Withdrawal $withdrawal, User $organizer): bool
    {
        return $withdrawal->transition([WithdrawalStatus::Requested], WithdrawalStatus::Cancelled, [
            'next_attempt_at' => null,
        ], 'Cancelled by the organizer.', $organizer);
    }

    /**
     * Settle a payout in review after checking what happened on the Daraja portal.
     * Marking it failed gives the money back to the organizer's balance.
     */
    public function resolve(Withdrawal $withdrawal, User $admin, bool $paid, string $note, ?string $transactionId = null): bool
    {
        return $withdrawal->transition([WithdrawalStatus::Review], $paid ? WithdrawalStatus::Completed : WithdrawalStatus::Failed, [
            'resolved_by' => $admin->id,
            'resolved_at' => now(),
            ...($paid ? ['completed_at' => now(), 'transaction_id' => $transactionId] : []),
        ], $note, $admin);
    }

    /**
     * Apply a B2C result callback.
     *
     * As with refunds, only the ConversationID returned when the payout was
     * accepted proves the callback is genuine; the reference is in the URL.
     *
     * @param  array<array-key, mixed>  $payload
     */
    public function handleResult(string $reference, array $payload): void
    {
        $result = $payload['Result'] ?? null;
        $withdrawal = Withdrawal::where('reference', $reference)->where('gateway', 'daraja')->first();

        if (! $withdrawal || ! is_array($result) || $withdrawal->conversation_id === null
            || ! is_string($result['ConversationID'] ?? null)
            || ! hash_equals($withdrawal->conversation_id, $result['ConversationID'])
            || ($result['OriginatorConversationID'] ?? null) !== $withdrawal->reference) {
            return;
        }

        $code = $result['ResultCode'] ?? null;

        if (! is_int($code) && (! is_string($code) || $code === '')) {
            return;
        }

        $paid = (string) $code === '0';
        $transactionId = $result['TransactionID'] ?? null;
        $description = $result['ResultDesc'] ?? '';
        $details = [
            'result_code' => mb_substr((string) $code, 0, 255),
            'result_desc' => mb_substr(is_scalar($description) ? (string) $description : '', 0, 255),
        ];

        if ($paid) {
            if (! $this->amountMatches($withdrawal, $result)) {
                $this->needsReview($withdrawal, [WithdrawalStatus::Sent], 'Daraja confirmed a different amount.');

                return;
            }

            $from = [WithdrawalStatus::Sent, WithdrawalStatus::Review];

            // A person marked it failed, but Daraja now confirms the money went out.
            if ($withdrawal->resolved_by !== null) {
                $from[] = WithdrawalStatus::Failed;
            }

            $withdrawal->transition($from, WithdrawalStatus::Completed, [
                ...$details,
                'completed_at' => now(),
                'transaction_id' => is_string($transactionId) ? mb_substr($transactionId, 0, 255) : $withdrawal->transaction_id,
            ], 'Confirmed by Daraja.');

            return;
        }

        if ($withdrawal->resolved_by !== null) {
            // A person marked it paid, but Daraja says it failed. Someone has to look again.
            $this->needsReview($withdrawal, [WithdrawalStatus::Completed], 'Daraja reported a failure after this was marked as paid.');

            return;
        }

        $withdrawal->transition([WithdrawalStatus::Sent, WithdrawalStatus::Review], WithdrawalStatus::Failed, $details,
            'Daraja reported that the payout failed. The money is available again.');
    }

    /**
     * Daraja's queue timed out. That doesn't prove the payout wasn't made, so the
     * money stays reserved. A verified result can still settle it afterwards.
     */
    public function handleTimeout(string $reference): void
    {
        $withdrawal = Withdrawal::where('reference', $reference)->where('gateway', 'daraja')->first();

        if ($withdrawal) {
            $this->needsReview($withdrawal, [WithdrawalStatus::Sent], 'Daraja queue timeout.');
        }
    }

    /** Payouts stuck without an outcome need a person to check them. */
    private function flagStale(): void
    {
        Withdrawal::where('status', WithdrawalStatus::Sent)
            ->where('sent_at', '<=', now()->subMinutes(config()->integer('payments.payouts.result_minutes')))
            ->eachById(fn (Withdrawal $withdrawal) => $this->needsReview($withdrawal, [WithdrawalStatus::Sent], 'No result from Daraja.'));

        // A process that died mid-send leaves the withdrawal in "sending" with no outcome.
        Withdrawal::where('status', WithdrawalStatus::Sending)
            ->where('updated_at', '<=', now()->subMinutes(5))
            ->eachById(fn (Withdrawal $withdrawal) => $this->needsReview($withdrawal, [WithdrawalStatus::Sending], 'Sending was interrupted.'));
    }

    /** Take the withdrawal for sending, if the organizer's balance still covers it. */
    private function claim(Withdrawal $withdrawal): bool
    {
        return DB::transaction(function () use ($withdrawal) {
            $organizer = User::query()->whereKey($withdrawal->organizer_id)->lockForUpdate()->firstOrFail();

            // The event may have been cancelled, or access removed, since the request.
            if ($this->wallet->balance($organizer->id)['shortfall'] > 0 || (! $organizer->isOrganizer() && ! $organizer->isAdmin())) {
                $withdrawal->transition([WithdrawalStatus::Requested], WithdrawalStatus::Cancelled, [
                    'result_desc' => 'Your balance no longer covers this withdrawal.',
                    'next_attempt_at' => null,
                ], 'Not sent: the balance no longer covers it.');

                return false;
            }

            return $withdrawal->transition([WithdrawalStatus::Requested], WithdrawalStatus::Sending, [
                'gateway' => $this->gateways->getDefaultDriver(),
                'attempts' => $withdrawal->attempts + 1,
                'next_attempt_at' => null,
            ]);
        }, 3);
    }

    private function retryLater(Withdrawal $withdrawal, string $reason): void
    {
        if ($withdrawal->attempts >= config()->integer('payments.payouts.max_attempts')) {
            $withdrawal->transition([WithdrawalStatus::Sending], WithdrawalStatus::Failed, [
                'result_desc' => mb_substr($reason, 0, 255),
            ], 'Gave up before anything was sent. The money is available again.');

            return;
        }

        $withdrawal->transition([WithdrawalStatus::Sending], WithdrawalStatus::Requested, [
            'result_desc' => mb_substr($reason, 0, 255),
            'next_attempt_at' => now()->addMinutes(2 ** $withdrawal->attempts),
        ], 'Nothing was sent. Trying again later.');
    }

    /** @param  list<WithdrawalStatus>  $from */
    private function needsReview(Withdrawal $withdrawal, array $from, string $reason): void
    {
        $withdrawal->transition($from, WithdrawalStatus::Review, ['result_desc' => $reason], $reason);
    }

    /** @param  array<array-key, mixed>  $result */
    private function amountMatches(Withdrawal $withdrawal, array $result): bool
    {
        $parameters = $result['ResultParameters'] ?? null;
        $parameters = is_array($parameters) ? ($parameters['ResultParameter'] ?? []) : [];

        foreach (is_array($parameters) ? $parameters : [] as $parameter) {
            if (is_array($parameter) && ($parameter['Key'] ?? null) === 'TransactionAmount') {
                $amount = $parameter['Value'] ?? null;

                return is_numeric($amount) && (float) $amount * 100 === (float) $withdrawal->amount;
            }
        }

        return true;
    }
}
