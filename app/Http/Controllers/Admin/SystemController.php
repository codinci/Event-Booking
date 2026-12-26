<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ErrorReport;
use App\Operations\Health;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SystemController extends Controller
{
    public function index(Health $health): Response
    {
        return Inertia::render('Admin/System', [
            'checks' => $health->all(),
            'errors' => ErrorReport::whereNull('resolved_at')->latest('last_seen_at')->latest('id')->limit(50)
                ->get(['id', 'type', 'message', 'place', 'occurrences', 'last_request_id', 'first_seen_at', 'last_seen_at']),
        ]);
    }

    /** Hide an error that has been dealt with. It comes back if it happens again. */
    public function resolve(ErrorReport $error): RedirectResponse
    {
        $error->update(['resolved_at' => now()]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Marked as resolved.']);

        return back();
    }
}
