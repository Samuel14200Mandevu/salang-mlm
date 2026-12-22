<?php

namespace Tests\Feature\MLM;

use App\Models\Commission;
use App\Models\CommissionPeriod;
use App\Models\Order;
use App\Models\Package;
use App\Models\PVHistory;
use App\Models\User;
use App\Models\UserPvBalance;
use App\Services\MLM\CommissionDistributor;
use App\Services\MLM\PeriodCommissionCalculator;
use App\Services\PvPeriodSettlementService;
use App\Support\MlmPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdhesionPackagePvCountsForDirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_bronze_adhesion_pv_qualifies_for_direct_despite_sponsor_bonus(): void
    {
        $periodValue = MlmPeriod::current();
        $period = CommissionPeriod::firstOrCreate(
            ['period' => $periodValue],
            [
                'start_date' => now()->startOfMonth(),
                'end_date' => now()->endOfMonth(),
                'status' => 'active',
            ]
        );

        $sponsor = User::factory()->create([
            'is_active' => true,
            'user_type' => 'member',
            'rank_level' => 4,
            'monthly_pv' => 100,
            'team_pv' => 0,
        ]);
        $sponsor->forceFill(['monthly_pv' => 100, 'team_pv' => 0, 'rank_level' => 4, 'pv_balance' => 0])->saveQuietly();

        $buyer = User::factory()->create([
            'parrain_id' => $sponsor->id,
            'user_type' => 'member',
            'is_active' => true,
            'rank_level' => 3,
            'monthly_pv' => 0,
            'pv_balance' => 0,
            'team_pv' => 0,
        ]);
        $buyer->forceFill(['monthly_pv' => 0, 'pv_balance' => 0, 'rank_level' => 3])->saveQuietly();

        $package = Package::where('slug', 'bronze')->firstOrFail();

        $order = Order::withoutEvents(function () use ($buyer, $package) {
            return Order::create([
                'user_id' => $buyer->id,
                'order_number' => 'POS-ADH-'.uniqid(),
                'subtotal' => $package->price,
                'total' => $package->price,
                'status' => 'completed',
                'payment_status' => 'completed',
                'source' => 'membership',
                'paid_at' => now(),
                'metadata' => [
                    'cashier_registration' => true,
                    'is_membership' => true,
                ],
            ]);
        });

        app(CommissionDistributor::class)->distributeCommissions(
            $buyer,
            $package,
            $order->id,
            $period,
            true
        );

        $this->assertDatabaseHas('commissions', [
            'user_id' => $sponsor->id,
            'from_user_id' => $buyer->id,
            'type' => 'sponsor',
        ]);

        $this->assertFalse(
            PVHistory::where('user_id', $buyer->id)->where('order_id', $order->id)->exists()
        );
        $this->assertSame(
            200.0,
            (float) UserPvBalance::where('user_id', $buyer->id)->value('available_pv')
        );

        app(PvPeriodSettlementService::class)->settleClosedPeriod($periodValue, false);

        $this->assertTrue(
            PVHistory::where('user_id', $buyer->id)->where('period', $periodValue)->exists()
        );

        $buyer->forceFill(['rank_level' => 3, 'monthly_pv' => 200])->saveQuietly();

        app(PeriodCommissionCalculator::class)->calculateForPeriod($period, $buyer->id);

        $direct = Commission::where('user_id', $buyer->id)
            ->where('type', 'direct')
            ->where('commission_period_id', $period->id)
            ->first();

        $this->assertNotNull($direct, 'Le PV Bronze d’adhésion doit ouvrir le Bonus Direct (L3) après clôture.');
        $this->assertEqualsWithDelta(200 * 0.22, (float) $direct->amount, 0.01);
    }
}
