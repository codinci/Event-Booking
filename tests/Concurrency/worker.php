<?php

/**
 * One caller in a concurrency test: its own process, with its own connection.
 * It gets ready, waits for "go", does one thing and prints what happened.
 */

use App\Models\Booking;
use App\Models\Event;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Payments\BookingCancellations;
use App\Payments\BookingPayments;
use App\Payments\OrganizerWallet;
use App\Payments\WithdrawalPayouts;
use App\services\BookingService;
use App\Tickets\CheckIn;
use App\Tickets\TicketIssuer;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== 'gather_concurrency_test') {
    fwrite(STDERR, 'Wrong database.');
    exit(2);
}

[, $action, $json, $signal] = $argv;
$input = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

$run = match ($action) {
    'book' => fn () => app(BookingService::class)
        ->create(User::findOrFail($input['user']), Event::findOrFail($input['event']), [['ticket_type_id' => $input['type'], 'quantity' => $input['quantity']]])->id,
    'reconcile' => fn () => app(BookingPayments::class)->reconcile(PaymentAttempt::findOrFail($input['attempt'])),
    'expire' => fn () => app(BookingPayments::class)->expire($input['booking']),
    'issue' => fn () => app(TicketIssuer::class)->issueMissing(),
    'withdraw' => fn () => app(OrganizerWallet::class)->withdraw(User::findOrFail($input['organizer']), $input['amount'], $input['key'])->id,
    'payouts' => fn () => app(WithdrawalPayouts::class)->processDue(),
    'check-in' => fn () => app(CheckIn::class)->admit(Event::findOrFail($input['event']), $input['ticket'], User::findOrFail($input['staff']))[0]->value,
    'cancel' => fn () => app(BookingCancellations::class)->cancelByCustomer(Booking::findOrFail($input['booking'])),
    'cancel-event' => fn () => app(BookingCancellations::class)->cancelEvent(Event::findOrFail($input['event'])),
};

DB::select('select 1');
echo "ready\n";

// A file, because every waiting process sees it at the same moment.
for ($waited = 0; ! file_exists($signal) && $waited < 60_000_000; $waited += 200) {
    usleep(200);
}

try {
    $result = ['ok' => true, 'value' => $run()];
} catch (ValidationException $exception) {
    // The app said no, which is a normal answer. Anything else is a bug.
    $result = ['ok' => false, 'refused' => $exception->getMessage()];
} catch (Throwable $exception) {
    $result = ['ok' => false, 'error' => $exception::class.': '.$exception->getMessage()];
}

echo json_encode($result, JSON_THROW_ON_ERROR)."\n";
