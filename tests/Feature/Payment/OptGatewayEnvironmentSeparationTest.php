<?php

namespace Tests\Feature\Payment;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\OptGatewayService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OptGatewayEnvironmentSeparationTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_test_optgateway_secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);

        config([
            'services.optgateway.key' => 'sk_test_dummy',
            'services.optgateway.api_key' => 'sk_test_dummy',
            'services.optgateway.webhook_secret' => self::WEBHOOK_SECRET,
            'services.optgateway.base_url' => 'https://pay.optgateway.com',
            'services.optgateway.environment' => 'sandbox',
        ]);
    }

    public function test_local_rejects_live_api_key(): void
    {
        config([
            'services.optgateway.key' => 'sk_live_should_not_run_locally',
            'services.optgateway.api_key' => 'sk_live_should_not_run_locally',
            'services.optgateway.environment' => 'sandbox',
        ]);

        $this->assertFalse(app(OptGatewayService::class)->isConfigured());

        Http::fake();
        $owner = $this->createMemberWithWallet();

        $result = app(OptGatewayService::class)->initiatePayment($owner, 10, [
            'phone' => '243970000111',
            'channel' => 'mobile_money',
        ]);

        $this->assertFalse($result['success'] ?? true);
        Http::assertNothingSent();
        $this->assertSame(0, Transaction::query()->count());
    }

    public function test_local_rejects_live_environment_flag(): void
    {
        config(['services.optgateway.environment' => 'live']);

        $this->assertFalse(app(OptGatewayService::class)->isConfigured());
    }

    public function test_production_rejects_test_api_key(): void
    {
        $this->app['env'] = 'production';
        config([
            'services.optgateway.key' => 'sk_test_dummy',
            'services.optgateway.api_key' => 'sk_test_dummy',
            'services.optgateway.environment' => 'live',
        ]);

        $this->assertFalse(app(OptGatewayService::class)->isConfigured());
    }

    public function test_production_accepts_live_key_and_env(): void
    {
        $this->app['env'] = 'production';
        config([
            'services.optgateway.key' => 'sk_live_dummy',
            'services.optgateway.api_key' => 'sk_live_dummy',
            'services.optgateway.environment' => 'live',
        ]);

        $this->assertTrue(app(OptGatewayService::class)->isConfigured());
    }

    public function test_production_ignores_sandbox_webhook_with_200_and_does_not_credit(): void
    {
        $this->app['env'] = 'production';
        config([
            'services.optgateway.key' => 'sk_live_dummy',
            'services.optgateway.api_key' => 'sk_live_dummy',
            'services.optgateway.environment' => 'live',
        ]);

        $owner = $this->createMemberWithWallet();
        $this->createPendingDeposit($owner, 'OG-LOCAL-TEST-1');

        $this->signedOptGatewayCall([
            'id' => 'evt_sandbox_on_live',
            'type' => 'checkout.session.completed',
            'data' => [
                'id' => 'cs_test_wAd7BbAoV7VqgVn3uN26SSUVm5t_c8C6',
                'reference' => 'OG-LOCAL-TEST-1',
                'amount' => '1.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'ignored');

        $this->assertSame('pending', Transaction::where('reference', 'OG-LOCAL-TEST-1')->value('status'));
        $this->assertEqualsWithDelta(10.0, (float) Wallet::where('user_id', $owner->id)->value('balance'), 0.01);
    }

    public function test_production_missing_sandbox_reference_acks_200_instead_of_404(): void
    {
        $this->app['env'] = 'production';
        config([
            'services.optgateway.key' => 'sk_live_dummy',
            'services.optgateway.api_key' => 'sk_live_dummy',
            'services.optgateway.environment' => 'live',
        ]);

        $this->signedOptGatewayCall([
            'id' => 'evt_unknown_sandbox',
            'type' => 'payment.succeeded',
            'livemode' => false,
            'data' => [
                'id' => 'cs_test_unknown',
                'reference' => 'OG-HTJ6TAHMNMPA',
                'amount' => '1.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('status', 'ignored');
    }

    public function test_production_payment_succeeded_mode_test_acks_200_without_session_id(): void
    {
        $this->app['env'] = 'production';
        config([
            'services.optgateway.key' => 'sk_live_dummy',
            'services.optgateway.api_key' => 'sk_live_dummy',
            'services.optgateway.environment' => 'live',
        ]);

        $this->signedOptGatewayCall([
            'id' => 'evt_payment_mode_test',
            'type' => 'payment.succeeded',
            'data' => [
                'id' => 'pay_test_unknown',
                'object' => 'payment',
                'mode' => 'test',
                'reference' => 'OG-HTJ6TAHMNMPA',
                'amount' => '1.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'ignored');
    }

    public function test_production_live_payment_still_credits_when_reference_exists(): void
    {
        $this->app['env'] = 'production';
        config([
            'services.optgateway.key' => 'sk_live_dummy',
            'services.optgateway.api_key' => 'sk_live_dummy',
            'services.optgateway.environment' => 'live',
        ]);

        $owner = $this->createMemberWithWallet();
        $this->createPendingDeposit($owner, 'OG-LIVE-OK');

        $this->signedOptGatewayCall([
            'id' => 'evt_live_ok',
            'type' => 'payment.succeeded',
            'data' => [
                'id' => 'pay_live_ok',
                'object' => 'payment',
                'mode' => 'live',
                'reference' => 'OG-LIVE-OK',
                'amount' => '25.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('already_processed', false);

        $this->assertSame('completed', Transaction::where('reference', 'OG-LIVE-OK')->value('status'));
        $this->assertEqualsWithDelta(35.0, (float) Wallet::where('user_id', $owner->id)->value('balance'), 0.01);
    }

    public function test_local_ignores_live_webhook_and_does_not_credit(): void
    {
        $owner = $this->createMemberWithWallet();
        $this->createPendingDeposit($owner, 'OG-LIVE-ON-LOCAL');

        $this->signedOptGatewayCall([
            'id' => 'evt_live_on_local',
            'type' => 'payment.succeeded',
            'livemode' => true,
            'data' => [
                'id' => 'cs_live_should_not_credit_local',
                'reference' => 'OG-LIVE-ON-LOCAL',
                'amount' => '25.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('status', 'ignored');

        $this->assertSame('pending', Transaction::where('reference', 'OG-LIVE-ON-LOCAL')->value('status'));
        $this->assertEqualsWithDelta(10.0, (float) Wallet::where('user_id', $owner->id)->value('balance'), 0.01);
    }

    public function test_local_still_credits_sandbox_webhook(): void
    {
        $owner = $this->createMemberWithWallet();
        $this->createPendingDeposit($owner, 'OG-SANDBOX-OK');

        $this->signedOptGatewayCall([
            'id' => 'evt_sandbox_ok',
            'type' => 'checkout.session.completed',
            'data' => [
                'id' => 'cs_test_ok',
                'reference' => 'OG-SANDBOX-OK',
                'amount' => '25.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('already_processed', false);

        $this->assertSame('completed', Transaction::where('reference', 'OG-SANDBOX-OK')->value('status'));
        $this->assertEqualsWithDelta(35.0, (float) Wallet::where('user_id', $owner->id)->value('balance'), 0.01);
    }

    private function createMemberWithWallet(): User
    {
        $user = User::factory()->create([
            'is_active' => true,
            'phone' => 'member-'.Str::random(8),
        ]);

        Wallet::create([
            'user_id' => $user->id,
            'balance' => 10,
            'pending_balance' => 0,
            'total_withdrawn' => 0,
            'total_deposited' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        return $user;
    }

    private function createPendingDeposit(User $user, string $reference): Transaction
    {
        $wallet = Wallet::where('user_id', $user->id)->firstOrFail();

        return Transaction::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'type' => 'deposit',
            'amount' => str_contains($reference, 'LOCAL') ? 1 : 25,
            'fee' => 0,
            'net_amount' => str_contains($reference, 'LOCAL') ? 1 : 25,
            'balance_before' => 10,
            'balance_after' => 10,
            'status' => 'pending',
            'reference' => $reference,
            'provider' => 'optgateway',
            'metadata' => ['currency' => 'USD'],
        ]);
    }

    private function signedOptGatewayCall(array $payload): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $t = time();
        $sig = 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, self::WEBHOOK_SECRET);

        return $this->call(
            'POST',
            route('webhook.optgateway'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_OPTGATEWAY_SIGNATURE' => $sig,
            ],
            $body
        );
    }
}
