<?php

namespace App\Http\Middleware;

use App\Exceptions\HeadwayException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMasterAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->attributes->get('headway_user');
        if (! $user) {
            throw new HeadwayException(401, 'સૌપ્રથમ લૉગિન કરો.');
        }
        if (! $user->verified || $user->role !== 'admin') {
            throw new HeadwayException(403, 'સંચાલક માટેની સુવિધા છે.');
        }
        if (! $user->master_admin) {
            throw new HeadwayException(403, 'આ સુવિધા ફક્ત માસ્ટર એડમિન માટે છે.');
        }

        return $next($request);
    }
}

