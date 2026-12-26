<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Tickets\TicketPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class BookingTicketController extends Controller
{
    public function download(Request $request, Booking $booking, TicketPdf $tickets): Response
    {
        abort_unless($booking->user_id === $request->user()->id, 403);

        $file = max(1, $request->integer('file', 1));
        $pdf = $tickets->render($booking, $file);
        abort_if($pdf === null, 404);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="gather-tickets-'.$booking->reference.($file > 1 ? "-{$file}" : '').'.pdf"',
            // The QR codes are as good as the tickets themselves.
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
