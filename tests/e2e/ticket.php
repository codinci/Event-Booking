<?php

/** Writes one unused ticket from the demo data to a file, for the camera to look at. */

use App\Demo\DemoMode;
use App\Models\Ticket;
use App\Tickets\TicketCode;
use App\Tickets\TicketPdf;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! DemoMode::active()) {
    exit(1);
}

$tickets = Ticket::query()->valid()->whereNull('checked_in_at')->whereRelation('event', 'title', 'Nairobi Design Week')->orderBy('id')->limit(2)->get();

file_put_contents($argv[1], json_encode([
    'qr' => 'data:image/png;base64,'.base64_encode(TicketPdf::qr($tickets[0]->token)),
    'code' => TicketCode::display($tickets[1]->code),
], JSON_THROW_ON_ERROR));
