<?php

use App\Http\Controllers\Admin\CommissionController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\OrganizerRequestController;
use App\Http\Controllers\Admin\PayoutController;
use App\Http\Controllers\Admin\RefundController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\BookingCancellationController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BookingPaymentController;
use App\Http\Controllers\BookingTicketController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Organizer\CheckInController;
use App\Http\Controllers\Organizer\DashboardController as OrganizerDashboardController;
use App\Http\Controllers\Organizer\EventController;
use App\Http\Controllers\Organizer\ReportController;
use App\Http\Controllers\Organizer\WalletController;
use App\Http\Controllers\OrganizerProfileController;
use App\Http\Controllers\PayoutCallbackController;
use App\Http\Controllers\ReadinessController;
use App\Http\Controllers\RefundCallbackController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// For load balancers. No session, cookies or shared page data.
Route::get('/ready', ReadinessController::class)->withoutMiddleware('web')->name('ready');

Route::get('/', HomeController::class)
    ->name('home');

// One-click sign-in with invented data. A 404 unless DEMO_MODE is on.
Route::get('/demo', [DemoController::class, 'show'])->name('demo.show');
Route::post('/demo/reset', [DemoController::class, 'reset'])->name('demo.reset');
Route::post('/demo/{role}', [DemoController::class, 'enter'])
    ->whereIn('role', ['attendee', 'organizer', 'admin'])->name('demo.enter');

/*
|--------------------------------------------------------------------------
| Public event routes
|--------------------------------------------------------------------------
*/

Route::get('/events', [EventController::class, 'index'])
    ->name('events.index');

Route::get('/events/{event}', [EventController::class, 'show'])
    ->name('events.show');

Route::get('/organizers/{organizer}', [OrganizerProfileController::class, 'show'])
    ->whereNumber('organizer')->name('organizers.show');

Route::get('/events/{event}/book', [BookingController::class, 'create'])
    ->name('bookings.create');

Route::post('/events/{event}/bookings', [BookingController::class, 'store'])
    ->name('bookings.store');

Route::post('/payments/daraja/callback/{reference}', [BookingPaymentController::class, 'callback'])
    ->whereUuid('reference')
    ->withoutMiddleware(PreventRequestForgery::class)
    ->name('payments.daraja.callback');

Route::post('/payments/daraja/b2c/{reference}/result', [RefundCallbackController::class, 'result'])
    ->whereUuid('reference')
    ->withoutMiddleware(PreventRequestForgery::class)
    ->name('payments.daraja.b2c.result');

Route::post('/payments/daraja/b2c/{reference}/timeout', [RefundCallbackController::class, 'timeout'])
    ->whereUuid('reference')
    ->withoutMiddleware(PreventRequestForgery::class)
    ->name('payments.daraja.b2c.timeout');

Route::post('/payments/daraja/payouts/{reference}/result', [PayoutCallbackController::class, 'result'])
    ->whereUuid('reference')
    ->withoutMiddleware(PreventRequestForgery::class)
    ->name('payments.daraja.payouts.result');

Route::post('/payments/daraja/payouts/{reference}/timeout', [PayoutCallbackController::class, 'timeout'])
    ->whereUuid('reference')
    ->withoutMiddleware(PreventRequestForgery::class)
    ->name('payments.daraja.payouts.timeout');

/*
|--------------------------------------------------------------------------
| Authenticated routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified'])->group(function () {

    Route::get('/bookings', [BookingController::class, 'index'])
        ->name('bookings.index');

    Route::get('/bookings/{booking}', [BookingController::class, 'show'])
        ->name('bookings.show');

    Route::post('/bookings/{booking}/payment', [BookingPaymentController::class, 'store'])
        ->name('bookings.pay');
    Route::get('/bookings/{booking}/receipt', [BookingPaymentController::class, 'receipt'])
        ->name('bookings.receipt');
    Route::get('/bookings/{booking}/tickets.pdf', [BookingTicketController::class, 'download'])
        ->middleware('throttle:30,1')->name('bookings.tickets');
    Route::post('/bookings/{booking}/cancel', [BookingCancellationController::class, 'store'])
        ->name('bookings.cancel');
});

/*
|--------------------------------------------------------------------------
| Organizer routes
|--------------------------------------------------------------------------
*/

