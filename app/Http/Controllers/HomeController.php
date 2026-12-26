<?php

namespace App\Http\Controllers;

use App\services\EventCatalog;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(EventCatalog $catalog): Response
    {
        return Inertia::render('Welcome', [
            // The next events that someone can still get into.
            'featuredEvents' => $catalog->upcoming()
                ->whereHas('ticketTypes', fn (Builder $query) => $query->where('available_quantity', '>', 0))
                ->limit(4)->get()->map(EventCatalog::card(...)),
        ]);
    }
}
