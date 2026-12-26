<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Enums\RefundStatus;
use App\Events\PaymentSucceeded;
use App\Models\Booking;
use App\Models\Event;
use App\Models\PaymentAttempt;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Payments\BookingCancellations;
use App\Payments\BookingPayments;
use App\Payments\RefundPayouts;
use App\Payments\SendBookingPaymentEmail;
use App\services\BookingService;
use App\Tickets\TicketCode;
use App\Tickets\TicketIssuer;
use App\Tickets\TicketPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventBus;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\ReadsTicketPdfs;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use CreatesPayments;
    use ReadsTicketPdfs;
    use RefreshDatabase;

    public function test_payment_issues_one_unique_ticket_per_admission(): void
    {
        $booking = $this->sellQuantities(2, 3);
        $tickets = Ticket::where('booking_id', $booking->id)->get();

        $this->assertCount(5, $tickets);
        $this->assertCount(5, $tickets->pluck('code')->unique());
        $this->assertCount(5, $tickets->pluck('token_hash')->unique());
        $this->assertSame([2, 3], $tickets->countBy('booking_item_id')->values()->all());

        foreach ($tickets as $ticket) {
            $this->assertTrue(TicketCode::isToken($ticket->token));
            $this->assertSame(TicketCode::hash($ticket->token), $ticket->token_hash);
            $this->assertNotSame($ticket->token, DB::table('tickets')->where('id', $ticket->id)->value('token'));
        }
    }

    public function test_repeated_events_and_callbacks_add_no_tickets(): void
    {
        $booking = $this->sellQuantities(2);
        $before = Ticket::pluck('token_hash')->all();

        PaymentSucceeded::dispatch($booking->id);
        app(BookingPayments::class)->reconcile(PaymentAttempt::firstOrFail());
        $this->assertSame(0, app(TicketIssuer::class)->issue($booking->id));
        $this->assertSame(0, app(TicketIssuer::class)->issueMissing());

        $this->assertSame($before, Ticket::pluck('token_hash')->all());
    }

    public function test_unpaid_expired_and_unrecorded_bookings_get_no_tickets(): void
    {
        $event = Event::factory()->create(['starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHour()]);
        $pending = $this->reserve($event, [1]);
        $expired = $this->reserve($event, [1]);
        $this->travel(6)->minutes();
        app(BookingPayments::class)->expire($expired->id);
        // Marked as paid by hand, without a payment on record.
        $unrecorded = $this->reserve($event, [1]);
        $unrecorded->update(['status' => 'confirmed', 'payment_status' => 'paid']);

        foreach ([$pending, $expired, $unrecorded] as $booking) {
            $this->assertSame(0, app(TicketIssuer::class)->issue($booking->id));
        }
        $this->artisan('tickets:issue')->expectsOutput('Issued 0 tickets.')->assertSuccessful();
    }

    public function test_the_command_backfills_earlier_sales_once(): void
    {
        $this->sellQuantities(2);
        $this->sellQuantities(1);
        $cancelled = $this->sellQuantities(1);
        Ticket::query()->delete();
        app(BookingCancellations::class)->cancelByCustomer($cancelled);

        $this->artisan('tickets:issue')->expectsOutput('Issued 3 tickets.')->assertSuccessful();
        $this->artisan('tickets:issue')->expectsOutput('Issued 0 tickets.')->assertSuccessful();
    }

    public function test_a_problem_making_tickets_does_not_undo_the_payment(): void
    {
        $this->app->bind(TicketIssuer::class, fn () => new class extends TicketIssuer
        {
            public function issue(int $bookingId): int
            {
                throw new RuntimeException('No tickets today.');
            }
        });
        $booking = $this->sellQuantities(1);
        $this->assertSame('paid', $booking->payment_status?->value);
        $this->assertDatabaseCount('tickets', 0);

        $this->app->bind(TicketIssuer::class, fn () => new TicketIssuer);
        $this->artisan('tickets:issue');
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_owner_downloads_a_pdf_whose_qr_codes_scan_to_the_ticket_tokens(): void
    {
        $booking = $this->sellQuantities(2);

        $response = $this->actingAs($booking->user)->get(route('bookings.tickets', $booking))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $this->assertSame(
            Ticket::orderBy('sequence')->get()->map(fn (Ticket $ticket) => $ticket->token)->all(),
            $this->qrCodesIn((string) $response->getContent()),
        );
    }

    public function test_only_the_owner_can_download_tickets(): void
    {
        $booking = $this->sellQuantities(1);
        $url = route('bookings.tickets', $booking);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs($booking->event->organizer)->get($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertForbidden();
        $this->actingAs($booking->user)->get($url.'?file=2')->assertNotFound();
    }

    public function test_the_booking_page_shows_codes_but_never_the_qr_token(): void
    {
        $booking = $this->sellQuantities(1);
        $ticket = Ticket::firstOrFail();

        $response = $this->actingAs($booking->user)->get(route('bookings.show', $booking))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tickets.list.0.code', TicketCode::display($ticket->code))
                ->where('tickets.list.0.status', 'valid')
                ->has('tickets.downloads', 1));

        $response->assertDontSee($ticket->token, false)->assertDontSee($ticket->token_hash, false);
        $this->assertArrayNotHasKey('token', $ticket->toArray());
        $this->assertArrayNotHasKey('token_hash', $ticket->toArray());
    }

    public function test_large_bookings_are_split_into_several_files(): void
    {
        $booking = $this->sellQuantities(TicketPdf::PER_FILE + 1);

        $this->actingAs($booking->user)->get(route('bookings.show', $booking))
            ->assertInertia(fn (Assert $page) => $page->has('tickets.downloads', 2));
        $second = $this->get(route('bookings.tickets', ['booking' => $booking, 'file' => 2]))->assertOk();
        $this->assertCount(1, $this->qrCodesIn((string) $second->getContent()));
    }

    public function test_cancelling_a_booking_invalidates_its_tickets(): void
    {
        $booking = $this->sellQuantities(2);
        app(BookingCancellations::class)->cancelByCustomer($booking);

        $this->assertSame(0, Ticket::valid()->count());
        $this->actingAs($booking->user)->get(route('bookings.tickets', $booking))->assertNotFound();
        $this->get(route('bookings.show', $booking))
            ->assertInertia(fn (Assert $page) => $page->where('tickets.list.0.status', 'cancelled')->has('tickets.downloads', 0));

        // Declining the refund puts the booking back to "paid", but it stays cancelled.
        app(RefundPayouts::class)->reject($this->refundFor($booking), User::factory()->admin()->create(), 'No');
        $this->assertSame(0, app(TicketIssuer::class)->issueMissing());
        $this->assertSame(0, Ticket::valid()->count());
    }

    public function test_cancelling_an_event_invalidates_every_ticket_and_refunding_keeps_them_invalid(): void
    {
        $booking = $this->sellQuantities(2);
        $other = $this->sellTicketTo($booking->event);
        app(BookingCancellations::class)->cancelEvent($booking->event);

        $this->assertSame(EventStatus::Cancelled, $booking->event->fresh()->status);
        $this->assertSame(0, Ticket::valid()->count());

        $refund = $this->refundFor($other);
        app(RefundPayouts::class)->approve($refund, User::factory()->admin()->create());
        app(RefundPayouts::class)->send($refund);
        $this->assertSame(RefundStatus::Completed, $refund->fresh()->status);
        $this->assertSame(0, Ticket::valid()->count());
    }

    public function test_a_completed_refund_invalidates_tickets_by_itself(): void
    {
        $booking = $this->sellQuantities(1);
        app(BookingCancellations::class)->cancelByCustomer($booking);
        Ticket::query()->update(['invalidated_at' => null]);

        $refund = $this->refundFor($booking);
        app(RefundPayouts::class)->approve($refund, User::factory()->admin()->create());
        app(RefundPayouts::class)->send($refund);

        $this->assertSame(0, Ticket::valid()->count());
    }

    public function test_the_confirmation_carries_the_receipt_and_scannable_tickets(): void
    {
        config(['mail.mailers.payment_sandbox' => ['transport' => 'array']]);
        $messages = [];
        EventBus::listen(MessageSent::class, function (MessageSent $event) use (&$messages) {
            $messages[] = $event->message;
        });
        $booking = $this->sellQuantities(2);
        // Even if issuing failed earlier, the confirmation has to come with tickets.
        Ticket::query()->delete();
        PaymentAttempt::query()->update(['email_status' => 'pending']);

        app(SendBookingPaymentEmail::class)->sendPending();
        app(SendBookingPaymentEmail::class)->sendPending();

        $this->assertCount(1, $messages);
        [$receipt, $tickets] = $messages[0]->getAttachments();
        $this->assertSame("RCT-{$booking->reference}.pdf", $receipt->getFilename());
        $this->assertSame("tickets-{$booking->reference}.pdf", $tickets->getFilename());
        $this->assertSame(
            Ticket::orderBy('sequence')->get()->map(fn (Ticket $ticket) => $ticket->token)->all(),
            $this->qrCodesIn($tickets->getBody()),
        );
        $this->assertStringNotContainsString(Ticket::firstOrFail()->token, (string) $messages[0]->getTextBody());
    }

    private function sellQuantities(int ...$quantities): Booking
    {
        $event = Event::factory()->create(['starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(3)]);
        $booking = $this->reserve($event, $quantities);
        app(BookingPayments::class)->start($booking, 'fake', null);
        PaymentAttempt::where('booking_id', $booking->id)->update(['email_status' => null]);

        return $booking->fresh();
    }

    /** @param array<int, int> $quantities */
    private function reserve(Event $event, array $quantities): Booking
    {
        return app(BookingService::class)->create(User::factory()->create(), $event, array_values(array_map(
            fn (int $quantity) => [
                'ticket_type_id' => TicketType::factory()->for($event)->create(['name' => uniqid('Type ', true), 'price' => '500.00'])->id,
                'quantity' => $quantity,
            ], $quantities,
        )));
    }
}
