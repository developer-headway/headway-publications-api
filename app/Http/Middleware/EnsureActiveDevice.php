<?php

namespace App\Http\Middleware;

use App\Exceptions\HeadwayException;
use App\Services\MembershipService;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveDevice
{
    public function __construct(private MembershipService $membership) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->attributes->get('headway_user');
        if (! $user) {
            throw new HeadwayException(401, 'સૌપ્રથમ લૉગિન કરો.');
        }
        if (! $user->verified) {
            throw new HeadwayException(403, 'ઈમેલ ચકાસણી પૂર્ણ કરો.');
        }

        $bookId = $request->input('book');
        $bookId = is_numeric($bookId) ? (int) $bookId : null;

        $m = $user->role === 'admin'
            ? ['active' => true]
            : $this->membership->status((int) $user->id, ApiResponse::nowMs(), $bookId);

        if (! $m['active']) {
            throw new HeadwayException(
                403,
                $bookId !== null
                    ? 'આ પુસ્તક વાંચવા માટે સક્રિય સભ્યપદ જરૂરી છે.'
                    : 'વાંચન માટે સક્રિય સભ્યપદ જરૂરી છે.'
            );
        }

        $device = DB::table('devices')->where('user_id', $user->id)->first();
        $rawDevice = (string) $request->attributes->get('headway_device_raw', '');

        if (! $device || ! hash_equals($device->token_hash, ApiResponse::sha256($rawDevice))) {
            throw new HeadwayException(
                409,
                'આ ઉપકરણ સક્રિય નથી. નોંધાયેલ ઉપકરણ વાપરો અથવા સંચાલકનો સંપર્ક કરો.'
            );
        }

        return $next($request);
    }
}

