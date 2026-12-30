<?php

namespace Tests\Feature;

use App\Services\AuthService;
use Illuminate\Foundation\Testing\TestCase;

class ApiSecurityTest extends TestCase
{
    public function test_health_endpoint_returns_ok_and_security_headers(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'ok',
                'database' => 'connected',
            ])
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
    }

    public function test_session_endpoint_returns_csrf_and_plans(): void
    {
        $response = $this->getJson('/api/session');

        $response->assertStatus(200)
            ->assertJsonStructure(['csrf', 'user', 'device', 'plans', 'payment_ready', 'email_ready']);
    }

    public function test_plans_endpoint_returns_standardized_plan_list(): void
    {
        $response = $this->getJson('/api/plans');

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Plans retrieved successfully.',
            ])
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    'counts' => ['all', 'enabled', 'disabled'],
                    'items' => [
                        ['id', 'name', 'scope', 'requires_book', 'amount', 'amount_inr', 'currency', 'days', 'is_lifetime', 'enabled'],
                    ],
                ],
            ]);
    }

    public function test_catalog_endpoint_returns_book_list_without_source_field(): void
    {
        $response = $this->getJson('/api/catalog');

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Catalog retrieved successfully.',
            ])
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    'counts' => ['all', 'filtered'],
                    'pagination' => ['total_items', 'total_page', 'current_page', 'item_per_page', 'has_more'],
                    'items',
                ],
            ]);

        $items = $response->json('data.items');
        $this->assertIsArray($items);
        $this->assertNotEmpty($items);
        $this->assertArrayNotHasKey('source', $items[0]);

        $paged = $this->getJson('/api/catalog?page=1&item_per_page=15');
        $paged->assertStatus(200)
            ->assertJsonPath('data.pagination.total_items', 100)
            ->assertJsonPath('data.pagination.total_page', 7)
            ->assertJsonPath('data.pagination.item_per_page', 15)
            ->assertJsonPath('data.pagination.has_more', true)
            ->assertJsonCount(15, 'data.items');

        $capped = $this->getJson('/api/catalog?page=1&item_per_page=999');
        $capped->assertStatus(200)
            ->assertJsonPath('data.pagination.item_per_page', 100);
    }

    public function test_protected_endpoints_require_authentication(): void
    {
        $this->getJson('/api/dashboard')->assertStatus(401);
        $this->getJson('/api/membership')->assertStatus(401);
        $this->get('/api/page?token=invalid.sig')->assertStatus(401);
        $this->getJson('/api/admin/summary')->assertStatus(401);
        $this->getJson('/api/admin/users')->assertStatus(401);
        $this->getJson('/api/admin/audit')->assertStatus(401);
        $this->getJson('/api/admin/report')->assertStatus(401);
        $this->getJson('/api/admin/orders')->assertStatus(401);
        $this->getJson('/api/admin/codes')->assertStatus(401);
    }

    public function test_cookie_mode_state_changing_posts_require_csrf(): void
    {
        $this->postJson('/api/order', ['plan' => 'annual'])->assertStatus(403);
        $this->postJson('/api/admin/plan', ['id' => 'annual', 'amount' => 1000])->assertStatus(403);
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $response = $this->postJson('/api/webhook', ['event' => 'payment.captured'], [
            'X-Razorpay-Signature' => 'invalid-signature',
        ]);

        $response->assertStatus(401)
            ->assertJson(['error' => 'Invalid webhook signature']);
    }

    public function test_unmatched_api_route_returns_404_with_security_headers(): void
    {
        $response = $this->getJson('/api/does-not-exist-check');

        $response->assertStatus(404)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_password_validation_rules(): void
    {
        $auth = new AuthService();

        $this->assertFalse($auth->passwordValid(null));
        $this->assertFalse($auth->passwordValid('short123'));
        $this->assertTrue($auth->passwordValid('ValidPassw0rd!'));
        $this->assertFalse($auth->passwordValid(str_repeat('a', 129)));
    }

    public function test_publications_groups_and_filter_endpoints(): void
    {
        $groupsRes = $this->getJson('/api/publications/groups');
        $groupsRes->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Publication groups retrieved successfully.',
            ])
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    'counts' => ['all', 'digital', 'non_digital', 'filtered'],
                    'pagination' => ['total_items', 'total_page', 'current_page', 'item_per_page', 'has_more'],
                    'items',
                ],
            ])
            ->assertJsonCount(11, 'data.items');

        $firstGroupImages = $groupsRes->json('data.items.0.preview_images');
        $this->assertIsArray($firstGroupImages);
        $this->assertCount(3, $firstGroupImages);

        $allRes = $this->getJson('/api/publications');
        $allRes->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Publications retrieved successfully.',
            ])
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    'pagination' => ['total_items', 'total_page', 'current_page', 'item_per_page', 'has_more'],
                    'items',
                ],
            ])
            ->assertJsonCount(11, 'data.items');

        $firstGroupImages = $groupsRes->json('data.items.0.preview_images');
        $this->assertIsArray($firstGroupImages);
        $this->assertCount(3, $firstGroupImages);

        $filtered = $this->getJson('/api/publications?group=group-6');
        $filtered->assertStatus(200)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', 'group-6')
            ->assertJsonPath('data.items.0.totalBooks', 2);

        $singleGroup = $this->getJson('/api/publications/group-1');
        $singleGroup->assertStatus(200)
            ->assertJsonPath('id', 'group-1')
            ->assertJsonPath('totalBooks', 100)
            ->assertJsonPath('pagination.total_items', 100)
            ->assertJsonCount(100, 'books');

        $pagedGroup = $this->getJson('/api/publications/group-1?page=1&item_per_page=15');
        $pagedGroup->assertStatus(200)
            ->assertJsonPath('pagination.item_per_page', 15)
            ->assertJsonPath('pagination.total_page', 7)
            ->assertJsonPath('pagination.has_more', true)
            ->assertJsonCount(15, 'books');

        $single = $this->getJson('/api/publications/extra-04');
        $single->assertStatus(200)
            ->assertJsonPath('id', 'extra-04')
            ->assertJsonPath('groupId', 'group-6');

        $this->getJson('/api/publications/nonexistent-id')->assertStatus(404);
    }

    public function test_asset_url_resolver_enforces_ownership_for_private_pages(): void
    {
        $resolver = $this->app->make(\App\Services\AssetUrlResolver::class);

        $this->assertStringContainsString('/assets/book-001.jpg', (string) $resolver->publicUrl('/assets/book-001.jpg'));
        $this->assertSame('https://cdn.example.com/a.jpg', $resolver->publicUrl('https://cdn.example.com/a.jpg'));
        $this->assertNull($resolver->publicUrl(null));

        // Admin gets a temporary signed full URL (supports sub-path deployments like /publications)
        $admin = (object) ['id' => 999999, 'role' => 'admin'];
        $url = $resolver->temporarySignedPageUrl($admin, 1, 1, 'sesshash', 'devhash');
        $this->assertMatchesRegularExpression('#^https?://.+/api/page\?token=#', $url);

        // Non-owning member without grant is rejected with 403
        $this->expectException(\App\Exceptions\HeadwayException::class);
        $member = (object) ['id' => 999999, 'role' => 'member'];
        $resolver->temporarySignedPageUrl($member, 1, 1, 'sesshash', 'devhash');
    }

    public function test_register_request_rejects_invalid_payloads_with_standard_400_shape(): void
    {
        // Note: switch to hybrid mode with no cookie so CSRF passes and validation executes
        config(['headway.auth_mode' => 'hybrid']);

        $res = $this->postJson('/api/register', [
            'name' => 'A',
            'email' => 'not-an-email',
            'password' => 'short',
            'acceptTerms' => false,
        ]);

        $res->assertStatus(400)
            ->assertJson(['status' => false])
            ->assertJsonStructure(['status', 'message', 'error', 'errors' => ['email', 'password', 'acceptTerms']]);
    }

    public function test_form_request_authorization_and_price_tampering_guards(): void
    {
        $unverified = (object) ['id' => 1, 'role' => 'member', 'verified' => false, 'master_admin' => false];
        $verifiedMember = (object) ['id' => 2, 'role' => 'member', 'verified' => true, 'master_admin' => false];
        $masterAdmin = (object) ['id' => 3, 'role' => 'admin', 'verified' => true, 'master_admin' => true];

        $orderReq = new \App\Http\Requests\CreateOrderRequest();
        $orderReq->attributes->set('headway_user', $unverified);
        $this->assertFalse($orderReq->authorize());

        $orderReq->attributes->set('headway_user', $verifiedMember);
        $this->assertTrue($orderReq->authorize());

        // Ensure client-supplied pricing fields are never accepted by validation rules
        $orderRules = $orderReq->rules();
        $this->assertArrayNotHasKey('amount', $orderRules);
        $this->assertArrayNotHasKey('price', $orderRules);
        $this->assertArrayNotHasKey('discount', $orderRules);

        $promoReq = new \App\Http\Requests\Admin\StorePromoCodeRequest();
        $promoReq->attributes->set('headway_user', $verifiedMember);
        $this->assertFalse($promoReq->authorize(), 'StorePromoCodeRequest must reject non-master admin');

        $promoReq->attributes->set('headway_user', $masterAdmin);
        $this->assertTrue($promoReq->authorize(), 'StorePromoCodeRequest must allow verified master admin');
    }

    public function test_policies_prevent_idor_and_privilege_escalation(): void
    {
        $memberA = (object) ['id' => 10, 'role' => 'member', 'verified' => true, 'master_admin' => false];
        $memberB = (object) ['id' => 20, 'role' => 'member', 'verified' => true, 'master_admin' => false];
        $admin = (object) ['id' => 2, 'role' => 'admin', 'verified' => true, 'master_admin' => false];
        $otherAdmin = (object) ['id' => 3, 'role' => 'admin', 'verified' => true, 'master_admin' => false];
        $masterAdmin = (object) ['id' => 1, 'role' => 'admin', 'verified' => true, 'master_admin' => true];

        $orderA = (object) ['id' => 'ord-a', 'user_id' => 10];

        $orderPolicy = new \App\Policies\OrderPolicy();
        $this->assertTrue($orderPolicy->view($memberA, $orderA));
        $this->assertFalse($orderPolicy->view($memberB, $orderA));
        $this->assertFalse($orderPolicy->resume($memberB, $orderA));
        $this->assertFalse($orderPolicy->reconcile($memberB, $orderA));
        $this->assertTrue($orderPolicy->view($admin, $orderA));
        $this->assertTrue($orderPolicy->reconcile($admin, $orderA));

        $userPolicy = new \App\Policies\UserPolicy();
        $this->assertFalse($userPolicy->viewAny($memberA));
        $this->assertTrue($userPolicy->viewAny($admin));
        $this->assertTrue($userPolicy->manage($admin, $memberA));
        $this->assertFalse($userPolicy->manage($admin, $admin));
        $this->assertFalse($userPolicy->manage($admin, $otherAdmin));

        $promoPolicy = new \App\Policies\PromoCodePolicy();
        $this->assertFalse($promoPolicy->viewAny($memberA));
        $this->assertFalse($promoPolicy->create($admin));
        $this->assertTrue($promoPolicy->viewAny($masterAdmin));
        $this->assertTrue($promoPolicy->create($masterAdmin));
        $this->assertTrue($promoPolicy->toggle($masterAdmin));
        $this->assertTrue($promoPolicy->update($masterAdmin));
    }

    public function test_resources_enforce_strict_field_whitelists(): void
    {
        $book = (new \App\Http\Resources\BookResource([
            'id' => 1,
            'title' => 'Test',
            'subject' => 'Sub',
            'pages' => 10,
            'source' => 'secret/original.pdf',
            'storage_dir' => '001',
        ]))->resolve();
        $this->assertArrayNotHasKey('source', $book);
        $this->assertArrayNotHasKey('storage_dir', $book);

        $user = (new \App\Http\Resources\Admin\AdminUserResource([
            'id' => 1,
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'role' => 'admin',
            'password_hash' => '$2y$10$secret',
        ]))->resolve();
        $this->assertArrayNotHasKey('password_hash', $user);

        $code = (new \App\Http\Resources\Admin\PromoCodeResource((object) [
            'id' => 1,
            'label' => 'Offer',
            'code_hash' => 'sha256-secret',
            'code_hint' => 'HWD-••••1234',
        ]))->resolve();
        $this->assertArrayNotHasKey('code_hash', $code);
    }

    public function test_legacy_node_scrypt_password_verification(): void
    {
        $salt = bin2hex(random_bytes(32)); // 64-char hex string (exact Node.js format)
        $password = 'LegacyPass@123456';
        $proc = new \Symfony\Component\Process\Process([
            'node',
            '-e',
            'const c=require("node:crypto");const [p,s]=JSON.parse(process.argv[1]);c.scrypt(p,s,64,{N:32768,r:8,p:1,maxmem:64*1024*1024},(e,k)=>{if(e)process.exit(1);process.stdout.write(k.toString("hex"));});',
            json_encode([$password, $salt]),
        ]);
        $proc->run();
        if (! $proc->isSuccessful()) {
            $this->markTestSkipped('node binary not available in test environment');
        }

        $stored = $salt.':'.trim($proc->getOutput());
        $auth = new \App\Services\AuthService();

        $this->assertTrue($auth->verifyPassword($password, $stored));
        $this->assertFalse($auth->verifyPassword('WrongPassword@123', $stored));
    }
}
