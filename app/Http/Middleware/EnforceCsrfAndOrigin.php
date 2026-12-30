<?php

namespace App\Http\Middleware;

use App\Exceptions\HeadwayException;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceCsrfAndOrigin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST')) {
            return $next($request);
        }

        // Bearer-token requests in hybrid local dev mode aren't vulnerable to cookie CSRF.
        if (config('headway.auth_mode') === 'hybrid' && $request->attributes->get('headway_used_bearer')) {
            return $next($request);
        }

        $origin = (string) $request->header('Origin', '');
        $allowed = array_map(
            fn ($url) => rtrim((string) $url, '/'),
            (array) config('headway.cors_allowed_origins', [])
        );
        $allowed[] = rtrim((string) config('headway.frontend_url'), '/');

        if ($origin !== '' && ! in_array(rtrim($origin, '/'), $allowed, true)) {
            if (config('headway.production')) {
                throw new HeadwayException(403, 'વિનંતીનું સરનામું માન્ય નથી.');
            }
        }

        $session = $request->attributes->get('headway_session');
        $guestRaw = (string) $request->attributes->get('headway_guest_raw', '');

        if ($session) {
            $expected = $session->csrf;
            if (! hash_equals($expected, (string) $request->header('X-CSRF-Token', ''))) {
                throw new HeadwayException(403, 'પાનું ફરી ખોલીને પ્રયાસ કરો.');
            }
        } elseif ($guestRaw !== '') {
            $expected = ApiResponse::sha256($guestRaw);
            if (! hash_equals($expected, (string) $request->header('X-CSRF-Token', ''))) {
                throw new HeadwayException(403, 'પાનું ફરી ખોલીને પ્રયાસ કરો.');
            }
        } elseif (config('headway.auth_mode') === 'cookie') {
            throw new HeadwayException(403, 'પાનું ફરી ખોલીને પ્રયાસ કરો.');
        }

        return $next($request);
    }
}

