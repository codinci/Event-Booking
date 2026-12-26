<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $booking_id
 * @property string $status
 * @property int $organizer_id
 * @property int $amount
 * @property int $organizer_share
 * @property int $platform_share
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $event_ends_at
 * @property string|null $refund_status
 * @property string|null $receipt_number
 * @property CarbonImmutable|null $next_check_at
 * @property CarbonImmutable $review_at
 */
class PaymentAttempt extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'next_check_at' => 'immutable_datetime',
            'review_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'event_ends_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return HasOne<Refund, $this> */
    public function refund(): HasOne
    {
        return $this->hasOne(Refund::class);
    }
}
