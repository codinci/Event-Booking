<?php

namespace Database\Seeders;

use App\Demo\DemoMode;
use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\PaymentAttempt;
use App\Models\PayoutDestination;
use App\Models\Refund;
use App\Models\Ticket;
use App\Models\User;
use App\Payments\BookingCancellations;
use App\Payments\BookingPayments;
use App\Payments\OrganizerWallet;
use App\Payments\RefundPayouts;
use App\Payments\WithdrawalPayouts;
use App\services\BookingService;
use App\Tickets\CheckIn;
use App\Tickets\TicketCode;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The invented data in the public demo. Every person, event and shilling is made
 * up. Sales, refunds and withdrawals go through the same code as real ones, at
 * pretend past dates, so the reports add up.
 *
 * @phpstan-type EventData array{title: string, description: string, category: EventCategory, venue: string, location: string, venue_details: string, image: string, gallery?: list<string>, start: int, hour: int, days?: int, hours?: int, tickets: list<array{0: string, 1: string, 2: int}>, status?: EventStatus, sales?: int}
 */
class DemoWorkspaceSeeder extends Seeder
{
    /** Role => the account that a click on it signs in to. */
    public const ACCOUNTS = [
        'attendee' => 'attendee@demo.example',
        'organizer' => 'organizer@demo.example',
        'admin' => 'admin@demo.example',
    ];

    private const BUYERS = [
        'Amina Demo', 'Brian Demo', 'Caro Demo', 'Dennis Demo', 'Esther Demo', 'Farah Demo', 'George Demo', 'Halima Demo',
        'Ian Demo', 'Joy Demo', 'Kevin Demo', 'Leila Demo', 'Moses Demo', 'Njeri Demo', 'Otis Demo', 'Purity Demo',
        'Quincy Demo', 'Rehema Demo', 'Sam Demo', 'Tabitha Demo', 'Umar Demo', 'Violet Demo', 'Wambui Demo', 'Yusuf Demo',
    ];

    private string $password;

    private CarbonImmutable $today;

