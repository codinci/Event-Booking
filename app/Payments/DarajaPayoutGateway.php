<?php

namespace App\Payments;

use App\Models\Withdrawal;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use RuntimeException;

/** Pays organizers through M-PESA B2C on the Daraja sandbox. */
class DarajaPayoutGateway implements PayoutGateway
{
    // Not configurable on purpose: DARAJA_BASE_URL can point at the live API.
    private const BASE_URL = 'https://sandbox.safaricom.co.ke';

    /**
     * @param  array<string, mixed>  $credentials  Daraja app `key` and `secret`.
     * @param  array<string, mixed>  $config  B2C `shortcode`, `initiator_name`, `security_credential`.
     * @param  list<string>  $recipients  The only numbers a payout may be sent to.
     */
    public function __construct(
        private readonly array $credentials,
        private readonly array $config,
        private readonly array $recipients,
    ) {}

    public function send(Withdrawal $withdrawal): string
    {
        $phone = ltrim($withdrawal->phone, '+');

        if (! in_array($phone, $this->recipients, true)) {
            throw new PayoutRejected('The verified number is not an allowed sandbox test number.');
        }

        $callbackBase = DarajaClient::callbackBase();

        if (blank($this->credentials['key'] ?? null) || blank($this->credentials['secret'] ?? null)
            || collect(['shortcode', 'initiator_name', 'security_credential'])->contains(fn ($key) => blank($this->config[$key] ?? null))
            || ! str_starts_with($callbackBase, 'https://')) {
            throw new PayoutNotSubmitted('The Daraja sandbox is not fully configured.');
        }

        try {
            $request = DarajaClient::request($this->credentials, self::BASE_URL);
        } catch (ConnectionException|RequestException) {
            // Only the access token was requested so far.
            throw new PayoutNotSubmitted('Could not sign in to the Daraja sandbox.');
        }

        $response = $request->post('/mpesa/b2c/v3/paymentrequest', [
            'OriginatorConversationID' => $withdrawal->reference,
            'InitiatorName' => $this->config['initiator_name'],
            'SecurityCredential' => $this->config['security_credential'],
            'CommandID' => 'BusinessPayment',
            'Amount' => intdiv($withdrawal->amount, 100),
            'PartyA' => $this->config['shortcode'],
            'PartyB' => $phone,
            'Remarks' => 'Organizer payout',
            'QueueTimeOutURL' => $callbackBase.route('payments.daraja.payouts.timeout', $withdrawal->reference, false),
            'ResultURL' => $callbackBase.route('payments.daraja.payouts.result', $withdrawal->reference, false),
            'Occasion' => $withdrawal->number(),
        ]);

        $code = $response->json('ResponseCode');
        $refused = $response->successful()
            ? is_scalar($code) && (string) $code !== '' && (string) $code !== '0'
            // 408 and 409 can mean an earlier copy of the request went through.
            : $response->clientError() && ! in_array($response->status(), [408, 409], true);

        if ($refused) {
            $errorCode = $response->json('errorCode') ?? $code ?? $response->status();
            $message = $response->json('errorMessage') ?? $response->json('ResponseDescription');

            throw new PayoutRejected(
                is_string($message) && $message !== '' ? $message : 'Daraja refused the payout.',
                is_scalar($errorCode) ? (string) $errorCode : null,
            );
        }

        $conversationId = $response->json('ConversationID');

        // Without a ConversationID the result can't be verified, and without a
        // clear acceptance the payout may or may not have gone out.
        if (! $response->successful() || (string) $code !== '0' || ! is_string($conversationId) || $conversationId === '') {
            throw new RuntimeException("Daraja's reply (HTTP {$response->status()}) does not say whether the payout was accepted.");
        }

        return $conversationId;
    }
}
