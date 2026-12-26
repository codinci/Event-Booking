<?php

namespace App\Demo;

class DemoMode
{
    public static function active(): bool
    {
        return config('demo.enabled') === true;
    }

    /**
     * Whether simulated payments, refunds and withdrawals may run here. Never
     * true on a production installation.
     */
    public static function allowsSimulatedMoney(): bool
    {
        return self::active() || app()->environment('local', 'testing');
    }
}
