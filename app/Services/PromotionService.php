<?php

namespace App\Services;

use App\Exceptions\HeadwayException;
use App\Models\Book;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PromotionService
{
    public function __construct(
        private MembershipService $membership,
        private AuditService $audit
    ) {}

    public function normalize(?string $raw): string
    {
        return strtoupper(trim((string) ($raw ?? '')));
    }

    public function counts(int $codeId, int $userId): array
    {
        $total = DB::table('promotion_claims')
            ->where('code_id', $codeId)
            ->selectRaw("SUM(CASE WHEN status='redeemed' THEN 1 ELSE 0 END) as redeemed, SUM(CASE WHEN status='reserved' THEN 1 ELSE 0 END) as reserved")
            ->first();

        $personal = DB::table('promotion_claims')
            ->where('code_id', $codeId)
            ->where('user_id', $userId)
            ->whereIn('status', ['reserved', 'redeemed'])
            ->count();

        return [
            'redeemed' => (int) ($total->redeemed ?? 0),
            'reserved' => (int) ($total->reserved ?? 0),
            'personal' => (int) $personal,
        ];
    }

    public function lookup(?string $raw, bool $lock = false): object
    {
        $query = DB::table('promo_codes')
            ->where('code_hash', ApiResponse::sha256($this->normalize($raw)));

        if ($lock) {
            $query->lockForUpdate();
        }

        $code = $query->first();

        if (! $code) {
            throw new HeadwayException(400, 'કોડ માન્ય નથી અથવા ઉપલબ્ધ નથી.');
        }

        return $code;
    }

    public function assertAvailable(object $code, int $userId, ?int $at = null): array
    {
        $at = $at ?? ApiResponse::nowMs();

        if (! $code->enabled || $at < $code->starts_at || $at >= $code->expires_at) {
            throw new HeadwayException(400, 'કોડની માન્યતાની તારીખ તપાસો; કોડ હાલ ઉપલબ્ધ નથી.');
        }

        $c = $this->counts((int) $code->id, $userId);

        if ($c['personal'] >= $code->per_user_limit) {
            $pending = DB::table('promotion_claims')
                ->where('code_id', $code->id)
                ->where('user_id', $userId)
                ->where('status', 'reserved')
                ->exists();

            throw new HeadwayException(
                400,
                $pending
                    ? 'આ કોડ સાથે ચૂકવણી અધૂરી છે. “મારું વાંચન”માંથી એ જ ઓર્ડરની ચૂકવણી ચાલુ રાખો.'
                    : 'આ ખાતા માટે કોડની ઉપયોગ મર્યાદા પૂરી થઈ છે.'
            );
        }

        if ($c['redeemed'] + $c['reserved'] >= $code->max_uses) {
            throw new HeadwayException(400, 'આ કોડની કુલ ઉપયોગ મર્યાદા પૂરી થઈ છે.');
        }

        return $c;
    }

    public function quote(int $userId, ?string $raw, ?string $requestedPlan, bool $lock = false, ?int $requestedBookId = null): array
    {
        $code = $this->lookup($raw, $lock);
        $this->assertAvailable($code, $userId);

        $planId = $code->kind === 'gift' ? $code->plan_scope : (string) ($requestedPlan ?? '');
        $validPlans = ['annual', 'lifetime', 'book_annual', 'book_lifetime'];

        if (! in_array($planId, $validPlans, true) || ($code->plan_scope !== 'any' && $code->plan_scope !== $planId)) {
            throw new HeadwayException(400, 'આ કોડ પસંદ કરેલા સભ્યપદ માટે નથી.');
        }

        $lockedBookId = $code->book_id !== null ? (int) $code->book_id : null;
        if ($lockedBookId !== null && $requestedBookId !== null && $requestedBookId !== $lockedBookId) {
            throw new HeadwayException(400, 'આ કોડ ફક્ત નિશ્ચિત પુસ્તક માટે જ માન્ય છે.');
        }

        $plan = DB::table('plans')->where('id', $planId)->first();
        if (! $plan || ($code->kind === 'discount' && (! $plan->enabled || $plan->amount < 100))) {
            throw new HeadwayException(400, 'આ સભ્યપદનો ભાવ હજી ઉપલબ્ધ નથી.');
        }

        $discount = $code->kind === 'gift'
            ? (int) $plan->amount
            : ($code->discount_type === 'percent'
                ? intdiv((int) $plan->amount * (int) $code->value, 10000)
                : min((int) $plan->amount, (int) $code->value));

        $payable = max(0, (int) $plan->amount - $discount);

        if ($payable > 0 && $payable < 100) {
            throw new HeadwayException(400, 'છૂટ પછીની ચૂકવણી ઓછામાં ઓછી ₹૧ હોવી જોઈએ. બીજા કોડ માટે સંચાલકનો સંપર્ક કરો.');
        }

        $isSinglePlan = str_starts_with($plan->id, 'book_');
        $resolvedBookId = $lockedBookId ?? ($isSinglePlan ? $requestedBookId : null);
        $book = $resolvedBookId !== null ? Book::find($resolvedBookId) : null;
        $coverUrl = null;
        if ($book && is_string($book->cover) && $book->cover !== '') {
            $coverUrl = preg_match('#^https?://#i', $book->cover) ? $book->cover : url('/'.ltrim($book->cover, '/'));
        }

        return [
            'code_id' => (int) $code->id,
            'code_hint' => $code->code_hint,
            'kind' => $code->kind,
            'plan' => $plan->id,
            'plan_name' => $plan->name,
            'requires_book' => $isSinglePlan && $lockedBookId === null,
            'book_id' => $lockedBookId,
            'book_title' => $book?->title,
            'book_cover' => $coverUrl,
            'base_amount' => (int) $plan->amount,
            'discount_amount' => min((int) $plan->amount, $discount),
            'amount' => $payable,
            'free' => $payable === 0,
            'expires_at' => (int) $code->expires_at,
        ];
    }

    public function issue(object $adminUser, array $data): array
    {
        $kind = $data['kind'] ?? '';
        $scope = $data['plan_scope'] ?? '';
        $discountType = $data['discount_type'] ?? 'percent';
        $value = (int) ($data['value'] ?? 0);
        $start = (int) ($data['starts_at'] ?? 0);
        $end = (int) ($data['expires_at'] ?? 0);
        $max = (int) ($data['max_uses'] ?? 0);
        $per = (int) ($data['per_user_limit'] ?? 0);
        $label = trim((string) ($data['label'] ?? ''));
        $rawBookId = $data['book_id'] ?? null;
        $bookId = $rawBookId !== null && $rawBookId !== '' ? (int) $rawBookId : null;

        if ($bookId !== null) {
            if (! in_array($scope, ['book_annual', 'book_lifetime'], true)) {
                throw new HeadwayException(400, 'પુસ્તક ફક્ત એક પુસ્તક પ્લાન (book_annual / book_lifetime) માટે જ પસંદ કરી શકાય.');
            }
            if (! Book::whereKey($bookId)->exists()) {
                throw new HeadwayException(400, 'માન્ય પુસ્તક પસંદ કરો.');
            }
        }

        $maxDate = strtotime('2200-01-01 00:00:00 UTC') * 1000;
        $now = ApiResponse::nowMs();

        $valid = in_array($kind, ['gift', 'discount'], true)
            && in_array($scope, ['annual', 'lifetime', 'book_annual', 'book_lifetime', 'any'], true)
            && ! ($kind === 'gift' && $scope === 'any')
            && $label !== '' && mb_strlen($label) <= 100
            && $start >= 0 && $end <= $maxDate && $end > max($start, $now)
            && $max >= 1 && $max <= 1000000
            && $per >= 1 && $per <= $max
            && ($kind !== 'discount' || (
                in_array($discountType, ['percent', 'fixed'], true)
                && $value >= 1
                && ($discountType !== 'percent' || $value <= 10000)
                && ($discountType !== 'fixed' || $value <= 100000000)
            ));

        if (! $valid) {
            throw new HeadwayException(400, 'કોડનો પ્રકાર, પ્લાન, તારીખ, છૂટ અને ઉપયોગની મર્યાદા યોગ્ય આપો.');
        }

        $raw = ($kind === 'gift' ? 'HWG-' : 'HWD-').strtoupper(bin2hex(random_bytes(8)));
        $hint = substr($raw, 0, 4).'••••'.substr($raw, -4);

        $id = DB::table('promo_codes')->insertGetId([
            'label' => $label,
            'kind' => $kind,
            'plan_scope' => $scope,
            'book_id' => $bookId,
            'discount_type' => $kind === 'gift' ? 'gift' : $discountType,
            'value' => $kind === 'gift' ? 0 : $value,
            'starts_at' => $start,
            'expires_at' => $end,
            'max_uses' => $max,
            'per_user_limit' => $per,
            'enabled' => true,
            'code_hash' => ApiResponse::sha256($raw),
            'code_hint' => $hint,
            'created_by' => $adminUser->id,
            'created_at' => $now,
        ]);

        $this->audit->log((int) $adminUser->id, 'code_created', "{$id}: {$label}".($bookId ? " (book #{$bookId})" : ''));

        return ['id' => (int) $id, 'code' => $raw, 'hint' => $hint, 'book_id' => $bookId];
    }

    public function reserveOrder(int $userId, string $raw, string $planId, ?int $bookId = null): array
    {
        return DB::transaction(function () use ($userId, $raw, $planId, $bookId) {
            $q = $this->quote($userId, $raw, $planId, true, $bookId);
            if ($q['free']) {
                throw new HeadwayException(400, 'આ કોડથી સીધું સભ્યપદ મળે છે. “કોડથી સભ્યપદ મેળવો” પસંદ કરો.');
            }

            $isSingle = str_starts_with($q['plan'], 'book_');
            $targetBook = $isSingle ? ($q['book_id'] ?? $bookId) : null;
            if ($isSingle && (! $targetBook || ! Book::whereKey($targetBook)->exists())) {
                throw new HeadwayException(400, 'માન્ય પુસ્તક પસંદ કરો.');
            }

            $id = (string) Str::uuid();
            $now = ApiResponse::nowMs();

            DB::table('orders')->insert([
                'id' => $id,
                'user_id' => $userId,
                'plan_id' => $q['plan'],
                'book_id' => $targetBook,
                'amount' => $q['amount'],
                'base_amount' => $q['base_amount'],
                'discount_amount' => $q['discount_amount'],
                'promotion_id' => $q['code_id'],
                'currency' => 'INR',
                'status' => 'created',
                'created_at' => $now,
            ]);

            DB::table('promotion_claims')->insert([
                'code_id' => $q['code_id'],
                'user_id' => $userId,
                'order_id' => $id,
                'status' => 'reserved',
                'created_at' => $now,
            ]);

            return array_merge($q, ['id' => $id]);
        });
    }

    public function redeem(int $userId, ?string $raw, ?string $planId, ?int $bookId = null): array
    {
        return DB::transaction(function () use ($userId, $raw, $planId, $bookId) {
            $allM = $this->membership->status($userId);
            if ($allM['active'] && $allM['kind'] === 'lifetime' && $allM['all_books']) {
                throw new HeadwayException(409, 'તમારું આજીવન સભ્યપદ પહેલેથી સક્રિય છે.');
            }

            $q = $this->quote($userId, $raw, $planId, true, $bookId);
            if (! $q['free']) {
                throw new HeadwayException(400, 'આ કોડ માટે બાકી રકમનું ઓનલાઇન પેમેન્ટ જરૂરી છે.');
            }

            $isSingle = str_starts_with($q['plan'], 'book_');
            $targetBook = $isSingle ? ($q['book_id'] ?? $bookId) : null;
            if ($isSingle && (! $targetBook || ! Book::whereKey($targetBook)->exists())) {
                throw new HeadwayException(400, 'માન્ય પુસ્તક પસંદ કરો.');
            }

            $now = ApiResponse::nowMs();
            $existing = $this->membership->status($userId, $now, $targetBook);
            if ($existing['active'] && $existing['kind'] === 'lifetime') {
                throw new HeadwayException(
                    409,
                    $isSingle ? 'આ પુસ્તકનું આજીવન સભ્યપદ પહેલેથી સક્રિય છે.' : 'તમારું આજીવન સભ્યપદ પહેલેથી સક્રિય છે.'
                );
            }

            $id = (string) Str::uuid();
            $plan = DB::table('plans')->where('id', $q['plan'])->first();
            $start = max($now, (int) ($existing['expires_at'] ?? 0));

            DB::table('orders')->insert([
                'id' => $id,
                'user_id' => $userId,
                'plan_id' => $q['plan'],
                'book_id' => $targetBook,
                'amount' => 0,
                'base_amount' => $q['base_amount'],
                'discount_amount' => $q['discount_amount'],
                'promotion_id' => $q['code_id'],
                'currency' => 'INR',
                'status' => 'gift',
                'created_at' => $now,
            ]);

            DB::table('promotion_claims')->insert([
                'code_id' => $q['code_id'],
                'user_id' => $userId,
                'order_id' => $id,
                'status' => 'redeemed',
                'created_at' => $now,
                'redeemed_at' => $now,
            ]);

            DB::table('grants')->insert([
                'order_id' => $id,
                'user_id' => $userId,
                'book_id' => $targetBook,
                'starts_at' => $plan->days === null ? $now : $start,
                'expires_at' => $plan->days === null ? null : $start + ((int) $plan->days * MembershipService::DAY_MS),
                'revoked' => false,
            ]);

            $this->audit->log($userId, 'gift_redeemed', $q['code_hint'].': '.$q['plan'].($targetBook ? "#{$targetBook}" : ''));

            return [
                'ok' => true,
                'activated' => true,
                'membership' => $this->membership->status($userId),
                'order_id' => $id,
            ];
        });
    }

    public function existingReservation(int $userId, string $raw, string $planId, ?int $bookId = null): ?object
    {
        $code = $this->lookup($raw);
        return DB::table('orders as o')
            ->join('promotion_claims as c', 'c.order_id', '=', 'o.id')
            ->where('c.code_id', $code->id)
            ->where('c.user_id', $userId)
            ->where('o.plan_id', $planId)
            ->whereRaw('COALESCE(o.book_id, 0) = ?', [$bookId ?? 0])
            ->where('c.status', 'reserved')
            ->where('o.status', 'created')
            ->orderBy('o.created_at')
            ->select('o.*')
            ->first();
    }

    public function listAll(): array
    {
        return DB::table('promo_codes as p')
            ->leftJoin('promotion_claims as c', 'c.code_id', '=', 'p.id')
            ->leftJoin('books as b', 'b.id', '=', 'p.book_id')
            ->selectRaw("p.id, p.label, p.kind, p.plan_scope, p.book_id, b.title as book_title, p.discount_type, p.value, p.starts_at, p.expires_at, p.max_uses, p.per_user_limit, p.enabled, p.code_hint, p.created_at, COALESCE(SUM(CASE WHEN c.status='redeemed' THEN 1 ELSE 0 END),0) as redeemed, COALESCE(SUM(CASE WHEN c.status='reserved' THEN 1 ELSE 0 END),0) as reserved")
            ->groupBy('p.id', 'p.label', 'p.kind', 'p.plan_scope', 'p.book_id', 'b.title', 'p.discount_type', 'p.value', 'p.starts_at', 'p.expires_at', 'p.max_uses', 'p.per_user_limit', 'p.enabled', 'p.code_hint', 'p.created_at')
            ->orderByDesc('p.id')
            ->get()
            ->all();
    }
}