// Organizer dashboard - uses plain `dashboard` route name the starter kit expects
Route::middleware(['auth', 'verified', 'organizer'])->group(function () {
    Route::get('dashboard', [OrganizerDashboardController::class, 'index'])->name('dashboard');
});

Route::middleware(['auth', 'verified', 'organizer'])
    ->prefix('organizer')
    ->name('organizer.')
    ->group(function () {
        Route::get('events', [EventController::class, 'manage'])->name('events.index');

        Route::post('events/{event}/publish', [EventController::class, 'publish'])->name('events.publish');
        Route::post('events/{event}/cancel', [EventController::class, 'cancel'])->name('events.cancel');

        // The ticket travels in the request body, so it never reaches an access log or browser history.
        Route::get('events/{event}/check-in', [CheckInController::class, 'show'])->name('events.check-in');
        Route::post('events/{event}/check-in', [CheckInController::class, 'store'])
            ->middleware('throttle:120,1')->name('events.check-in.store');

        Route::resource('events', EventController::class)
            ->except(['index', 'show']);

        Route::get('wallet', [WalletController::class, 'index'])->name('wallet.index');
        Route::post('wallet/phone', [WalletController::class, 'sendCode'])->middleware('throttle:10,1')->name('wallet.phone.store');
        Route::post('wallet/phone/verify', [WalletController::class, 'verifyCode'])->middleware('throttle:10,1')->name('wallet.phone.verify');
        Route::post('wallet/withdrawals', [WalletController::class, 'withdraw'])->middleware('throttle:10,1')->name('wallet.withdrawals.store');
        Route::post('wallet/withdrawals/{withdrawal}/cancel', [WalletController::class, 'cancel'])
            ->whereNumber('withdrawal')->name('wallet.withdrawals.cancel');

        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/statement.csv', [ReportController::class, 'csv'])->middleware('throttle:20,1')->name('reports.csv');
        Route::get('reports/statement.pdf', [ReportController::class, 'pdf'])->middleware('throttle:20,1')->name('reports.pdf');
    });

/*
|--------------------------------------------------------------------------
| Admin routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

        Route::get('system', [SystemController::class, 'index'])->name('system.index');
        Route::post('system/errors/{error}/resolve', [SystemController::class, 'resolve'])->name('system.errors.resolve');

        Route::get('organizer-requests', [OrganizerRequestController::class, 'index'])->name('organizer-requests.index');
        Route::post('organizer-requests/{user}/approve', [OrganizerRequestController::class, 'approve'])->name('organizer-requests.approve');
        Route::post('organizer-requests/{user}/reject', [OrganizerRequestController::class, 'reject'])->name('organizer-requests.reject');

        Route::get('refunds', [RefundController::class, 'index'])->name('refunds.index');
        Route::post('refunds/{refund}/approve', [RefundController::class, 'approve'])->name('refunds.approve');
        Route::post('refunds/{refund}/reject', [RefundController::class, 'reject'])->name('refunds.reject');
        Route::post('refunds/{refund}/resolve', [RefundController::class, 'resolve'])->name('refunds.resolve');

        Route::get('payouts', [PayoutController::class, 'index'])->name('payouts.index');
        Route::post('payouts/{withdrawal}/resolve', [PayoutController::class, 'resolve'])->name('payouts.resolve');

        Route::get('commission', [CommissionController::class, 'index'])->name('commission.index');
        Route::get('commission/report.csv', [CommissionController::class, 'csv'])->middleware('throttle:20,1')->name('commission.csv');
        Route::get('commission/report.pdf', [CommissionController::class, 'pdf'])->middleware('throttle:20,1')->name('commission.pdf');
    });

require __DIR__.'/settings.php';
