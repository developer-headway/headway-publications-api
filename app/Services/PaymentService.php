<?php

namespace App\Services;

use App\Exceptions\HeadwayException;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class PaymentService
{
    public function __construct(
        private MembershipService $membership,
        private AuditService $audit
    ) {}

    public function configured(): bool
    {
        return config('headway.razorpay.key_id') !== '' && config('headway.razorpay.key_secret') !== '';
    }

    private function api(string $method, string $endpoint, ?array $body = null): array
    {
        $url = 'https://api.razorpay.com/v1/'.$endpoint;
        $req = Http::withBasicAuth(
            config('headway.razorpay.key_id'),
            config('headway.razorpay.key_secret')
        )->timeout(15);

        $response = $method === 'POST' ? $req->post($url, $body ?? []) : $req->get($url);

        if (! $response->successful()) {
            throw new HeadwayException(502, 'Payment gateway unavailable');
        }

        return $response->json() ?? [];
    }

    public function createOrder(array $body): array
    {
        return $this->api('POST', 'orders', $body);
    }

    public function fetchPayment(string $paymentId): array
    {
        return $this->api('GET', 'payments/'.rawurlencode($paymentId));
    }

    public function fetchOrderPayments(string $providerOrderId): array
    {
        return $this->api('GET', 'orders/'.rawurlencode($providerOrderId).'/payments');
    }

    /**
     * Exact transactional port of applyPayment() from server/core.cjs
     */
    public function applyPayment(array $p): bool
    {
        $order = DB::table('orders')->where('provider_order_id', $p['order_id'] ?? '')->first();
        if (! $order) {
            return false;
        }

        if ((int) ($p['amount'] ?? -1) !== (int) $order->amount || ($p['currency'] ?? '') !== $order->currency) {
            throw new HeadwayException(400, 'Gateway amount/currency mismatch');
        }

        if (! in_array($p['status'] ?? '', ['captured', 'refunded'], true) || ($p['captured'] ?? false) !== true) {
            return false;
        }

        return DB::transaction(function () use ($order, $p) {
            $current = DB::table('orders')->where('id', $order->id)->lockForUpdate()->first();

            if ($current->provider_payment_id && $current->provider_payment_id !== $p['id']) {
                throw new HeadwayException(409, 'Payment already associated');
            }

            DB::table('orders')->where('id', $order->id)->update([
                'provider_payment_id' => $p['id'],
                'status' => $p['status'] === 'refunded' ? 'refunded' : 'paid',
            ]);

            $fullyRefunded = (int) ($p['amount_refunded'] ?? 0) >= (int) $order->amount;

            if ($current->promotion_id) {
                $claim = DB::table('promotion_claims')->where('order_id', $order->id)->lockForUpdate()->first();
                if (! $claim || ! in_array($claim->status, ['reserved', 'redeemed'], true)) {
                    throw new HeadwayException(409, 'Promotion claim unavailable; payment needs review');
                }
                if ($claim->status === 'reserved') {
                    DB::table('promotion_claims')->where('order_id', $order->id)->update([
                        'status' => 'redeemed',
                        'redeemed_at' => ApiResponse::nowMs(),
                    ]);
                }
            }

            $grantExists = DB::table('grants')->where('order_id', $order->id)->exists();
            if (! $fullyRefunded && ! $grantExists) {
                $plan = DB::table('plans')->where('id', $order->plan_id)->first();
                $now = ApiResponse::nowMs();
                $m = $this->membership->status((int) $order->user_id, $now, $order->book_id ? (int) $order->book_id : null);
                $start = max($now, (int) ($m['expires_at'] ?? 0));

                DB::table('grants')->insert([
                    'order_id' => $order->id,
                    'user_id' => $order->user_id,
                    'book_id' => $order->book_id,
                    'starts_at' => $plan->days === null ? $now : $start,
                    'expires_at' => $plan->days === null ? null : $start + ((int) $plan->days * MembershipService::DAY_MS),
                    'revoked' => false,
                ]);

                $this->audit->log((int) $order->user_id, 'payment_activated', $order->id);
            }

            if ($fullyRefunded) {
                DB::table('grants')->where('order_id', $order->id)->update(['revoked' => true]);
                $this->audit->log((int) $order->user_id, 'full_refund_revoked', $order->id);
            }

            return true;
        });
    }
}

