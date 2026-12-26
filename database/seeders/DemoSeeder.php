<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Opt-in reviewer demo: php artisan db:seed --class=DemoSeeder
 *
 * Safe to run again. Existing demo accounts, bookings and ticket stock are left
 * alone; only demo events that have already started get a new upcoming date.
 */
class DemoSeeder extends Seeder
{
    public const ORGANIZER_EMAIL = 'demo.organizer@example.com';

    public const ATTENDEE_EMAIL = 'demo.attendee@example.com';

    public function run(): void
    {
        // The demo accounts have a published password, so they must never exist on a real deployment.
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('DemoSeeder only runs in the local and testing environments.');
        }

        DB::transaction(function () {
            $organizer = $this->user(self::ORGANIZER_EMAIL, 'Demo Organizer', UserRole::Organizer);
            $attendee = $this->user(self::ATTENDEE_EMAIL, 'Demo Attendee', UserRole::User);

            foreach ($this->events() as $data) {
                $this->event($organizer, $attendee, $data);
            }
        });
    }

    private function user(string $email, string $name, UserRole $role): User
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $user = new User;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => 'password',
                'email_verified_at' => now(),
                'role' => $role,
            ])->save();
        }

        return $user;
    }

    /**
     * @param  array{title: string, description: string, venue: string, location: string, image_url: string, status: EventStatus, days: int, tickets: list<array{name: string, price: string, quantity: int, booked: int}>}  $data
     */
    private function event(User $organizer, User $attendee, array $data): void
    {
        $startsAt = now()->addDays($data['days'])->setTime(15, 0);
        $dates = ['starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(3)];

        $event = Event::query()
            ->where('organizer_id', $organizer->id)
            ->where('title', $data['title'])
            ->first();

        if ($event !== null) {
            if ($event->starts_at->isPast()) {
                $event->update($dates);
            }

            return;
        }

        $event = Event::create([
            'organizer_id' => $organizer->id,
            'title' => $data['title'],
            'description' => $data['description'],
            'venue' => $data['venue'],
            'location' => $data['location'],
            'image_url' => $data['image_url'],
            'status' => $data['status'],
            ...$dates,
        ]);

        foreach ($data['tickets'] as $ticket) {
            $ticketType = $event->ticketTypes()->create([
                'name' => $ticket['name'],
                'price' => $ticket['price'],
                'quantity' => $ticket['quantity'],
                'available_quantity' => $ticket['quantity'] - $ticket['booked'],
            ]);

            if ($ticket['booked'] > 0) {
                // Marked paid with no payment attempt: the demo never invents a payment
                // record, so there is no receipt, revenue or refund for this booking.
                $total = number_format((float) $ticket['price'] * $ticket['booked'], 2, '.', '');

                $event->bookings()->create([
                    'user_id' => $attendee->id,
                    'reference' => 'BK-DEMO-'.$event->id,
                    'status' => BookingStatus::Confirmed,
                    'payment_status' => PaymentStatus::Paid,
                    'total_amount' => $total,
                ])->items()->create([
                    'ticket_type_id' => $ticketType->id,
                    'quantity' => $ticket['booked'],
                    'unit_price' => $ticket['price'],
                    'total' => $total,
                ]);
            }
        }
    }

    /**
     * At most one ticket type per event may have booked tickets, because each
     * event gets a single demo booking.
     *
     * @return list<array{title: string, description: string, venue: string, location: string, image_url: string, status: EventStatus, days: int, tickets: list<array{name: string, price: string, quantity: int, booked: int}>}>
     */
    private function events(): array
    {
        return [
            [
                'title' => 'Demo: Nairobi Tech Summit',
                'description' => 'Fictional demo event. A day of talks and workshops for people building software in Kenya.',
                'venue' => 'KICC',
                'location' => 'Nairobi CBD',
                'image_url' => 'https://images.unsplash.com/photo-1505373877841-8d25f7d46678',
                'status' => EventStatus::Published,
                'days' => 14,
                'tickets' => [
                    ['name' => 'Regular', 'price' => '1500.00', 'quantity' => 100, 'booked' => 0],
                    ['name' => 'VIP', 'price' => '5000.00', 'quantity' => 10, 'booked' => 0],
                ],
            ],
            [
                'title' => 'Demo: Founders Dinner',
                'description' => 'Fictional demo event. A small dinner that has sold out, so its tickets cannot be booked.',
                'venue' => 'Radisson Blu',
                'location' => 'Upper Hill, Nairobi',
                'image_url' => 'https://images.unsplash.com/photo-1511578314322-379afb476865',
                'status' => EventStatus::Published,
                'days' => 21,
                'tickets' => [
                    ['name' => 'Table seat', 'price' => '3500.00', 'quantity' => 2, 'booked' => 2],
                ],
            ],
            [
                'title' => 'Demo: Music & Arts Festival',
                'description' => 'Fictional demo event. Live music and visual art, with only one VIP ticket on sale.',
                'venue' => 'Sarit Expo Centre',
                'location' => 'Westlands, Nairobi',
                'image_url' => 'https://images.unsplash.com/photo-1492684223066-81342ee5ff30',
                'status' => EventStatus::Published,
                'days' => 30,
                'tickets' => [
                    ['name' => 'Regular', 'price' => '2000.00', 'quantity' => 200, 'booked' => 0],
                    ['name' => 'VIP', 'price' => '6000.00', 'quantity' => 1, 'booked' => 0],
                ],
            ],
            [
                'title' => 'Demo: Laravel & Vue Meetup',
                'description' => 'Fictional demo event. Still a draft, so only its organizer can see it.',
                'venue' => 'iHub',
                'location' => 'Kilimani, Nairobi',
                'image_url' => 'https://images.unsplash.com/photo-1540575467063-178a50c2df87',
                'status' => EventStatus::Draft,
                'days' => 45,
                'tickets' => [
                    ['name' => 'Regular', 'price' => '500.00', 'quantity' => 50, 'booked' => 0],
                ],
            ],
        ];
    }
}
