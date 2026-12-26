<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\EventStatus;
use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Event;
use App\Models\Refund;
use App\Payments\LedgerFilter;
use App\Payments\OrganizerWallet;
use App\Payments\RevenueLedger;
use App\Reports\Trends;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request, RevenueLedger $ledger, OrganizerWallet $wallet, Trends $trends): Response
    {
        $user = $request->user();

        $upcomingEvents = Event::query()
            ->where('organizer_id', $user->id)
            ->where('status', EventStatus::Published)
            ->where('starts_at', '>', now())
            ->with('ticketTypes:id,event_id,name,price,quantity,available_quantity')
            ->withCount(['bookings as paid_bookings_count' => fn ($q) => $q->paid()])
            ->orderBy('starts_at')
            ->limit(5)
            ->get();

        $totals = $ledger->totals(new LedgerFilter($user->id), includeLate: false);

        // Every refund that isn't settled yet, including failed ones that will be sent again.
        $pendingRefunds = Refund::query()
            ->whereHas('paymentAttempt', fn ($q) => $q->where('organizer_id', $user->id))
            ->whereIn('status', RefundStatus::unresolved())
            ->count();

        $recentBookings = Booking::query()
            ->whereHas('event', fn ($q) => $q->where('organizer_id', $user->id))
            ->with(['user:id,name', 'event:id,title'])
            ->latest()->latest('id')->limit(5)->get();

        $events = [];
        foreach ($upcomingEvents as $event) {
            $events[] = [
                'id' => $event->id,
                'title' => $event->title,
                'starts_at' => $event->starts_at,
                'paid_bookings_count' => $event->getAttribute('paid_bookings_count'),
                'ticket_types' => $event->ticketTypes->map(function ($tt) {
                    return [
                        'name' => $tt->name,
                        'sold' => $tt->quantity - $tt->available_quantity,
                        'available' => $tt->available_quantity,
                    ];
                })->values()->toArray(),
            ];
        }

        $bookings = [];
        foreach ($recentBookings as $booking) {
            $bookings[] = [
                'id' => $booking->id,
                'reference' => $booking->reference,
                'user_name' => $booking->user->name,
                'event_title' => $booking->event->title,
                'status' => $booking->status->value,
                'created_at' => $booking->created_at,
            ];
        }

        return Inertia::render('Organizer/Dashboard', [
            'upcomingEvents' => $events,
            'totalRevenue' => $totals['organizer'] / 100,
            'availableBalance' => $wallet->balance($user->id)['available'] / 100,
            'pendingRefunds' => $pendingRefunds,
            'recentBookings' => $bookings,
            'charts' => Inertia::defer(fn () => [
                'earnings' => $trends->weeklyEarnings($user->id),
                'attendance' => $trends->attendance($user->id),
            ]),
        ]);
    }
}
