<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\HeadwayException;
use App\Http\Requests\Admin\StorePromoCodeRequest;
use App\Http\Resources\Admin\PromoCodeResource;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\PromotionService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class AdminCodeController
{
    public function __construct(
        private PromotionService $promotions,
        private AuthService $auth,
        private AuditService $audit
    ) {}

    public function index(Request $request)
    {
        $page = max(1, (int) $request->query('page', 1));
        $limitParam = $request->query('item_per_page', $request->query('per_page', $request->query('limit', 20)));
        $limit = min(100, max(1, (int) $limitParam));
        $search = mb_strtolower(trim((string) $request->query('search', '')));
        $kind = trim((string) $request->query('kind', ''));
        $planScope = trim((string) $request->query('plan_scope', ''));
        $enabledParam = $request->query('enabled');

        $all = $this->promotions->listAll();

        $filtered = array_values(array_filter($all, function (object $c) use ($search, $kind, $planScope, $enabledParam): bool {
            if ($kind !== '' && $c->kind !== $kind) {
                return false;
            }

            if ($planScope !== '' && $c->plan_scope !== $planScope) {
                return false;
            }

            if ($enabledParam !== null && $enabledParam !== '') {
                $wantEnabled = filter_var($enabledParam, FILTER_VALIDATE_BOOLEAN);
                if ((bool) $c->enabled !== $wantEnabled) {
                    return false;
                }
            }

            if ($search !== '') {
                $haystack = mb_strtolower(
                    ($c->label ?? '').' '.($c->code_hint ?? '').' '.($c->book_title ?? '')
                );
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $totalItems = count($filtered);
        $totalPages = max(1, (int) ceil($totalItems / $limit));
        $currentPage = min($page, $totalPages);
        $offset = ($currentPage - 1) * $limit;
        $items = PromoCodeResource::collection(array_slice($filtered, $offset, $limit))->resolve($request);

        return ApiResponse::ok([
            'status' => true,
            'message' => 'Promo codes retrieved successfully.',
            'data' => [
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

    public function store(StorePromoCodeRequest $request)
    {
        $admin = $request->attributes->get('headway_user');
        $this->audit->limit('codecreate:'.$admin->id, 60, 3600000);

        $data = $request->validated();

        if (! $this->auth->verifyPassword($data['password'], $admin->password_hash, (int) $admin->id)) {
            throw new HeadwayException(403, 'માસ્ટર એડમિનનો હાલનો પાસવર્ડ આપો.');
        }

        DB::beginTransaction();
        try {
            $result = $this->promotions->issue($admin, $data);
            DB::commit();

            return ApiResponse::ok($result, 201);
        } catch (HeadwayException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Admin code creation failed', [
                'admin_id' => $admin->id,
                'exception' => $e->getMessage(),
            ]);
            throw new HeadwayException(500, 'સેવામાં તકલીફ છે. ફરી પ્રયાસ કરો.');
        }
    }

    public function toggle(Request $request)
    {
        $admin = $request->attributes->get('headway_user');
        $this->audit->limit('codetoggle:'.$admin->id, 20, 3600000);

        $validator = Validator::make($request->all(), [
            'password' => ['required', 'string'],
            'id' => ['required', 'integer', 'min:1'],
            'enabled' => ['required', 'boolean'],
        ], [
            'password.required' => 'માસ્ટર એડમિનનો હાલનો પાસવર્ડ આપો.',
            'id.required' => 'કોડ ID આપો.',
            'enabled.required' => 'enabled સ્થિતિ (true/false) આપો.',
        ]);

        if ($validator->fails()) {
            return ApiResponse::ok([
                'status' => false,
                'message' => $validator->errors()->first(),
                'error' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 400);
        }

        $data = $validator->validated();

        if (! $this->auth->verifyPassword($data['password'], $admin->password_hash, (int) $admin->id)) {
            throw new HeadwayException(403, 'માસ્ટર એડમિનનો હાલનો પાસવર્ડ આપો.');
        }

        $id = (int) $data['id'];
        $enabled = (bool) $data['enabled'];

        DB::beginTransaction();
        try {
            $code = DB::table('promo_codes')->where('id', $id)->lockForUpdate()->first();
            if (! $code) {
                throw new HeadwayException(404, 'કોડ મળ્યો નથી.');
            }

            DB::table('promo_codes')->where('id', $id)->update(['enabled' => $enabled]);
            $this->audit->log((int) $admin->id, 'code_toggled', "{$id}: ".($enabled ? 'true' : 'false'));
            DB::commit();

            return ApiResponse::ok(['ok' => true]);
        } catch (HeadwayException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Admin code toggle failed', [
                'admin_id' => $admin->id,
                'code_id' => $id,
                'exception' => $e->getMessage(),
            ]);
            throw new HeadwayException(500, 'સેવામાં તકલીફ છે. ફરી પ્રયાસ કરો.');
        }
    }

    public function update(Request $request)
    {
        $admin = $request->attributes->get('headway_user');
        $this->audit->limit('codeupdate:'.$admin->id, 30, 3600000);

        $validator = Validator::make($request->all(), [
            'password' => ['required', 'string'],
            'id' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required', 'integer', 'min:0'],
            'expires_at' => ['required', 'integer', 'gt:starts_at'],
            'max_uses' => ['required', 'integer', 'min:1', 'max:1000000'],
            'per_user_limit' => ['required', 'integer', 'min:1', 'lte:max_uses'],
        ], [
            'password.required' => 'માસ્ટર એડમિનનો હાલનો પાસવર્ડ આપો.',
            'id.required' => 'કોડ ID આપો.',
            'expires_at.gt' => 'સમાપ્તિ તારીખ શરૂઆતની તારીખ કરતાં પછીની હોવી જોઈએ.',
            'per_user_limit.lte' => 'પ્રતિ સભ્ય મર્યાદા કુલ મર્યાદા કરતાં વધારે ન હોઈ શકે.',
        ]);

        if ($validator->fails()) {
            return ApiResponse::ok([
                'status' => false,
                'message' => $validator->errors()->first(),
                'error' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 400);
        }

        $data = $validator->validated();

        if (! $this->auth->verifyPassword($data['password'], $admin->password_hash, (int) $admin->id)) {
            throw new HeadwayException(403, 'માસ્ટર એડમિનનો હાલનો પાસવર્ડ આપો.');
        }

        $id = (int) $data['id'];
        $start = (int) $data['starts_at'];
        $end = (int) $data['expires_at'];
        $max = (int) $data['max_uses'];
        $per = (int) $data['per_user_limit'];

        $maxDate = strtotime('2200-01-01 00:00:00 UTC') * 1000;
        if ($end > $maxDate || $end <= max($start, ApiResponse::nowMs())) {
            throw new HeadwayException(400, 'તારીખ અને ક્વાન્ટિટી યોગ્ય આપો.');
        }

        DB::beginTransaction();
        try {
            $code = DB::table('promo_codes')->where('id', $id)->lockForUpdate()->first();
            if (! $code) {
                throw new HeadwayException(404, 'કોડ મળ્યો નથી.');
            }

            $c = $this->promotions->counts($id, (int) $admin->id);
            if ($max < $c['reserved'] + $c['redeemed']) {
                throw new HeadwayException(400, 'ક્વાન્ટિટી વપરાયેલા અને અનામત ઉપયોગના કુલ કરતાં ઓછી ન થઈ શકે.');
            }

            DB::table('promo_codes')->where('id', $id)->update([
                'starts_at' => $start,
                'expires_at' => $end,
                'max_uses' => $max,
                'per_user_limit' => $per,
            ]);
            $this->audit->log((int) $admin->id, 'code_limits_updated', "{$id}: total {$max}, per member {$per}");
            DB::commit();

            return ApiResponse::ok(['ok' => true]);
        } catch (HeadwayException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Admin code update failed', [
                'admin_id' => $admin->id,
                'code_id' => $id,
                'exception' => $e->getMessage(),
            ]);
            throw new HeadwayException(500, 'સેવામાં તકલીફ છે. ફરી પ્રયાસ કરો.');
        }
    }
}
