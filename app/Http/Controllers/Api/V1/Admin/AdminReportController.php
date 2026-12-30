<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Resources\Admin\AdminUserResource;
use App\Models\Device;
use App\Models\Grant;
use App\Models\Order;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\MembershipService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdminReportController
{
    /**
     * GET /api/admin/summary
     * Fast aggregated KPIs for the Admin Dashboard overview.
     */
    public function summary()
    {
        $now = ApiResponse::nowMs();

        $userStats = User::query()
            ->selectRaw('
                COUNT(*) as total_users,
                SUM(CASE WHEN verified = 1 THEN 1 ELSE 0 END) as verified_users,
                SUM(CASE WHEN disabled = 1 THEN 1 ELSE 0 END) as disabled_users,
                SUM(CASE WHEN role = "admin" THEN 1 ELSE 0 END) as admin_users
            ')
            ->first();

        $orderStats = Order::query()
            ->selectRaw('
                COUNT(*) as total_orders,
                SUM(CASE WHEN status = "paid" THEN 1 ELSE 0 END) as paid_orders,
                SUM(CASE WHEN status = "gift" THEN 1 ELSE 0 END) as gift_orders,
                SUM(CASE WHEN status = "created" THEN 1 ELSE 0 END) as pending_orders,
                SUM(CASE WHEN status = "failed" THEN 1 ELSE 0 END) as failed_orders,
                SUM(CASE WHEN status = "refunded" THEN 1 ELSE 0 END) as refunded_orders,
                COALESCE(SUM(CASE WHEN status = "paid" THEN amount ELSE 0 END), 0) as paid_paise
            ')
            ->first();

        $activeGrants = Grant::active($now)->count();

        $paidPaise = (int) ($orderStats->paid_paise ?? 0);

        return ApiResponse::ok([
            'status' => true,
            'message' => 'Admin summary retrieved successfully.',
            'data' => [
                'users' => [
                    'total' => (int) ($userStats->total_users ?? 0),
                    'verified' => (int) ($userStats->verified_users ?? 0),
                    'disabled' => (int) ($userStats->disabled_users ?? 0),
                    'admins' => (int) ($userStats->admin_users ?? 0),
                ],
                'orders' => [
                    'total' => (int) ($orderStats->total_orders ?? 0),
                    'paid' => (int) ($orderStats->paid_orders ?? 0),
                    'gift' => (int) ($orderStats->gift_orders ?? 0),
                    'pending' => (int) ($orderStats->pending_orders ?? 0),
                    'failed' => (int) ($orderStats->failed_orders ?? 0),
                    'refunded' => (int) ($orderStats->refunded_orders ?? 0),
                    'paid_paise' => $paidPaise,
                    'paid_inr' => round($paidPaise / 100, 2),
                ],
                'active_grants' => $activeGrants,
                'active_devices' => Device::count(),
                'audit_logs' => DB::table('audit')->count(),
            ],
        ]);
    }

    /**
     * GET /api/admin/users
     * Paginated & filtered users list with batch-loaded device, reading, and membership data.
     */
    public function users(Request $request, MembershipService $membership)
    {
        $page = max(1, (int) $request->query('page', 1));
        $limitParam = $request->query('item_per_page', $request->query('per_page', $request->query('limit', 15)));
        $limit = min(100, max(1, (int) $limitParam));
        $search = mb_strtolower(trim((string) $request->query('search', '')));
        $role = trim((string) $request->query('role', ''));
        $verified = $request->query('verified');
        $disabled = $request->query('disabled');

        $query = User::query()
            ->select('id', 'name', 'email', 'role', 'master_admin', 'verified', 'disabled', 'created_at');

        if (in_array($role, [User::ROLE_MEMBER, User::ROLE_ADMIN], true)) {
            $query->where('role', $role);
        }

        if ($verified !== null && $verified !== '') {
            $query->where('verified', filter_var($verified, FILTER_VALIDATE_BOOLEAN));
        }

        if ($disabled !== null && $disabled !== '') {
            $query->where('disabled', filter_var($disabled, FILTER_VALIDATE_BOOLEAN));
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
            });
        }

        $totalItems = (clone $query)->count();
        $totalPages = max(1, (int) ceil($totalItems / $limit));
        $currentPage = min($page, $totalPages);
        $offset = ($currentPage - 1) * $limit;

        $rows = $query->orderByDesc('id')->limit($limit)->offset($offset)->get();
        $items = AdminUserResource::collection($this->hydrateUsers($rows, $membership))->resolve($request);

        $countStats = User::query()
            ->selectRaw('
                COUNT(*) as all_count,
                SUM(CASE WHEN verified = 1 THEN 1 ELSE 0 END) as verified_count,
                SUM(CASE WHEN disabled = 1 THEN 1 ELSE 0 END) as disabled_count
            ')
            ->first();

        return ApiResponse::ok([
            'status' => true,
            'message' => 'Users retrieved successfully.',
            'data' => [
                'counts' => [
                    'all' => (int) ($countStats->all_count ?? 0),
                    'verified' => (int) ($countStats->verified_count ?? 0),
                    'disabled' => (int) ($countStats->disabled_count ?? 0),
                    'filtered' => $totalItems,
                ],
                'pagination' => [
                    'total_items' => $totalItems,
                    'total_page' => $totalPages,
                    'current_page' => $currentPage,
                    'item_per_page' => $limit,
                    'has_more' => $currentPage < $totalPages,
                ],
                'items' => $items,
            ],
        ]);
    }

    /**
     * GET /api/admin/audit
     * Paginated & filtered audit log with user details.
     */
    public function audit(Request $request)
    {
        $page = max(1, (int) $request->query('page', 1));
        $limitParam = $request->query('item_per_page', $request->query('per_page', $request->query('limit', 25)));
        $limit = min(100, max(1, (int) $limitParam));
        $action = trim((string) $request->query('action', ''));
        $userId = $request->query('user_id');
        $search = mb_strtolower(trim((string) $request->query('search', '')));

        $query = DB::table('audit as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id');

        if ($action !== '') {
            $query->where('a.action', $action);
        }

        if ($userId !== null && $userId !== '' && is_numeric($userId)) {
            $query->where('a.user_id', (int) $userId);
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(a.action) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(a.detail) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(u.email, "")) LIKE ?', [$like]);
            });
        }

        $totalAll = DB::table('audit')->count();
        $totalItems = (clone $query)->count();
        $totalPages = max(1, (int) ceil($totalItems / $limit));
        $currentPage = min($page, $totalPages);
        $offset = ($currentPage - 1) * $limit;

        $items = $query
            ->select('a.id', 'a.user_id', 'u.name as user_name', 'u.email as user_email', 'a.action', 'a.detail', 'a.created_at')
            ->orderByDesc('a.id')
            ->limit($limit)
            ->offset($offset)
            ->get()
            ->all();

        return ApiResponse::ok([
            'status' => true,
            'message' => 'Audit logs retrieved successfully.',
            'data' => [
                'counts' => [
                    'all' => $totalAll,
                    'filtered' => $totalItems,
                ],
                'pagination' => [
                    'total_items' => $totalItems,
                    'total_page' => $totalPages,
                    'current_page' => $currentPage,
                    'item_per_page' => $limit,
                    'has_more' => $currentPage < $totalPages,
                ],
                'items' => $items,
            ],
        ]);
    }

    /**
     * GET /api/admin/report (Legacy combined endpoint kept for backward compatibility)
     */
    public function report(MembershipService $membership)
    {
        $rawUsers = User::query()
            ->select('id', 'name', 'email', 'role', 'master_admin', 'verified', 'disabled', 'created_at')
            ->orderByDesc('id')
            ->get();

        $users = $this->hydrateUsers($rawUsers, $membership);

        $payments = DB::table('orders as o')
            ->join('users as u', 'u.id', '=', 'o.user_id')
            ->select('o.*', 'u.email')
            ->orderByDesc('o.created_at')
            ->limit(500)
            ->get()
            ->all();

        $audit = DB::table('audit')->orderByDesc('id')->limit(100)->get()->all();

        return ApiResponse::ok([
            'users' => $users,
            'payments' => $payments,
            'audit' => $audit,
            'totals' => [
                'users' => User::count(),
                'paid_paise' => (int) Order::query()->where('status', Order::STATUS_PAID)->sum('amount'),
            ],
        ]);
    }

    public function orders(Request $request, CatalogService $catalog)
    {
        $page = max(1, (int) $request->query('page', 1));
        $limit = min(100, max(1, (int) $request->query('limit', 15)));
        $status = trim((string) $request->query('status', 'all'));
        $search = strtolower(trim((string) $request->query('search', '')));

        $query = DB::table('orders as o')
            ->join('users as u', 'u.id', '=', 'o.user_id')
            ->leftJoin('plans as pl', 'pl.id', '=', 'o.plan_id')
            ->leftJoin('grants as g', 'g.order_id', '=', 'o.id')
            ->leftJoin('promo_codes as pc', 'pc.id', '=', 'o.promotion_id');

        if ($status !== 'all' && in_array($status, ['paid', 'created', 'gift', 'refunded', 'failed'], true)) {
            $query->where('o.status', $status);
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(u.email) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(o.id) LIKE ?', [$like]);
            });
        }

        $total = (clone $query)->count();
        $totalPages = max(1, (int) ceil($total / $limit));
        $safePage = min($page, $totalPages);
        $offset = ($safePage - 1) * $limit;

        $booksById = [];
        foreach ($catalog->all() as $b) {
            $booksById[(int) $b['id']] = $b['title'];
        }

        $orders = $query
            ->select(
                'o.*',
                'u.name as user_name',
                'u.email',
                'pl.name as plan_name',
                'g.starts_at as grant_starts_at',
                'g.expires_at as grant_expires_at',
                'g.revoked as grant_revoked',
                'pc.code_hint as promo_code_hint',
                'pc.label as promo_label',
                'pc.kind as promo_kind'
            )
            ->orderByDesc('o.created_at')
            ->limit($limit)
            ->offset($offset)
            ->get()
            ->map(function ($o) use ($booksById) {
                $arr = (array) $o;
                $arr['book_title'] = $o->book_id ? ($booksById[(int) $o->book_id] ?? null) : null;
                return $arr;
            })
            ->all();

        return ApiResponse::ok([
            'orders' => $orders,
            'pagination' => [
                'page' => $safePage,
                'limit' => $limit,
                'total' => $total,
                'totalPages' => $totalPages,
            ],
        ]);
    }

    /**
     * Batch-loads devices, reading stats, and membership grants for a collection of users (zero N+1).
     */
    private function hydrateUsers(Collection $rawUsers, MembershipService $membership): array
    {
        $userIds = $rawUsers->pluck('id')->all();

        $devicesByUser = $userIds
            ? Device::query()
                ->whereIn('user_id', $userIds)
                ->select('user_id', 'label', 'activated_at')
                ->get()
                ->keyBy('user_id')
            : collect();

        $readingByUser = $userIds
            ? DB::table('reading_pages')
            ->whereIn('user_id', $userIds)
            ->where('seconds', '>=', 10)
            ->selectRaw('user_id, COUNT(*) as pages, COALESCE(SUM(seconds),0) as seconds')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id')
            : collect();

        $grantsByUser = $userIds
            ? Grant::query()
                ->whereIn('user_id', $userIds)
                ->where('revoked', false)
                ->orderBy('starts_at')
                ->get()
                ->groupBy('user_id')
            : collect();

        $now = ApiResponse::nowMs();

        return $rawUsers->map(function (User $u) use ($membership, $devicesByUser, $readingByUser, $grantsByUser, $now) {
            $createdAtFormatted = is_numeric($u->created_at)
                ? Carbon::createFromTimestampMs((int) $u->created_at)->format('Y-m-d H:i:s')
                : $u->created_at;
            $deviceRow = $devicesByUser->get($u->id);
            $device = $deviceRow ? (object) ['label' => $deviceRow->label, 'activated_at' => $deviceRow->activated_at] : null;
            $reading = $readingByUser->get($u->id);

            $userGrants = $grantsByUser->get($u->id, collect())->all();
            $globalGrants = array_values(array_filter($userGrants, fn($g) => $g->book_id === null));
            $global = $membership->evalGrants($globalGrants, $now);

            $byBook = [];
            foreach ($userGrants as $g) {
                if ($g->book_id !== null) {
                    $byBook[(int) $g->book_id][] = $g;
                }
            }
            $books = [];
            foreach ($byBook as $bid => $list) {
                $res = $membership->evalGrants($list, $now);
                if ($res['active']) {
                    $books[$bid] = $res;
                }
            }
            $hasBooks = count($books) > 0;

            return array_merge($u->toArray(), [
                'created_at' => $createdAtFormatted,
                'master_admin' => (bool) $u->master_admin,
                'verified' => (bool) $u->verified,
                'disabled' => (bool) $u->disabled,
                'membership' => [
                    'active' => $global['active'] || $hasBooks,
                    'all_books' => $global['active'],
                    'kind' => $global['active'] ? $global['kind'] : ($hasBooks ? 'single_book' : null),
                    'expires_at' => $global['expires_at'],
                    'books' => (object) $books,
                ],
                'device' => $device,
                'reading' => [
                    'pages' => (int) ($reading->pages ?? 0),
                    'seconds' => (int) ($reading->seconds ?? 0),
                ],
            ]);
        })->all();
    }
}
