<?php

namespace App\Payments;

use InvalidArgumentException;

/**
 * Splits a payment between the event's creator (80%) and the platform (20%).
 *
 * All amounts are integer cents. The organizer's share is rounded half up and
 * the platform gets the rest, so the two always add up to the payment. The
 * result is stored on the payment, so changing this only affects new payments.
 */
final readonly class RevenueSplit
{
    public const ORGANIZER_PERCENT = 80;

    private function __construct(public int $organizer, public int $platform) {}

    public static function of(int $amount): self
    {
        if ($amount < 0) {
            throw new InvalidArgumentException('A payment cannot be negative.');
        }

        // Split the whole hundreds first so huge amounts can't overflow into a float.
        $organizer = intdiv($amount, 100) * self::ORGANIZER_PERCENT
            + intdiv(($amount % 100) * self::ORGANIZER_PERCENT + 50, 100);

        return new self($organizer, $amount - $organizer);
    }
}
