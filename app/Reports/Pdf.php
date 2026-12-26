<?php

namespace App\Reports;

use Dompdf\Dompdf;
use Illuminate\Http\Response;

class Pdf
{
    /** Rendering slows down sharply with long tables, so PDFs stop here and point to the CSV. */
    public const MAX_ROWS = 300;

    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    public static function download(string $filename, string $view, array $data): Response
    {
        $pdf = new Dompdf;
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->render();

        return response((string) $pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
