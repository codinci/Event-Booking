<?php

namespace App\Http\Middleware;

use App\Demo\DemoMode;
use App\Demo\DemoWorkspace;
use App\Models\User;
use Database\Seeders\DemoWorkspaceSeeder;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'abilities' => $user ? [
                    'canManageEvents' => $user->isOrganizer() || $user->isAdmin(),
                    'isAdmin' => $user->isAdmin(),
                    'canApproveOrganizers' => $user->isAdmin(),
                    'isPendingOrganizer' => $user->hasRequestedOrganizerRole(),
                ] : null,
            ],
            'demo' => $this->demo($user),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** @return array{active: bool, role: string|null, minutes: int}|null Null unless this is the demo. */
    private function demo(?User $user): ?array
    {
        if (! DemoMode::active()) {
            return null;
        }

        return [
            'active' => app(DemoWorkspace::class)->current() !== null,
            'role' => array_search($user?->email, DemoWorkspaceSeeder::ACCOUNTS, true) ?: null,
            'minutes' => config()->integer('demo.idle_minutes'),
        ];
    }
}
