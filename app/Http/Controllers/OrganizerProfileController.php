<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Models\User;
use App\services\EventCatalog;
use Inertia\Inertia;
use Inertia\Response;

class OrganizerProfileController extends Controller
{
    public function show(int $organizer, EventCatalog $catalog): Response
    {
        // Only people who have published something have a public page. Everyone
        // else looks the same as an account that doesn't exist.
        $organizer = User::query()
            ->whereHas('organizedEvents', fn ($query) => $query->whereIn('status', [EventStatus::Published, EventStatus::Completed]))
            ->findOrFail($organizer);

        return Inertia::render('Organizers/Show', [
            'organizer' => [
                'name' => $organizer->name,
                'bio' => $organizer->organizer_bio,
                'since' => $organizer->created_at,
                'past_events' => $organizer->organizedEvents()
                    ->whereIn('status', [EventStatus::Published, EventStatus::Completed])->where('ends_at', '<', now())->count(),
            ],
            'events' => $catalog->upcoming()->whereBelongsTo($organizer, 'organizer')
                ->paginate(12)->withQueryString()->through(EventCatalog::card(...)),
        ]);
    }
}
