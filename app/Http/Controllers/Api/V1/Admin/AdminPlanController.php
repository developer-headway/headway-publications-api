<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\HeadwayException;
use App\Services\AuditService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminPlanController
{
    public function update(Request $request, AuditService $audit)
    {
        $admin = $request->attributes->get('headway_user');
        $audit->limit('adminplan:'.$admin->id, 30, 3600000);
        $id = (string) $request->input('id', '');
        $amount = $request->input('amount');
        $enabled = $request->boolean('enabled');

        if (
            ! in_array($id, ['annual', 'lifetime', 'book_annual', 'book_lifetime'], true)
            || ! is_int($amount) && ! ctype_digit((string) $amount)
        ) {
            throw new HeadwayException(400, 'ભાવ માન્ય નથી. સક્રિય ભાવ ઓછામાં ઓછો ₹૧ રાખો.');
        }

        $amount = (int) $amount;
        if ($amount < 0 || $amount > 100000000 || ($enabled && $amount < 100)) {
            throw new HeadwayException(400, 'ભાવ માન્ય નથી. સક્રિય ભાવ ઓછામાં ઓછો ₹૧ રાખો.');
        }

        DB::table('plans')->where('id', $id)->update(['amount' => $amount, 'enabled' => $enabled]);
        $audit->log((int) $admin->id, 'plan_changed', "{$id}:{$amount}");

        return ApiResponse::ok(['ok' => true]);
    }
}

