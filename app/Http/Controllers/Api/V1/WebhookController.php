<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\HeadwayException;
use App\Services\AuditService;
use App\Services\PaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WebhookController
{
    public function handle(Request $request, PaymentService $payments, AuditService $audit)
    {
        $audit->limit('webhook:'.$request->ip(), 5000);

        $raw = $request->getContent();
        $secret = (string) config('headway.razorpay.webhook_secret', '');
        $signature = (string) $request->header('X-Razorpay-Signature', '');

        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $raw, $secret), $signature)) {
            throw new HeadwayException(401, 'Invalid webhook signature');
        }

        $event = json_decode($raw, true) ?? [];
        $eventId = (string) ($request->header('X-Razorpay-Event-Id') ?: ApiResponse::sha256($raw));

        if (DB::table('webhook_events')->where('id', $eventId)->exists()) {
            return ApiResponse::ok(['ok' => true, 'duplicate' => true]);
        }

        $eventName = (string) ($event['event'] ?? '');
        $paymentEntity = $event['payload']['payment']['entity'] ?? [];
        $orderEntity = $event['payload']['order']['entity'] ?? [];
        $refundEntity = $event['payload']['refund']['entity'] ?? [];

        $paymentId = $paymentEntity['id'] ?? $refundEntity['payment_id'] ?? null;
        $orderId = $paymentEntity['order_id'] ?? $orderEntity['id'] ?? null;
        $now = ApiResponse::nowMs();

        // Step 1: Store full raw webhook payload & metadata before processing
        DB::table('webhook_events')->insertOrIgnore([
            'id' => $eventId,
            'event' => $eventName,
            'provider_order_id' => $orderId,
            'provider_payment_id' => $paymentId,
            'signature' => $signature,
            'payload' => $raw,
            'status' => 'received',
            'error_message' => null,
            'created_at' => $now,
            'processed_at' => null,
        ]);

        // Step 2: Update local order/transaction/grant state based on Razorpay event
        try {
            $status = 'ignored';

            if ($paymentId && in_array($eventName, ['payment.captured', 'order.paid', 'refund.processed'], true)) {
                $current = $payments->fetchPayment((string) $paymentId);
                $applied = $payments->applyPayment($current);
                $status = $applied ? 'processed' : 'ignored';
            } elseif ($eventName === 'payment.failed' && $orderId) {
                $this->markOrderFailed((string) $orderId, $paymentId ? (string) $paymentId : null, $audit);
                $status = 'processed';
            }

            DB::table('webhook_events')->where('id', $eventId)->update([
                'status' => $status,
                'processed_at' => ApiResponse::nowMs(),
            ]);
        } catch (\Throwable $e) {
            DB::table('webhook_events')->where('id', $eventId)->update([
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
                'processed_at' => ApiResponse::nowMs(),
            ]);
            throw $e;
        }

        return ApiResponse::ok(['ok' => true]);
    }

    /**
     * Marks a pending local order as failed and releases any reserved promo claim.
     */
    private function markOrderFailed(string $providerOrderId, ?string $providerPaymentId, AuditService $audit): void
    {
        DB::transaction(function () use ($providerOrderId, $providerPaymentId, $audit) {
            $order = DB::table('orders')
                ->where('provider_order_id', $providerOrderId)
                ->lockForUpdate()
                ->first();

            if (! $order || $order->status !== 'created') {
                return;
            }

            $update = ['status' => 'failed'];
            if ($providerPaymentId && ! $order->provider_payment_id) {
                $update['provider_payment_id'] = $providerPaymentId;
            }

            DB::table('orders')->where('id', $order->id)->update($update);
            DB::table('promotion_claims')
                ->where('order_id', $order->id)
                ->where('status', 'reserved')
                ->update(['status' => 'released']);

            $audit->log((int) $order->user_id, 'payment_failed_webhook', $order->id);
        });
    }
}
