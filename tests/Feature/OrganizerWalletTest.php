<?php

namespace Tests\Feature;

use App\Enums\WithdrawalStatus;
use App\Models\PayoutDestination;
use App\Models\PhoneVerification;
use App\Models\User;
use App\Models\Withdrawal;
use App\Payments\BookingCancellations;
use App\Payments\OrganizerWallet;
use App\Payments\PayoutPhone;
use App\Payments\RefundPayouts;
use App\Payments\WithdrawalPayouts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesPayments;
use Tests\TestCase;

class OrganizerWalletTest extends TestCase
{
    use CreatesPayments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    public function test_earnings_become_available_when_the_event_ends(): void
    {
        $organizer = User::factory()->organizer()->create();
        $booking = $this->sell(organizer: $organizer);
        $this->assertBalance($organizer, ['pending' => 80000]);

        $this->travelTo($booking->event->ends_at->subSecond());
        $this->assertBalance($organizer, ['pending' => 80000]);

        $this->travelTo($booking->event->ends_at);
        $this->assertBalance($organizer, ['settled' => 80000, 'available' => 80000]);
    }

    public function test_moving_an_event_earlier_does_not_release_money_sooner(): void
    {
        $booking = $this->sell();
        $event = $booking->event;
        $organizer = $event->organizer;
        $originalEnd = $event->ends_at;

        $this->actingAs($organizer)->put(route('organizer.events.update', $event), [
            'title' => $event->title, 'venue' => $event->venue,
            'starts_at' => now()->subDays(2)->toDateTimeString(), 'ends_at' => now()->subDay()->toDateTimeString(),
        ])->assertSessionHasNoErrors();
        $this->assertTrue($event->fresh()->ends_at->isPast());
        $this->assertBalance($organizer, ['pending' => 80000]);

        $this->travelTo($originalEnd);
        $this->assertBalance($organizer, ['settled' => 80000, 'available' => 80000]);
    }

    public function test_postponing_an_event_delays_the_money(): void
    {
        $booking = $this->sell();
        $booking->event->update(['ends_at' => $booking->event->ends_at->addDays(5)]);
        $this->travel(8)->days();

        $this->assertBalance($booking->event->organizer, ['pending' => 80000]);
    }

    public function test_the_dates_of_an_ended_event_with_payments_are_final(): void
    {
        $event = $this->sell()->event;
        $this->travel(8)->days();
        $details = ['title' => 'Renamed', 'venue' => $event->venue, 'starts_at' => $event->starts_at->format('Y-m-d\TH:i:s'), 'ends_at' => $event->ends_at->format('Y-m-d\TH:i:s')];

        $this->actingAs($event->organizer)->put(route('organizer.events.update', $event), [
            ...$details, 'ends_at' => now()->addMonth()->toDateTimeString(),
        ])->assertSessionHasErrors('ends_at');
        $this->put(route('organizer.events.update', $event), $details)->assertSessionHasNoErrors();

        $this->assertSame('Renamed', $event->fresh()->title);
        $this->assertBalance($event->organizer, ['settled' => 80000, 'available' => 80000]);
    }

    public function test_reserved_and_withdrawn_money_leaves_the_available_balance(): void
    {
        $organizer = $this->paidOrganizer();

        foreach (WithdrawalStatus::cases() as $status) {
            Withdrawal::query()->delete();
            $this->withdrawal($organizer, 30000, $status);

            $this->assertBalance($organizer, match (true) {
                in_array($status, WithdrawalStatus::reserved(), true) => ['settled' => 80000, 'reserved' => 30000, 'available' => 50000],
                $status === WithdrawalStatus::Completed => ['settled' => 80000, 'withdrawn' => 30000, 'available' => 50000],
                default => ['settled' => 80000, 'available' => 80000],
            });
        }
    }

