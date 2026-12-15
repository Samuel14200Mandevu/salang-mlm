<?php

namespace Tests\Feature\MLM;

use App\Models\Commission;
use App\Models\CommissionPeriod;
use App\Models\Order;
use App\Models\Package;
use App\Models\User;
use App\Notifications\CommissionPaidNotification;
use App\Services\MLM\CommissionDistributor;
use App\Support\MlmPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Sonde cohérence : sponsor Starter/Silver + Mes commandes (POS via code).
 */
class SponsorAndOrdersConsistencyProbeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function period(): CommissionPeriod
    {
        return CommissionPeriod::create([
            'period' => MlmPeriod::current(),
            'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(),
            'status' => 'pending',
        ]);
    }

    private function member(array $attrs = []): User
    {
        $defaults = [
            'is_active' => true,
            'user_type' => 'member',
            'pv_balance' => 0,
            'monthly_pv' => 0,
            'team_pv' => 0,
            'rank_level' => 1,
        ];

        $user = User::factory()->create(array_merge($defaults, $attrs));

        $user->forceFill([
            'monthly_pv' => (float) ($attrs['monthly_pv'] ?? $defaults['monthly_pv']),
            'team_pv' => (float) ($attrs['team_pv'] ?? $defaults['team_pv']),
            'rank_level' => (int) ($attrs['rank_level'] ?? $defaults['rank_level']),
            'pv_balance' => (float) ($attrs['pv_balance'] ?? $defaults['pv_balance']),
        ])->saveQuietly();

        return $user->fresh();
    }

    private function membershipOrder(User $buyer, Package $package, array $meta = []): Order
    {
        return Order::withoutEvents(function () use ($buyer, $package, $meta) {
            return Order::create([
                'user_id' => $buyer->id,
                'order_number' => 'ADM-'.uniqid(),
                'subtotal' => $package->price,
                'total' => $package->price,
                'total_pv' => $package->pv_value ?? 0,
                'status' => 'completed',
                'payment_status' => 'completed',
                'source' => 'membership',
                'paid_at' => now(),
                'metadata' => array_merge([
                    'is_membership' => true,
                    'admin_registration' => true,
                ], $meta),
            ]);
        });
    }

    public function test_starter_pays_fixed_10_sponsor_and_notifies(): void
    {
        Notification::fake();
        $period = $this->period();
        $starter = Package::where('slug', 'starter')->firstOrFail();

        $this->assertTrue($starter->paysAdhesionSponsorBonus());
        $this->assertTrue($starter->isFixedSponsorBonusPackage());
        $this->assertSame(0, (int) $starter->pv_value);

        $sponsor = $this->member([
            'rank_level' => 4,
            'monthly_pv' => 100,
            'team_pv' => 0,
        ]);
        $buyer = $this->member(['parrain_id' => $sponsor->id]);

        $order = $this->membershipOrder($buyer, $starter);
        app(CommissionDistributor::class)->distributeCommissions(
            $buyer->fresh(['parrain']),
            $starter,
            $order->id,
            $period,
            true
        );

        $c = Commission::where('user_id', $sponsor->id)
            ->where('from_user_id', $buyer->id)
            ->where('type', 'sponsor')
            ->first();

        $this->assertNotNull($c);
        $this->assertEqualsWithDelta(10.0, (float) $c->amount, 0.01);
        Notification::assertSentTo($sponsor, CommissionPaidNotification::class);
        $this->assertDatabaseMissing('commissions', [
            'from_user_id' => $buyer->id,
            'type' => 'cash_pos',
        ]);
    }

    public function test_silver_pays_30_percent_for_rank_above_1(): void
    {
        Notification::fake();
        $period = $this->period();
        $silver = Package::where('slug', 'silver')->firstOrFail();

        $this->assertTrue($silver->paysAdhesionSponsorBonus());
        $this->assertSame(0, (int) $silver->pv_value);

        $sponsor = $this->member([
            'rank_level' => 4,
            'monthly_pv' => 100,
            'team_pv' => 0,
        ]);
        $buyer = $this->member(['parrain_id' => $sponsor->id]);

        $order = $this->membershipOrder($buyer, $silver);
        $buyer = $buyer->fresh(['parrain']);
        $this->assertSame(4, (int) $buyer->parrain->rank_level);
        $this->assertGreaterThanOrEqual(25, (float) $buyer->parrain->monthly_pv);

        app(CommissionDistributor::class)->distributeCommissions(
            $buyer,
            $silver,
            $order->id,
            $period,
            true
        );

        $c = Commission::where('user_id', $sponsor->id)
            ->where('from_user_id', $buyer->id)
            ->where('type', 'sponsor')
            ->first();

        $this->assertNotNull($c, 'Sponsor attendu (rank_level=4, monthly_pv OK).');
        $this->assertEqualsWithDelta(85 * 0.30, (float) $c->amount, 0.01);
        Notification::assertSentTo($sponsor, CommissionPaidNotification::class);
    }

    public function test_silver_pays_30_percent_even_for_distributor_rank(): void
    {
        $period = $this->period();
        $silver = Package::where('slug', 'silver')->firstOrFail();

        $sponsor = $this->member([
            'rank_level' => 1,
            'monthly_pv' => 0,
            'team_pv' => 0,
        ]);
        $buyer = $this->member(['parrain_id' => $sponsor->id]);

        $order = $this->membershipOrder($buyer, $silver);
        app(CommissionDistributor::class)->distributeCommissions(
            $buyer->fresh(['parrain']),
            $silver,
            $order->id,
            $period,
            true
        );

        $c = Commission::where('user_id', $sponsor->id)
            ->where('type', 'sponsor')
            ->first();

        $this->assertNotNull($c);
        $this->assertEqualsWithDelta(85 * 0.30, (float) $c->amount, 0.01);
    }

    public function test_sponsor_bonus_is_once_per_filleul(): void
    {
        $period = $this->period();
        $starter = Package::where('slug', 'starter')->firstOrFail();
        $bronze = Package::where('slug', 'bronze')->firstOrFail();

        $sponsor = $this->member([
            'rank_level' => 1,
            'monthly_pv' => 0,
        ]);
        $buyer = $this->member([
            'parrain_id' => $sponsor->id,
            'monthly_pv' => 0,
        ]);

        $o1 = $this->membershipOrder($buyer, $starter);
        app(CommissionDistributor::class)->distributeCommissions(
            $buyer->fresh(['parrain']),
            $starter,
            $o1->id,
            $period,
            true
        );

        $o2 = $this->membershipOrder($buyer, $bronze, ['admin_assign_package' => true]);
        app(CommissionDistributor::class)->distributeCommissions(
            $buyer->fresh(['parrain']),
            $bronze,
            $o2->id,
            $period,
            true
        );

        $this->assertSame(
            1,
            Commission::where('user_id', $sponsor->id)
                ->where('from_user_id', $buyer->id)
                ->where('type', 'sponsor')
                ->count()
        );
    }

    public function test_member_orders_list_includes_pos_client_sales_with_amount(): void
    {
        $sponsor = $this->member(['sponsor_id' => 'MBRTEST01']);
        $client = User::factory()->create([
            'user_type' => 'client',
            'parrain_id' => $sponsor->id,
            'name' => 'Client Probe',
            'is_active' => true,
        ]);

        $posOrder = Order::withoutEvents(function () use ($client, $sponsor) {
            return Order::create([
                'user_id' => $client->id,
                'order_number' => 'POS-PROBE-1',
                'subtotal' => 42.5,
                'total' => 42.5,
                'total_pv' => 5,
                'status' => 'completed',
                'payment_status' => 'completed',
                'source' => 'pos',
                'paid_at' => now(),
                'metadata' => [
                    'sponsor_id' => $sponsor->id,
                    'pos_sale' => true,
                    'commission_amount' => 8,
                ],
            ]);
        });

        $ownOrder = Order::withoutEvents(function () use ($sponsor) {
            return Order::create([
                'user_id' => $sponsor->id,
                'order_number' => 'WEB-PROBE-1',
                'subtotal' => 10,
                'total' => 10,
                'status' => 'completed',
                'payment_status' => 'completed',
                'source' => 'web',
                'paid_at' => now(),
            ]);
        });

        $this->assertTrue($posOrder->isSponsoredPosFor($sponsor));
        $this->assertTrue($posOrder->isAccessibleBy($sponsor));

        $ids = Order::query()->forMember($sponsor)->pluck('id')->all();
        $this->assertContains($posOrder->id, $ids);
        $this->assertContains($ownOrder->id, $ids);

        $this->actingAs($sponsor)
            ->get(route('orders.index'))
            ->assertOk()
            ->assertSee('POS-PROBE-1')
            ->assertSee('Client Probe')
            ->assertSee('42.50');
    }

    public function test_pos_package_sale_does_not_pay_sponsor_via_distributor_when_source_pos(): void
    {
        // Incohérence produit possible : package dans panier POS ≠ adhésion
        $period = $this->period();
        $silver = Package::where('slug', 'silver')->firstOrFail();

        $sponsor = $this->member([
            'rank_level' => 4,
            'monthly_pv' => 100,
        ]);
        // Acheteur POS = client, pas membre — le distributor refuse sponsor (user_type member requis)
        $client = User::factory()->create([
            'parrain_id' => $sponsor->id,
            'user_type' => 'client',
            'is_active' => true,
        ]);

        $order = Order::withoutEvents(function () use ($client, $silver, $sponsor) {
            return Order::create([
                'user_id' => $client->id,
                'order_number' => 'POS-PKG-'.uniqid(),
                'subtotal' => $silver->price,
                'total' => $silver->price,
                'status' => 'completed',
                'payment_status' => 'completed',
                'source' => 'pos',
                'paid_at' => now(),
                'metadata' => [
                    'sponsor_id' => $sponsor->id,
                    'pos_sale' => true,
                    'has_package' => true,
                    'commission_amount' => 10,
                ],
            ]);
        });

        $created = app(CommissionDistributor::class)->distributeCommissions(
            $client->fresh(['parrain']),
            $silver,
            $order->id,
            $period
        );

        $this->assertSame(
            0,
            Commission::where('user_id', $sponsor->id)->where('type', 'sponsor')->count(),
            'Vente POS package ne doit pas créer de sponsor via distributor (client).'
        );
        // cash_pos via distributor si metadata.commission_amount
        $this->assertTrue(
            collect($created)->contains(fn ($c) => $c->type === 'cash_pos')
            || Commission::where('order_id', $order->id)->where('type', 'cash_pos')->exists()
        );
    }
}
