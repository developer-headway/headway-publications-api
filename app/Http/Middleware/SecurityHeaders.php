<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set(
            'Cross-Origin-Resource-Policy',
            config('headway.auth_mode') === 'hybrid' ? 'cross-origin' : 'same-origin'
        );
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), display-capture=()');

        if (config('headway.production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}

