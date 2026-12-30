<?php

namespace Tests\Feature;

use App\Jobs\SendTransactionalEmailJob;
use App\Models\Device;
use App\Models\Grant;
use App\Models\Order;
use App\Models\Plan;
use App\Models\PromoCode;
use App\Models\Session;
use App\Models\User;
use App\Services\MailService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Queue;

class PhaseFourModelsTest extends TestCase
{
    public function test_order_model_mapping_fillable_and_relations(): void
    {
        $order = new Order();
        $this->assertSame('orders', $order->getTable());
        $this->assertFalse($order->getIncrementing());
        $this->assertSame('string', $order->getKeyType());
        $this->assertFalse($order->timestamps);

        // Monetary/status fields must not be mass-assignable
        $fillable = $order->getFillable();
        $this->assertNotContains('amount', $fillable);
        $this->assertNotContains('base_amount', $fillable);
        $this->assertNotContains('discount_amount', $fillable);
        $this->assertNotContains('status', $fillable);
        $this->assertNotContains('provider_payment_id', $fillable);

        $first = Order::with(['user', 'plan', 'grant', 'promoCode'])->first();
        $this->assertNotNull($first);
        $this->assertNotNull($first->user);
        $this->assertNotNull($first->plan);
    }

    public function test_grant_model_mapping_and_active_scope(): void
    {
        $grant = new Grant();
        $this->assertSame('grants', $grant->getTable());
        $this->assertSame('order_id', $grant->getKeyName());
        $this->assertFalse($grant->getIncrementing());
        $this->assertNotContains('revoked', $grant->getFillable());

        $count = Grant::active()->count();
        $this->assertGreaterThanOrEqual(0, $count);
    }

    public function test_plan_model_mapping_and_enabled_scope(): void
    {
        $plan = new Plan();
        $this->assertSame('plans', $plan->getTable());
        $this->assertFalse($plan->getIncrementing());
        $this->assertSame('string', $plan->getKeyType());

        $this->assertSame(4, Plan::count());
        $this->assertGreaterThanOrEqual(1, Plan::enabled()->count());
    }

    public function test_promo_code_model_hides_code_hash_and_blocks_mass_assignment(): void
    {
        $model = new PromoCode();
        $this->assertSame('promo_codes', $model->getTable());
        $this->assertContains('code_hash', $model->getHidden());
        $this->assertNotContains('code_hash', $model->getFillable());

        $row = PromoCode::first();
        $this->assertNotNull($row);
        $this->assertArrayNotHasKey('code_hash', $row->toArray());
    }

    public function test_device_model_hides_token_hash_and_maps_user_pk(): void
    {
        $model = new Device();
        $this->assertSame('devices', $model->getTable());
        $this->assertSame('user_id', $model->getKeyName());
        $this->assertFalse($model->getIncrementing());
        $this->assertContains('token_hash', $model->getHidden());
        $this->assertNotContains('token_hash', $model->getFillable());

        $row = Device::with('user')->first();
        if ($row) {
            $this->assertArrayNotHasKey('token_hash', $row->toArray());
            $this->assertNotNull($row->user);
        }
    }

    public function test_session_model_hides_tokens_and_avoids_laravel_session_driver_clash(): void
    {
        $model = new Session();
        $this->assertSame('sessions', $model->getTable());
        $this->assertSame('token_hash', $model->getKeyName());
        $this->assertFalse($model->getIncrementing());
        $this->assertContains('token_hash', $model->getHidden());
        $this->assertContains('csrf', $model->getHidden());
        $this->assertNotContains('token_hash', $model->getFillable());
        $this->assertNotContains('csrf', $model->getFillable());

        $row = Session::first();
        if ($row) {
            $arr = $row->toArray();
            $this->assertArrayNotHasKey('token_hash', $arr);
            $this->assertArrayNotHasKey('csrf', $arr);
        }

        // User relationships resolve cleanly
        $user = User::with(['orders', 'grants', 'device', 'sessions'])->first();
        $this->assertNotNull($user);
    }

    public function test_send_transactional_email_job_is_encrypted_and_after_commit(): void
    {
        Queue::fake();

        $job = new SendTransactionalEmailJob('reader@example.com', 'Subject', 'Secret link');
        $this->assertInstanceOf(ShouldQueue::class, $job);
        $this->assertInstanceOf(ShouldBeEncrypted::class, $job);
        $this->assertTrue($job->afterCommit);
        $this->assertSame(3, $job->tries);

        $mail = $this->app->make(MailService::class);
        $mail->sendQueued('reader@example.com', 'Subject', 'Secret link');

        Queue::assertPushed(SendTransactionalEmailJob::class, function (SendTransactionalEmailJob $dispatched) {
            return $dispatched->to === 'reader@example.com'
                && $dispatched->subject === 'Subject'
                && $dispatched->afterCommit === true;
        });
    }
}
