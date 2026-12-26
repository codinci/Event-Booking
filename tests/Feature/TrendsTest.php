<?php

namespace Tests\Feature;

use App\Enums\WithdrawalStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Payments\BookingCancellations;
use App\Reports\Trends;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPayments;
use Tests\TestCase;

class TrendsTest extends TestCase
{
    use CreatesPayments;
    use RefreshDatabase;

    public function test_earnings_are_grouped_by_period_and_quiet_ones_are_zero(): void
    {
        $organizer = User::factory()->organizer()->create();
        $this->travelTo('2027-01-15 10:00:00');
        $this->sell('1000.00', $organizer);
        $this->travelTo('2027-03-10 10:00:00');
        $this->sell('2000.00', $organizer);
        $this->sell('500.00', $organizer);
        $this->sell('9000.00');
        app(BookingCancellations::class)->cancelByCustomer($this->sell('4000.00', $organizer));

        $months = app(Trends::class)->monthlyEarnings($organizer->id);
        $this->assertCount(Trends::MONTHS, $months);
        // The organizer keeps 80%. Another organizer's sale and the cancelled one don't count.
        $this->assertSame(
            ['Jan 2027' => 800_00, 'Feb 2027' => 0, 'Mar 2027' => 2000_00],
            array_column(array_slice($months, -3), 'value', 'label'),
        );

        $weeks = app(Trends::class)->weeklyEarnings($organizer->id);
        $this->assertCount(Trends::WEEKS, $weeks);
        $this->assertSame(['label' => '8 Mar', 'value' => 2000_00], end($weeks));
        $this->assertSame(2800_00, array_sum(array_column($weeks, 'value')));
    }

    public function test_only_completed_withdrawals_count(): void
    {
        $organizer = User::factory()->organizer()->create();
        $this->withdrawal($organizer, 300_00, WithdrawalStatus::Completed, ['completed_at' => now()]);
        $this->withdrawal($organizer, 500_00, WithdrawalStatus::Requested);

        $this->assertSame(300_00, array_sum(array_column(app(Trends::class)->monthlyWithdrawals($organizer->id), 'value')));
    }

    public function test_attendance_leaves_out_cancelled_tickets(): void
    {
        $booking = $this->sell();
        $this->sellTicketTo($booking->event);
        app(BookingCancellations::class)->cancelByCustomer($this->sellTicketTo($booking->event));
        Ticket::where('booking_id', $booking->id)->update(['checked_in_at' => now()]);

        $attendance = app(Trends::class)->attendance($booking->event->organizer_id);
        $this->assertSame([[2, 1]], array_map(fn (array $row) => [$row['issued'], $row['checked_in']], $attendance));
    }

    public function test_charts_load_after_the_page(): void
    {
        $organizer = User::factory()->organizer()->create();
        $this->sell(organizer: $organizer);

        $this->actingAs($organizer)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->missing('charts')
            ->loadDeferredProps(fn (Assert $page) => $page->has('charts.earnings', Trends::WEEKS)->has('charts.attendance', 1)));
        $this->get(route('organizer.wallet.index'))->assertInertia(fn (Assert $page) => $page
            ->missing('trends')
            ->loadDeferredProps(fn (Assert $page) => $page->has('trends.earnings', Trends::MONTHS)));
    }

    public function test_wallet_transactions_can_be_filtered(): void
    {
        $organizer = User::factory()->organizer()->create();
        $kept = $this->sell(organizer: $organizer);
        app(BookingCancellations::class)->cancelByCustomer($cancelled = $this->sell(organizer: $organizer));
        $this->actingAs($organizer);

        $references = fn (array $query) => $this->get(route('organizer.wallet.index', $query))->assertOk()
            ->viewData('page')['props']['transactions']['data'];

        $this->assertCount(2, $references([]));
        $this->assertSame([$cancelled->reference], array_column($references(['status' => 'refund_pending']), 'booking_reference'));
        $this->assertSame([$kept->reference], array_column($references(['status' => 'earned']), 'booking_reference'));
        $this->assertCount(0, $references(['to' => now()->subDay()->toDateString()]));
        $this->assertCount(2, $references(['status' => 'nonsense']));
    }
}
