<?php

namespace Database\Seeders;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/** Data for tests/load. Only runs in the database that its Compose file creates. */
class LoadTestSeeder extends Seeder
{
    public const TICKETS = 100;

    public function run(): void
    {
        if (DB::connection()->getDatabaseName() !== 'gather_load_test' || ! app()->environment('testing')) {
            throw new RuntimeException('LoadTestSeeder only runs in the load test database.');
        }

        $now = now()->toDateTimeString();
        $password = Hash::make('load-test');

        foreach (array_chunk(range(1, 1000), 200) as $numbers) {
            DB::table('users')->insert(array_map(fn (int $number) => [
                'name' => "Load {$number}", 'email' => "load{$number}@load.example", 'password' => $password,
                'email_verified_at' => $now, 'role' => UserRole::User->value, 'created_at' => $now, 'updated_at' => $now,
            ], $numbers));
        }

        $organizer = User::where('email', 'load1000@load.example')->firstOrFail();
        $organizer->forceFill(['role' => UserRole::Organizer])->save();

        // The first event is the one everyone wants. The rest are there to browse.
        foreach (range(1, 300) as $number) {
            $startsAt = now()->addDays(5 + $number % 60);
            $event = Event::create([
                'organizer_id' => $organizer->id, 'title' => $number === 1 ? 'On sale now' : "Event {$number}", 'description' => 'Invented.',
                'venue' => 'Hall '.($number % 12), 'location' => ['Nairobi', 'Kisumu', 'Mombasa'][$number % 3], 'status' => EventStatus::Published,
                'category' => EventCategory::cases()[$number % count(EventCategory::cases())], 'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(3),
            ]);
            $quantity = $number === 1 ? self::TICKETS : 500;
            $event->ticketTypes()->create(['name' => 'Regular', 'price' => 500 + $number * 10, 'quantity' => $quantity, 'available_quantity' => $quantity]);
        }
    }
}
