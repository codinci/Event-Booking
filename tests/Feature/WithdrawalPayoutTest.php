<?php

namespace Tests\Feature;

use App\Enums\WithdrawalStatus;
use App\Models\User;
use App\Models\Withdrawal;
use App\Payments\BookingCancellations;
use App\Payments\OrganizerWallet;
use App\Payments\WithdrawalPayouts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesPayments;
use Tests\TestCase;

class WithdrawalPayoutTest extends TestCase
{
    use CreatesPayments, RefreshDatabase;

    private const B2C_URL = 'https://sandbox.safaricom.co.ke/mpesa/b2c/v3/paymentrequest';

    private User $organizer;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.payouts.gateway' => 'fake', 'payments.payouts.fake_outcome' => 'completed']);
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->organizer = $this->paidOrganizer();
    }

    public function test_the_fake_gateway_pays_once_without_any_request(): void
    {
        $this->useDaraja();
        config(['payments.payouts.gateway' => 'fake']);
        Http::fake();
        $withdrawal = $this->withdrawal($this->organizer);

        $this->process();
        $this->process();

        Http::assertNothingSent();
        $withdrawal->refresh();
        $this->assertSame(WithdrawalStatus::Completed, $withdrawal->status);
        $this->assertSame(1, $withdrawal->attempts);
        $this->assertSame('fake', $withdrawal->gateway);
        $this->assertSame(['sending', 'completed'], $withdrawal->events()->orderBy('id')->get()->map(fn ($event) => $event->to_status->value)->all());
        $this->assertBalance(withdrawn: 80000);
    }

    public function test_an_unknown_gateway_setting_stays_fake(): void
    {
        $this->useDaraja();
        config(['payments.payouts.gateway' => 'production']);
        Http::fake();
        $this->withdrawal($this->organizer);
        $this->process();

        Http::assertNothingSent();
        $this->assertSame('fake', Withdrawal::sole()->gateway);
    }

    public function test_simulated_rejection_and_uncertainty_are_deterministic(): void
    {
        config(['payments.payouts.fake_outcome' => 'rejected']);
        $rejected = $this->withdrawal($this->organizer, 10000);
        $this->process();
        $this->assertSame(WithdrawalStatus::Failed, $rejected->fresh()->status);
        $this->assertBalance(available: 80000);

        config(['payments.payouts.fake_outcome' => 'uncertain']);
        $uncertain = $this->withdrawal($this->organizer, 10000);
        $this->process();
        $this->assertSame(WithdrawalStatus::Review, $uncertain->fresh()->status);
        $this->assertBalance(available: 70000, reserved: 10000);
    }

    public function test_the_sandbox_is_used_even_if_customer_payments_point_at_the_live_api(): void
    {
        $this->useDaraja();
        config(['payments.daraja_base_url' => 'https://api.safaricom.co.ke']);
        $withdrawal = $this->withdrawal($this->organizer);
        $this->fakeDaraja(fn () => $this->accepted());

        $this->process();
        $this->process();

        Http::assertSentCount(2); // One sign-in and one payout.
        Http::assertNotSent(fn ($request) => ! str_starts_with($request->url(), 'https://sandbox.safaricom.co.ke/'));
        Http::assertSent(fn ($request) => $request->url() === self::B2C_URL
            && $request['OriginatorConversationID'] === $withdrawal->reference
            && $request['CommandID'] === 'BusinessPayment'
            && $request['Amount'] === 800
            && $request['PartyB'] === '254708374149'
            && $request['ResultURL'] === 'https://sandbox.example.test'.route('payments.daraja.payouts.result', $withdrawal->reference, false)
            && $request['QueueTimeOutURL'] === 'https://sandbox.example.test'.route('payments.daraja.payouts.timeout', $withdrawal->reference, false));
        $this->assertSame(WithdrawalStatus::Sent, $withdrawal->fresh()->status);
        $this->assertBalance(reserved: 80000);
    }

    public function test_the_sandbox_only_pays_allowed_test_numbers(): void
    {
        $this->useDaraja();
        Http::fake();
        $withdrawal = $this->withdrawal($this->organizer, attributes: ['phone' => '+254712345678']);

        $this->process();

        Http::assertNothingSent();
        $this->assertSame(WithdrawalStatus::Failed, $withdrawal->fresh()->status);
        $this->assertBalance(available: 80000);
    }

    public function test_a_verified_result_settles_a_payout_once(): void
    {
        $withdrawal = $this->sent();

        $this->notify($withdrawal, 0);
        $this->notify($withdrawal, 0);
        $this->notify($withdrawal, 2001);

        $withdrawal->refresh();
        $this->assertSame(WithdrawalStatus::Completed, $withdrawal->status);
        $this->assertSame('TXN123', $withdrawal->transaction_id);
        $this->assertSame(1, $withdrawal->events()->count());
        $this->assertBalance(withdrawn: 80000);
    }

    public function test_a_failed_result_returns_the_money_once(): void
    {
        $withdrawal = $this->sent();

        $this->notify($withdrawal, 2001);
        $this->notify($withdrawal, 0);

        $this->assertSame(WithdrawalStatus::Failed, $withdrawal->fresh()->status);
        $this->assertBalance(available: 80000);
    }

    public function test_results_that_do_not_match_the_payout_are_ignored(): void
    {
        $withdrawal = $this->sent();
        $other = $this->withdrawal($this->organizer, 1000, WithdrawalStatus::Sent, ['gateway' => 'daraja', 'conversation_id' => 'AG_2', 'sent_at' => now()]);

        foreach ([
            ['ConversationID' => 'AG_guess'], ['ConversationID' => null], ['ConversationID' => ['AG_1']], ['ConversationID' => 'AG_2'],
            ['OriginatorConversationID' => $other->reference], ['ResultCode' => null], ['ResultCode' => ''], ['ResultCode' => [0]],
        ] as $forged) {
            $this->notify($withdrawal, 0, $forged);
        }
        $url = route('payments.daraja.payouts.result', $withdrawal->reference);
        $this->post($url)->assertNoContent();
        $this->post($url, ['Result' => 'text'])->assertNoContent();

        $this->assertSame(WithdrawalStatus::Sent, $withdrawal->fresh()->status);
        $this->assertSame(WithdrawalStatus::Sent, $other->fresh()->status);
    }

    public function test_refund_callbacks_cannot_settle_a_payout(): void
    {
        $withdrawal = $this->sent();
        $this->post(route('payments.daraja.b2c.result', $withdrawal->reference), $this->payload($withdrawal, 0))->assertNoContent();

        $this->assertSame(WithdrawalStatus::Sent, $withdrawal->fresh()->status);
    }

    public function test_a_result_for_another_amount_goes_to_review(): void
    {
        $matching = ['ResultParameters' => ['ResultParameter' => [['Key' => 'TransactionAmount', 'Value' => 800]]]];
        $withdrawal = $this->sent();
        $this->notify($withdrawal, 0, ['ResultParameters' => ['ResultParameter' => [['Key' => 'TransactionAmount', 'Value' => 80]]]]);
        $this->assertSame(WithdrawalStatus::Review, $withdrawal->fresh()->status);

        $this->notify($withdrawal, 0, $matching);
        $this->assertSame(WithdrawalStatus::Completed, $withdrawal->fresh()->status);
    }

    #[DataProvider('uncertainReplies')]
    public function test_an_unclear_reply_is_reviewed_and_never_sent_again(int $status, mixed $body): void
    {
        $this->useDaraja();
        $withdrawal = $this->withdrawal($this->organizer);
        $payouts = 0;
        $this->fakeDaraja(function () use (&$payouts, $status, $body) {
            $payouts++;

            return $status === 0 ? throw new ConnectionException('Timed out') : Http::response($body, $status);
        });

        $this->process();
        $this->travel(1)->hours();
        $this->process();

        $this->assertSame(1, $payouts);
        $this->assertSame(WithdrawalStatus::Review, $withdrawal->fresh()->status);
        $this->assertBalance(reserved: 80000);
    }

    /** @return array<string, array{int, mixed}> */
    public static function uncertainReplies(): array
    {
        return [
            'timeout' => [0, null],
            'server error' => [500, ['errorMessage' => 'Internal error']],
            'request timeout' => [408, []],
            'duplicate request' => [409, []],
            'not JSON' => [200, '<html>'],
            'accepted without a conversation ID' => [200, ['ResponseCode' => '0']],
        ];
    }

    #[DataProvider('refusals')]
    public function test_a_clear_refusal_fails_and_returns_the_money(int $status, mixed $body, string $code): void
    {
        $this->useDaraja();
        $withdrawal = $this->withdrawal($this->organizer);
        $this->fakeDaraja(fn () => Http::response($body, $status));

        $this->process();
        $this->process();

        Http::assertSentCount(2);
        $this->assertSame(WithdrawalStatus::Failed, $withdrawal->fresh()->status);
        $this->assertSame($code, $withdrawal->fresh()->result_code);
        $this->assertBalance(available: 80000);
    }

    /** @return array<string, array{int, mixed, string}> */
    public static function refusals(): array
    {
        return [
            'bad request' => [400, ['errorCode' => '400.002.02', 'errorMessage' => 'Bad Request'], '400.002.02'],
            'non-zero response code' => [200, ['ResponseCode' => '1', 'ResponseDescription' => 'Rejected'], '1'],
        ];
    }

    public function test_failing_to_sign_in_is_retried_later_and_then_given_up(): void
    {
        $this->useDaraja();
        $withdrawal = $this->withdrawal($this->organizer);
        Http::fake(['sandbox.safaricom.co.ke/oauth/*' => Http::response([], 503)]);

        $this->process();
        $this->process();
        Http::assertSentCount(1); // The second run is before the next attempt is due.
        $this->assertSame(WithdrawalStatus::Requested, $withdrawal->fresh()->status);
        $this->assertBalance(reserved: 80000);

        for ($i = 0; $i < 6; $i++) {
            $this->travel(1)->hours();
            $this->process();
        }
        Http::assertSentCount(5);
        $this->assertSame(WithdrawalStatus::Failed, $withdrawal->fresh()->status);
        $this->assertBalance(available: 80000);
    }

    public function test_missing_sandbox_settings_send_nothing(): void
    {
        $this->useDaraja();
        config(['payments.daraja_b2c.security_credential' => null]);
        Http::fake();
        $withdrawal = $this->withdrawal($this->organizer);
        $this->process();

        Http::assertNothingSent();
        $this->assertSame(WithdrawalStatus::Requested, $withdrawal->fresh()->status);
    }

    public function test_a_payout_already_picked_up_cannot_be_sent_by_a_second_worker(): void
    {
        $withdrawal = $this->withdrawal($this->organizer);
        $stale = Withdrawal::findOrFail($withdrawal->id);

        app(WithdrawalPayouts::class)->process($withdrawal);
        app(WithdrawalPayouts::class)->process($stale);

        $this->assertSame(1, $withdrawal->fresh()->attempts);
        $this->assertBalance(withdrawn: 80000);
    }

    public function test_a_request_is_not_sent_once_the_event_is_cancelled(): void
    {
        $withdrawal = $this->withdrawal($this->organizer);
        app(BookingCancellations::class)->cancelEvent($this->organizer->organizedEvents()->firstOrFail());
        $this->process();

        $this->assertSame(WithdrawalStatus::Cancelled, $withdrawal->fresh()->status);
        $this->assertBalance();
    }

    public function test_a_timeout_or_missing_result_goes_to_review_and_a_late_result_still_settles_it(): void
    {
        $timedOut = $this->sent(40000);
        $this->post(route('payments.daraja.payouts.timeout', $timedOut->reference))->assertNoContent();
        $this->assertSame(WithdrawalStatus::Review, $timedOut->fresh()->status);
        $this->notify($timedOut, 0);
        $this->assertSame(WithdrawalStatus::Completed, $timedOut->fresh()->status);
        $this->post(route('payments.daraja.payouts.timeout', $timedOut->reference))->assertNoContent();
        $this->assertSame(WithdrawalStatus::Completed, $timedOut->fresh()->status);

        $silent = $this->sent(40000);
        $this->travel(14)->minutes();
        $this->process();
        $this->assertSame(WithdrawalStatus::Sent, $silent->fresh()->status);
        $this->travel(2)->minutes();
        $this->process();
        $this->assertSame(WithdrawalStatus::Review, $silent->fresh()->status);
        $this->notify($silent, 2001);
        $this->assertSame(WithdrawalStatus::Failed, $silent->fresh()->status);
        $this->assertBalance(available: 40000, withdrawn: 40000);
    }

    public function test_an_interrupted_send_goes_to_review(): void
    {
        $withdrawal = $this->withdrawal($this->organizer, status: WithdrawalStatus::Sending);
        $this->travel(6)->minutes();
        $this->process();

        $this->assertSame(WithdrawalStatus::Review, $withdrawal->fresh()->status);
    }

    public function test_only_another_admin_can_settle_a_payout_in_review(): void
    {
        $withdrawal = $this->withdrawal($this->organizer, status: WithdrawalStatus::Review);
        $url = route('admin.payouts.resolve', $withdrawal);
        $paid = ['outcome' => 'completed', 'transaction_id' => 'TXN9', 'note' => 'Seen on the portal'];

        $this->actingAs($this->organizer)->get(route('admin.payouts.index'))->assertForbidden();
        $this->post($url, $paid)->assertForbidden();

        // An admin who also organizes events can't approve their own money.
        $this->organizer->forceFill(['role' => 'admin'])->save();
        $this->post($url, $paid)->assertForbidden();
        $this->get(route('admin.payouts.index'))->assertInertia(fn ($page) => $page->where('payouts.data.0.can_resolve', false));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post($url, ['outcome' => 'completed', 'note' => 'x'])->assertSessionHasErrors('transaction_id');
        $this->post($url, ['outcome' => 'failed'])->assertSessionHasErrors('note');
        $this->post($url, ['outcome' => 'sent', 'note' => 'x'])->assertSessionHasErrors('outcome');
        $this->post($url, $paid)->assertSessionHasNoErrors();
        $this->post($url, ['outcome' => 'failed', 'note' => 'Changed my mind'])->assertSessionHasErrors('payout');

        $withdrawal->refresh();
        $this->assertSame([WithdrawalStatus::Completed, 'TXN9', $admin->id], [$withdrawal->status, $withdrawal->transaction_id, $withdrawal->resolved_by]);
        $this->assertDatabaseHas('withdrawal_events', ['withdrawal_id' => $withdrawal->id, 'actor_id' => $admin->id, 'note' => 'Seen on the portal']);
    }

    public function test_an_admin_cannot_settle_a_payout_that_is_not_in_review(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ([WithdrawalStatus::Requested, WithdrawalStatus::Sending, WithdrawalStatus::Sent, WithdrawalStatus::Failed] as $status) {
            $withdrawal = $this->withdrawal($this->organizer, 1000, $status);
            $this->post(route('admin.payouts.resolve', $withdrawal), ['outcome' => 'failed', 'note' => 'x'])->assertSessionHasErrors('payout');
            $this->assertSame($status, $withdrawal->fresh()->status);
        }
    }

    public function test_daraja_overrules_a_wrong_manual_decision(): void
    {
        $admin = User::factory()->admin()->create();
        $payouts = app(WithdrawalPayouts::class);

        // Marked as not paid, but it was: count it so it can't be withdrawn again.
        $wasPaid = $this->sent(40000);
        $payouts->handleTimeout($wasPaid->reference);
        $payouts->resolve($wasPaid, $admin, false, 'Not on the portal');
        $this->assertBalance(available: 80000);
        $this->notify($wasPaid, 0);
        $this->assertBalance(available: 40000, withdrawn: 40000);

        // Marked as paid, but it wasn't: a person has to look again.
        $wasNotPaid = $this->sent(40000);
        $payouts->handleTimeout($wasNotPaid->reference);
        $payouts->resolve($wasNotPaid, $admin, true, 'Looked paid', 'TXN9');
        $this->notify($wasNotPaid, 2001);
        $this->notify($wasNotPaid, 2001);
        $this->assertSame(WithdrawalStatus::Review, $wasNotPaid->fresh()->status);
        $this->assertBalance(reserved: 40000, withdrawn: 40000);
    }

    public function test_the_admin_page_filters_payouts_and_hides_numbers_and_references(): void
    {
        $review = $this->withdrawal($this->organizer, 10000, WithdrawalStatus::Review, ['conversation_id' => 'AG_secret']);
        $this->withdrawal($this->organizer, 10000, WithdrawalStatus::Requested);

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.payouts.index'))
            ->assertInertia(fn ($page) => $page->component('Admin/Payouts/Index')
                ->where('counts', ['review' => 1, 'open' => 1])
                ->has('payouts.data', 1)
                ->where('payouts.data.0.can_resolve', true))
            ->assertDontSee('254708374149')->assertDontSee('AG_secret')->assertDontSee($review->reference);
        $this->get(route('admin.payouts.index', ['status' => 'all']))->assertInertia(fn ($page) => $page->has('payouts.data', 2));
        $this->get(route('admin.payouts.index', ['status' => ['x']]))->assertOk();
    }

    private function process(): void
    {
        $this->artisan('payouts:process')->assertSuccessful();
    }

    private function useDaraja(): void
    {
        config([
            'payments.payouts.gateway' => 'daraja',
            'payments.payouts.sandbox_recipients' => ['254708374149'],
            'payments.daraja_callback_url' => 'https://sandbox.example.test',
            'payments.daraja' => ['key' => 'test', 'secret' => 'test', 'shortcode' => '174379', 'passkey' => 'test'],
            'payments.daraja_b2c' => ['shortcode' => '600000', 'initiator_name' => 'testapi', 'security_credential' => 'encrypted'],
        ]);
    }

    private function fakeDaraja(callable $payout): void
    {
        Http::fake([
            'sandbox.safaricom.co.ke/oauth/*' => Http::response(['access_token' => 'test-token']),
            self::B2C_URL => $payout,
        ]);
    }

    private function accepted(): mixed
    {
        return Http::response(['ConversationID' => 'AG_1', 'ResponseCode' => '0']);
    }

    private function sent(int $amount = 80000): Withdrawal
    {
        return $this->withdrawal($this->organizer, $amount, WithdrawalStatus::Sent, [
            'gateway' => 'daraja', 'conversation_id' => 'AG_1'.(Withdrawal::max('id') ?? ''), 'sent_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function notify(Withdrawal $withdrawal, int $code, array $overrides = []): void
    {
        $this->post(route('payments.daraja.payouts.result', $withdrawal->reference), $this->payload($withdrawal, $code, $overrides))->assertNoContent();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Withdrawal $withdrawal, int $code, array $overrides = []): array
    {
        return ['Result' => [
            'ResultCode' => $code, 'ResultDesc' => 'Result', 'TransactionID' => 'TXN123',
            'OriginatorConversationID' => $withdrawal->reference, 'ConversationID' => $withdrawal->conversation_id,
            ...$overrides,
        ]];
    }

    private function assertBalance(int $available = 0, int $reserved = 0, int $withdrawn = 0): void
    {
        $balance = app(OrganizerWallet::class)->balance($this->organizer->id);
        $this->assertSame([$available, $reserved, $withdrawn, 0], [$balance['available'], $balance['reserved'], $balance['withdrawn'], $balance['shortfall']]);
    }
}
