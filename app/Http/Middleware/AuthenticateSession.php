<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateSession
{
    /**
     * Resolves current session & device token from:
     * - HttpOnly cookies (production & same-site mode)
     * - Authorization: Bearer <token> & X-Device-Token header (only when HEADWAY_AUTH_MODE=hybrid)
     */
    public function handle(Request $request, Closure $next): Response
    {
        $prefix = config('headway.cookies.prefix', '');
        $sidCookie = $prefix.config('headway.cookies.sid', 'hbs_sid');
        $deviceCookie = $prefix.config('headway.cookies.device', 'hbs_device');
        $guestCookie = $prefix.config('headway.cookies.guest', 'hbs_guest');

        $hybrid = config('headway.auth_mode', 'hybrid') === 'hybrid';

        $sidRaw = $request->cookie($sidCookie);
        $usedBearer = false;

        if (! $sidRaw && $hybrid) {
            $authHeader = (string) $request->header('Authorization', '');
            if (str_starts_with($authHeader, 'Bearer ')) {
                $sidRaw = trim(substr($authHeader, 7));
                $usedBearer = $sidRaw !== '';
            }
        }

        $deviceRaw = $request->cookie($deviceCookie);
        if (! $deviceRaw && $hybrid) {
            $deviceRaw = trim((string) $request->header('X-Device-Token', '')) ?: null;
        }

        $session = null;
        $user = null;

        if ($sidRaw) {
            $session = DB::table('sessions')
                ->where('token_hash', ApiResponse::sha256($sidRaw))
                ->where('expires_at', '>', ApiResponse::nowMs())
                ->first();

            if ($session) {
                $user = User::active()->find($session->user_id);
            }
        }

        $request->attributes->set('headway_session', $user ? $session : null);
        $request->attributes->set('headway_user', $user);
        $request->attributes->set('headway_device_raw', $deviceRaw ?? '');
        $request->attributes->set('headway_guest_raw', $request->cookie($guestCookie) ?? '');
        $request->attributes->set('headway_used_bearer', $usedBearer);

        return $next($request);
    }
}

