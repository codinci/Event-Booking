<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One admission. Created only for paid bookings, by App\Tickets\TicketIssuer.
 *
 * @property int $id
 * @property int $booking_id
 * @property int $booking_item_id
 * @property int $event_id
 * @property int $sequence
 * @property string $code
 * @property string $token_hash
 * @property string $token What the QR code contains. Anyone who has it can enter, so it is never sent to a page or a log.
 * @property CarbonImmutable|null $checked_in_at
 * @property int|null $checked_in_by
 * @property CarbonImmutable|null $invalidated_at
 * @property-read Booking $booking
 * @property-read BookingItem $item
 * @property-read Event $event
 */
class Ticket extends Model
{
    protected $guarded = [];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'checked_in_at' => 'immutable_datetime',
            'invalidated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNull('invalidated_at');
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<BookingItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(BookingItem::class, 'booking_item_id');
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
