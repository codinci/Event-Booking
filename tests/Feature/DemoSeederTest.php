<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use App\services\BookingService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_accounts_can_sign_in_and_reach_their_pages(): void
    {
        $this->seed(DemoSeeder::class);

        $this->post(route('login.store'), ['email' => DemoSeeder::ORGANIZER_EMAIL, 'password' => 'password']);
        $this->assertAuthenticatedAs(User::where('email', DemoSeeder::ORGANIZER_EMAIL)->sole());
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('organizer.events.index'))
            ->assertInertia(fn (Assert $page) => $page->has('events.data', 4));

        $attendee = User::where('email', DemoSeeder::ATTENDEE_EMAIL)->sole();
        $this->actingAs($attendee)->get(route('bookings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('bookings', 1)
                ->where('bookings.0.event.title', 'Demo: Founders Dinner'));
        $this->actingAs($attendee)->get(route('dashboard'))->assertForbidden();
    }

    public function test_catalog_shows_available_and_sold_out_demo_events_but_not_the_draft(): void
    {
        $this->seed(DemoSeeder::class);

        $this->get(route('events.index'))->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 3)
            ->where('events.data.0.title', 'Demo: Nairobi Tech Summit')
            ->where('events.data.0.ticket_types.0.available_quantity', 100)
            ->where('events.data.1.title', 'Demo: Founders Dinner')
            ->where('events.data.1.ticket_types.0.available_quantity', 0)
            ->where('events.data.2.title', 'Demo: Music & Arts Festival'));
    }

    public function test_running_again_adds_nothing_and_keeps_inventory_and_accounts(): void
    {
        $this->seed(DemoSeeder::class);

        $attendee = User::where('email', DemoSeeder::ATTENDEE_EMAIL)->sole();
        $attendee->update(['name' => 'Renamed', 'password' => 'changed-password']);
        $event = Event::where('title', 'Demo: Nairobi Tech Summit')->sole();
        $ticket = $event->ticketTypes()->where('name', 'Regular')->sole();
        app(BookingService::class)->create($attendee, $event, [
            ['ticket_type_id' => $ticket->id, 'quantity' => 3],
        ]);
        $before = $this->snapshot();

        $this->travel(1)->days();
        $this->seed(DemoSeeder::class);

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(97, $ticket->refresh()->available_quantity);
    }

    public function test_running_again_reschedules_only_started_events_without_restocking(): void
    {
        $this->seed(DemoSeeder::class);
        $started = Event::where('title', 'Demo: Nairobi Tech Summit')->sole();
        $upcoming = Event::where('title', 'Demo: Music & Arts Festival')->sole();
        $started->ticketTypes()->where('name', 'Regular')->update(['available_quantity' => 40]);

        $this->travel(16)->days();
        $this->seed(DemoSeeder::class);

        $this->assertTrue($started->refresh()->starts_at->isFuture());
        $this->assertTrue($started->ends_at->isAfter($started->starts_at));
        $this->assertEquals($upcoming->starts_at, $upcoming->refresh()->starts_at);
        $this->assertSame(40, $started->ticketTypes()->where('name', 'Regular')->sole()->available_quantity);
        $this->assertDatabaseCount('events', 4);
    }

    public function test_renaming_a_demo_event_does_not_break_the_next_run(): void
    {
        $this->seed(DemoSeeder::class);
        Event::where('title', 'Demo: Founders Dinner')->sole()->update(['title' => 'Renamed dinner']);

        $this->seed(DemoSeeder::class);

        $this->assertDatabaseCount('events', 5);
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_seeding_contacts_nobody_and_records_no_payment(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();

        $this->seed(DemoSeeder::class);

        Http::assertNothingSent();
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('payment_attempts', 0);
    }

    public function test_it_refuses_to_run_outside_local_and_testing(): void
    {
        $this->app['env'] = 'production';

        try {
            (new DemoSeeder)->run();
            $this->fail('DemoSeeder ran in production.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('local and testing', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('events', 0);
    }

    public function test_the_default_seeder_does_not_create_demo_accounts(): void
    {
        $this->seed();

        $this->assertDatabaseMissing('users', ['email' => DemoSeeder::ORGANIZER_EMAIL]);
        $this->assertDatabaseMissing('users', ['email' => DemoSeeder::ATTENDEE_EMAIL]);
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        return [
            'users' => User::orderBy('id')->get()->makeVisible('password')->toArray(),
            'events' => Event::orderBy('id')->get()->toArray(),
            'tickets' => TicketType::orderBy('id')->get()->toArray(),
            'bookings' => Booking::with('items')->orderBy('id')->get()->toArray(),
        ];
    }
}
