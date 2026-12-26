<?php

namespace App\Http\Middleware;

use App\Demo\DemoMode;
use App\Demo\DemoWorker;
use App\Demo\DemoWorkspace;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * In demo mode, gives every request the visitor's own data and blocks everything
 * a demo has no use for. Runs before the user or any model is looked up. Does
 * nothing on a normal installation.
 */
class UseDemoWorkspace
{
    public const COOKIE = 'gather_demo';

    /** The only actions a visitor can take. Anything added later is blocked until it is listed. */
    private const ACTIONS = [
        'demo.enter', 'demo.reset', 'logout',
        'bookings.store', 'bookings.pay', 'bookings.cancel',
        'organizer.events.store', 'organizer.events.update', 'organizer.events.destroy',
        'organizer.events.publish', 'organizer.events.cancel', 'organizer.events.check-in.store',
        'organizer.wallet.withdrawals.store', 'organizer.wallet.withdrawals.cancel',
        'admin.organizer-requests.approve', 'admin.organizer-requests.reject',
        'admin.refunds.approve', 'admin.refunds.reject', 'admin.refunds.resolve', 'admin.payouts.resolve',
    ];

    /** These only touch the session, so they work before a visitor has their own copy. */
    private const ACTIONS_WITHOUT_COPY = ['demo.enter', 'demo.reset', 'logout', 'bookings.store'];

    /** Accounts and passwords don't exist here; one click signs you in instead. */
    private const ACCOUNT_PAGES = [
        'login', 'register', 'password.request', 'password.reset', 'two-factor.login', 'verification.notice',
        'password.confirm', 'security.edit', 'profile.edit',
    ];

    public function __construct(private readonly DemoWorkspace $workspace) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! DemoMode::active()) {
            return $next($request);
        }

        $id = $request->cookie(self::COOKIE);
        $hasCopy = is_string($id) && $this->workspace->exists($id);
        $route = (string) $request->route()?->getName();

        if ($hasCopy) {
            $this->workspace->use($id);
        } else {
            $this->workspace->useTemplate();

            // Their copy expired. The session may still say they are signed in to it.
            if (array_filter(array_keys($request->session()->all()), fn ($key) => str_starts_with((string) $key, 'login_'))) {
                $request->session()->invalidate();
            }
        }

        if ($request->isMethodSafe()) {
            if (in_array($route, self::ACCOUNT_PAGES, true)) {
                return to_route('demo.show');
            }

            if ($hasCopy) {
                app(DemoWorker::class)->run();
            }
        } elseif (! in_array($route, $hasCopy ? self::ACTIONS : self::ACTIONS_WITHOUT_COPY, true)) {
            if ($request->expectsJson() && ! $request->hasHeader('X-Inertia')) {
                abort(403, 'This is switched off in the demo.');
            }

            Inertia::flash('toast', ['type' => 'info', 'message' => $hasCopy
                ? 'This is switched off in the demo.'
                : 'Your demo has expired. Choose a role to start again.']);

            return $hasCopy ? back() : to_route('demo.show');
        }

        $response = $next($request);
        // A demo full of invented events shouldn't show up in search results.
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
