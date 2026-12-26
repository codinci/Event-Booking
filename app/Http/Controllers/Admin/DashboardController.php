<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RefundStatus;
use App\Enums\WithdrawalStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\PaymentAttempt;
use App\Models\Refund;
use App\Models\User;
use App\Models\Withdrawal;
use App\Payments\RevenueLedger;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(RevenueLedger $ledger): Response
    {
        $pendingRefunds = Refund::query()
            ->whereIn('status', [RefundStatus::AwaitingApproval, RefundStatus::Failed])
            ->count();

        $reviewRefunds = Refund::query()
            ->where('status', 'review')
            ->count();

        $totalEvents = Event::count();
        $totalUsers = User::count();

        $stuckPayments = PaymentAttempt::query()
            ->whereIn('status', ['pending', 'review'])
            ->where('next_check_at', '<', now())
            ->count();

        return Inertia::render('Admin/Dashboard', [
            'pendingRefunds' => $pendingRefunds,
            'reviewRefunds' => $reviewRefunds,
            'totalPlatformFees' => $ledger->totals()['platform_fee'] / 100,
            'totalEvents' => $totalEvents,
            'totalUsers' => $totalUsers,
            'stuckPayments' => $stuckPayments,
            'payoutsInReview' => Withdrawal::where('status', WithdrawalStatus::Review)->count(),
        ]);
    }
}
