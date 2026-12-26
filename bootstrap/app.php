<?php

use App\Enums\UserRole;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\OrganizerMiddleware;
use App\Http\Middleware\UseDemoWorkspace;
use App\Operations\ErrorLog;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->prepend(AssignRequestId::class);

        $middleware->web(append: [
            UseDemoWorkspace::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Before anything looks up the user, a rate limit or a model.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, UseDemoWorkspace::class);

        $middleware->alias([
            'organizer' => OrganizerMiddleware::class,
            'admin' => AdminMiddleware::class,
        ]);

        $middleware->redirectUsersTo(fn (Request $request) => match ($request->user()?->role) {
            UserRole::Organizer => route('dashboard'),
            UserRole::Admin => route('admin.refunds.index'),
            default => route('events.index'),
        });

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $exception) {
            ErrorLog::record($exception);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
