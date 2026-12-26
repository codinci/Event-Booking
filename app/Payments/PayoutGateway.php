<?php

namespace App\Payments;

use App\Models\Withdrawal;

interface PayoutGateway
{
    /**
     * Submit the payout. Returns the provider's conversation id when it accepted
     * the payout for processing, or null when it completed at once.
     *
     * Any other exception means the outcome is unknown and must not be retried.
     *
     * @throws PayoutNotSubmitted Nothing was sent, so trying again is safe.
     * @throws PayoutRejected The provider definitely refused the payout.
     */
    public function send(Withdrawal $withdrawal): ?string;
}
