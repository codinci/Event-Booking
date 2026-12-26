<?php

namespace App\Http\Controllers\Admin;

use App\Enums\WithdrawalStatus;
use App\Http\Controllers\Controller;
use App\Models\Withdrawal;
use App\Models\WithdrawalEvent;
use App\Payments\PayoutManager;
use App\Payments\PhoneNumber;
use App\Payments\WithdrawalPayouts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PayoutController extends Controller
{
    private const FILTERS = [
        'review' => [WithdrawalStatus::Review],
        'open' => [WithdrawalStatus::Requested, WithdrawalStatus::Sending, WithdrawalStatus::Sent],
        'all' => null,
    ];

    public function index(Request $request, PayoutManager $gateways): Response
    {
        $filter = $request->query('status');
        $filter = is_string($filter) && array_key_exists($filter, self::FILTERS) ? $filter : 'review';

        return Inertia::render('Admin/Payouts/Index', [
            'mode' => $gateways->getDefaultDriver(),
            'filter' => $filter,
            'counts' => [
                'review' => Withdrawal::whereIn('status', self::FILTERS['review'])->count(),
                'open' => Withdrawal::whereIn('status', self::FILTERS['open'])->count(),
            ],
            'payouts' => Withdrawal::query()
                ->with(['organizer:id,name', 'events' => fn ($query) => $query->orderBy('id'), 'events.actor:id,name'])
                ->when(self::FILTERS[$filter], fn ($query, $statuses) => $query->whereIn('status', $statuses))
                ->latest('id')->paginate(25)->withQueryString()
                ->through(fn (Withdrawal $withdrawal) => [
                    'id' => $withdrawal->id,
                    'number' => $withdrawal->number(),
                    'organizer' => $withdrawal->organizer->name,
                    'amount' => $withdrawal->amount,
                    'phone' => PhoneNumber::mask($withdrawal->phone),
                    'gateway' => $withdrawal->gateway,
                    'status' => $withdrawal->status->value,
                    'result_desc' => $withdrawal->result_desc,
                    'transaction_id' => $withdrawal->transaction_id,
                    'created_at' => $withdrawal->created_at,
                    'can_resolve' => $withdrawal->status === WithdrawalStatus::Review && $withdrawal->organizer_id !== $request->user()->id,
                    'history' => $withdrawal->events->map(fn (WithdrawalEvent $event) => [
                        'id' => $event->id,
                        'status' => $event->to_status->value,
                        'note' => $event->note,
                        'actor' => $event->actor?->name,
                        'created_at' => $event->created_at,
                    ]),
                ]),
        ]);
    }

    public function resolve(Request $request, Withdrawal $withdrawal, WithdrawalPayouts $payouts): RedirectResponse
    {
        // Admins can organize events too, but not decide on their own money.
        abort_if($withdrawal->organizer_id === $request->user()->id, 403, 'Another admin has to settle your own withdrawal.');

        $validated = $request->validate([
            'outcome' => ['required', Rule::in(['completed', 'failed'])],
            'transaction_id' => ['nullable', 'required_if:outcome,completed', 'string', 'alpha_num:ascii', 'max:50'],
            'note' => ['required', 'string', 'max:255'],
        ], ['transaction_id.required_if' => 'Enter the M-PESA transaction ID that proves it was paid.']);

        $changed = $payouts->resolve(
            $withdrawal,
            $request->user(),
            $validated['outcome'] === 'completed',
            $validated['note'],
            $validated['transaction_id'] ?? null,
        );

        if (! $changed) {
            return back()->withErrors(['payout' => 'This payout was already updated. Refresh to see its current status.']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payout updated.']);

        return back();
    }
}
