<?php

namespace Tests\Concerns;

use App\Enums\WithdrawalStatus;
use App\Models\Booking;
use App\Models\Event;
use App\Models\PaymentAttempt;
use App\Models\PayoutDestination;
use App\Models\Refund;
use App\Models\TicketType;
use App\Models\User;
use App\Models\Withdrawal;
use App\Payments\BookingPayments;
use App\services\BookingService;
use Illuminate\Support\Str;

/** Real bookings paid through the fake gateway, and withdrawals from what they earned. */
trait CreatesPayments
{
    /** @param array<string, mixed> $event */
    protected function sell(string $price = '1000.00', ?User $organizer = null, array $event = []): Booking
    {
        $event = Event::factory()->create([
            'organizer_id' => $organizer->id ?? User::factory()->organizer(),
            'starts_at' => now()->addDays(7),
            'ends_at' => now()->addDays(7)->addHours(3),
            ...$event,
        ]);

        return $this->sellTicketTo($event, $price);
    }

    protected function sellTicketTo(Event $event, string $price = '1000.00'): Booking
    {
        $ticket = TicketType::factory()->for($event)->create([
            'name' => 'Ticket '.Str::random(6), 'price' => $price, 'quantity' => 5, 'available_quantity' => 5,
        ]);
        $booking = app(BookingService::class)->create(User::factory()->create(), $event, [
            ['ticket_type_id' => $ticket->id, 'quantity' => 1],
        ]);
        app(BookingPayments::class)->start($booking, 'fake', '+254700000001');
        // Receipts are not under test, and must not go out later in one.
        PaymentAttempt::where('booking_id', $booking->id)->update(['sms_status' => null, 'email_status' => null]);

        return $booking->fresh();
    }

    protected function refundFor(Booking $booking): Refund
    {
        return Refund::where('booking_id', $booking->id)->firstOrFail();
    }

    /** An organizer with KES 800 available and a verified payout number. */
    protected function paidOrganizer(string $price = '1000.00'): User
    {
        $organizer = User::factory()->organizer()->create();
        $this->sell($price, $organizer);
        $this->travel(8)->days();
        $this->verifyPhone($organizer);

        return $organizer;
    }

    protected function verifyPhone(User $organizer, string $phone = '+254708374149'): void
    {
        PayoutDestination::create(['user_id' => $organizer->id, 'phone' => $phone, 'verified_at' => now()]);
    }

    /** @param array<string, mixed> $attributes */
    protected function withdrawal(User $organizer, int $amount = 80000, WithdrawalStatus $status = WithdrawalStatus::Requested, array $attributes = []): Withdrawal
    {
        return Withdrawal::create([
            'organizer_id' => $organizer->id,
            'reference' => (string) Str::uuid(),
            'idempotency_key' => (string) Str::uuid(),
            'amount' => $amount,
            'currency' => 'KES',
            'phone' => '+254708374149',
            'status' => $status,
            ...$attributes,
        ]);
    }
}
