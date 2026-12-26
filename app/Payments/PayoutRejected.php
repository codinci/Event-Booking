<?php

namespace App\Payments;

use RuntimeException;

/** The provider refused the payout, so no money moved. */
class PayoutRejected extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $resultCode = null)
    {
        parent::__construct($message);
    }
}
