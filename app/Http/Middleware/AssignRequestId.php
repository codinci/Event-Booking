<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request an id that is in its log lines, its error report and its
 * response, and adds the security headers that every page needs.
 */
class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        // Always our own: one from the client could be used to forge log entries.
        $id = (string) Str::uuid();
        Context::add('request_id', $id);

        $response = $next($request);
        $response->headers->add([
            'X-Request-Id' => $id,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // The camera is only for scanning tickets.
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=(), payment=()',
            'Content-Security-Policy' => "frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'",
        ]);

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
