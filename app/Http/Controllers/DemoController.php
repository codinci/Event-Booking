<?php

namespace App\Http\Controllers;

use App\Demo\DemoMode;
use App\Demo\DemoWorkspace;
use App\Http\Middleware\UseDemoWorkspace;
use App\Models\User;
use Database\Seeders\DemoWorkspaceSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

/** The demo's one-click sign-in. Every action is a 404 unless demo mode is on. */
class DemoController extends Controller
{
    public function __construct(private readonly DemoWorkspace $workspace)
    {
        abort_unless(DemoMode::active(), 404);
    }

    public function show(): Response
    {
        return Inertia::render('Demo');
    }

    public function enter(Request $request, string $role): RedirectResponse
    {
        if ($this->workspace->current() === null) {
            $this->start($request);
        }

        $this->signIn($request, $role);

        $home = match ($role) {
            'organizer' => route('dashboard'),
            'admin' => route('admin.dashboard'),
            default => route('events.index'),
        };

        // Someone who chose tickets first goes back to them.
        return $role === 'attendee' && $request->session()->has('pending_booking')
            ? redirect()->intended($home)
            : redirect($home);
    }

    public function reset(Request $request): RedirectResponse
    {
        $role = array_search($request->user()?->email, DemoWorkspaceSeeder::ACCOUNTS, true) ?: 'attendee';
        $old = $this->workspace->current();
        $this->start($request);

        if ($old !== null) {
            $this->workspace->delete($old);
        }

        $request->session()->forget(['pending_booking', 'url.intended']);
        $this->signIn($request, $role);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Everything is back to how it started.']);

        return to_route('demo.show');
    }

    private function start(Request $request): void
    {
        $key = 'demo-start:'.hash('sha256', $this->clientIp($request));
        $limiter = DemoWorkspace::limiter();
        abort_if($limiter->tooManyAttempts($key, config()->integer('demo.new_per_hour')), 429, 'Too many demos started. Try again later.');
        $limiter->hit($key, 3600);

        Cookie::queue(Cookie::make(UseDemoWorkspace::COOKIE, $this->workspace->create(), 24 * 60, httpOnly: true, sameSite: 'lax'));
    }

    private function clientIp(Request $request): string
    {
        $header = config('demo.client_ip_header');

        return (is_string($header) && $header !== '' ? $request->header($header) : null) ?? (string) $request->ip();
    }

    private function signIn(Request $request, string $role): void
    {
        Auth::login(User::where('email', DemoWorkspaceSeeder::ACCOUNTS[$role])->firstOrFail());
        $request->session()->regenerate();
    }
}
