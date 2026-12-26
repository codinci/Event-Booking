<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\User;
use App\Payments\BookingCancellations;
use App\Tickets\TicketCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesPayments;
use Tests\TestCase;

class CheckInTest extends TestCase
{
    use CreatesPayments;
    use RefreshDatabase;

    private Booking $booking;

    private Event $event;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->booking = $this->sell();
        $this->event = $this->booking->event;
        $this->ticket = Ticket::firstOrFail();
    }

    public function test_the_organizer_admits_a_ticket_once(): void
    {
        $this->travelTo($this->event->starts_at->subHour());

        $response = $this->scan($this->ticket->token)->assertOk()
            ->assertJson(['result' => 'admitted', 'attendance' => ['issued' => 1, 'checked_in' => 1]])
            ->assertJsonPath('ticket.code', TicketCode::display($this->ticket->code));
        $response->assertDontSee($this->ticket->token)->assertDontSee($this->booking->user->name)->assertDontSee($this->booking->user->email);
        $admittedAt = $this->ticket->fresh()->checked_in_at;
        $this->assertSame($this->event->organizer_id, $this->ticket->fresh()->checked_in_by);

        $this->travel(10)->minutes();
        $this->scan($this->ticket->token)->assertJson(['result' => 'duplicate', 'attendance' => ['checked_in' => 1]]);
        $this->assertTrue($admittedAt->equalTo($this->ticket->fresh()->checked_in_at));
    }

    #[DataProvider('typedCodes')]
    public function test_the_printed_code_works_however_it_is_typed(callable $typed): void
    {
        $this->travelTo($this->event->starts_at);

        $this->scan($typed(TicketCode::display($this->ticket->code)))->assertJson(['result' => 'admitted']);
        $this->scan($this->ticket->token)->assertJson(['result' => 'duplicate']);
    }

    /** @return array<string, array{callable(string): string}> */
    public static function typedCodes(): array
    {
        return [
            'as printed' => [fn (string $code) => $code],
            'lower case without a dash' => [fn (string $code) => strtolower(str_replace('-', '', $code))],
            'spaces' => [fn (string $code) => ' '.str_replace('-', ' ', $code).' '],
        ];
    }

    public function test_only_the_events_own_organizer_can_check_in(): void
    {
        $this->travelTo($this->event->starts_at);
        $page = route('organizer.events.check-in', $this->event);
        $scan = route('organizer.events.check-in.store', $this->event);
        $data = ['ticket' => $this->ticket->token];

        $this->get($page)->assertRedirect(route('login'));
        $this->postJson($scan, $data)->assertUnauthorized();

        foreach ([User::factory()->create(), $this->booking->user, User::factory()->organizer()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->get($page)->assertForbidden();
            $this->actingAs($user)->postJson($scan, $data)->assertForbidden();
        }

        // An owner who has lost the organizer role is out too.
        $this->event->organizer->forceFill(['role' => 'user'])->save();
        $this->actingAs($this->event->organizer->fresh())->postJson($scan, $data)->assertForbidden();
        $this->assertNull($this->ticket->fresh()->checked_in_at);
    }

    public function test_unverified_organizers_cannot_check_in(): void
    {
        $this->event->organizer->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($this->event->organizer->fresh())->get(route('organizer.events.check-in', $this->event))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_fake_and_other_events_tickets_get_the_same_answer(): void
    {
        $this->travelTo($this->event->starts_at);
        $other = $this->sell();
        $foreign = Ticket::where('booking_id', $other->id)->firstOrFail();

        $answers = [];
        foreach ([$foreign->token, $foreign->code, TicketCode::newToken(), 'ABCDE-FGHJK', 'https://example.com', 'GTR1.short'] as $input) {
            $answers[] = $this->scan($input)->assertJson(['result' => 'unknown', 'ticket' => null])->json();
        }

        $this->assertCount(1, array_unique($answers, SORT_REGULAR));
        $this->assertNull($foreign->fresh()->checked_in_at);
        $this->scan('')->assertUnprocessable();
        $this->scan(str_repeat('A', 201))->assertUnprocessable();
    }

    public function test_cancelled_tickets_are_refused_and_leave_the_count(): void
    {
        app(BookingCancellations::class)->cancelByCustomer($this->booking);
        $this->travelTo($this->event->starts_at);

        $this->scan($this->ticket->token)->assertJson(['result' => 'cancelled', 'attendance' => ['issued' => 0, 'checked_in' => 0]]);
    }

    public function test_the_booking_state_is_checked_even_if_the_ticket_was_not_invalidated(): void
    {
        $this->travelTo($this->event->starts_at);
        $this->booking->update(['payment_status' => 'refund_pending']);

        $this->scan($this->ticket->token)->assertJson(['result' => 'cancelled']);
    }

    public function test_check_in_is_only_open_around_the_event(): void
    {
        $this->travelTo($this->event->starts_at->subHours(25));
        $this->scan($this->ticket->token)->assertJson(['result' => 'too_early']);

        $this->travelTo($this->event->ends_at->addMinute());
        $this->scan($this->ticket->token)->assertJson(['result' => 'ended']);
        $this->assertNull($this->ticket->fresh()->checked_in_at);
    }

    public function test_a_used_ticket_can_no_longer_be_cancelled_by_the_customer(): void
    {
        config(['payments.check_in_opens_hours' => 48]);
        $this->travelTo($this->event->starts_at->subHours(30));
        $this->scan($this->ticket->token)->assertJson(['result' => 'admitted']);

        $this->actingAs($this->booking->user)->post(route('bookings.cancel', $this->booking))->assertSessionHasErrors('booking');
        $this->get(route('bookings.show', $this->booking))->assertInertia(fn (Assert $page) => $page
            ->where('cancellation', null)->where('tickets.list.0.status', 'used'));
    }

    public function test_the_page_shows_attendance_without_tokens_or_names(): void
    {
        $this->travelTo($this->event->starts_at);
        $this->scan($this->ticket->token);

        $this->get(route('organizer.events.check-in', $this->event))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Organizer/Events/CheckIn', false)
                ->where('isOpen', true)
                ->where('attendance', ['issued' => 1, 'checked_in' => 1])
                ->has('recent', 1))
            ->assertDontSee($this->ticket->token, false)
            ->assertDontSee($this->booking->user->email, false);
    }

    /** @return TestResponse<JsonResponse> */
    private function scan(string $input): TestResponse
    {
        return $this->actingAs($this->event->organizer)
            ->postJson(route('organizer.events.check-in.store', $this->event), ['ticket' => $input]);
    }
}
