<?php

namespace App\Payments;

use App\Models\PayoutDestination;
use App\Models\PhoneVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Proves an organizer controls the number they want to be paid on.
 *
 * No SMS is sent. The code is written to a private file on the server, so only
 * someone with access to this machine can read it, and it only runs in the
 * local and testing environments.
 */
class PayoutPhone
{
    public const MAX_ATTEMPTS = 5;

    private const MAX_CODES = 3;

    private const CODES_WINDOW = 15 * 60;

    public const OUTBOX = 'payout-codes';

    public function __construct(private readonly PayoutManager $gateways) {}

    /** Send a new code, which replaces any earlier one. */
    public function sendCode(User $user, string $phone): void
    {
        if (! $this->gateways->enabled()) {
            throw ValidationException::withMessages(['phone' => 'Phone verification is only available in the sandbox.']);
        }

        foreach (['user:'.$user->id, 'phone:'.hash('sha256', $phone)] as $subject) {
            $key = 'payout-code:'.$subject;

            if (RateLimiter::tooManyAttempts($key, self::MAX_CODES)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

                throw ValidationException::withMessages(['phone' => "Too many codes requested. Try again in {$minutes} ".Str::plural('minute', $minutes).'.']);
            }

            RateLimiter::hit($key, self::CODES_WINDOW);
        }

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $verification = DB::transaction(function () use ($user, $phone, $code) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->forget(PhoneVerification::where('user_id', $user->id)->first());

            return PhoneVerification::create([
                'user_id' => $user->id,
                'reference' => (string) Str::uuid(),
                'phone' => $phone,
                'code_hash' => Hash::make($this->secret($user->id, $phone, $code)),
                'expires_at' => now()->addMinutes(config()->integer('payments.payouts.otp_minutes')),
            ]);
        }, 3);

        Storage::disk('local')->put($this->file($verification), implode("\n", [
            'Sandbox message (not sent)',
            'To: '.PhoneNumber::mask($phone),
            "Your Gather payout code is {$code}.",
            'Expires: '.$verification->expires_at->toDateTimeString().' UTC',
            '',
        ]));
    }

    /** Check the code and, if it is right, make its number the payout destination. */
    public function verify(User $user, string $code): void
    {
        // The error is thrown after the transaction so a wrong guess stays counted.
        $error = DB::transaction(function () use ($user, $code): ?string {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $verification = PhoneVerification::where('user_id', $user->id)->first();

            if (! $verification || $verification->expires_at->isPast()) {
                return 'This code has expired. Request a new one.';
            }

            if ($verification->attempts >= self::MAX_ATTEMPTS) {
                return 'Too many wrong codes. Request a new one.';
            }

            $verification->increment('attempts');

            if (! Hash::check($this->secret($user->id, $verification->phone, $code), $verification->code_hash)) {
                return 'That code is not correct.';
            }

            PayoutDestination::updateOrCreate(['user_id' => $user->id], [
                'phone' => $verification->phone,
                'verified_at' => now(),
            ]);
            $this->forget($verification);

            return null;
        }, 3);

        if ($error !== null) {
            throw ValidationException::withMessages(['code' => $error]);
        }
    }

    /** Delete expired codes and their files. */
    public function prune(): void
    {
        PhoneVerification::where('expires_at', '<=', now())
            ->eachById(fn (PhoneVerification $verification) => $this->forget($verification));
    }

    /** The code only works for this user and this number. */
    private function secret(int $userId, string $phone, string $code): string
    {
        return "{$userId}|{$phone}|{$code}";
    }

    private function file(PhoneVerification $verification): string
    {
        return self::OUTBOX."/{$verification->reference}.txt";
    }

    private function forget(?PhoneVerification $verification): void
    {
        if ($verification) {
            Storage::disk('local')->delete($this->file($verification));
            $verification->delete();
        }
    }
}
