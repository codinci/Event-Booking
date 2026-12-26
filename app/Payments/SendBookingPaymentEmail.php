<?php

namespace App\Payments;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\PaymentAttempt;
use App\Tickets\TicketIssuer;
use App\Tickets\TicketPdf;
use Dompdf\Dompdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendBookingPaymentEmail
{
    public function __construct(
        private readonly TicketIssuer $issuer,
        private readonly TicketPdf $tickets,
    ) {}

    /** @return Builder<PaymentAttempt> */
    private function pending(): Builder
    {
        return PaymentAttempt::query()->where('email_status', 'pending')
            ->where('status', 'succeeded')->whereNotNull('receipt_number')
            ->whereHas('booking', fn ($query) => $query
                ->where('status', BookingStatus::Confirmed)
                ->where('payment_status', PaymentStatus::Paid));
    }

    public function sendPending(): void
    {
        // Cancelled reservations must not occupy the entire batch.
        $this->pending()->orderBy('id')->limit(20)->get()
            ->each(fn (PaymentAttempt $attempt) => $this->send($attempt));
    }

    public function send(PaymentAttempt $attempt): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $claimed = $this->pending()->whereKey($attempt->id)
            ->update(['email_status' => 'sending']);

        if (! $claimed) {
            return;
        }

        try {
            $booking = $attempt->booking->loadMissing('event', 'items.ticketType', 'user');
            // Normally issued when the payment went through. Never send a confirmation without them.
            $this->issuer->issue($booking->id);
            $files = $this->tickets->files($booking);
            $tickets = $this->tickets->render($booking);
            $body = "Your sandbox booking {$booking->reference} for {$booking->event->title} is confirmed. "
                .'Your receipt and tickets are attached. Each QR code admits one person once, so only share it with the person using it.'
                .($files > 1 ? ' This is a large booking: download the rest of the tickets from your booking page.' : '');
            $pdf = new Dompdf;
            $pdf->getOptions()->setDefaultMediaType('print');
            $pdf->setPaper('A5');
            $pdf->loadHtml(view('bookings.receipt', compact('booking', 'attempt'))->render(), 'UTF-8');
            $pdf->render();

            $sent = Mail::mailer('payment_sandbox')->raw($body, function (Message $message) use ($booking, $attempt, $pdf, $tickets) {
                $message
                    ->to($booking->user->email)
                    ->subject("Sandbox booking {$booking->reference} confirmed")
                    ->attachData($pdf->output(), $attempt->receipt_number.'.pdf', ['mime' => 'application/pdf']);

                if ($tickets !== null) {
                    $message->attachData($tickets, "tickets-{$booking->reference}.pdf", ['mime' => 'application/pdf']);
                }
            });
        } catch (Throwable $exception) {
            $attempt->update(['email_status' => 'review']);
            report($exception);

            return;
        }

        $attempt->update(['email_status' => $sent === null ? 'review' : 'sent']);
    }
}
