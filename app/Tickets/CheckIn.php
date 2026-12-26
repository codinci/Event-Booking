<?php

namespace App\Tickets;

use App\Enums\BookingStatus;
use App\Enums\CheckInResult;
use App\Enums\EventStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CheckIn
{
    /**
     * Admit one ticket. Two scanners reading the same ticket at once take turns
     * on its row lock, so exactly one of them gets "admitted".
     *
     * @return array{CheckInResult, Ticket|null} The ticket is only given back when it belongs to this event.
     */
    public function admit(Event $event, string $input, User $staff): array
    {
        $ticketId = $this->find($event, trim($input));

        if ($ticketId === null) {
            return [CheckInResult::Unknown, null];
        }

        return DB::transaction(function () use ($event, $ticketId, $staff): array {
            // Event, then booking, then ticket: the same order as cancelling an event.
            $event = Event::query()->sharedLock()->findOrFail($event->id);
            $bookingId = Ticket::query()->findOrFail($ticketId, ['id', 'booking_id'])->booking_id;
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticketId);

            $result = match (true) {
                $ticket->invalidated_at !== null,
                $event->status === EventStatus::Cancelled,
                $booking->status !== BookingStatus::Confirmed,
                $booking->payment_status !== PaymentStatus::Paid => CheckInResult::Cancelled,
                $ticket->checked_in_at !== null => CheckInResult::Duplicate,
                $this->opensAt($event)->isFuture() => CheckInResult::TooEarly,
                $event->ends_at->isPast() => CheckInResult::Ended,
                default => CheckInResult::Admitted,
            };

            if ($result === CheckInResult::Admitted) {
                $ticket->update(['checked_in_at' => now(), 'checked_in_by' => $staff->id]);
            }

            return [$result, $ticket];
        }, 3);
    }

    public function opensAt(Event $event): CarbonImmutable
    {
        return $event->starts_at->toImmutable()->subHours(config()->integer('payments.check_in_opens_hours'));
    }

    /** @return array{issued: int, checked_in: int} Cancelled tickets count in neither. */
    public function attendance(Event $event): array
    {
        $tickets = Ticket::query()->valid()->where('event_id', $event->id);

        return [
            'issued' => (clone $tickets)->count(),
            'checked_in' => $tickets->whereNotNull('checked_in_at')->count(),
        ];
    }

    private function find(Event $event, string $input): ?int
    {
        $tickets = Ticket::query()->where('event_id', $event->id);

        if (TicketCode::isToken($input)) {
            return $tickets->where('token_hash', TicketCode::hash($input))->value('id');
        }

        $code = TicketCode::normalize($input);

        return $code === null ? null : $tickets->where('code', $code)->value('id');
    }
}
