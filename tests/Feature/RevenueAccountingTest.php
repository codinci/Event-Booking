<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\Event;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Payments\BookingCancellations;
use App\Payments\BookingPayments;
use App\Payments\LedgerFilter;
use App\Payments\RefundPayouts;
use App\Payments\RefundRequests;
use App\Payments\RevenueLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesPayments;
use Tests\TestCase;

class RevenueAccountingTest extends TestCase
{
    use CreatesPayments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::preventStrayRequests();
    }

    public function test_dashboards_show_800_and_200_for_a_confirmed_1000_shilling_payment(): void
    {
        $this->assertDashboards($this->sell(), 800, 200);
    }

    public function test_a_completed_cancellation_refund_leaves_only_the_platform_share(): void
    {
        $booking = $this->sell();
        app(BookingCancellations::class)->cancelByCustomer($booking);
        $this->assertDashboards($booking, 0, 200, pendingRefunds: 1);

        $this->approveAndSend($booking);

        $this->assertSame(RefundStatus::Completed, $this->refundFor($booking)->status);
        $this->assertSame(80000, $this->refundFor($booking)->amount);
        $this->assertDashboards($booking, 0, 200);
        $this->assertTotals(['gross' => 100000, 'platform_fee' => 20000, 'refunded' => 80000]);
    }

    public function test_an_event_cancellation_keeps_the_same_policy(): void
    {
        $booking = $this->sell();
        app(BookingCancellations::class)->cancelEvent($booking->event);
        $this->approveAndSend($booking);

        $this->assertDashboards($booking, 0, 200);
    }

    #[DataProvider('openStatuses')]
    public function test_no_open_refund_counts_as_organizer_earnings(RefundStatus $status): void
    {
        $booking = $this->sell();
        app(BookingCancellations::class)->cancelByCustomer($booking);
        $this->refundFor($booking)->update(['status' => $status]);

        $this->assertDashboards($booking, 0, 200, pendingRefunds: 1);
        $this->assertTotals(['gross' => 100000, 'platform_fee' => 20000, 'refund_pending' => 80000]);
    }

    /** @return array<string, array{RefundStatus}> */
    public static function openStatuses(): array
    {
        return collect(RefundStatus::unresolved())->mapWithKeys(fn (RefundStatus $status) => [$status->value => [$status]])->all();
    }

    public function test_a_declined_refund_is_held_by_the_platform_and_is_nobodys_earnings(): void
    {
        $booking = $this->sell();
        app(BookingCancellations::class)->cancelByCustomer($booking);
        app(RefundPayouts::class)->reject($this->refundFor($booking), User::factory()->admin()->create(), 'No');

        $this->assertDashboards($booking, 0, 200);
        $this->assertTotals(['gross' => 100000, 'platform_fee' => 20000, 'retained' => 80000]);

        // The booking is "paid" again, but it is still cancelled.
        $this->assertSame(PaymentStatus::Paid, $booking->fresh()->payment_status);
        $this->actingAs($booking->event->organizer)->get(route('organizer.events.index'))
            ->assertInertia(fn ($page) => $page->where('events.data.0.paid_bookings_count', 0));
    }

    public function test_a_late_payment_earns_nobody_anything_and_is_refunded_in_full(): void
    {
        $booking = $this->sell();
        $attempt = $this->makeLate($booking);

        $this->assertDashboards($booking, 0, 0, pendingRefunds: 1);
        $this->assertTotals(['gross' => 100000, 'refund_pending' => 100000]);

        $this->approveAndSend($booking);
        $this->assertSame(100000, $attempt->refund()->firstOrFail()->amount);
        $this->assertDashboards($booking, 0, 0);
        $this->assertTotals(['gross' => 100000, 'refunded' => 100000]);

        // It never was a sale, so the organizer's own figures leave it out.
        $filter = new LedgerFilter($attempt->organizer_id);
        $this->assertSame(0, app(RevenueLedger::class)->totals($filter, includeLate: false)['payments']);
    }

    public function test_the_time_a_late_payment_arrived_is_recorded(): void
    {
        $booking = $this->sell();
        $attempt = PaymentAttempt::where('booking_id', $booking->id)->firstOrFail();
        $attempt->update(['status' => 'pending', 'paid_at' => null]);
        $booking->update(['status' => BookingStatus::Cancelled, 'payment_status' => PaymentStatus::Failed]);

        $this->travel(10)->minutes();
        app(BookingPayments::class)->reconcile($attempt);

        $attempt->refresh();
        $this->assertSame('late_success', $attempt->status);
        $this->assertTrue($attempt->paid_at->equalTo(now()->startOfSecond()));
    }

    /** @param array<string, int> $expected */
    #[DataProvider('roundedRefunds')]
    public function test_cents_that_mpesa_cannot_refund_are_reported_as_rounding(string $price, bool $late, array $expected): void
    {
        $booking = $this->sell($price);
        $late ? $this->makeLate($booking) : app(BookingCancellations::class)->cancelByCustomer($booking);
        $this->approveAndSend($booking);

        $this->assertTotals($expected);
    }

    /** @return array<string, array{string, bool, array<string, int>}> */
    public static function roundedRefunds(): array
    {
        return [
            'cancelled KES 13' => ['13.00', false, ['gross' => 1300, 'platform_fee' => 260, 'refunded' => 1000, 'rounding' => 40]],
            'cancelled KES 99.99' => ['99.99', false, ['gross' => 9999, 'platform_fee' => 2000, 'refunded' => 7900, 'rounding' => 99]],
            'late KES 13.50' => ['13.50', true, ['gross' => 1350, 'refunded' => 1300, 'rounding' => 50]],
            'share under one shilling' => ['1.00', false, ['gross' => 100, 'platform_fee' => 20, 'rounding' => 80]],
        ];
    }

    public function test_a_refund_of_less_than_a_shilling_is_never_sent_to_daraja(): void
    {
        $booking = $this->sell('1.00');
        PaymentAttempt::where('booking_id', $booking->id)->update(['gateway' => 'daraja']);
        app(BookingCancellations::class)->cancelByCustomer($booking);
        Http::fake();

        $this->approveAndSend($booking);

        Http::assertNothingSent();
        $this->assertSame(RefundStatus::Completed, $this->refundFor($booking)->status);
    }

    public function test_every_mix_of_outcomes_adds_up_to_what_was_collected(): void
    {
        $organizer = User::factory()->organizer()->create();
        $statuses = [null, ...RefundStatus::cases()];

        foreach ($statuses as $index => $status) {
            foreach ([false, true] as $late) {
                $booking = $this->sell((17 + $index).'.'.(31 + $index), $organizer);
                if ($late) {
                    $this->makeLate($booking);
                } elseif ($status !== null) {
                    app(BookingCancellations::class)->cancelByCustomer($booking);
                }
                if ($status !== null) {
                    $this->refundFor($booking)->update(['status' => $status]);
                }
            }
        }

        $totals = $this->assertBalanced();
        $this->assertSame(2 * count($statuses), $totals['payments']);
        $this->assertSame((int) PaymentAttempt::sum('amount'), $totals['gross']);

        // The per-payment breakdown behind the exports agrees with the totals.
        $summed = array_fill_keys(array_keys($totals), 0);
        foreach (app(RevenueLedger::class)->lines()->get() as $line) {
            foreach (RevenueLedger::breakdown($line) as $key => $value) {
                $summed[$key] += $value;
            }
        }
        $this->assertSame($totals, $summed);
    }

    public function test_shares_and_organizer_come_from_the_payment_not_from_current_values(): void
    {
        $booking = $this->sell();
        $original = $booking->event->organizer;
        $newOwner = User::factory()->organizer()->create();

        // A payment made under an earlier split, on an event that later changed hands.
        PaymentAttempt::where('booking_id', $booking->id)->update(['organizer_share' => 90000, 'platform_share' => 10000]);
        $booking->event->update(['organizer_id' => $newOwner->id]);

        $this->actingAs($original)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('totalRevenue', 900));
        $this->actingAs($newOwner)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('totalRevenue', 0));
        $this->assertSame(10000, app(RevenueLedger::class)->totals()['platform_fee']);
    }

    public function test_unfinished_and_failed_payments_are_not_counted(): void
    {
        $booking = $this->sell();

        foreach (['pending', 'review', 'failed'] as $status) {
            PaymentAttempt::where('booking_id', $booking->id)->update(['status' => $status]);
            $this->assertSame(0, app(RevenueLedger::class)->totals()['gross']);
        }
    }

    public function test_a_payment_for_a_cancelled_event_without_a_refund_is_held(): void
    {
        $booking = $this->sell();
        $booking->event->update(['status' => EventStatus::Cancelled]);

        $this->assertDashboards($booking, 0, 200);
        $this->assertTotals(['gross' => 100000, 'platform_fee' => 20000, 'held' => 80000]);
    }

    public function test_a_payment_confirmed_while_the_event_is_being_cancelled_is_refunded(): void
    {
        $booking = $this->sell();
        $booking->update(['status' => BookingStatus::Pending, 'payment_status' => PaymentStatus::Processing]);

        // Confirm the booking between it being listed and being handled.
        $confirmed = false;
        Booking::retrieved(function (Booking $listed) use (&$confirmed) {
            if (! $confirmed) {
                $confirmed = true;
                DB::table('bookings')->where('id', $listed->id)->update(['status' => 'confirmed', 'payment_status' => 'paid']);
            }
        });

        $this->assertSame(1, app(BookingCancellations::class)->cancelEvent($booking->event));
        $this->assertSame(RefundReason::EventCancelled, $this->refundFor($booking)->reason);
    }

    public function test_the_migration_fills_in_existing_payments_without_changing_their_shares(): void
    {
        $booking = $this->sell();
        $late = $this->makeLate($this->sell());
        $migration = require database_path('migrations/2026_12_26_000001_add_settlement_fields_to_payment_attempts.php');
        $before = PaymentAttempt::orderBy('id')->get(['id', 'amount', 'organizer_share', 'platform_share'])->toArray();

        $migration->down();
        DB::table('payment_attempts')->update(['created_at' => '2026-11-22 10:00:00']);
        $migration->up();

        $this->assertSame($before, PaymentAttempt::orderBy('id')->get(['id', 'amount', 'organizer_share', 'platform_share'])->toArray());
        $attempt = PaymentAttempt::where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame('2026-11-22 10:00:00', $attempt->paid_at->toDateTimeString());
        $this->assertTrue($attempt->event_ends_at->equalTo($booking->event->ends_at));
        $this->assertNotNull($late->fresh()->paid_at);
        $this->assertSame(2, app(RevenueLedger::class)->totals()['payments']);
    }

    public function test_an_event_with_payments_cannot_be_deleted(): void
    {
        $booking = $this->sell();

        $this->actingAs($booking->event->organizer)->delete(route('organizer.events.destroy', $booking->event))->assertStatus(422);
        $this->assertModelExists($booking->event);

        $empty = Event::factory()->for($booking->event->organizer, 'organizer')->create();
        $this->delete(route('organizer.events.destroy', $empty))->assertRedirect();
        $this->assertModelMissing($empty);
    }

    private function makeLate(Booking $booking): PaymentAttempt
    {
        $attempt = PaymentAttempt::where('booking_id', $booking->id)->firstOrFail();
        $attempt->update(['status' => 'late_success']);
        $booking->update(['status' => BookingStatus::Cancelled, 'payment_status' => PaymentStatus::Failed]);
        app(RefundRequests::class)->request($attempt, RefundReason::LatePayment);

        return $attempt;
    }

    private function approveAndSend(Booking $booking): void
    {
        $refund = $this->refundFor($booking);
        $payouts = app(RefundPayouts::class);
        $payouts->approve($refund, User::factory()->admin()->create());
        $payouts->send($refund);
    }

    private function assertDashboards(Booking $booking, int $organizer, int $platform, int $pendingRefunds = 0): void
    {
        $this->actingAs($booking->event->organizer)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('totalRevenue', $organizer)
            ->where('pendingRefunds', $pendingRefunds));
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.dashboard'))
            ->assertInertia(fn ($page) => $page->where('totalPlatformFees', $platform));
    }

    /** @param array<string, int> $expected Anything not listed must be zero. */
    private function assertTotals(array $expected): void
    {
        $totals = $this->assertBalanced();
        unset($totals['payments']);
        $this->assertEquals($expected, array_filter($totals));
    }

    /** @return array<string, int> */
    private function assertBalanced(): array
    {
        $totals = app(RevenueLedger::class)->totals();
        $parts = array_diff_key($totals, ['payments' => 0, 'gross' => 0]);
        $this->assertSame($totals['gross'], array_sum($parts));

        return $totals;
    }
}
