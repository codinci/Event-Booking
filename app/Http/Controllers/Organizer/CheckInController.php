<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\EventStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Ticket;
use App\Tickets\CheckIn;
use App\Tickets\TicketCode;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CheckInController extends Controller
{
    public function show(Event $event, CheckIn $checkIn): Response
    {
        $this->authorize('checkIn', $event);

        return Inertia::render('Organizer/Events/CheckIn', [
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'venue' => $event->venue,
                'starts_at' => $event->starts_at,
                'ends_at' => $event->ends_at,
            ],
            'opensAt' => $checkIn->opensAt($event),
            'isOpen' => $event->status !== EventStatus::Cancelled
                && ! $checkIn->opensAt($event)->isFuture() && ! $event->ends_at->isPast(),
            'attendance' => $checkIn->attendance($event),
            'recent' => $event->tickets()->whereNotNull('checked_in_at')->with('item.ticketType')
                ->latest('checked_in_at')->latest('id')->limit(10)->get()
                ->map($this->summary(...)),
        ]);
    }

    public function store(Request $request, Event $event, CheckIn $checkIn): JsonResponse
    {
        $this->authorize('checkIn', $event);

        $validated = $request->validate(['ticket' => ['required', 'string', 'max:200']]);
        [$result, $ticket] = $checkIn->admit($event, $validated['ticket'], $request->user());

        return response()->json([
            'result' => $result->value,
            'message' => $result->message(),
            'ticket' => $ticket ? $this->summary($ticket->loadMissing('item.ticketType')) : null,
            'attendance' => $checkIn->attendance($event),
        ]);
    }

    /**
     * Enough to recognise the ticket at the door, without the buyer's name or the QR token.
     *
     * @return array{code: string, type: string, checked_in_at: CarbonImmutable|null}
     */
    private function summary(Ticket $ticket): array
    {
        return [
            'code' => TicketCode::display($ticket->code),
            'type' => $ticket->item->ticketType->name,
            'checked_in_at' => $ticket->checked_in_at,
        ];
    }
}
