<?php

namespace App\Payments;

use App\Models\Withdrawal;
use RuntimeException;

/** Never contacts anyone. The outcome is fixed by configuration, so every status can be tried out. */
class FakePayoutGateway implements PayoutGateway
{
    public function __construct(private readonly string $outcome = 'completed') {}

    public function send(Withdrawal $withdrawal): ?string
    {
        return match ($this->outcome) {
            'completed' => null,
            'rejected' => throw new PayoutRejected('Simulated rejection.', 'FAKE'),
            'uncertain' => throw new RuntimeException('Simulated payout without a response.'),
            default => throw new PayoutNotSubmitted('PAYOUTS_FAKE_OUTCOME must be completed, rejected or uncertain.'),
        };
    }
}
