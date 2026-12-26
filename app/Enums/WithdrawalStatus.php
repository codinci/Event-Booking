<?php

namespace App\Enums;

enum WithdrawalStatus: string
{
    case Requested = 'requested';
    case Sending = 'sending';
    case Sent = 'sent';
    case Review = 'review';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    /**
     * Statuses whose money may still leave (or may already have left), so it
     * stays set aside and can't be withdrawn again.
     *
     * @return list<self>
     */
    public static function reserved(): array
    {
        return [self::Requested, self::Sending, self::Sent, self::Review];
    }
}