    public function test_cancelling_an_event_after_a_payout_leaves_a_shortfall_that_later_earnings_cover(): void
    {
        $organizer = $this->paidOrganizer();
        $this->withdrawal($organizer, 80000, WithdrawalStatus::Completed);
        $event = $organizer->organizedEvents()->firstOrFail();

        app(BookingCancellations::class)->cancelEvent($event);
        $this->assertBalance($organizer, ['refund_pending' => 80000, 'withdrawn' => 80000, 'shortfall' => 80000]);
        $this->withdraw($organizer, 10)->assertSessionHasErrors('amount');

        // Declining the refund does not give the organizer the money back.
        $refund = $this->refundFor($event->bookings()->firstOrFail());
        app(RefundPayouts::class)->reject($refund, User::factory()->admin()->create(), 'No');
        $this->assertBalance($organizer, ['withdrawn' => 80000, 'shortfall' => 80000]);

        $this->sell('1500.00', $organizer);
        $this->travel(8)->days();
        $this->assertBalance($organizer, ['settled' => 120000, 'withdrawn' => 80000, 'available' => 40000]);
    }

    public function test_an_organizer_withdraws_and_a_repeated_form_makes_one_withdrawal(): void
    {
        $organizer = $this->paidOrganizer();
        $key = (string) Str::uuid();

        $this->withdraw($organizer, 300, $key)->assertRedirect(route('organizer.wallet.index'))->assertSessionHasNoErrors();
        $this->withdraw($organizer, 300, $key)->assertSessionHasNoErrors();
        $this->withdraw($organizer, 300, strtoupper($key))->assertSessionHasNoErrors();
        $this->withdraw($organizer, 400, $key)->assertSessionHasErrors('amount');

        $withdrawal = Withdrawal::sole();
        $this->assertSame([30000, WithdrawalStatus::Requested, '+254708374149'], [$withdrawal->amount, $withdrawal->status, $withdrawal->phone]);
        $this->assertDatabaseHas('withdrawal_events', ['withdrawal_id' => $withdrawal->id, 'actor_id' => $organizer->id, 'to_status' => 'requested']);
        $this->assertBalance($organizer, ['settled' => 80000, 'reserved' => 30000, 'available' => 50000]);
    }

    public function test_requests_can_never_reserve_more_than_the_balance(): void
    {
        $organizer = $this->paidOrganizer();

        $this->withdraw($organizer, 500)->assertSessionHasNoErrors();
        $this->withdraw($organizer, 301)->assertSessionHasErrors('amount');
        $this->withdraw($organizer, 300)->assertSessionHasNoErrors();
        $this->withdraw($organizer, 10)->assertSessionHasErrors('amount');

        $this->assertSame(80000, (int) Withdrawal::sum('amount'));
    }

    public function test_invalid_amounts_are_refused(): void
    {
        $organizer = $this->paidOrganizer();

        foreach ([0, -5, 9, '10.50', 'abc', null, 250001, 99999999999] as $amount) {
            $this->withdraw($organizer, $amount)->assertSessionHasErrors('amount');
        }

        $this->withdraw($organizer, 100, 'not-a-uuid')->assertSessionHasErrors('idempotency_key');
        $this->assertDatabaseCount('withdrawals', 0);
    }

    public function test_pending_money_and_unverified_numbers_cannot_be_used(): void
    {
        $organizer = User::factory()->organizer()->create();
        $this->sell(organizer: $organizer);
        $this->verifyPhone($organizer);
        $this->withdraw($organizer, 100)->assertSessionHasErrors('amount');

        $this->travel(8)->days();
        PayoutDestination::query()->delete();
        $this->withdraw($organizer, 100)->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('withdrawals', 0);
    }

    public function test_withdrawals_and_codes_are_refused_outside_local_and_testing(): void
    {
        $organizer = $this->paidOrganizer();
        $withdrawal = $this->withdrawal($organizer, 10000);
        $this->app['env'] = 'production';

        // Forms need a CSRF token here, so go straight to the services.
        $this->assertThrows(fn () => app(OrganizerWallet::class)->withdraw($organizer, 10000, (string) Str::uuid()));
        $this->assertThrows(fn () => app(PayoutPhone::class)->sendCode($organizer, '+254712345678'));
        app(WithdrawalPayouts::class)->processDue();

        $this->assertDatabaseCount('withdrawals', 1);
        $this->assertDatabaseCount('phone_verifications', 0);
        $this->assertSame(WithdrawalStatus::Requested, $withdrawal->fresh()->status);
    }

