<?php

namespace App\Payments;

class PhoneNumber
{
    public const PATTERN = '/^\+254[17]\d{8}$/';

    /** Accept the ways people write a Kenyan mobile number: 0712…, 254712… or +254712…. */
    public static function normalize(string $phone): string
    {
        $phone = preg_replace('/[\s()-]+/', '', $phone) ?? '';

        return preg_replace('/^(?:\+?254|0)(?=[17])/', '+254', $phone) ?? '';
    }

    /** Enough to recognise your own number, not enough to use someone else's. */
    public static function mask(string $phone): string
    {
        return '•••• '.substr($phone, -3);
    }
}
