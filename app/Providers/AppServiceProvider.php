<?php

namespace App\Providers;

use App\Demo\DemoGuard;
use App\Demo\DemoMode;
use App\Demo\DemoWorkspace;
use App\Payments\PaymentManager;
use App\Payments\PayoutManager;
use Carbon\CarbonImmutable;
use Illuminate\Config\Repository;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // First, so that nothing can connect to anything before it is checked.
        if (DemoMode::active()) {
            DemoGuard::secure($this->app->make(Repository::class), (string) $this->app->environment());
        }

        $this->app->scoped(DemoWorkspace::class);
        $this->app->singleton(PaymentManager::class);
        // Not shared: the gateway settings are read each time a payout is sent.
        $this->app->bind(PayoutManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        if (DemoMode::active()) {
            Http::preventStrayRequests();
        }

        // Only for a server that can't be reached except through this proxy: it decides
        // which visitor IP and scheme we believe.
        if (filled(config('app.trusted_proxies'))) {
            TrustProxies::at(config('app.trusted_proxies'));
        }

        $publicUrl = parse_url(config('app.url'));

        if (($publicUrl['scheme'] ?? null) === 'https'
            && ($publicUrl['host'] ?? null) === request()->getHost()) {
            URL::forceScheme('https');
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
