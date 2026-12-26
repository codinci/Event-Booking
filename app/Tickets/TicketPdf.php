<?php

namespace App\Tickets;

use App\Models\Booking;
use App\Models\Ticket;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Dompdf\Dompdf;
use RuntimeException;

/** Tickets as a PDF, one page each. The QR codes are drawn here, never by another service. */
class TicketPdf
{
    /** Rendering slows down with every page, so large bookings are split into several files. */
    public const PER_FILE = 25;

    /** @return int How many files this booking's usable tickets need. */
    public function files(Booking $booking): int
    {
        return (int) ceil($booking->tickets()->valid()->count() / self::PER_FILE);
    }

    /** @return string|null Null when there are no usable tickets on this page. */
    public function render(Booking $booking, int $file = 1): ?string
    {
        $tickets = $booking->tickets()->valid()->with('item.ticketType')
            ->orderBy('booking_item_id')->orderBy('sequence')
            ->forPage($file, self::PER_FILE)->get();

        if ($tickets->isEmpty()) {
            return null;
        }

        $pdf = new Dompdf;
        $pdf->getOptions()->setDefaultMediaType('print');
        $pdf->setPaper('A5');
        $pdf->loadHtml(view('bookings.tickets', [
            'booking' => $booking->loadMissing('event', 'user'),
            'tickets' => $tickets->map(fn (Ticket $ticket) => [
                'type' => $ticket->item->ticketType->name,
                'code' => TicketCode::display($ticket->code),
                'sequence' => $ticket->sequence,
                'quantity' => $ticket->item->quantity,
                'qr' => 'data:image/png;base64,'.base64_encode(self::qr($ticket->token)),
            ]),
        ])->render(), 'UTF-8');
        $pdf->render();

        return (string) $pdf->output();
    }

    /** A PNG with the quiet zone scanners need. */
    public static function qr(string $token): string
    {
        $image = imagecreatefromstring((new Writer(new GDLibRenderer(600)))->writeString($token, ecLevel: ErrorCorrectionLevel::M()));

        if ($image === false) {
            throw new RuntimeException('The QR code could not be drawn.');
        }

        // Without transparency the PDF holds this exact image, whether or not Imagick is installed.
        imagesavealpha($image, false);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
