<?php

namespace App\Enums;

enum CheckInResult: string
{
    case Admitted = 'admitted';
    case Duplicate = 'duplicate';
    case Cancelled = 'cancelled';
    case Unknown = 'unknown';
    case TooEarly = 'too_early';
    case Ended = 'ended';

    public function message(): string
    {
        return match ($this) {
            self::Admitted => 'Checked in. Welcome them inside.',
            self::Duplicate => 'Already checked in. Do not admit again.',
            self::Cancelled => 'This ticket was cancelled or refunded.',
            // The same answer for a fake code and another event's ticket.
            self::Unknown => 'Not a valid ticket for this event.',
            self::TooEarly => 'Check-in is not open yet for this event.',
            self::Ended => 'This event has ended, so check-in is closed.',
        };
    }
}
