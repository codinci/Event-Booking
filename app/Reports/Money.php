<?php

namespace App\Reports;

class Money
{
    /** Cents as a plain decimal, without going through a float. */
    public static function decimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';

        return $sign.intdiv(abs($cents), 100).'.'.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** For reading: "1,234.50". */
    public static function format(int $cents): string
    {
        [$whole, $decimals] = explode('.', self::decimal(abs($cents)));

        return ($cents < 0 ? '-' : '').number_format((int) $whole).'.'.$decimals;
    }
}
