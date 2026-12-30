<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\HeadwayException;
use App\Services\MembershipService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController
{
    public function show(Request $request, MembershipService $membership)
    {
        $user = $request->attributes->get('headway_user');
        if (! $user) {
            throw new HeadwayException(401, 'સૌપ્રથમ લૉગિન કરો.');
        }

        $progress = DB::table('progress as p')
            ->where('p.user_id', $user->id)
            ->selectRaw('p.*, (SELECT COUNT(*) FROM reading_pages r WHERE r.user_id=p.user_id AND r.book_id=p.book_id AND r.seconds>=10) AS read_pages, (SELECT COALESCE(SUM(seconds),0) FROM reading_pages r WHERE r.user_id=p.user_id AND r.book_id=p.book_id) AS seconds')
            ->orderByDesc('p.updated_at')
            ->get()
            ->all();

        $bookmarks = DB::table('bookmarks')
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get()
            ->all();

        $orders = DB::table('orders')
            ->where('user_id', $user->id)
            ->select('id', 'plan_id', 'book_id', 'amount', 'base_amount', 'discount_amount', 'status', 'created_at')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->all();

        return ApiResponse::ok([
            'user' => $membership->publicUser($user),
            'progress' => $progress,
            'bookmarks' => $bookmarks,
            'orders' => $orders,
        ]);
    }
}

