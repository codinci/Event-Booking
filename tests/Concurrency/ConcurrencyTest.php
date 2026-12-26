<?php

namespace Tests\Concurrency;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\WithdrawalStatus;
use App\Models\Booking;
use App\Models\Event;
use App\Models\PaymentAttempt;
use App\Models\PayoutDestination;
use App\Models\Refund;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Models\Withdrawal;
use App\Payments\BookingPayments;
use App\Payments\OrganizerWallet;
use App\Payments\RevenueSplit;
use App\services\BookingService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * SQLite allows one writer at a time, so the normal suite can't show that the
 * row locks work. Here several processes do the same thing at the same moment.
 */
class ConcurrencyTest extends TestCase
{
    private const CALLERS = 8;

    private static bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();

        // This empties the database, so it must be the disposable one on this machine.
        $config = DB::connection()->getConfig();
        if ($config['driver'] !== 'mysql' || $config['database'] !== 'gather_concurrency_test' || $config['host'] !== '127.0.0.1') {
            $this->fail('Run this with phpunit.concurrency.xml and a disposable MySQL.');
        }

        if (! self::$migrated) {
            Artisan::call('migrate:fresh');
            self::$migrated = true;

            return;
        }

        DB::statement('set foreign_key_checks = 0');
        foreach (DB::connection()->getSchemaBuilder()->getTableListing('gather_concurrency_test', false) as $table) {
            if ($table !== 'migrations') {
                DB::table($table)->delete();
            }
        }
        DB::statement('set foreign_key_checks = 1');
    }

    public function test_the_last_tickets_are_sold_once(): void
    {
        $type = $this->ticketType(quantity: 3);
        $calls = array_map(fn () => ['book', $this->booking($type, User::factory()->create()->id)], range(1, self::CALLERS));

        $results = $this->together($calls);

        $this->assertCount(3, array_filter($results, fn (array $result) => $result['ok']));
        $this->assertSame(0, $type->refresh()->available_quantity);
        $this->assertSame(3, Booking::count());
    }

    public function test_one_customer_clicking_many_times_gets_one_booking(): void
    {
        $type = $this->ticketType(quantity: 20);
        $user = User::factory()->create();

        $results = $this->together(array_fill(0, self::CALLERS, ['book', $this->booking($type, $user->id)]));

        $this->assertCount(1, array_filter($results, fn (array $result) => $result['ok']));
        $this->assertSame(1, Booking::count());
        $this->assertSame(19, $type->refresh()->available_quantity);
    }

    public function test_repeated_payment_callbacks_confirm_once_and_issue_each_ticket_once(): void
    {
        $attempt = $this->pendingPayment(quantity: 4);

        $this->together(array_fill(0, self::CALLERS, ['reconcile', ['attempt' => $attempt->id]]));

        $this->assertSame('succeeded', $attempt->refresh()->status);
        $this->assertSame(BookingStatus::Confirmed, $attempt->booking->refresh()->status);
        $this->assertSame(4, Ticket::count());
        $this->assertSame(0, Refund::count());
    }

    public function test_an_expired_hold_goes_back_on_sale_once(): void
    {
        $attempt = $this->pendingPayment(quantity: 4);
        $type = TicketType::firstOrFail();
        $before = $type->available_quantity;
        $attempt->booking->update(['payment_hold_expires_at' => now()->subSecond()]);

        // The money arrives late, while the hold is being released.
        $this->together([
            ...array_fill(0, 5, ['expire', ['booking' => $attempt->booking_id]]),
            ...array_fill(0, 3, ['reconcile', ['attempt' => $attempt->id]]),
        ]);

        $this->assertSame($before + 4, $type->refresh()->available_quantity);
        $this->assertSame(BookingStatus::Cancelled, $attempt->booking->refresh()->status);
        $this->assertSame('late_success', $attempt->refresh()->status);
        $this->assertSame(1, Refund::count());
        $this->assertSame(0, Ticket::count());
    }

    public function test_backfilling_twice_at_once_makes_no_extra_tickets(): void
    {
        $this->paidBooking(quantity: 5);
        Ticket::query()->delete();

        $this->together(array_fill(0, self::CALLERS, ['issue', []]));

        $this->assertSame(5, Ticket::count());
    }

    public function test_a_balance_cannot_be_withdrawn_twice(): void
    {
        $organizer = $this->organizerWithBalance();

        $results = $this->together(array_map(
            fn () => ['withdraw', ['organizer' => $organizer->id, 'amount' => 500_00, 'key' => (string) Str::uuid()]],
            range(1, self::CALLERS),
        ));

        // KES 800 covers one of them.
        $this->assertCount(1, array_filter($results, fn (array $result) => $result['ok']));
        $this->assertSame(300_00, app(OrganizerWallet::class)->balance($organizer->id)['available']);
    }

    public function test_one_withdrawal_form_sent_many_times_makes_one_withdrawal(): void
    {
        $organizer = $this->organizerWithBalance();
        $call = ['withdraw', ['organizer' => $organizer->id, 'amount' => 100_00, 'key' => (string) Str::uuid()]];

        $results = $this->together(array_fill(0, self::CALLERS, $call));

        $this->assertCount(1, array_unique(array_column($results, 'value')));
        $this->assertSame(1, Withdrawal::count());
    }

    public function test_overlapping_workers_send_a_payout_once(): void
    {
        $organizer = $this->organizerWithBalance();
        $withdrawal = app(OrganizerWallet::class)->withdraw($organizer, 100_00, (string) Str::uuid());

        $this->together(array_fill(0, self::CALLERS, ['payouts', []]));

        $this->assertSame(WithdrawalStatus::Completed, $withdrawal->refresh()->status);
        $this->assertSame(1, $withdrawal->attempts);
        $this->assertSame(1, $withdrawal->events()->where('to_status', 'completed')->count());
    }

    public function test_one_ticket_scanned_at_every_door_admits_one_person(): void
    {
        $booking = $this->paidBooking();
        $ticket = Ticket::firstOrFail();

        $results = $this->together(array_fill(0, self::CALLERS, ['check-in', [
            'event' => $booking->event_id, 'ticket' => $ticket->token, 'staff' => $booking->event->organizer_id,
        ]]));

        $answers = array_count_values(array_column($results, 'value'));
        ksort($answers);
        $this->assertSame(['admitted' => 1, 'duplicate' => self::CALLERS - 1], $answers);
    }

    public function test_a_ticket_is_either_used_or_refunded_but_never_both(): void
    {
        // Check-in opens a day before, which is also when cancelling closes. Overlap them.
        config(['payments.cancellation_cutoff_hours' => 0]);

        foreach (range(1, 4) as $round) {
            $booking = $this->paidBooking();
            $ticket = Ticket::where('booking_id', $booking->id)->firstOrFail();
            $scan = ['check-in', ['event' => $booking->event_id, 'ticket' => $ticket->token, 'staff' => $booking->event->organizer_id]];
            $cancel = ['cancel', ['booking' => $booking->id]];

            $this->together([$scan, $cancel, $scan, $cancel], ['BOOKING_CANCELLATION_CUTOFF_HOURS' => '0']);

            $used = $ticket->refresh()->checked_in_at !== null;
            $refunded = Refund::where('booking_id', $booking->id)->exists();
            $this->assertNotSame($used, $refunded, "Round {$round}");
            $this->assertSame($refunded, $ticket->invalidated_at !== null);
        }
    }

    public function test_cancelling_an_event_during_sales_leaves_nobody_behind(): void
    {
        $type = $this->ticketType(quantity: 50);
        $paid = array_map(fn () => $this->payFor($type), range(1, 3));
        $waiting = $this->pendingPayment(type: $type);

        $this->together([
            ['cancel-event', ['event' => $type->event_id]],
            ['reconcile', ['attempt' => $waiting->id]],
            ['book', $this->booking($type, User::factory()->create()->id)],
            ['book', $this->booking($type, User::factory()->create()->id)],
            ['cancel', ['booking' => $paid[0]->id]],
        ]);

        // Every booking is cancelled, everyone who paid has one refund, and no ticket works.
        $this->assertSame(0, Booking::where('status', '!=', BookingStatus::Cancelled)->count());
        $this->assertSame(PaymentAttempt::whereIn('status', ['succeeded', 'late_success'])->count(), Refund::count());
        $this->assertSame(4, Refund::count());
        $this->assertSame(0, Ticket::valid()->count());
        $this->assertSame(50, $type->refresh()->available_quantity);
    }

    private function ticketType(int $quantity = 10, string $price = '1000.00'): TicketType
    {
        $event = Event::factory()->create([
            'organizer_id' => User::factory()->organizer(), 'status' => 'published',
            'starts_at' => now()->addHours(12), 'ends_at' => now()->addHours(15),
        ]);

        return TicketType::factory()->for($event)->create(['price' => $price, 'quantity' => $quantity, 'available_quantity' => $quantity]);
    }

    /** @return array{user: int, event: int, type: int, quantity: int} */
    private function booking(TicketType $type, int $userId, int $quantity = 1): array
    {
        return ['user' => $userId, 'event' => $type->event_id, 'type' => $type->id, 'quantity' => $quantity];
    }

    /** A payment that the provider has accepted and will confirm when it is asked. */
    private function pendingPayment(int $quantity = 1, ?TicketType $type = null): PaymentAttempt
    {
        $type ??= $this->ticketType();
        $booking = app(BookingService::class)->create(User::factory()->create(), $type->event, [['ticket_type_id' => $type->id, 'quantity' => $quantity]]);
        $booking->update(['payment_status' => PaymentStatus::Processing]);
        $amount = 1000_00 * $quantity;
        $split = RevenueSplit::of($amount);

        return PaymentAttempt::create([
            'booking_id' => $booking->id, 'organizer_id' => $type->event->organizer_id, 'reference' => $reference = (string) Str::uuid(),
            'provider_reference' => $reference, 'gateway' => 'fake', 'status' => 'pending', 'currency' => 'KES', 'amount' => $amount,
            'organizer_share' => $split->organizer, 'platform_share' => $split->platform, 'event_ends_at' => $type->event->ends_at,
            'next_check_at' => now(), 'review_at' => now()->addHour(),
        ]);
    }

    private function payFor(TicketType $type, int $quantity = 1): Booking
    {
        $booking = app(BookingService::class)->create(User::factory()->create(), $type->event, [['ticket_type_id' => $type->id, 'quantity' => $quantity]]);
        app(BookingPayments::class)->start($booking, 'fake', null);

        return $booking->refresh();
    }

    private function paidBooking(int $quantity = 1): Booking
    {
        return $this->payFor($this->ticketType(), $quantity);
    }

    /** KES 800 from an event that is over. */
    private function organizerWithBalance(): User
    {
        $booking = $this->paidBooking();
        $ended = ['starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()];
        $booking->event->update($ended);
        PaymentAttempt::query()->update(['event_ends_at' => $ended['ends_at']]);
        $organizer = $booking->event->organizer;
        PayoutDestination::create(['user_id' => $organizer->id, 'phone' => '+254708374149', 'verified_at' => now()]);
        $this->assertSame(800_00, app(OrganizerWallet::class)->balance($organizer->id)['available']);

        return $organizer;
    }

    /**
     * Start one process per call, wait until all of them are connected, then let
     * them go at once.
     *
     * @param  list<array{string, array<string, mixed>}>  $calls
     * @param  array<string, string>  $env
     * @return list<array<string, mixed>>
     */
    private function together(array $calls, array $env = []): array
    {
        $env += [
            'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) DB::connection()->getConfig('port'), 'DB_DATABASE' => 'gather_concurrency_test',
            'DB_USERNAME' => (string) DB::connection()->getConfig('username'), 'DB_PASSWORD' => (string) DB::connection()->getConfig('password'),
            'APP_KEY' => config()->string('app.key'),
        ];
        $signal = sys_get_temp_dir().'/gather-go-'.Str::random(16);
        $callers = array_map(function (array $call) use ($env, $signal): Process {
            $process = new Process([PHP_BINARY, __DIR__.'/worker.php', $call[0], json_encode($call[1], JSON_THROW_ON_ERROR), $signal], base_path(), $env, timeout: 90);
            $process->start();

            return $process;
        }, $calls);

        foreach ($callers as $process) {
            $process->waitUntil(fn () => str_contains($process->getOutput(), 'ready'));
        }
        touch($signal);

        $results = array_map(function (Process $process): array {
            $process->wait();
            $line = trim(Str::after($process->getOutput(), 'ready'));
            $result = json_decode($line, true);
            $this->assertIsArray($result, 'A caller crashed: '.$line.$process->getErrorOutput());
            // A deadlock or an unexpected error is never an acceptable answer.
            $this->assertArrayNotHasKey('error', $result, (string) json_encode($result));

            return $result;
        }, $callers);
        unlink($signal);

        return $results;
    }
}
