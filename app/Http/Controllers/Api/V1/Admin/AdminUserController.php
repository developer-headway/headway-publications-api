<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\HeadwayException;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminUserController
{
    public function action(Request $request, AuthService $auth, AuditService $audit)
    {
        $admin = $request->attributes->get('headway_user');
        $audit->limit('adminuser:'.$admin->id, 60);

        if (! $auth->verifyPassword((string) $request->input('password', ''), $admin->password_hash, (int) $admin->id)) {
            throw new HeadwayException(403, 'સંચાલકનો હાલનો પાસવર્ડ આપો.');
        }

        $target = User::find((int) $request->input('user'));
        if (! $target || ! (new UserPolicy())->manage($admin, $target)) {
            throw new HeadwayException(400, 'આ સભ્ય પર કાર્યવાહી માન્ય નથી.');
        }

        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '') {
            throw new HeadwayException(400, 'કારણ લખો.');
        }

        $action = (string) $request->input('action', '');
        if (! in_array($action, ['reset-device', 'disable', 'enable'], true)) {
            throw new HeadwayException(400, 'કાર્યવાહી માન્ય નથી.');
        }

        DB::transaction(function () use ($target, $action, $admin, $reason, $audit) {
            if ($action === 'reset-device') {
                DB::table('devices')->where('user_id', $target->id)->delete();
                DB::table('tokens')->where('user_id', $target->id)->where('kind', 'device')->delete();
            } else {
                User::whereKey($target->id)->update(['disabled' => $action === 'disable']);
            }
            DB::table('sessions')->where('user_id', $target->id)->delete();
            $audit->log((int) $admin->id, 'admin_'.$action, "member {$target->id}: {$reason}");
        });

        return ApiResponse::ok(['ok' => true]);
    }
}

