<?php

namespace App\Demo;

use App\Enums\BookingStatus;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\Refund;
use App\Payments\BookingPayments;
use App\Payments\RefundPayouts;
use App\Payments\WithdrawalPayouts;

/**
 * Does the scheduler's work for one visitor when they open a page. There can be
 * hundreds of copies, and only the ones being looked at need to move on.
 */
class DemoWorker
{
    public function __construct(
        private readonly BookingPayments $payments,
        private readonly RefundPayouts $refunds,
        private readonly WithdrawalPayouts $withdrawals,
    ) {}

    public function run(): void
    {
        Booking::where('status', BookingStatus::Pending)->where('payment_hold_expires_at', '<=', now())
            ->eachById(fn (Booking $booking) => $this->payments->expire($booking->id));

        Refund::where('status', RefundStatus::Approved)->limit(20)->get()
            ->each(fn (Refund $refund) => $this->refunds->send($refund));

        $this->withdrawals->processDue();

        PaymentAttempt::where('sms_status', 'pending')->update(['sms_status' => 'simulated']);
        PaymentAttempt::where('email_status', 'pending')->update(['email_status' => 'simulated']);
    }
}
