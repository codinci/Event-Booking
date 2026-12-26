<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EventDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, string>  $filters
     * @param  list<string>  $expected
     */
    #[DataProvider('filters')]
    public function test_filters_narrow_the_list(array $filters, array $expected): void
    {
        $this->travelTo('2027-03-01 09:00:00');
        $this->event('Jazz', '2027-03-10 18:00', EventCategory::Music, 'Westlands, Nairobi', [1000, 9000]);
        $this->event('Run', '2027-03-20 07:00', EventCategory::Sports, 'Kisumu', [500]);
        $this->event('Talk', '2027-04-02 09:00', null, 'Westlands, Nairobi', [3000]);

        $this->get(route('events.index', $filters))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('events.data', fn ($events) => collect($events)->pluck('title')->all() === $expected));
    }

    /** @return array<string, array{array<string, string>, list<string>}> */
    public static function filters(): array
    {
        return [
            'none' => [[], ['Jazz', 'Run', 'Talk']],
            'category' => [['category' => 'music'], ['Jazz']],
            'location' => [['location' => 'westlands'], ['Jazz', 'Talk']],
            'the last day counts' => [['from' => '2027-03-10', 'to' => '2027-03-20'], ['Jazz', 'Run']],
            'lowest price' => [['min_price' => '3000'], ['Jazz', 'Talk']],
            'highest price' => [['max_price' => '500'], ['Run']],
            // Jazz has a ticket below this range and one above, but none inside it.
            'price range' => [['min_price' => '2000', 'max_price' => '4000'], ['Talk']],
            'together' => [['location' => 'westlands', 'to' => '2027-03-31'], ['Jazz']],
            'nonsense is ignored' => [['category' => 'x', 'from' => 'soon', 'min_price' => '-1'], ['Jazz', 'Run', 'Talk']],
        ];
    }

    public function test_filters_stay_in_the_pagination_links(): void
    {
        Event::factory()->count(20)->create(['status' => EventStatus::Published, 'starts_at' => now()->addWeek(), 'category' => 'food']);

        $this->get(route('events.index', ['category' => 'food']))->assertInertia(fn (Assert $page) => $page
            ->where('filters.category', 'food')
            ->where('events.next_page_url', fn (string $url) => str_contains($url, 'category=food') && str_contains($url, 'page=2')));
    }

    public function test_the_home_page_features_the_next_events_with_tickets_left(): void
    {
        $this->event('Sold out', '+1 day', tickets: [100], available: 0);
        $this->event('Later', '+9 days', tickets: [100]);
        $this->event('Sooner', '+2 days', tickets: [100]);

        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('featuredEvents', fn ($events) => collect($events)->pluck('title')->all() === ['Sooner', 'Later']));
    }

    public function test_an_organizers_page_shows_only_what_is_public(): void
    {
        $organizer = User::factory()->organizer()->create(['organizer_bio' => 'We put on concerts.']);
        $this->event('Theirs', '+2 days', organizer: $organizer);
        $this->event('Someone else', '+2 days');
        Event::factory()->create(['organizer_id' => $organizer->id, 'title' => 'Draft', 'status' => EventStatus::Draft, 'starts_at' => now()->addDay()]);

        $this->get(route('organizers.show', $organizer->id))->assertOk()
            ->assertDontSee($organizer->email)
            ->assertInertia(fn (Assert $page) => $page
                ->where('organizer.bio', 'We put on concerts.')
                ->missing('organizer.email')
                ->has('events.data', 1)->where('events.data.0.title', 'Theirs'));
    }

    public function test_people_who_have_published_nothing_have_no_page(): void
    {
        $attendee = User::factory()->create();
        $organizer = User::factory()->organizer()->create();
        Event::factory()->create(['organizer_id' => $organizer->id, 'status' => EventStatus::Draft]);

        foreach ([$attendee->id, $organizer->id, 999999] as $id) {
            $this->get(route('organizers.show', $id))->assertNotFound();
        }
    }

    public function test_an_organizer_saves_category_gallery_and_venue_details(): void
    {
        $event = Event::factory()->create(['status' => EventStatus::Draft, 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHour()]);
        $data = [
            'title' => 'Updated', 'venue' => 'The Warehouse',
            'starts_at' => now()->addWeek()->toDateTimeString(), 'ends_at' => now()->addWeek()->addHour()->toDateTimeString(),
            'category' => 'arts', 'venue_details' => 'Use the side door.', 'gallery_urls' => ['https://images.example.com/a.jpg'],
        ];

        $this->actingAs($event->organizer)->put(route('organizer.events.update', $event), $data)->assertSessionHasNoErrors();
        $event->refresh();
        $this->assertSame(EventCategory::Arts, $event->category);
        $this->assertSame(['https://images.example.com/a.jpg'], $event->gallery_urls);
        $this->assertSame('Use the side door.', $event->venue_details);

        $this->put(route('organizer.events.update', $event), [...$data, 'category' => 'nope', 'gallery_urls' => ['javascript:alert(1)']])
            ->assertSessionHasErrors(['category', 'gallery_urls.0']);
    }

    public function test_adding_tickets_puts_them_on_sale(): void
    {
        $event = $this->event('Show', '+7 days', tickets: [100], available: 4);
        $type = $event->ticketTypes()->firstOrFail();
        $update = fn (int $quantity) => $this->actingAs($event->organizer)->put(route('organizer.events.update', $event), [
            'title' => 'Show', 'venue' => 'Hall', 'starts_at' => $event->starts_at->toDateTimeString(), 'ends_at' => $event->ends_at->toDateTimeString(),
            'ticket_types' => [['id' => $type->id, 'name' => 'Regular', 'price' => '100', 'quantity' => $quantity]],
        ]);

        // Ten were made and six are sold.
        $update(25)->assertRedirect();
        $this->assertSame(19, $type->refresh()->available_quantity);
        $update(6)->assertRedirect();
        $this->assertSame(0, $type->refresh()->available_quantity);
        $update(5)->assertStatus(422);
        $this->assertSame(6, $type->refresh()->quantity);
    }

    /** @param  list<int>  $tickets  Prices in shillings. */
    private function event(string $title, string $startsAt, ?EventCategory $category = null, string $location = 'Nairobi', array $tickets = [], ?User $organizer = null, int $available = 10): Event
    {
        $startsAt = now()->parse($startsAt);
        $event = Event::factory()->create([
            'title' => $title, 'status' => EventStatus::Published, 'category' => $category, 'venue' => 'Hall', 'location' => $location,
            'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(2),
            'organizer_id' => $organizer->id ?? User::factory()->organizer(),
        ]);

        foreach ($tickets as $price) {
            TicketType::factory()->for($event)->create(['name' => "KES {$price}", 'price' => $price, 'quantity' => 10, 'available_quantity' => $available]);
        }

        return $event;
    }
}
