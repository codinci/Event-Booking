<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EventCatalogTest extends TestCase
{
    use RefreshDatabase;

    private ?User $organizer = null;

    public function test_guest_sees_upcoming_published_events_with_availability(): void
    {
        $event = $this->event(['title' => 'Open event', 'location' => 'Westlands']);
        TicketType::factory()->for($event)->create(['price' => 1500, 'available_quantity' => 0]);

        $this->get(route('events.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Events/Index')
                ->where('filters.search', '')
                ->has('events.data', 1)
                ->where('events.data.0.title', 'Open event')
                ->where('events.data.0.location', 'Westlands')
                ->where('events.data.0.ticket_types.0.price', '1500.00')
                ->where('events.data.0.ticket_types.0.available_quantity', 0));
    }

    public function test_draft_cancelled_and_started_events_are_hidden_even_from_search(): void
    {
        $this->event(['title' => 'Show visible']);
        $this->event(['title' => 'Show draft', 'status' => EventStatus::Draft]);
        $this->event(['title' => 'Show cancelled', 'status' => EventStatus::Cancelled]);
        $this->event(['title' => 'Show started', 'starts_at' => now()->subMinute()]);

        // The hidden titles also match, so an ungrouped OR in the search would leak them.
        $this->assertTitles(['Show visible'], []);
        $this->assertTitles(['Show visible'], ['search' => 'show']);
    }

    public function test_pages_hold_twelve_events_soonest_first_with_ties_broken_by_id(): void
    {
        $tied = now()->addDays(5);
        $ids = collect(range(1, 14))->map(fn () => $this->event(['starts_at' => $tied])->id);
        $soonest = $this->event(['starts_at' => now()->addDay()])->id;
        $expected = [$soonest, ...$ids];

        $first = $this->events([]);
        $second = $this->events(['page' => 2]);

        $this->assertSame(array_slice($expected, 0, 12), array_column($first['data'], 'id'));
        $this->assertSame(array_slice($expected, 12), array_column($second['data'], 'id'));
        $this->assertSame(15, $first['total']);
        $this->assertNull($first['prev_page_url']);
        $this->assertNull($second['next_page_url']);
    }

    #[DataProvider('searches')]
    public function test_search_matches_title_venue_and_location(string $search): void
    {
        $this->event(['title' => 'Jazz Night', 'venue' => 'Alliance Hall', 'location' => 'Westlands']);
        $this->event(['title' => 'Other', 'venue' => 'Elsewhere', 'location' => null]);

        $this->assertTitles(['Jazz Night'], ['search' => $search]);
    }

    /** @return array<string, array{string}> */
    public static function searches(): array
    {
        return [
            'title' => ['jazz'],
            'venue' => ['alliance'],
            'location' => ['WESTLANDS'],
            'surrounding spaces' => ['  jazz  '],
        ];
    }

    public function test_search_treats_like_wildcards_literally(): void
    {
        $this->event(['title' => '100% Live!']);
        $this->event(['title' => '1000 Voices']);
        $this->event(['title' => 'dev_day']);
        $this->event(['title' => 'dev day']);

        $this->assertTitles(['100% Live!'], ['search' => '100%']);
        $this->assertTitles(['dev_day'], ['search' => 'dev_day']);
        $this->assertTitles(['100% Live!'], ['search' => 'live!']);
    }

    public function test_search_finds_events_beyond_the_first_page_and_stays_in_page_links(): void
    {
        foreach (range(1, 13) as $day) {
            $this->event(['title' => "Early {$day}", 'starts_at' => now()->addDays($day)]);
        }
        foreach (range(1, 13) as $day) {
            $this->event(['title' => "R&B {$day}", 'starts_at' => now()->addDays(30 + $day)]);
        }

        $first = $this->events(['search' => 'R&B']);
        $this->assertCount(12, $first['data']);
        $this->assertSame(13, $first['total']);
        $this->assertSame('R&B 1', $first['data'][0]['title']);

        $this->get($first['next_page_url'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.search', 'R&B')
                ->has('events.data', 1)
                ->where('events.data.0.title', 'R&B 13'));
    }

    public function test_empty_and_malformed_searches_are_handled(): void
    {
        $this->assertTitles([], []);

        $this->event(['title' => 'Only event']);

        $this->assertTitles([], ['search' => 'nothing like it']);
        $this->assertTitles(['Only event'], ['search' => ['unexpected' => 'array']]);
        $this->assertTitles(['Only event'], ['search' => '   ']);
    }

    public function test_page_past_the_end_redirects_to_the_last_page_and_keeps_the_search(): void
    {
        $this->event(['title' => 'Jazz Night']);

        $this->get(route('events.index', ['search' => 'jazz', 'page' => 9]))
            ->assertRedirect(route('events.index', ['search' => 'jazz', 'page' => 1]));
    }

    public function test_query_count_does_not_grow_with_the_number_of_cards(): void
    {
        $this->eventWithTickets();
        $one = $this->countQueries();

        foreach (range(1, 11) as $ignored) {
            $this->eventWithTickets();
        }

        $this->assertSame($one, $this->countQueries());
    }

    /** @param array<string, mixed> $attributes */
    private function event(array $attributes): Event
    {
        $this->organizer ??= User::factory()->organizer()->create();

        return Event::factory()->for($this->organizer, 'organizer')->create($attributes);
    }

    private function eventWithTickets(): void
    {
        TicketType::factory()->for($this->event([]))->create();
    }

    private function countQueries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('events.index'))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function events(array $query): array
    {
        return $this->get(route('events.index', $query))->assertOk()->inertiaProps('events');
    }

    /**
     * @param  list<string>  $titles
     * @param  array<string, mixed>  $query
     */
    private function assertTitles(array $titles, array $query): void
    {
        $this->assertSame($titles, array_column($this->events($query)['data'], 'title'));
    }
}
