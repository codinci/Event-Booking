<?php

namespace App\Listeners;

use App\Events\PaymentSucceeded;
use App\Tickets\TicketIssuer;
use Throwable;

class GenerateTicket
{
    public function __construct(private readonly TicketIssuer $issuer) {}

    /**
     * Runs straight away so that the tickets are there when the customer lands
     * on their booking. The payment is already saved, so a problem here must not
     * look like a failed payment: it is reported and tickets:issue tries again.
     */
    public function handle(PaymentSucceeded $event): void
    {
        try {
            $this->issuer->issue($event->bookingId);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
