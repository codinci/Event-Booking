<?php

namespace App\Tickets;

use App\Enums\EventStatus;
use App\Models\Booking;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class TicketIssuer
{
    /**
     * Give a paid booking one ticket per admission. Safe to call any number of
     * times: the booking lock makes callers take turns, only missing tickets
     * are added, and a unique key backs that up.
     *
     * @return int How many tickets were added.
     */
    public function issue(int $bookingId): int
    {
        return DB::transaction(function () use ($bookingId): int {
            // Cancelling takes this lock too, so a booking can't be cancelled halfway through.
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            if (! $this->eligible()->whereKey($bookingId)->exists()) {
                return 0;
            }

            $existing = Ticket::where('booking_id', $bookingId)->get(['booking_item_id', 'sequence'])
                ->mapToGroups(fn (Ticket $ticket) => [$ticket->booking_item_id => $ticket->sequence]);
            $added = 0;

            foreach ($booking->items()->orderBy('id')->get() as $item) {
                $missing = array_diff(range(1, $item->quantity), $existing->get($item->id)?->all() ?? []);

                foreach ($missing as $sequence) {
                    $token = TicketCode::newToken();

                    Ticket::create([
                        'booking_id' => $bookingId,
                        'booking_item_id' => $item->id,
                        'event_id' => $booking->event_id,
                        'sequence' => $sequence,
                        'code' => TicketCode::newCode(),
                        'token_hash' => TicketCode::hash($token),
                        'token' => $token,
                    ]);
                    $added++;
                }
            }

            return $added;
        }, 3);
    }

    /**
     * Issue tickets for eligible sales that have none: everything sold before
     * tickets existed, and any booking whose tickets couldn't be made when it
     * was paid.
     *
     * @return int How many tickets were added.
     */
    public function issueMissing(): int
    {
        $added = 0;

        $this->eligible()->whereDoesntHave('tickets')->select('id')
            ->eachById(function (Booking $booking) use (&$added) {
                $added += $this->issue($booking->id);
            });

        return $added;
    }

    /** Stop a booking's tickets from being used. Runs inside the cancelling transaction. */
    public function invalidate(int $bookingId): void
    {
        Ticket::where('booking_id', $bookingId)->whereNull('invalidated_at')->update(['invalidated_at' => now()]);
    }

    /**
     * Confirmed bookings with a payment on record, for an event that is going ahead.
     *
     * @return Builder<Booking>
     */
    private function eligible(): Builder
    {
        return Booking::query()->paid()
            ->whereHas('paymentAttempts', fn (Builder $query) => $query->where('status', 'succeeded'))
            ->whereHas('event', fn (Builder $query) => $query->where('status', '!=', EventStatus::Cancelled));
    }
}
