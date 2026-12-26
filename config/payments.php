<?php

return [
    'hold_minutes' => max(1, (int) env('PAYMENT_HOLD_MINUTES', 5)),
    'review_minutes' => max(1, (int) env('PAYMENT_REVIEW_MINUTES', 15)),
    // Daraja sandbox by default; set DARAJA_BASE_URL to https://api.safaricom.co.ke for live payments.
    'daraja_base_url' => env('DARAJA_BASE_URL', 'https://sandbox.safaricom.co.ke'),
    'daraja' => [
        'key' => env('DARAJA_CONSUMER_KEY'),
        'secret' => env('DARAJA_CONSUMER_SECRET'),
        'shortcode' => env('DARAJA_BUSINESS_SHORTCODE'),
        'passkey' => env('DARAJA_PASSKEY'),
    ],
    'daraja_b2c' => [
        'shortcode' => env('DARAJA_B2C_SHORTCODE'),
        'initiator_name' => env('DARAJA_B2C_INITIATOR_NAME'),
        'security_credential' => env('DARAJA_B2C_SECURITY_CREDENTIAL'),
    ],
    'daraja_callback_url' => env('DARAJA_CALLBACK_URL'),
    // A sent B2C refund with no result callback after this long moves to review.
    'refund_result_minutes' => max(1, (int) env('REFUND_RESULT_MINUTES', 15)),
    // Customers can cancel a paid booking up to this many hours before the event.
    'cancellation_cutoff_hours' => max(0, (int) env('BOOKING_CANCELLATION_CUTOFF_HOURS', 24)),
    // Organizers can check tickets in from this many hours before the start until the event ends.
    'check_in_opens_hours' => max(0, (int) env('CHECK_IN_OPENS_HOURS', 24)),
    // Organizer withdrawals. Only for local, testing and demo installations.
    'payouts' => [
        // "fake" contacts nobody. "daraja" uses the Daraja sandbox, never the live API.
        'gateway' => env('PAYOUTS_GATEWAY', 'fake'),
        // What the fake gateway does: completed, rejected or uncertain.
        'fake_outcome' => env('PAYOUTS_FAKE_OUTCOME', 'completed'),
        // The only numbers the sandbox gateway may pay. Defaults to Safaricom's public test number.
        'sandbox_recipients' => array_values(array_filter(array_map(
            fn (string $phone) => ltrim(trim($phone), '+'),
            explode(',', (string) env('PAYOUTS_SANDBOX_RECIPIENTS', '254708374149')),
        ))),
        // Limits for one withdrawal, in cents. M-PESA pays KES 10 to KES 250,000 at a time.
        'minimum' => 10_00,
        'maximum' => 250_000_00,
        // A sent payout with no result callback after this long moves to review.
        'result_minutes' => max(1, (int) env('PAYOUT_RESULT_MINUTES', 15)),
        // How often to retry when Daraja could not be reached before anything was sent.
        'max_attempts' => 5,
        'otp_minutes' => 10,
    ],
    'sms' => [
        'username' => env('AFRICASTALKING_USERNAME', 'sandbox'),
        'key' => env('AFRICASTALKING_API_KEY'),
    ],
];
