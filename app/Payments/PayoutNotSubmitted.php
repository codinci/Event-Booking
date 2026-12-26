<?php

namespace App\Payments;

use RuntimeException;

/** The payout never reached the provider, so it can safely be tried again. */
class PayoutNotSubmitted extends RuntimeException {}
