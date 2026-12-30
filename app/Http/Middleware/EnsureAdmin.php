<?php

namespace App\Http\Middleware;

use App\Exceptions\HeadwayException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->attributes->get('headway_user');
        if (! $user) {
            throw new HeadwayException(401, 'સૌપ્રથમ લૉગિન કરો.');
        }
        if (! $user->verified) {
            throw new HeadwayException(403, 'ઈમેલ ચકાસણી પૂર્ણ કરો.');
        }
        if ($user->role !== 'admin') {
            throw new HeadwayException(403, 'સંચાલક માટેની સુવિધા છે.');
        }

        return $next($request);
    }
}

