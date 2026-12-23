<?php

namespace Tests\Feature\Payment;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Notifications\OptGatewayReconciliationAdminNotification;
use App\Services\OptGatewayReconciliationService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OptGatewayReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);

        config([
            'services.optgateway.key' => 'sk_test_dummy',
            'services.optgateway.api_key' => 'sk_test_dummy',
            'services.optgateway.webhook_secret' => 'whsec_test',
            'services.optgateway.base_url' => 'https://pay.optgateway.com',
            'services.optgateway.environment' => 'sandbox',
        ]);
    }

    private function createMemberWithWallet(float $balance = 10): array
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('user');

        $wallet = Wallet::create([
            'user_id' => $user->id,
            'balance' => $balance,
            'pending_balance' => 0,
            'total_withdrawn' => 0,
            'total_deposited' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        return [$user, $wallet];
    }

    private function createStalePendingDeposit(User $user, Wallet $wallet, string $reference, float $amount = 25): Transaction
    {
        $tx = Transaction::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'type' => 'deposit',
            'amount' => $amount,
            'fee' => 0,
            'net_amount' => $amount,
            'balance_before' => $wallet->balance,
            'balance_after' => $wallet->balance,
            'status' => 'pending',
            'reference' => $reference,
            'transaction_id' => 'cs_'.$reference,
            'provider' => 'optgateway',
            'description' => 'Dépôt OPT',
            'metadata' => [
                'provider' => 'optgateway',
                'currency' => 'USD',
            ],
        ]);

        // created_at n’est pas fillable : forcer un âge « stale » pour la récon.
        $tx->forceFill([
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ])->saveQuietly();

        return $tx->fresh();
    }

    public function test_dry_run_detects_paid_pending_without_crediting(): void
    {
        [$user, $wallet] = $this->createMemberWithWallet(10);
        $this->createStalePendingDeposit($user, $wallet, 'OG-RECON-1', 25);

        Http::fake([
            'pay.optgateway.com/*' => Http::response([
                'status' => 'succeeded',
                'amount' => '25.00',
                'currency' => 'USD',
                'reference' => 'OG-RECON-1',
            ], 200),
        ]);

        $report = app(OptGatewayReconciliationService::class)->run(
            apply: false,
            staleMinutes: 30,
            lookbackHours: 72,
        );

        $this->assertSame(1, $report['scanned']);
        $this->assertSame(1, $report['settled']);
        $this->assertSame('pending', Transaction::where('reference', 'OG-RECON-1')->value('status'));
        $this->assertEqualsWithDelta(10.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_apply_credits_paid_stale_pending_once(): void
    {
        [$user, $wallet] = $this->createMemberWithWallet(10);
        $this->createStalePendingDeposit($user, $wallet, 'OG-RECON-2', 25);

        Http::fake([
            'pay.optgateway.com/*' => Http::response([
                'status' => 'succeeded',
                'amount' => '25.00',
                'currency' => 'USD',
                'reference' => 'OG-RECON-2',
            ], 200),
        ]);

        $service = app(OptGatewayReconciliationService::class);
        $report = $service->run(apply: true, staleMinutes: 30, lookbackHours: 72);

        $this->assertSame(1, $report['settled']);
        $this->assertSame('completed', Transaction::where('reference', 'OG-RECON-2')->value('status'));
        $this->assertEqualsWithDelta(35.0, (float) $wallet->fresh()->balance, 0.01);

        $again = $service->run(apply: true, staleMinutes: 30, lookbackHours: 72);
        $this->assertSame(0, $again['scanned']);
        $this->assertEqualsWithDelta(35.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_apply_marks_expired_gateway_as_failed(): void
    {
        [$user, $wallet] = $this->createMemberWithWallet(10);
        $this->createStalePendingDeposit($user, $wallet, 'OG-RECON-3', 12);

        Http::fake([
            'pay.optgateway.com/*' => Http::response([
                'status' => 'expired',
                'reference' => 'OG-RECON-3',
            ], 200),
        ]);

        $report = app(OptGatewayReconciliationService::class)->run(
            apply: true,
            staleMinutes: 30,
            lookbackHours: 72,
        );

        $this->assertSame(1, $report['failed']);
        $this->assertSame('failed', Transaction::where('reference', 'OG-RECON-3')->value('status'));
        $this->assertEqualsWithDelta(10.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_detects_pending_balance_mismatch_and_notifies_admins(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        [$user, $wallet] = $this->createMemberWithWallet(50);
        $wallet->update(['pending_balance' => 40]);

        Withdrawal::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'amount' => 10,
            'fee' => 0,
            'net_amount' => 10,
            'method' => 'mobile_money',
            'status' => 'pending',
        ]);

        $service = app(OptGatewayReconciliationService::class);
        $report = $service->run(apply: false, staleMinutes: 30, lookbackHours: 72);

        $codes = collect($report['anomalies'])->pluck('code');
        $this->assertTrue($codes->contains('pending_balance_mismatch'));

        $service->notifyAdminsIfNeeded($report);

        Notification::assertSentTo($admin, OptGatewayReconciliationAdminNotification::class);
    }

    public function test_artisan_command_dry_run(): void
    {
        [$user, $wallet] = $this->createMemberWithWallet(10);
        $this->createStalePendingDeposit($user, $wallet, 'OG-RECON-CMD', 5);

        Http::fake([
            'pay.optgateway.com/*' => Http::response([
                'status' => 'open',
                'reference' => 'OG-RECON-CMD',
            ], 200),
        ]);

        $this->artisan('payments:reconcile-opt --dry-run')
            ->assertSuccessful();

        $this->assertSame('pending', Transaction::where('reference', 'OG-RECON-CMD')->value('status'));
    }

    public function test_apply_revives_cancelled_deposit_when_gateway_paid(): void
    {
        [$user, $wallet] = $this->createMemberWithWallet(10);
        $tx = $this->createStalePendingDeposit($user, $wallet, 'OG-RECON-CANCEL', 25);
        $tx->update(['status' => 'cancelled']);

        Http::fake([
            'pay.optgateway.com/*' => Http::response([
                'status' => 'succeeded',
                'amount' => '25.00',
                'currency' => 'USD',
                'reference' => 'OG-RECON-CANCEL',
            ], 200),
        ]);

        $report = app(OptGatewayReconciliationService::class)->run(
            apply: true,
            staleMinutes: 30,
            lookbackHours: 72,
        );

        $this->assertSame(1, $report['settled']);
        $this->assertSame('completed', Transaction::where('reference', 'OG-RECON-CANCEL')->value('status'));
        $this->assertEqualsWithDelta(35.0, (float) $wallet->fresh()->balance, 0.01);
    }

    public function test_approved_withdrawal_counts_in_pending_balance(): void
    {
        [$user, $wallet] = $this->createMemberWithWallet(50);
        $wallet->update(['pending_balance' => 20]);

        Withdrawal::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'amount' => 20,
            'fee' => 0,
            'net_amount' => 20,
            'method' => 'mobile_money',
            'status' => 'approved',
        ]);

        $report = app(OptGatewayReconciliationService::class)->run(
            apply: false,
            staleMinutes: 30,
            lookbackHours: 72,
        );

        $codes = collect($report['anomalies'])->pluck('code');
        $this->assertFalse($codes->contains('pending_balance_mismatch'));
    }
}
