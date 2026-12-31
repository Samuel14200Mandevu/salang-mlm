<?php

namespace Tests\Feature\MLM;

use App\Models\Commission;
use App\Models\CommissionPeriod;
use App\Models\Order;
use App\Models\Package;
use App\Models\PVHistory;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\CommissionPaidNotification;
use App\Services\MLM\CommissionDistributor;
use App\Support\MlmPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CommissionCalculationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function currentPeriod(): CommissionPeriod
    {
        return CommissionPeriod::create([
            'period' => MlmPeriod::current(),
            'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(),
            'status' => 'pending',
        ]);
    }

    public function test_package_purchase_records_pv_history_for_current_mlm_period(): void
    {
        $period = $this->currentPeriod();

        $sponsor = User::factory()->create(['is_active' => true]);
        $buyer = User::factory()->create([
            'parrain_id' => $sponsor->id,
            'user_type' => 'member',
            'is_active' => true,
            'monthly_pv' => 0,
        ]);

        $package = Package::where('slug', 'bronze')->firstOrFail();

        $order = Order::withoutEvents(function () use ($buyer, $package) {
            return Order::create([
                'user_id' => $buyer->id,
                'order_number' => 'ORD-'.uniqid(),
                'subtotal' => $package->price,
                'total' => $package->price,
                'status' => 'completed',
                'payment_status' => 'completed',
                'source' => 'web',
                'paid_at' => now(),
            ]);
        });

        $distributor = app(CommissionDistributor::class);
        $distributor->distributeCommissions($buyer, $package, $order->id, $period);

        $history = PVHistory::where('user_id', $buyer->id)->first();

        $this->assertNotNull($history);
        $this->assertSame(MlmPeriod::current(), $history->period);
        $this->assertGreaterThan(0, (float) $buyer->fresh()->monthly_pv);
    }

    public function test_commissions_only_mode_does_not_increment_monthly_pv(): void
    {
        $period = $this->currentPeriod();

        $buyer = User::factory()->create([
            'user_type' => 'member',
            'is_active' => true,
        ]);
        $buyer->forceFill(['monthly_pv' => 50, 'pv_balance' => 50])->saveQuietly();

        $package = Package::where('slug', 'bronze')->firstOrFail();

        $order = Order::withoutEvents(function () use ($buyer, $package) {
            return Order::create([
                'user_id' => $buyer->id,
                'order_number' => 'ORD-'.uniqid(),
                'subtotal' => $package->price,
                'total' => $package->price,
                'status' => 'completed',
                'payment_status' => 'completed',
                'source' => 'web',
                'paid_at' => now(),
            ]);
        });

        $distributor = app(CommissionDistributor::class);
        $distributor->distributeCommissions($buyer, $package, $order->id, $period, true);

        $this->assertSame(50.0, (float) $buyer->fresh()->monthly_pv);
        $this->assertDatabaseHas('pv_history', [
            'user_id' => $buyer->id,
            'order_id' => $order->id,
            'amount' => (int) $package->pv_value,
        ]);
    }

    public function test_cashier_adhesion_pos_order_pays_sponsor_bonus_only(): void
    {
        Notification::fake();

        $period = $this->currentPeriod();

        $sponsor = User::factory()->create([
            'is_active' => true,
            'rank_level' => 1,
            'monthly_pv' => 0,
            'team_pv' => 0,
        ]);

        $buyer = User::factory()->create([
            'parrain_id' => $sponsor->id,
            'user_type' => 'member',
            'is_active' => true,
            'monthly_pv' => 100,
            'pv_balance' => 100,
        ]);

        $package = Package::where('slug', 'bronze')->firstOrFail();

        $order = Order::withoutEvents(function () use ($buyer, $package, $sponsor) {
            return Order::create([
                'user_id' => $buyer->id,
                'order_number' => 'POS-'.date('Ymd').'-TEST01',
                'subtotal' => $package->price,
                'total' => $package->price,
                'status' => 'completed',
                'payment_status' => 'completed',
                'source' => 'pos',
                'paid_at' => now(),
                'metadata' => [
                    'cashier_registration' => true,
                    'is_membership' => true,
                    'sponsor_id' => $sponsor->id,
                ],
            ]);
        });

        $distributor = app(CommissionDistributor::class);
        $distributor->distributeCommissions($buyer, $package, $order->id, $period, true);

        // commissionsOnly : ne pas re-créditer le solde déjà posé à l'adhésion
        $this->assertSame(100.0, (float) $buyer->fresh()->monthly_pv);
        $this->assertDatabaseHas('commissions', [
            'user_id' => $sponsor->id,
            'from_user_id' => $buyer->id,
            'type' => 'sponsor',
            'status' => 'paid',
        ]);
        $wallet = Wallet::query()->where('user_id', $sponsor->id)->first();
        $this->assertTrue($wallet === null || abs((float) $wallet->balance) < 0.01);
        $this->assertSame(0, Transaction::query()->where('user_id', $sponsor->id)->where('type', 'commission')->count());
        $this->assertDatabaseMissing('commissions', [
            'from_user_id' => $buyer->id,
            'type' => 'cash_pos',
        ]);
        // PV package doit entrer en historique pour Direct / Indirect / Leadership
        $this->assertDatabaseHas('pv_history', [
            'user_id' => $buyer->id,
            'order_id' => $order->id,
            'period' => $period->period,
            'amount' => (int) $package->pv_value,
        ]);

        Notification::assertSentTo($sponsor, CommissionPaidNotification::class);
    }

    public function test_cashier_adhesion_wallet_payout_credits_sponsor_wallet(): void
    {
        Notification::fake();

        $period = $this->currentPeriod();

        $sponsor = User::factory()->create([
            'is_active' => true,
            'user_type' => 'member',
            'rank_level' => 1,
            'monthly_pv' => 0,
            'team_pv' => 0,
        ]);

        $buyer = User::factory()->create([
            'parrain_id' => $sponsor->id,
            'user_type' => 'member',
            'is_active' => true,
            'monthly_pv' => 0,
            'pv_balance' => 0,
        ]);

        $package = Package::where('slug', 'starter')->firstOrFail();

        $order = Order::withoutEvents(function () use ($buyer, $package, $sponsor) {
            return Order::create([
                'user_id' => $buyer->id,
                'order_number' => 'POS-'.date('Ymd').'-WALLET1',
                'subtotal' => $package->price,
                'total' => $package->price,
                'status' => 'completed',
                'payment_status' => 'completed',
                'payment_method' => 'cash',
                'source' => 'membership',
                'paid_at' => now(),
                'metadata' => [
                    'cashier_registration' => true,
                    'is_membership' => true,
                    'sponsor_id' => $sponsor->id,
                    'sponsor_commission_payout' => 'wallet',
                ],
            ]);
        });

        app(CommissionDistributor::class)->distributeCommissions($buyer, $package, $order->id, $period, true);

        $this->assertDatabaseHas('commissions', [
            'user_id' => $sponsor->id,
            'from_user_id' => $buyer->id,
            'type' => 'sponsor',
            'amount' => 10,
            'status' => 'paid',
        ]);
        $this->assertSame(10.0, (float) Wallet::query()->where('user_id', $sponsor->id)->value('balance'));
        $this->assertSame(1, Transaction::query()->where('user_id', $sponsor->id)->where('type', 'commission')->count());
    }

    public function test_sponsor_bonus_is_paid_even_when_rank_monthly_pv_is_below_threshold(): void
    {
        Notification::fake();

        $period = $this->currentPeriod();

        $sponsor = User::factory()->create([
            'is_active' => true,
            'user_type' => 'member',
            'rank_level' => 4,
            'monthly_pv' => 0,
            'team_pv' => 0,
        ]);
        $sponsor->forceFill(['rank_level' => 4, 'monthly_pv' => 0, 'team_pv' => 0])->saveQuietly();

        $buyer = User::factory()->create([
            'parrain_id' => $sponsor->id,
            'user_type' => 'member',
            'is_active' => true,
        ]);

        $package = Package::where('slug', 'starter')->firstOrFail();

        $order = Order::withoutEvents(function () use ($buyer, $package, $sponsor) {
            return Order::create([
                'user_id' => $buyer->id,
                'order_number' => 'POS-'.date('Ymd').'-NOPV01',
                'subtotal' => $package->price,
                'total' => $package->price,
                'status' => 'completed',
                'payment_status' => 'completed',
                'payment_method' => 'cash',
                'source' => 'membership',
                'paid_at' => now(),
                'metadata' => [
                    'cashier_registration' => true,
                    'is_membership' => true,
                    'sponsor_id' => $sponsor->id,
                    'sponsor_commission_payout' => 'cash',
                ],
            ]);
        });

        app(CommissionDistributor::class)->distributeCommissions(
            $buyer->fresh(['parrain']),
            $package,
            $order->id,
            $period,
            true
        );

        $commission = Commission::query()
            ->where('user_id', $sponsor->id)
            ->where('from_user_id', $buyer->id)
            ->where('type', 'sponsor')
            ->first();

        $this->assertNotNull($commission);
        $this->assertEqualsWithDelta(10.0, (float) $commission->amount, 0.01);
        $this->assertSame('paid', $commission->status);
    }

    public function test_inactive_sponsor_does_not_receive_sponsor_bonus(): void
    {
        $period = $this->currentPeriod();

        $sponsor = User::factory()->create([
            'is_active' => false,
            'user_type' => 'member',
            'rank_level' => 1,
            'monthly_pv' => 0,
        ]);

        $buyer = User::factory()->create([
            'parrain_id' => $sponsor->id,
            'user_type' => 'member',
            'is_active' => true,
        ]);

        $package = Package::where('slug', 'starter')->firstOrFail();

        $order = Order::withoutEvents(function () use ($buyer, $package, $sponsor) {
            return Order::create([
                'user_id' => $buyer->id,
                'order_number' => 'POS-'.date('Ymd').'-INACT1',
                'subtotal' => $package->price,
                'total' => $package->price,
                'status' => 'completed',
                'payment_status' => 'completed',
                'payment_method' => 'cash',
                'source' => 'membership',
                'paid_at' => now(),
                'metadata' => [
                    'cashier_registration' => true,
                    'is_membership' => true,
                    'sponsor_id' => $sponsor->id,
                ],
            ]);
        });

        app(CommissionDistributor::class)->distributeCommissions(
            $buyer->fresh(['parrain']),
            $package,
            $order->id,
            $period,
            true
        );

        $this->assertDatabaseMissing('commissions', [
            'user_id' => $sponsor->id,
            'from_user_id' => $buyer->id,
            'type' => 'sponsor',
        ]);
    }
}