    public function run(): void
    {
        if (! DemoMode::active()) {
            throw new RuntimeException('DemoWorkspaceSeeder only runs in demo mode.');
        }

        // Nobody knows this password, and signing in with one is switched off anyway.
        $this->password = Hash::make(Str::random(64));
        $this->today = CarbonImmutable::now('Africa/Nairobi')->startOfDay()->utc();

        $attendee = $this->user(self::ACCOUNTS['attendee'], 'Alex Demo', UserRole::User);
        $organizer = $this->user(self::ACCOUNTS['organizer'], 'Savanna Sessions', UserRole::Organizer,
            'We put on concerts, talks and food events around Nairobi. We are invented, and so are our events.');
        $admin = $this->user(self::ACCOUNTS['admin'], 'Morgan Demo', UserRole::Admin);
        $other = $this->user('lakeside@demo.example', 'Lakeside Collective', UserRole::Organizer,
            'Outdoor and community events in Kisumu and beyond. Also invented.');
        $this->user('hopeful@demo.example', 'Rift Valley Runners', UserRole::User)
            ->forceFill(['organizer_requested_at' => now()->subDays(2)])->save();
        $buyers = array_map(
            fn (string $name) => $this->user(Str::slug($name).'@demo.example', $name, UserRole::User),
            self::BUYERS,
        );
        PayoutDestination::create(['user_id' => $organizer->id, 'phone' => '+254708374149', 'verified_at' => now()->subDays(60)]);

        $events = [];
        foreach ($this->events() as $key => $data) {
            $events[$key] = $this->event($key === 'barbecue' || $key === 'marathon' ? $other : $organizer, $data);
        }

        // In order of time, as they would have happened.
        $steps = [];
        foreach ($this->events() as $key => $data) {
            $opened = min(-14, $data['start'] - 30);
            $closed = min(-1, $data['start'] - 1);

            $sales = $data['sales'] ?? 0;

            foreach (array_slice($buyers, 0, $sales) as $i => $buyer) {
                // More people buy as the event gets closer.
                $progress = sqrt(($i + 1) / $sales);
                $day = (int) round($opened + ($closed - $opened) * $progress);
                $steps[] = [$day, 9 + ($i * 5) % 11, fn () => $this->buy($buyer, $events[$key], $i)];
            }
        }
        $steps[] = [-5, 10, fn () => $this->buy($attendee, $events['design'], 0)];
        $steps[] = [-4, 12, fn () => $this->buy($attendee, $events['sessions'], 0)];
        $steps[] = [-46, 12, fn () => $this->buy($attendee, $events['coffee'], 0)];
        $steps[] = [-24, 8, fn () => $this->withdraw($organizer, 20_000_00)];
        $steps[] = [-6, 8, fn () => $this->withdraw($organizer, 15_000_00)];
        // One refund that has been paid, and one for the admin to decide on.
        $steps[] = [-3, 20, fn () => $this->cancel($buyers[1], $events['sessions'], $admin)];
        $steps[] = [-1, 21, fn () => $this->cancel($buyers[4], $events['summit'])];

        usort($steps, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        foreach ($steps as [$day, $hour, $step]) {
            $this->at($this->today->addDays($day)->addHours($hour), $step);
        }

        $this->at($this->today->subHours(8), fn () => $this->admitSome($events['design'], $organizer, 7));
        foreach (['coffee', 'market', 'film'] as $key) {
            $this->at($events[$key]->starts_at->toImmutable()->addHour(), fn () => $this->admitSome($events[$key], $organizer, 1000));
        }

        // Nothing is waiting to be sent when a visitor opens their copy.
        PaymentAttempt::query()->update(['email_status' => 'simulated']);
    }

    private function user(string $email, string $name, UserRole $role, ?string $bio = null): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => $this->password,
            'email_verified_at' => now(),
            'role' => $role,
            'organizer_bio' => $bio,
        ])->save();

        return $user;
    }

    /** @param  EventData  $data */
    private function event(User $organizer, array $data): Event
    {
        $image = fn (string $id) => 'https://images.unsplash.com/photo-'.$id;
        $startsAt = $this->today->addDays($data['start'])->addHours($data['hour']);

        $event = Event::create([
            'organizer_id' => $organizer->id,
            'title' => $data['title'],
            'description' => $data['description'],
            'category' => $data['category'],
            'venue' => $data['venue'],
            'location' => $data['location'],
            'venue_details' => $data['venue_details'],
            'image_url' => $image($data['image']),
            'gallery_urls' => array_map($image, $data['gallery'] ?? []) ?: null,
            'status' => $data['status'] ?? EventStatus::Published,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addDays($data['days'] ?? 0)->addHours($data['hours'] ?? 4),
        ]);

        foreach ($data['tickets'] as [$name, $price, $quantity]) {
            $event->ticketTypes()->create([
                'name' => $name, 'price' => $price, 'quantity' => $quantity, 'available_quantity' => $quantity,
            ]);
        }

        return $event;
    }

    private function buy(User $buyer, Event $event, int $index): void
    {
        $types = $event->ticketTypes()->orderBy('id')->get()->values();
        // Every fourth buyer takes the dearer ticket.
        $type = $types[$index % 4 === 3 && $types->count() > 1 ? 1 : 0];
        $quantity = min(1 + $index % 3, $type->available_quantity);

        if ($quantity < 1) {
            return;
        }

        $booking = app(BookingService::class)->create($buyer, $event, [['ticket_type_id' => $type->id, 'quantity' => $quantity]]);
        app(BookingPayments::class)->start($booking, 'fake', null);
    }

    private function cancel(User $buyer, Event $event, ?User $admin = null): void
    {
        $booking = $buyer->bookings()->where('event_id', $event->id)->firstOrFail();
        app(BookingCancellations::class)->cancelByCustomer($booking);

        if ($admin) {
            $refund = Refund::where('booking_id', $booking->id)->firstOrFail();
            app(RefundPayouts::class)->approve($refund, $admin);
            app(RefundPayouts::class)->send($refund->refresh());
        }
    }

    private function withdraw(User $organizer, int $amount): void
    {
        app(OrganizerWallet::class)->withdraw($organizer, $amount, (string) Str::uuid());
        app(WithdrawalPayouts::class)->processDue();
    }

    private function admitSome(Event $event, User $staff, int $limit): void
    {
        Ticket::where('event_id', $event->id)->orderBy('id')->limit($limit)->get()
            ->each(fn (Ticket $ticket) => app(CheckIn::class)->admit($event, TicketCode::display($ticket->code), $staff));
    }

    private function at(CarbonImmutable $time, Closure $step): void
    {
        CarbonImmutable::setTestNow($time);

        try {
            $step();
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    /**
     * "start" counts days from today, and "hour" is Nairobi time.
     *
     * @return array<string, EventData>
     */
    private function events(): array
    {
        return [
            // Past
            'coffee' => [
                'title' => 'Coffee Cupping Morning', 'category' => EventCategory::Food,
                'description' => 'Taste six coffees from around Mount Kenya and learn to tell them apart.',
                'venue' => 'The Roastery', 'location' => 'Karen, Nairobi', 'venue_details' => 'Parking on site.',
                'image' => '1447933601403-0c6688de566e', 'start' => -40, 'hour' => 9, 'hours' => 3,
                'tickets' => [['Seat', '1800.00', 60]], 'sales' => 18,
            ],
            'market' => [
                'title' => 'Makers Market', 'category' => EventCategory::Arts,
                'description' => 'Forty small studios selling what they make, with workshops through the day.',
                'venue' => 'The Alchemist', 'location' => 'Westlands, Nairobi', 'venue_details' => 'Entrance on Parklands Road.',
                'image' => '1513364776144-60967b0f800f', 'start' => -26, 'hour' => 10, 'hours' => 8,
                'tickets' => [['Entry', '800.00', 200], ['Entry and workshop', '2500.00', 40]], 'sales' => 22,
            ],
            'film' => [
                'title' => 'Short Film Night', 'category' => EventCategory::Arts,
                'description' => 'Six new short films, and the people who made them.',
                'venue' => 'The Screening Room', 'location' => 'Kileleshwa, Nairobi', 'venue_details' => 'Ground floor, with space for wheelchairs in row F.',
                'image' => '1489599849927-2ee91cede3ba', 'start' => -9, 'hour' => 18,
                'tickets' => [['Standard', '1200.00', 120], ['Front rows', '2200.00', 20]], 'sales' => 20,
            ],
            // Open right now, so there is always something to check in to.
            'design' => [
                'title' => 'Nairobi Design Week', 'category' => EventCategory::Business,
                'description' => 'Talks, studio visits and an exhibition. One pass covers every day.',
                'venue' => 'Shifteye Gallery', 'location' => 'Kilimani, Nairobi', 'venue_details' => 'Second floor. There is a lift.',
                'image' => '1511578314322-379afb476865', 'start' => -1, 'hour' => 9, 'days' => 4, 'hours' => 9,
                'tickets' => [['Week pass', '3500.00', 80], ['Patron', '7500.00', 10]], 'sales' => 16,
            ],
            // Coming up
            'sessions' => [
                'title' => 'Nairobi Night Sessions', 'category' => EventCategory::Music,
                'description' => 'Three live acts and a closing DJ set. Doors open an hour early, and the kitchen stays open until the last song.',
                'venue' => 'The Warehouse', 'location' => 'Westlands, Nairobi',
                'venue_details' => "The entrance is on the car park side.\nStep-free access throughout.\nTaxis stop at the main gate.",
                'image' => '1514525253161-7a46d19cd819',
                'gallery' => ['1470229722913-7c0e2dbbafd3', '1459749411175-04bf5292ceea'],
                'start' => 5, 'hour' => 17,
                'tickets' => [['General', '2000.00', 80], ['Table for the evening', '6000.00', 8]], 'sales' => 19,
            ],
            'summit' => [
                'title' => 'Nairobi Tech Summit', 'category' => EventCategory::Technology,
                'description' => 'A day of talks and workshops for people building software in Kenya.',
                'venue' => 'Garden Conference Centre', 'location' => 'Nairobi CBD', 'venue_details' => 'Bring your ticket on your phone. Lunch is included.',
                'image' => '1505373877841-8d25f7d46678', 'gallery' => ['1540575467063-178a50c2df87', '1475721027785-f74eccf877e2'],
                'start' => 12, 'hour' => 8, 'hours' => 9,
                'tickets' => [['Standard', '3500.00', 150], ['With workshop', '6500.00', 30]], 'sales' => 14,
            ],
            'barbecue' => [
                'title' => 'Lakeside Community Barbecue', 'category' => EventCategory::Community,
                'description' => 'A long lunch by the water. Everything we make goes to the beach clean-up fund.',
                'venue' => 'Dunga Beach', 'location' => 'Kisumu', 'venue_details' => 'Meet at the pier.',
                'image' => '1555939594-58d7cb561ad1', 'start' => 8, 'hour' => 9, 'hours' => 5,
                'tickets' => [['Lunch included', '500.00', 100]], 'sales' => 9,
            ],
            'pottery' => [
                'title' => 'Pottery for Beginners', 'category' => EventCategory::Education,
                'description' => 'Make two pieces on the wheel. We fire them and post them to you.',
                'venue' => 'Clay Studio', 'location' => 'Lavington, Nairobi', 'venue_details' => 'Wear something you do not mind getting dirty.',
                'image' => '1493106641515-6b5631de4bb9', 'start' => 9, 'hour' => 14, 'hours' => 3,
                'tickets' => [['Seat', '4500.00', 6]], 'sales' => 4,
            ],
            'marathon' => [
                'title' => 'Lake City Half Marathon', 'category' => EventCategory::Sports,
                'description' => 'Ten or twenty-one kilometres on closed roads, with water every five.',
                'venue' => 'Jomo Kenyatta Sports Ground', 'location' => 'Kisumu', 'venue_details' => 'Collect your number from 5:30.',
                'image' => '1452626038306-9aae5e071dd3', 'start' => 23, 'hour' => 7, 'hours' => 6,
                'tickets' => [['10 km', '1500.00', 200], ['21 km', '2000.00', 150]], 'sales' => 7,
            ],
            'festival' => [
                'title' => 'Music and Arts Festival', 'category' => EventCategory::Music,
                'description' => 'Two stages, thirty artists, and food from every corner of the city.',
                'venue' => 'Uhuru Gardens', 'location' => "Lang'ata, Nairobi", 'venue_details' => 'Gates open at noon. No glass bottles.',
                'image' => '1492684223066-81342ee5ff30', 'gallery' => ['1470229722913-7c0e2dbbafd3', '1514525253161-7a46d19cd819'],
                'start' => 34, 'hour' => 12, 'hours' => 11,
                'tickets' => [['Day ticket', '2500.00', 500], ['Backstage', '9000.00', 1]], 'sales' => 5,
            ],
            'supper' => [
                'title' => 'Swahili Supper Club', 'category' => EventCategory::Food,
                'description' => 'Five courses from the coast at one long table. Still a draft: publish it to start selling.',
                'venue' => 'The Old House', 'location' => 'Kilimani, Nairobi', 'venue_details' => 'Tell us about allergies in advance.',
                'image' => '1414235077428-338989a2e8c0', 'start' => 41, 'hour' => 19, 'hours' => 4,
                'tickets' => [['Seat at the table', '5500.00', 24]], 'status' => EventStatus::Draft,
            ],
        ];
    }
}
