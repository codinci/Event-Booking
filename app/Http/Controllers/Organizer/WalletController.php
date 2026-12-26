<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\WithdrawalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRequest;
use App\Models\PayoutDestination;
use App\Models\PhoneVerification;
use App\Models\Withdrawal;
use App\Payments\OrganizerWallet;
use App\Payments\PayoutManager;
use App\Payments\PayoutPhone;
use App\Payments\PhoneNumber;
use App\Payments\RevenueLedger;
use App\Payments\WithdrawalPayouts;
use App\Reports\Trends;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** The signed-in organizer's own wallet. Every query is scoped to them. */
class WalletController extends Controller
{
    public function index(ReportRequest $request, OrganizerWallet $wallet, RevenueLedger $ledger, PayoutManager $gateways, Trends $trends): Response
    {
        $status = $request->query('status');
        $status = is_string($status) && isset(ReportController::STATES[$status]) ? $status : null;
        $organizer = $request->user();
        $destination = PayoutDestination::where('user_id', $organizer->id)->first();
        $verification = PhoneVerification::where('user_id', $organizer->id)
            ->where('expires_at', '>', now())->where('attempts', '<', PayoutPhone::MAX_ATTEMPTS)->first();

        return Inertia::render('Organizer/Wallet', [
            'balance' => $wallet->balance($organizer->id),
            'filters' => [...$request->dates(), 'status' => $status],
            'statuses' => ReportController::STATES,
            'trends' => Inertia::defer(fn () => [
                'earnings' => $trends->monthlyEarnings($organizer->id),
                'withdrawals' => $trends->monthlyWithdrawals($organizer->id),
            ]),
            'destination' => $destination ? [
                'phone' => PhoneNumber::mask($destination->phone),
                'verified_at' => $destination->verified_at,
            ] : null,
            'verification' => $verification ? [
                'phone' => PhoneNumber::mask($verification->phone),
                'expires_at' => $verification->expires_at,
            ] : null,
            'payouts' => [
                'enabled' => $gateways->enabled(),
                'mode' => $gateways->getDefaultDriver(),
                'minimum' => config()->integer('payments.payouts.minimum'),
                'maximum' => config()->integer('payments.payouts.maximum'),
                // Makes a double-submitted form create one withdrawal.
                'idempotency_key' => (string) Str::uuid(),
            ],
            'withdrawals' => $organizer->withdrawals()->latest('id')
                ->paginate(10, pageName: 'withdrawals')->withQueryString()
                ->through(fn (Withdrawal $withdrawal) => [
                    'id' => $withdrawal->id,
                    'number' => $withdrawal->number(),
                    'amount' => $withdrawal->amount,
                    'phone' => PhoneNumber::mask($withdrawal->phone),
                    'status' => $withdrawal->status->value,
                    // Review notes are for admins; the page explains that status itself.
                    'reason' => in_array($withdrawal->status, [WithdrawalStatus::Failed, WithdrawalStatus::Cancelled], true)
                        ? $withdrawal->result_desc : null,
                    'transaction_id' => $withdrawal->transaction_id,
                    'simulated' => $withdrawal->gateway === 'fake',
                    'created_at' => $withdrawal->created_at,
                    'completed_at' => $withdrawal->completed_at,
                ]),
            'transactions' => $ledger->lines($request->filter($organizer->id), includeLate: false)
                ->when($status, fn ($query, string $state) => $query->where('state', $state))
                ->orderByDesc('paid_at')->orderByDesc('id')
                ->paginate(15, pageName: 'transactions')->withQueryString()
                ->through(fn (stdClass $line) => [
                    'id' => (int) $line->id,
                    'paid_at' => CarbonImmutable::parse($line->paid_at),
                    'available_at' => CarbonImmutable::parse($line->available_at),
                    'event_title' => $line->event_title,
                    'booking_reference' => $line->booking_reference,
                    // "earned" splits into pending and available the same way the balance does.
                    'status' => $line->state === 'earned'
                        ? (CarbonImmutable::parse($line->available_at)->isFuture() ? 'pending' : 'available')
                        : $line->state,
                    'gross' => (int) $line->amount,
                    'share' => (int) $line->refundable,
                ]),
        ]);
    }

    public function sendCode(Request $request, PayoutPhone $phones): RedirectResponse
    {
        $phone = $request->input('phone');
        $request->merge(['phone' => is_string($phone) ? PhoneNumber::normalize($phone) : null]);
        $validated = $request->validate(
            ['phone' => ['required', 'regex:'.PhoneNumber::PATTERN]],
            ['phone.regex' => 'Enter a Kenyan mobile number, such as 0712 345 678.'],
        );

        $phones->sendCode($request->user(), $validated['phone']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Code created.']);

        return to_route('organizer.wallet.index');
    }

    public function verifyCode(Request $request, PayoutPhone $phones): RedirectResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']], ['code.regex' => 'Enter the 6-digit code.']);

        $phones->verify($request->user(), $validated['code']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your payout number is verified.']);

        return to_route('organizer.wallet.index');
    }

    public function withdraw(Request $request, OrganizerWallet $wallet): RedirectResponse
    {
        $validated = $request->validate([
            // Whole shillings, because that is all M-PESA can pay out.
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $wallet->withdraw($request->user(), (int) $validated['amount'] * 100, strtolower($validated['idempotency_key']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Withdrawal requested.']);

        return to_route('organizer.wallet.index');
    }

    public function cancel(Request $request, int $withdrawal, WithdrawalPayouts $payouts): RedirectResponse
    {
        // Someone else's withdrawal looks the same as one that doesn't exist.
        $withdrawal = $request->user()->withdrawals()->findOrFail($withdrawal);

        if (! $payouts->cancel($withdrawal, $request->user())) {
            return back()->withErrors(['withdrawal' => 'This withdrawal is already being paid, so it can no longer be cancelled.']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Withdrawal cancelled.']);

        return back();
    }
}
