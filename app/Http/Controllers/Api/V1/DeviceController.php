<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\HeadwayException;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\MembershipService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceController
{
    public function __construct(
        private AuthService $auth,
        private MembershipService $membership,
        private AuditService $audit
    ) {}

    public function generateCode(Request $request)
    {
        $user = $request->attributes->get('headway_user');

        if ($user->role !== 'admin' && ! $this->membership->status((int) $user->id)['active']) {
            throw new HeadwayException(403, 'સક્રિય સભ્યપદ જરૂરી છે.');
        }

        if (DB::table('devices')->where('user_id', $user->id)->exists()) {
            throw new HeadwayException(409, 'એક ઉપકરણ પહેલેથી સક્રિય છે. ઉપકરણ બદલવા સંચાલકનો સંપર્ક કરો.');
        }

        $this->audit->limit('activation:'.$user->id, 10, 3600000);
        $code = $this->auth->issueToken((int) $user->id, 'device', (int) config('headway.device_code_ttl_ms', 900000));

        return ApiResponse::ok(['code' => $code, 'expires_minutes' => 15]);
    }

    public function activate(Request $request)
    {
        $user = $request->attributes->get('headway_user');

        $this->audit->limit('activate:'.$user->id, 10);
        $this->audit->limit('activate-ip:'.$request->ip(), 30);

        if ($user->role !== 'admin' && ! $this->membership->status((int) $user->id)['active']) {
            throw new HeadwayException(403, 'સક્રિય સભ્યપદ જરૂરી છે.');
        }

        $rawDevice = ApiResponse::randomHex(32);
        $codeInput = (string) $request->input('code', '');
        $label = mb_substr(trim((string) $request->input('label', 'મારું ઉપકરણ')), 0, 80) ?: 'મારું ઉપકરણ';

        DB::transaction(function () use ($user, $rawDevice, $codeInput, $label) {
            if (DB::table('devices')->where('user_id', $user->id)->lockForUpdate()->exists()) {
                throw new HeadwayException(409, 'બીજું ઉપકરણ પહેલેથી સક્રિય છે.');
            }

            $token = $this->auth->consumeToken($codeInput, 'device');
            if ((int) $token->user_id !== (int) $user->id) {
                throw new HeadwayException(403, 'આ કોડ તમારા ખાતાનો નથી.');
            }

            $now = ApiResponse::nowMs();
            DB::table('devices')->insert([
                'user_id' => $user->id,
                'token_hash' => ApiResponse::sha256($rawDevice),
                'label' => $label,
                'activated_at' => $now,
            ]);

            DB::table('tokens')->where('token_hash', $token->token_hash)->update(['used_at' => $now]);
        });

        $this->audit->log((int) $user->id, 'device_activated');

        $deviceCookie = config('headway.cookies.prefix').config('headway.cookies.device', 'hbs_device');
        $payload = ['ok' => true];

        if (config('headway.auth_mode') === 'hybrid') {
            $payload['device_token'] = $rawDevice;
        }

        return ApiResponse::ok($payload)->withCookie(
            cookie($deviceCookie, $rawDevice, 3650 * 1440, '/', null, (bool) config('headway.production'), true, false, 'lax')
        );
    }
}

