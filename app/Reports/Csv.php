<?php

namespace App\Reports;

use Symfony\Component\HttpFoundation\StreamedResponse;

class Csv
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string|int>>  $rows
     */
    public static function download(string $filename, array $headings, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $rows) {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            // Excel needs the byte order mark to read the file as UTF-8.
            fwrite($output, "\u{FEFF}");
            fputcsv($output, $headings, escape: '');

            foreach ($rows as $row) {
                fputcsv($output, array_map(fn (string|int $cell) => self::safe($cell), $row), escape: '');
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    /**
     * Event titles and names are typed by users. Spreadsheets run a cell that
     * starts like a formula, so those get a leading apostrophe to stay text.
     */
    public static function safe(string|int $cell): string
    {
        $cell = (string) $cell;

        return preg_match('/^(?:[\t\r\n]|[\s\p{Z}\p{C}]*[=+\-@＝＋－＠])/u', $cell) === 0 ? $cell : "'".$cell;
    }
}
