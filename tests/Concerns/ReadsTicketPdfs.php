<?php

namespace Tests\Concerns;

use Zxing\QrReader;

/** Reads QR codes back out of a finished PDF, the way a camera would see them. */
trait ReadsTicketPdfs
{
    /** @return list<string> */
    protected function qrCodesIn(string $pdf): array
    {
        preg_match_all(
            '#/Subtype /Image\s+/Width (\d+)\s+/Height (\d+)\s+/(?:(?!endobj).)*?/Colors 3 .*?/Length (\d+)\s*>>\s*stream\r?\n#s',
            $pdf, $images, PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );

        return array_map(function (array $image) use ($pdf): string {
            $data = substr($pdf, $image[0][1] + strlen($image[0][0]), (int) $image[3][0]);
            // The PDF holds the PNG's own compressed rows, so they only need a PNG header again.
            $chunk = fn (string $type, string $body) => pack('N', strlen($body)).$type.$body.pack('N', crc32($type.$body));
            $png = "\x89PNG\r\n\x1a\n"
                .$chunk('IHDR', pack('NNCCCCC', (int) $image[1][0], (int) $image[2][0], 8, 2, 0, 0, 0))
                .$chunk('IDAT', $data).$chunk('IEND', '');

            // Without this the library misses about one valid code in twenty.
            return (string) (new QrReader($png, QrReader::SOURCE_TYPE_BLOB))->text(['TRY_HARDER' => true]);
        }, $images);
    }
}