    public function test_a_request_can_be_cancelled_only_by_its_owner_and_only_before_sending(): void
    {
        $organizer = $this->paidOrganizer();
        $withdrawal = $this->withdrawal($organizer);
        $url = route('organizer.wallet.withdrawals.cancel', $withdrawal->id);

        $this->actingAs(User::factory()->organizer()->create())->post($url)->assertNotFound();
        $this->actingAs(User::factory()->admin()->create())->post($url)->assertNotFound();
        $this->assertSame(WithdrawalStatus::Requested, $withdrawal->fresh()->status);

        $this->actingAs($organizer)->post($url)->assertSessionHasNoErrors();
        $this->post($url)->assertSessionHasErrors('withdrawal');
        $this->assertBalance($organizer, ['settled' => 80000, 'available' => 80000]);

        $sending = $this->withdrawal($organizer, status: WithdrawalStatus::Sending);
        $this->post(route('organizer.wallet.withdrawals.cancel', $sending->id))->assertSessionHasErrors('withdrawal');
        $this->assertSame(WithdrawalStatus::Sending, $sending->fresh()->status);
    }

    public function test_the_wallet_shows_only_the_owners_data_and_no_secrets(): void
    {
        $organizer = $this->paidOrganizer();
        $withdrawal = $this->withdrawal($organizer, 80000, WithdrawalStatus::Review, ['conversation_id' => 'AG_secret', 'result_desc' => 'Internal note']);

        $this->actingAs($organizer)->get(route('organizer.wallet.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Organizer/Wallet')
                ->where('balance.reserved', 80000)
                ->where('destination.phone', '•••• 149')
                ->has('transactions.data', 1)
                ->where('transactions.data.0.status', 'available')
                ->where('withdrawals.data.0.status', 'review')
                ->where('withdrawals.data.0.reason', null))
            ->assertDontSee($withdrawal->reference)
            ->assertDontSee('AG_secret')
            ->assertDontSee('Internal note')
            ->assertDontSee('254708374149');

        $this->actingAs(User::factory()->organizer()->create())->get(route('organizer.wallet.index'))
            ->assertInertia(fn ($page) => $page
                ->where('balance.available', 0)->where('destination', null)
                ->has('transactions.data', 0)->has('withdrawals.data', 0));
    }

    public function test_every_wallet_route_needs_a_verified_organizer(): void
    {
        $routes = [
            ['get', route('organizer.wallet.index')],
            ['post', route('organizer.wallet.phone.store')],
            ['post', route('organizer.wallet.phone.verify')],
            ['post', route('organizer.wallet.withdrawals.store')],
            ['post', route('organizer.wallet.withdrawals.cancel', 1)],
            ['get', route('organizer.reports.index')],
            ['get', route('organizer.reports.csv')],
            ['get', route('organizer.reports.pdf')],
        ];

        foreach ($routes as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
        }

        foreach ($routes as [$method, $url]) {
            $this->actingAs(User::factory()->create())->{$method}($url)->assertForbidden();
            $this->actingAs(User::factory()->organizer()->unverified()->create())->{$method}($url)
                ->assertRedirect(route('verification.notice'));
        }
    }

    public function test_a_number_is_verified_with_a_code_that_is_only_written_to_a_private_file(): void
    {
        $organizer = User::factory()->organizer()->create();
        $code = $this->requestCode($organizer, '0712 345 678');

        $verification = PhoneVerification::sole();
        $this->assertSame('+254712345678', $verification->phone);
        $this->assertStringNotContainsString($code, $verification->code_hash);
        $this->assertStringNotContainsString('712345', $this->outbox());
        $this->get(route('organizer.wallet.index'))->assertDontSee($code)->assertDontSee('712345678');
        $this->assertDatabaseCount('payout_destinations', 0);

        $this->enterCode($code)->assertSessionHasNoErrors();
        $this->assertSame('+254712345678', PayoutDestination::where('user_id', $organizer->id)->sole()->phone);
        $this->assertSame([], Storage::disk('local')->allFiles());

        // The code can't be used twice.
        $this->enterCode($code)->assertSessionHasErrors('code');
    }

    public function test_a_code_works_only_for_its_owner_and_its_number(): void
    {
        $organizer = User::factory()->organizer()->create();
        $other = User::factory()->organizer()->create();
        $code = $this->requestCode($organizer, '0712345678');

        $this->actingAs($other);
        $this->enterCode($code)->assertSessionHasErrors('code');

        // Pointing an existing code at another number makes it useless.
        PhoneVerification::query()->update(['phone' => '+254799999999']);
        $this->actingAs($organizer);
        $this->enterCode($code)->assertSessionHasErrors('code');
        $this->assertDatabaseCount('payout_destinations', 0);
    }

