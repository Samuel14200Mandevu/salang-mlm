<?php

namespace Tests\Feature\Payment;

use App\Models\Order;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\OptGatewayService;
use App\Services\PaymentService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PaymentSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_test_optgateway_secret';

    private const LEGACY_SECRET = 'test_payment_webhook_secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Queue::fake();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        config([
            'services.optgateway.key' => 'sk_test_dummy',
            'services.optgateway.api_key' => 'sk_test_dummy',
            'services.optgateway.webhook_secret' => self::WEBHOOK_SECRET,
            'services.optgateway.base_url' => 'https://pay.optgateway.com',
            'services.optgateway.environment' => 'sandbox',
            'services.webhooks.payment.secret' => self::LEGACY_SECRET,
        ]);
    }

    private function createMember(): User
    {
        return User::factory()->create([
            'is_active' => true,
            'phone' => 'member-'.Str::random(8),
        ]);
    }

    /**
     * @return array{0: User, 1: Wallet, 2: Transaction}
     */
    private function createPendingDeposit(
        User $user,
        float $amount = 25.0,
        string $reference = 'OG-SEC-REF-1',
        ?int $orderId = null
    ): array {
        $wallet = Wallet::create([
            'user_id' => $user->id,
            'balance' => 10,
            'pending_balance' => 0,
            'total_withdrawn' => 0,
            'total_deposited' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $tx = Transaction::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'order_id' => $orderId,
            'type' => $orderId ? 'payment' : 'deposit',
            'amount' => $amount,
            'fee' => 0,
            'net_amount' => $amount,
            'balance_before' => 10,
            'balance_after' => 10,
            'status' => 'pending',
            'reference' => $reference,
            'provider' => 'optgateway',
            'metadata' => [
                'currency' => 'USD',
                'order_id' => $orderId,
            ],
        ]);

        return [$user, $wallet, $tx];
    }

    private function optGatewaySignature(string $body, ?int $timestamp = null): string
    {
        $t = $timestamp ?? time();
        $v1 = hash_hmac('sha256', $t.'.'.$body, self::WEBHOOK_SECRET);

        return 't='.$t.',v1='.$v1;
    }

    private function signedOptGatewayCall(array $payload, ?string $signature = null): \Illuminate\Testing\TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $sig = $signature ?? $this->optGatewaySignature($body);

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

    private function signedLegacyPaymentCall(array $payload, ?string $signature = null): \Illuminate\Testing\TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $sig = $signature ?? hash_hmac('sha256', $body, self::LEGACY_SECRET);

        return $this->call(
            'POST',
            route('webhook.payment'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
            ],
            $body
        );
    }

    public function test_payment_status_forbidden_for_other_user(): void
    {
        $owner = $this->createMember();
        $intruder = $this->createMember();
        [, , $tx] = $this->createPendingDeposit($owner, 40, 'OG-OWN-STATUS-1');

        $this->actingAs($intruder)
            ->getJson(route('payment.status', $tx->reference))
            ->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_payment_status_ok_for_owner(): void
    {
        $owner = $this->createMember();
        [, , $tx] = $this->createPendingDeposit($owner, 40, 'OG-OWN-STATUS-2');

        Http::fake([
            'pay.optgateway.com/*' => Http::response([
                'id' => 'cs_test_x',
                'status' => 'open',
                'amount' => '40.00',
                'currency' => 'USD',
                'reference' => $tx->reference,
            ], 200),
        ]);

        $this->actingAs($owner)
            ->getJson(route('payment.status', $tx->reference))
            ->assertOk()
            ->assertJsonPath('reference', $tx->reference)
            ->assertJsonPath('local_status', 'pending');
    }

    public function test_optgateway_webhook_rejects_missing_signature(): void
    {
        $payload = json_encode([
            'id' => 'evt_1',
            'type' => 'checkout.session.completed',
            'data' => ['reference' => 'OG-MISS', 'amount' => '25.00', 'currency' => 'USD'],
        ], JSON_THROW_ON_ERROR);

        $this->call(
            'POST',
            route('webhook.optgateway'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            $payload
        )->assertStatus(401);
    }

    public function test_optgateway_webhook_rejects_invalid_signature(): void
    {
        $owner = $this->createMember();
        $this->createPendingDeposit($owner, 25, 'OG-BAD-SIG');

        $this->signedOptGatewayCall([
            'id' => 'evt_bad',
            'type' => 'checkout.session.completed',
            'data' => [
                'reference' => 'OG-BAD-SIG',
                'amount' => '25.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ], 't='.time().',v1=deadbeef')->assertStatus(401);

        $this->assertSame('pending', Transaction::where('reference', 'OG-BAD-SIG')->value('status'));
    }

    public function test_optgateway_webhook_ping_acks_without_reference(): void
    {
        $this->signedOptGatewayCall([
            'id' => 'evt_AiI-PAlK_3xCCKth',
            'type' => 'ping',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'ignored');
    }

    public function test_optgateway_webhook_payment_event_requires_reference(): void
    {
        $this->signedOptGatewayCall([
            'id' => 'evt_no_ref',
            'type' => 'checkout.session.completed',
            'data' => [
                'amount' => '25.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])
            ->assertStatus(400)
            ->assertJsonPath('success', false);
    }

    public function test_optgateway_webhook_idempotent_no_double_credit(): void
    {
        $owner = $this->createMember();
        [, $wallet] = $this->createPendingDeposit($owner, 25, 'OG-IDEM-1');

        $payload = [
            'id' => 'evt_idem_1',
            'type' => 'checkout.session.completed',
            'data' => [
                'reference' => 'OG-IDEM-1',
                'amount' => '25.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ];

        $this->signedOptGatewayCall($payload)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('already_processed', false);

        $wallet->refresh();
        $this->assertEqualsWithDelta(35.0, (float) $wallet->balance, 0.01);

        $this->signedOptGatewayCall($payload)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('already_processed', true);

        $wallet->refresh();
        $this->assertEqualsWithDelta(35.0, (float) $wallet->balance, 0.01);
    }

    public function test_optgateway_webhook_credits_after_member_cancel(): void
    {
        $owner = $this->createMember();
        [, $wallet, $tx] = $this->createPendingDeposit($owner, 25, 'OG-REVIVE-1');

        $this->actingAs($owner)
            ->post(route('wallet.deposits.cancel', $tx))
            ->assertRedirect(route('wallet.index'));

        $this->assertSame('cancelled', $tx->fresh()->status);
        $this->assertEqualsWithDelta(10.0, (float) $wallet->fresh()->balance, 0.01);

        $this->signedOptGatewayCall([
            'id' => 'evt_revive_1',
            'type' => 'payment.succeeded',
            'data' => [
                'reference' => 'OG-REVIVE-1',
                'amount' => '25.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('already_processed', false);

        $fresh = $tx->fresh();
        $this->assertSame('completed', $fresh->status);
        $this->assertSame('cancelled', data_get($fresh->metadata, 'revived_from'));
        $this->assertNull(data_get($fresh->metadata, 'hidden_by_member'));
        $this->assertEqualsWithDelta(35.0, (float) $wallet->fresh()->balance, 0.01);

        // 2ᵉ webhook : toujours pas de double crédit.
        $this->signedOptGatewayCall([
            'id' => 'evt_revive_1b',
            'type' => 'payment.succeeded',
            'data' => [
                'reference' => 'OG-REVIVE-1',
                'amount' => '25.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('already_processed', true);

        $this->assertEqualsWithDelta(35.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_optgateway_webhook_credits_after_failed_then_success(): void
    {
        $owner = $this->createMember();
        [, $wallet, $tx] = $this->createPendingDeposit($owner, 15, 'OG-REVIVE-FAIL');
        $tx->update(['status' => 'failed']);

        $this->signedOptGatewayCall([
            'id' => 'evt_revive_fail',
            'type' => 'checkout.session.completed',
            'data' => [
                'reference' => 'OG-REVIVE-FAIL',
                'amount' => '15.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('completed', $tx->fresh()->status);
        $this->assertSame('failed', data_get($tx->fresh()->metadata, 'revived_from'));
        $this->assertEqualsWithDelta(25.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_optgateway_webhook_rejects_amount_mismatch(): void
    {
        $owner = $this->createMember();
        $this->createPendingDeposit($owner, 25, 'OG-AMT-1');

        $this->signedOptGatewayCall([
            'id' => 'evt_amt',
            'type' => 'payment.succeeded',
            'data' => [
                'reference' => 'OG-AMT-1',
                'amount' => '999.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])->assertStatus(422);

        $this->assertSame('pending', Transaction::where('reference', 'OG-AMT-1')->value('status'));
        $this->assertEqualsWithDelta(10.0, (float) Wallet::where('user_id', $owner->id)->value('balance'), 0.01);
    }

    public function test_order_payment_settles_without_wallet_credit(): void
    {
        $owner = $this->createMember();
        $order = Order::query()->create([
            'user_id' => $owner->id,
            'order_number' => 'ORD-OG-'.Str::upper(Str::random(5)),
            'subtotal' => 40,
            'total' => 40,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]);

        [, $wallet] = $this->createPendingDeposit($owner, 40, 'OG-ORDER-1', $order->id);

        $this->signedOptGatewayCall([
            'id' => 'evt_order',
            'type' => 'checkout.session.completed',
            'data' => [
                'reference' => 'OG-ORDER-1',
                'amount' => '40.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertEqualsWithDelta(10.0, (float) $wallet->fresh()->balance, 0.01);
        $this->assertSame('completed', $order->fresh()->payment_status);
        $this->assertSame('payment', Transaction::where('reference', 'OG-ORDER-1')->value('type'));
    }

    public function test_initiate_payment_uses_optgateway_not_flexpay(): void
    {
        $owner = $this->createMember();
        Wallet::create([
            'user_id' => $owner->id,
            'balance' => 0,
            'pending_balance' => 0,
            'total_withdrawn' => 0,
            'total_deposited' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        Http::fake([
            'pay.optgateway.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_abc',
                'url' => 'https://pay.optgateway.com/pay/cs_test_abc',
                'status' => 'open',
                'amount' => '15.00',
                'currency' => 'USD',
                'reference' => 'ignored-by-client',
            ], 200),
        ]);

        $result = app(PaymentService::class)->processMobileMoneyPayment(
            $owner->id,
            15,
            'mobile_money',
            '243970000111'
        );

        $this->assertTrue($result['success'] ?? false);
        $this->assertNotEmpty($result['checkout_url'] ?? null);
        $this->assertSame('optgateway', Transaction::latest('id')->value('provider'));

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/v1/checkout/sessions')
                && ($request['methods'] ?? null) === ['mobile_money'];
        });
    }

    public function test_optgateway_channels_map_methods_and_phone_rules(): void
    {
        $owner = $this->createMember();
        Wallet::create([
            'user_id' => $owner->id,
            'balance' => 0,
            'pending_balance' => 0,
            'total_withdrawn' => 0,
            'total_deposited' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        Http::fake(function ($request) {
            $methods = $request['methods'] ?? [];
            $method = is_array($methods) ? ($methods[0] ?? 'unknown') : 'unknown';
            $id = 'cs_test_'.$method.'_'.uniqid();

            return Http::response([
                'id' => $id,
                'url' => 'https://pay.optgateway.com/pay/'.$id,
                'status' => 'open',
                'amount' => '10.00',
                'currency' => 'USD',
            ], 200);
        });

        $payment = app(PaymentService::class);

        $card = $payment->processMobileMoneyPayment($owner->id, 2, 'card', null);
        $this->assertTrue($card['success'] ?? false);

        $illico = $payment->processMobileMoneyPayment($owner->id, 5, 'illicocash', '243850000222');
        $this->assertTrue($illico['success'] ?? false);

        $pepele = $payment->processMobileMoneyPayment($owner->id, 3, 'pepele', '');
        $this->assertTrue($pepele['success'] ?? false);

        $afrimoney = $payment->processMobileMoneyPayment($owner->id, 4, 'afrimoney', '243900000333');
        $this->assertTrue($afrimoney['success'] ?? false);

        Http::assertSent(function ($request) {
            $payload = $request->data();

            return str_contains($request->url(), '/v1/checkout/sessions')
                && ($payload['methods'] ?? null) === ['card']
                && ! isset($payload['customer']);
        });

        Http::assertSent(function ($request) {
            $payload = $request->data();

            return str_contains($request->url(), '/v1/checkout/sessions')
                && ($payload['methods'] ?? null) === ['illicocash']
                && ($payload['customer']['phone'] ?? null) === '+243850000222';
        });

        Http::assertSent(function ($request) {
            $payload = $request->data();

            return str_contains($request->url(), '/v1/checkout/sessions')
                && ($payload['methods'] ?? null) === ['pepele']
                && ! isset($payload['customer']);
        });

        Http::assertSent(function ($request) {
            $payload = $request->data();

            return str_contains($request->url(), '/v1/checkout/sessions')
                && ($payload['methods'] ?? null) === ['mobile_money']
                && ($payload['customer']['phone'] ?? null) === '+243900000333';
        });

        $unknown = $payment->processMobileMoneyPayment($owner->id, 5, 'western_union', '243850000222');
        $this->assertFalse($unknown['success'] ?? true);
        $this->assertStringContainsString('non supporté', (string) ($unknown['error'] ?? ''));

        $cardTooLow = $payment->processMobileMoneyPayment($owner->id, 1, 'card', null);
        $this->assertFalse($cardTooLow['success'] ?? true);
    }

    public function test_flexpay_webhook_is_gone(): void
    {
        $this->postJson(route('webhook.flexpay'), ['reference' => 'x'])
            ->assertStatus(410);
    }

    public function test_member_can_cancel_own_pending_deposit(): void
    {
        $owner = $this->createMember();
        [, $wallet, $tx] = $this->createPendingDeposit($owner, 12, 'OG-CANCEL-1');
        $balanceBefore = (float) $wallet->balance;

        $this->actingAs($owner)
            ->post(route('wallet.deposits.cancel', $tx))
            ->assertRedirect(route('wallet.index'));

        $this->assertSame('cancelled', $tx->fresh()->status);
        $this->assertEqualsWithDelta($balanceBefore, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_member_cannot_cancel_another_users_pending_deposit(): void
    {
        $owner = $this->createMember();
        $intruder = $this->createMember();
        [, , $tx] = $this->createPendingDeposit($owner, 12, 'OG-CANCEL-2');

        $this->actingAs($intruder)
            ->from(route('wallet.index'))
            ->post(route('wallet.deposits.cancel', $tx))
            ->assertRedirect(route('wallet.index'));

        $this->assertSame('pending', $tx->fresh()->status);
    }

    public function test_member_can_hide_completed_deposit_from_history(): void
    {
        $owner = $this->createMember();
        [, $wallet, $tx] = $this->createPendingDeposit($owner, 12, 'OG-CANCEL-3');
        $tx->update(['status' => 'completed']);
        $balanceBefore = (float) $wallet->balance;

        $this->actingAs($owner)
            ->post(route('wallet.deposits.cancel', $tx))
            ->assertRedirect(route('wallet.index'));

        $fresh = $tx->fresh();
        $this->assertSame('completed', $fresh->status);
        $this->assertTrue((bool) data_get($fresh->metadata, 'hidden_by_member'));
        $this->assertEqualsWithDelta($balanceBefore, (float) $wallet->fresh()->balance, 0.01);
        $this->assertDatabaseHas('member_trash_items', [
            'user_id' => $owner->id,
            'item_type' => 'deposit',
            'action' => 'hidden',
            'reference' => 'OG-CANCEL-3',
        ]);
    }

    public function test_member_can_hide_failed_deposit_from_history(): void
    {
        $owner = $this->createMember();
        [, $wallet, $tx] = $this->createPendingDeposit($owner, 1, 'OG-HIDE-FAIL');
        $tx->update(['status' => 'failed']);
        $balanceBefore = (float) $wallet->balance;

        $this->actingAs($owner)
            ->post(route('wallet.deposits.cancel', $tx))
            ->assertRedirect(route('wallet.index'));

        $fresh = $tx->fresh();
        $this->assertSame('failed', $fresh->status);
        $this->assertTrue((bool) data_get($fresh->metadata, 'hidden_by_member'));
        $this->assertEqualsWithDelta($balanceBefore, (float) $wallet->fresh()->balance, 0.01);

        $visibleIds = Transaction::query()
            ->where('user_id', $owner->id)
            ->where('type', 'deposit')
            ->visibleToMember()
            ->pluck('id');

        $this->assertFalse($visibleIds->contains($tx->id));
    }

    public function test_confirm_mobile_payment_blocked_without_gateway_proof(): void
    {
        $owner = $this->createMember();
        $this->createPendingDeposit($owner, 25, 'OG-CONFIRM-1');

        Http::fake([
            'pay.optgateway.com/*' => Http::response(['status' => 'open'], 200),
        ]);

        $result = app(PaymentService::class)->confirmMobilePayment('OG-CONFIRM-1', 'optgateway', [
            'actor' => $owner,
            'force_admin' => false,
        ]);

        $this->assertFalse($result['success'] ?? true);
        $this->assertSame('pending', Transaction::where('reference', 'OG-CONFIRM-1')->value('status'));
    }

    public function test_complete_payment_never_credits_wallet(): void
    {
        $owner = $this->createMember();
        $wallet = Wallet::create([
            'user_id' => $owner->id,
            'balance' => 5,
            'pending_balance' => 0,
            'total_withdrawn' => 0,
            'total_deposited' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $result = app(PaymentService::class)->completePayment($owner->id, 100, 'mobile_money');

        $this->assertFalse($result['success'] ?? true);
        $this->assertEqualsWithDelta(5.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_legacy_webhook_still_requires_signature(): void
    {
        $this->signedLegacyPaymentCall([
            'transaction_id' => 'LEGACY-1',
            'amount' => 10,
            'status' => 'completed',
            'payment_method' => 'mobile_money',
            'currency' => 'USD',
        ], 'bad')->assertStatus(401);
    }

    public function test_optgateway_signature_helper_accepts_valid_header(): void
    {
        $body = '{"type":"payment.succeeded"}';
        $request = \Illuminate\Http\Request::create('/webhook/optgateway', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_OPTGATEWAY_SIGNATURE' => $this->optGatewaySignature($body),
        ], $body);

        $this->assertTrue(app(OptGatewayService::class)->verifyWebhookSignature($request));
    }

    public function test_optgateway_webhook_success_requires_amount_and_currency(): void
    {
        $owner = $this->createMember();
        [, $wallet] = $this->createPendingDeposit($owner, 25, 'OG-NO-AMT');

        $this->signedOptGatewayCall([
            'id' => 'evt_no_amt',
            'type' => 'checkout.session.completed',
            'data' => [
                'reference' => 'OG-NO-AMT',
                'status' => 'succeeded',
            ],
        ])->assertStatus(422);

        $this->assertSame('pending', Transaction::where('reference', 'OG-NO-AMT')->value('status'));
        $this->assertEqualsWithDelta(10.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_optgateway_refund_reverses_completed_deposit(): void
    {
        $owner = $this->createMember();
        [, $wallet, $tx] = $this->createPendingDeposit($owner, 25, 'OG-REFUND-1');

        $this->signedOptGatewayCall([
            'id' => 'evt_pay_refund_src',
            'type' => 'checkout.session.completed',
            'data' => [
                'reference' => 'OG-REFUND-1',
                'amount' => '25.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])->assertOk();

        $this->assertEqualsWithDelta(35.0, (float) $wallet->fresh()->balance, 0.01);

        $this->signedOptGatewayCall([
            'id' => 'evt_refund_1',
            'type' => 'payment.refunded',
            'data' => [
                'reference' => 'OG-REFUND-1',
                'amount' => '25.00',
                'currency' => 'USD',
                'status' => 'refunded',
            ],
        ])->assertOk()->assertJsonPath('status', 'refunded');

        $this->assertSame('refunded', $tx->fresh()->status);
        $this->assertEqualsWithDelta(10.0, (float) $wallet->fresh()->balance, 0.01);

        $this->signedOptGatewayCall([
            'id' => 'evt_refund_1b',
            'type' => 'payment.refunded',
            'data' => [
                'reference' => 'OG-REFUND-1',
                'status' => 'refunded',
            ],
        ])->assertOk()->assertJsonPath('already_processed', true);

        $this->assertEqualsWithDelta(10.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_optgateway_payout_webhook_never_credits_deposit(): void
    {
        $owner = $this->createMember();
        [, $wallet] = $this->createPendingDeposit($owner, 25, 'OG-PAYOUT-1');

        $this->signedOptGatewayCall([
            'id' => 'evt_payout_1',
            'type' => 'payout.succeeded',
            'data' => [
                'reference' => 'OG-PAYOUT-1',
                'amount' => '25.00',
                'currency' => 'USD',
                'status' => 'succeeded',
            ],
        ])->assertOk()->assertJsonPath('status', 'ignored');

        $this->assertSame('pending', Transaction::where('reference', 'OG-PAYOUT-1')->value('status'));
        $this->assertEqualsWithDelta(10.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_success_event_wins_over_conflicting_failure_status(): void
    {
        $owner = $this->createMember();
        [, $wallet] = $this->createPendingDeposit($owner, 25, 'OG-CONFLICT-1');

        $this->signedOptGatewayCall([
            'id' => 'evt_conflict_1',
            'type' => 'payment.succeeded',
            'data' => [
                'reference' => 'OG-CONFLICT-1',
                'amount' => '25.00',
                'currency' => 'USD',
                'status' => 'failed',
            ],
        ])->assertOk()->assertJsonPath('status', 'completed');

        $this->assertSame('completed', Transaction::where('reference', 'OG-CONFLICT-1')->value('status'));
        $this->assertEqualsWithDelta(35.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_payment_return_settles_when_gateway_paid(): void
    {
        $owner = $this->createMember();
        [, $wallet, $tx] = $this->createPendingDeposit($owner, 25, 'OG-RETURN-1');
        $tx->update(['transaction_id' => 'cs_return_1']);

        Http::fake([
            'pay.optgateway.com/*' => Http::response([
                'id' => 'cs_return_1',
                'status' => 'succeeded',
                'amount' => '25.00',
                'currency' => 'USD',
                'reference' => 'OG-RETURN-1',
            ], 200),
        ]);

        $this->actingAs($owner)
            ->get(route('payment.success', ['reference' => 'OG-RETURN-1']))
            ->assertOk()
            ->assertSee('Paiement confirmé', false);

        $this->assertSame('completed', $tx->fresh()->status);
        $this->assertEqualsWithDelta(35.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_payment_cancel_return_settles_when_gateway_paid(): void
    {
        $owner = $this->createMember();
        [, $wallet, $tx] = $this->createPendingDeposit($owner, 25, 'OG-CANCEL-PAID');
        $tx->update(['transaction_id' => 'cs_cancel_paid']);

        Http::fake([
            'pay.optgateway.com/*' => Http::response([
                'id' => 'cs_cancel_paid',
                'status' => 'succeeded',
                'amount' => '25.00',
                'currency' => 'USD',
                'reference' => 'OG-CANCEL-PAID',
            ], 200),
        ]);

        $this->actingAs($owner)
            ->get(route('payment.cancel', ['reference' => 'OG-CANCEL-PAID']))
            ->assertRedirect(route('payment.success', ['reference' => 'OG-CANCEL-PAID']));

        $this->assertSame('completed', $tx->fresh()->status);
        $this->assertEqualsWithDelta(35.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_initiate_payment_return_url_includes_reference(): void
    {
        $owner = $this->createMember();
        Wallet::create([
            'user_id' => $owner->id,
            'balance' => 0,
            'pending_balance' => 0,
            'total_withdrawn' => 0,
            'total_deposited' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        Http::fake([
            'pay.optgateway.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_return_url',
                'url' => 'https://pay.optgateway.com/pay/cs_return_url',
                'status' => 'open',
            ], 200),
        ]);

        $result = app(PaymentService::class)->processMobileMoneyPayment(
            $owner->id,
            15,
            'mpesa',
            '243810000111'
        );

        $this->assertTrue($result['success'] ?? false);
        $reference = (string) ($result['reference'] ?? '');
        $this->assertNotSame('', $reference);

        Http::assertSent(function ($request) use ($reference) {
            $returnUrl = (string) ($request['return_url'] ?? '');
            $cancelUrl = (string) ($request['cancel_url'] ?? '');

            return str_contains($request->url(), '/v1/checkout/sessions')
                && str_contains($returnUrl, 'reference='.$reference)
                && str_contains($cancelUrl, 'reference='.$reference);
        });
    }
}
