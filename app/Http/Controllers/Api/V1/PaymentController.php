<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\HeadwayException;
use App\Http\Requests\CreateOrderRequest;
use App\Services\AuditService;
use App\Services\CatalogService;
use App\Services\MembershipService;
use App\Services\PaymentService;
use App\Services\PromotionService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentController
{
    public function __construct(
        private PaymentService $payments,
        private MembershipService $membership,
        private PromotionService $promotions,
        private CatalogService $catalog,
        private AuditService $audit
    ) {}

    private function checkoutResponse(object $order): array
    {
        return [
            'order_id' => $order->provider_order_id,
            'amount' => (int) $order->amount,
            'currency' => 'INR',
            'key' => config('headway.razorpay.key_id'),
            'name' => config('headway.legal.name'),
            'local_order_id' => $order->id,
            'base_amount' => (int) $order->base_amount,
            'discount_amount' => (int) $order->discount_amount,
        ];
    }

    /**
     * Creates a Razorpay checkout order for any of the 4 plans:
     * - Full library plans:  annual, lifetime
     * - Single book plans:   book_annual, book_lifetime (requires `book_id`)
     */
    public function createOrder(CreateOrderRequest $request)
    {
        $user = $request->attributes->get('headway_user');
        $data = $request->validated();
        $rawCode = trim((string) ($data['code'] ?? ''));

        // Step 1: Validate requested plan and target book (for single-book plans)
        [$planId, $isSingleBook, $targetBookId] = $this->resolvePlanAndBook($data);

        // Step 2: Prevent buying access the member already owns
        $now = ApiResponse::nowMs();
        $this->ensureNotAlreadyOwned((int) $user->id, $isSingleBook, $targetBookId, $now);

        // Step 3: Enforce rate limit and confirm Razorpay credentials exist
        $this->audit->limit('order:' . $user->id, 8, 3600000);
        if (! $this->payments->configured()) {
            throw new HeadwayException(503, 'પેમેન્ટ સેવા ગોઠવવાની બાકી છે.');
        }

        // Step 4: Reuse a pending order if one exists, otherwise create a new local order
        if ($rawCode !== '') {
            $order = $this->findOrCreatePromoOrder((int) $user->id, $rawCode, $planId, $targetBookId);
            if ($order instanceof \Illuminate\Http\JsonResponse) {
                return $order;
            }
        } else {
            $order = $this->findOrCreateStandardOrder((int) $user->id, $planId, $targetBookId, $now);
            if ($order instanceof \Illuminate\Http\JsonResponse) {
                return $order;
            }
        }

        // Step 5: Create the order in Razorpay and save `provider_order_id`
        $this->attachGatewayOrder($order);

        // Step 6: Return checkout payload for the frontend / Razorpay modal
        $saved = DB::table('orders')->where('id', $order['id'])->first();
        return ApiResponse::ok($this->checkoutResponse($saved));
    }

    /**
     * Step 1 helper: Validates plan ID and resolves `book_id` for single-book plans.
     *
     * @return array{0: string, 1: bool, 2: ?int}
     */
    private function resolvePlanAndBook(array $data): array
    {
        $planId = (string) $data['plan'];
        $allBookPlans = ['annual', 'lifetime'];
        $singleBookPlans = ['book_annual', 'book_lifetime'];

        if (! in_array($planId, array_merge($allBookPlans, $singleBookPlans), true)) {
            throw new HeadwayException(400, 'આ સભ્યપદનો ભાવ હજી ઉપલબ્ધ નથી.');
        }

        $isSingleBook = in_array($planId, $singleBookPlans, true);
        if (! $isSingleBook) {
            return [$planId, false, null];
        }

        $rawBookId = $data['book_id'] ?? null;
        if (! is_numeric($rawBookId) || (int) $rawBookId < 1) {
            throw new HeadwayException(400, 'માન્ય પુસ્તક પસંદ કરો.');
        }

        $book = $this->catalog->find((int) $rawBookId);

        return [$planId, true, (int) $book['id']];
    }

    /**
     * Step 2 helper: Blocks duplicate purchase of an active lifetime or single-book grant.
     */
    private function ensureNotAlreadyOwned(int $userId, bool $isSingleBook, ?int $bookId, int $now): void
    {
        $membership = $this->membership->status($userId, $now, $bookId);

        if (! $membership['active']) {
            return;
        }

        if ($isSingleBook) {
            $alreadyOwnsBook = $membership['all_books'] || isset($membership['books']->{$bookId});
            if ($alreadyOwnsBook) {
                throw new HeadwayException(409, 'આ પુસ્તકનું સભ્યપદ પહેલેથી સક્રિય છે.');
            }
            return;
        }

        if ($membership['kind'] === 'lifetime') {
            throw new HeadwayException(409, 'તમારું આજીવન સભ્યપદ પહેલેથી સક્રિય છે. ફરી ખરીદી જરૂરી નથી.');
        }
    }

    /**
     * Step 4a helper: Reuses an existing promo-code reservation or creates a new one.
     */
    private function findOrCreatePromoOrder(int $userId, string $rawCode, string $planId, ?int $bookId): array|\Illuminate\Http\JsonResponse
    {
        $previous = $this->promotions->existingReservation($userId, $rawCode, $planId, $bookId);

        if ($previous) {
            if (! $previous->provider_order_id) {
                throw new HeadwayException(409, 'ઓર્ડર તૈયાર થઈ રહ્યો છે. થોડા સમયમાં ફરી પ્રયાસ કરો.');
            }
            return ApiResponse::ok($this->checkoutResponse($previous));
        }

        return $this->promotions->reserveOrder($userId, $rawCode, $planId, $bookId);
    }

    /**
     * Step 4b helper: Reuses a recent unpaid standard order (last 30 mins) or inserts a new one.
     */
    private function findOrCreateStandardOrder(int $userId, string $planId, ?int $bookId, int $now): array|\Illuminate\Http\JsonResponse
    {
        $plan = DB::table('plans')
            ->where('id', $planId)
            ->where('enabled', true)
            ->where('amount', '>=', 100)
            ->first();

        if (! $plan) {
            throw new HeadwayException(400, 'આ સભ્યપદનો ભાવ હજી ઉપલબ્ધ નથી.');
        }

        $existing = DB::table('orders')
            ->where('user_id', $userId)
            ->where('plan_id', $plan->id)
            ->whereRaw('COALESCE(book_id, 0) = ?', [$bookId ?? 0])
            ->whereNull('promotion_id')
            ->where('status', 'created')
            ->whereNotNull('provider_order_id')
            ->where('amount', $plan->amount)
            ->where('created_at', '>=', $now - 30 * 60000)
            ->orderByDesc('created_at')
            ->first();

        if ($existing) {
            return ApiResponse::ok($this->checkoutResponse($existing));
        }

        $id = (string) Str::uuid();
        DB::table('orders')->insert([
            'id' => $id,
            'user_id' => $userId,
            'plan_id' => $plan->id,
            'book_id' => $bookId,
            'amount' => $plan->amount,
            'base_amount' => $plan->amount,
            'discount_amount' => 0,
            'currency' => 'INR',
            'status' => 'created',
            'created_at' => $now,
        ]);

        return ['id' => $id, 'amount' => (int) $plan->amount];
    }

    /**
     * Step 5 helper: Calls Razorpay Orders API; marks order failed & releases promo claim on error.
     */
    private function attachGatewayOrder(array $order): void
    {
        try {
            $gatewayOrder = $this->payments->createOrder([
                'amount' => $order['amount'],
                'currency' => 'INR',
                'receipt' => $order['id'],
                'payment_capture' => 1,
            ]);

            $amountMatches = (int) ($gatewayOrder['amount'] ?? -1) === (int) $order['amount'];
            $currencyMatches = ($gatewayOrder['currency'] ?? '') === 'INR';

            if (empty($gatewayOrder['id']) || ! $amountMatches || ! $currencyMatches) {
                throw new HeadwayException(502, 'ગેટવે ઓર્ડર ચકાસણી નિષ્ફળ.');
            }

            DB::table('orders')->where('id', $order['id'])->update([
                'provider_order_id' => $gatewayOrder['id'],
            ]);
        } catch (\Throwable $e) {
            DB::transaction(function () use ($order) {
                DB::table('orders')->where('id', $order['id'])->update(['status' => 'failed']);
                DB::table('promotion_claims')
                    ->where('order_id', $order['id'])
                    ->where('status', 'reserved')
                    ->update(['status' => 'released']);
            });
            throw $e;
        }
    }

    public function resume(Request $request)
    {
        $user = $request->attributes->get('headway_user');
        $this->audit->limit('payresume:'.$user->id, 20);
        $order = DB::table('orders')
            ->where('id', (string) $request->input('id', ''))
            ->where('user_id', $user->id)
            ->where('status', 'created')
            ->first();

        if (! $order || ! $order->provider_order_id) {
            throw new HeadwayException(404, 'અધૂરો ચૂકવણી ઓર્ડર મળ્યો નથી.');
        }

        return ApiResponse::ok($this->checkoutResponse($order));
    }

    public function verify(Request $request)
    {
        $user = $request->attributes->get('headway_user');
        $this->audit->limit('payverify:' . $user->id, 40);

        $order = DB::table('orders')
            ->where('provider_order_id', (string) $request->input('razorpay_order_id', ''))
            ->where('user_id', $user->id)
            ->first();

        if (! $order) {
            throw new HeadwayException(404, 'ઓર્ડર મળ્યો નથી.');
        }

        $sig = hash_hmac(
            'sha256',
            $order->provider_order_id . '|' . (string) $request->input('razorpay_payment_id', ''),
            config('headway.razorpay.key_secret')
        );

        if (! hash_equals($sig, (string) $request->input('razorpay_signature', ''))) {
            throw new HeadwayException(400, 'પેમેન્ટ સહી માન્ય નથી.');
        }

        $p = $this->payments->fetchPayment((string) $request->input('razorpay_payment_id'));
        if (($p['order_id'] ?? '') !== $order->provider_order_id) {
            throw new HeadwayException(400, 'ઓર્ડરનો મેળ નથી.');
        }

        $activated = $this->payments->applyPayment($p);

        return ApiResponse::ok([
            'ok' => true,
            'activated' => $activated,
            'membership' => $this->membership->status((int) $user->id),
        ]);
    }

    public function reconcile(Request $request)
    {
        $user = $request->attributes->get('headway_user');
        $this->audit->limit('reconcile:' . $user->id, 20, 3600000);

        $order = DB::table('orders')
            ->where('id', (string) $request->input('id', ''))
            ->where('user_id', $user->id)
            ->first();

        if (! $order || ! $order->provider_order_id) {
            throw new HeadwayException(404, 'ઓર્ડર મળ્યો નથી.');
        }

        $ps = $this->payments->fetchOrderPayments($order->provider_order_id);
        foreach (($ps['items'] ?? []) as $p) {
            $this->payments->applyPayment($p);
        }

        return ApiResponse::ok([
            'ok' => true,
            'membership' => $this->membership->status((int) $user->id),
        ]);
    }
}