    public function test_a_new_code_replaces_the_old_one(): void
    {
        $organizer = User::factory()->organizer()->create();
        $first = $this->requestCode($organizer, '0712345678');
        do {
            $second = $this->requestCode($organizer, '0722345678');
            $this->travel(16)->minutes();
        } while ($first === $second);
        $this->travelBack();

        $this->assertDatabaseCount('phone_verifications', 1);
        $this->enterCode($first)->assertSessionHasErrors('code');
        $this->enterCode($second)->assertSessionHasNoErrors();
        $this->assertSame('+254722345678', PayoutDestination::sole()->phone);
    }

    public function test_codes_expire_and_are_cleaned_up(): void
    {
        $organizer = User::factory()->organizer()->create();
        $code = $this->requestCode($organizer);
        $this->travel(11)->minutes();

        $this->enterCode($code)->assertSessionHasErrors('code');
        $this->artisan('payouts:process')->assertSuccessful();
        $this->assertDatabaseCount('phone_verifications', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_five_wrong_guesses_use_up_a_code(): void
    {
        $organizer = User::factory()->organizer()->create();
        $code = $this->requestCode($organizer);
        $wrong = $code === '000000' ? '000001' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->enterCode($wrong)->assertSessionHasErrors(['code' => 'That code is not correct.']);
        }

        $this->enterCode($code)->assertSessionHasErrors(['code' => 'Too many wrong codes. Request a new one.']);
        $this->assertDatabaseCount('payout_destinations', 0);
    }

    public function test_code_requests_are_limited_per_organizer_and_per_number(): void
    {
        $organizer = User::factory()->organizer()->create();
        foreach (['0712345671', '0712345672', '0712345673'] as $phone) {
            $this->requestCode($organizer, $phone);
        }
        $this->post(route('organizer.wallet.phone.store'), ['phone' => '0712345674'])->assertSessionHasErrors('phone');

        for ($i = 0; $i < 3; $i++) {
            $this->requestCode(User::factory()->organizer()->create(), '0799999999');
        }
        $this->actingAs(User::factory()->organizer()->create())
            ->post(route('organizer.wallet.phone.store'), ['phone' => '+254799999999'])->assertSessionHasErrors('phone');
    }

    public function test_only_kenyan_mobile_numbers_are_accepted(): void
    {
        $this->actingAs(User::factory()->organizer()->create());

        foreach (['', '+14155550100', '0201234567', '07123', ['0712345678']] as $phone) {
            $this->post(route('organizer.wallet.phone.store'), ['phone' => $phone])->assertSessionHasErrors('phone');
        }
    }

    private function withdraw(User $organizer, mixed $shillings, ?string $key = null): mixed
    {
        // These tests are about the rules, not the request limit.
        $this->withoutMiddleware(ThrottleRequests::class);

        return $this->actingAs($organizer)->post(route('organizer.wallet.withdrawals.store'), [
            'amount' => $shillings, 'idempotency_key' => $key ?? (string) Str::uuid(),
        ]);
    }

    private function requestCode(User $organizer, string $phone = '0712345678'): string
    {
        $this->actingAs($organizer)->post(route('organizer.wallet.phone.store'), ['phone' => $phone])->assertSessionHasNoErrors();
        preg_match('/code is (\d{6})/', $this->outbox($organizer), $matches);

        return $matches[1];
    }

    private function outbox(?User $user = null): string
    {
        $verification = PhoneVerification::when($user, fn ($query) => $query->where('user_id', $user->id))->sole();

        return (string) Storage::disk('local')->get(PayoutPhone::OUTBOX."/{$verification->reference}.txt");
    }

    private function enterCode(string $code): mixed
    {
        return $this->post(route('organizer.wallet.phone.verify'), ['code' => $code]);
    }

    /** @param array<string, int> $expected Anything not listed must be zero. */
    private function assertBalance(User $organizer, array $expected): void
    {
        $this->assertEquals($expected, array_filter(app(OrganizerWallet::class)->balance($organizer->id)));
    }
}
