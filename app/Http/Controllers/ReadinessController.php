<?php

namespace App\Http\Controllers;

use App\Operations\Health;
use Illuminate\Http\JsonResponse;

class ReadinessController extends Controller
{
    /** Public, so it says what is down but never why. */
    public function __invoke(Health $health): JsonResponse
    {
        $checks = $health->readiness();
        $ok = Health::passes($checks);

        return response()->json([
            'status' => $ok ? 'ready' : 'unavailable',
            'checks' => array_map(fn (bool $ok) => $ok ? 'ok' : 'failed', array_column($checks, 'ok', 'name')),
        ], $ok ? 200 : 503)->header('Cache-Control', 'no-store');
    }
}
