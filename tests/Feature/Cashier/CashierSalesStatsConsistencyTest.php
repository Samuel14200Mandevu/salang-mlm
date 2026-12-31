<?php

namespace Tests\Feature\Cashier;

use App\Models\Commission;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CashierSalesStatsConsistencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Queue::fake();

        Role::firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    }

    private function createCashier(): User
    {
        $cashier = User::factory()->create([
            'is_active' => true,
            'user_type' => 'member',
            'phone' => 'cashier-'.Str::random(8),
        ]);
        $cashier->assignRole('cashier');

        return $cashier;
    }

    private function createMember(string $name, string $code): User
    {
        return User::factory()->create([
            'name' => $name,
            'sponsor_id' => $code,
            'user_type' => 'member',
            'is_active' => true,
            'phone' => 'member-'.Str::random(8),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createOrder(User $cashier, User $buyer, array $overrides = []): Order
    {
        return Order::create(array_merge([
            'user_id' => $buyer->id,
            'cashier_id' => $cashier->id,
            'created_by' => $cashier->id,
            'order_number' => 'POS-'.Str::upper(Str::random(8)),
            'subtotal' => 30,
            'tax' => 0,
            'shipping' => 0,
            'discount' => 0,
            'total' => 30,
            'total_pv' => 0,
            'status' => 'completed',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'source' => 'membership',
            'metadata' => [
                'is_membership' => true,
                'cashier_registration' => true,
                'sponsor_commission_payout' => 'cash',
            ],
        ], $overrides));
    }

    private function paySponsorCommission(Order $order, User $sponsor, float $amount = 10): Commission
    {
        return Commission::create([
            'user_id' => $sponsor->id,
            'from_user_id' => $order->user_id,
            'type' => 'sponsor',
            'source' => 'mlm',
            'amount' => $amount,
            'percentage' => 0,
            'description' => 'Bonus parrain test',
            'order_id' => $order->id,
            'status' => 'paid',
            'paid_at' => now(),
        ]);
    }

    public function test_history_stats_include_paid_sponsor_commissions_shown_on_rows(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createMember('Parrain Stats', 'PARSTAT');
        $member = $this->createMember('Nouveau Stats', 'NEWSTAT');
        $order = $this->createOrder($cashier, $member, [
            'order_number' => 'POS-ADH-COMM01',
            'metadata' => [
                'is_membership' => true,
                'sponsor_id' => $sponsor->id,
                'sponsor_commission_payout' => 'cash',
            ],
        ]);
        $this->paySponsorCommission($order, $sponsor, 10);

        $page = $this->actingAs($cashier)->get(route('cashier.history'));

        $page->assertOk();
        $page->assertSee('$10.00', false);
        $page->assertViewHas('stats', function (array $stats) {
            return (int) $stats['total_orders'] === 1
                && (float) $stats['total_sales'] === 30.0
                && (float) $stats['total_commissions'] === 10.0;
        });
        $page->assertSee('Total commissions', false);
        $page->assertDontSee('Total commissions CASH', false);
    }

    public function test_history_search_updates_stats_to_matching_orders(): void
    {
        $cashier = $this->createCashier();
        $first = $this->createMember('Alpha Adhesion', 'ALP001');
        $second = $this->createMember('Beta Adhesion', 'BET001');
        $this->createOrder($cashier, $first, [
            'order_number' => 'POS-ADH-SEARCH1',
            'total' => 30,
            'subtotal' => 30,
        ]);
        $this->createOrder($cashier, $second, [
            'order_number' => 'POS-ADH-SEARCH2',
            'total' => 50,
            'subtotal' => 50,
        ]);

        $page = $this->actingAs($cashier)->get(route('cashier.history', [
            'search' => 'Alpha Adhesion',
        ]));

        $page->assertOk();
        $page->assertSee('POS-ADH-SEARCH1', false);
        $page->assertDontSee('POS-ADH-SEARCH2', false);
        $page->assertViewHas('stats', function (array $stats) {
            return (int) $stats['total_orders'] === 1
                && (float) $stats['total_sales'] === 30.0;
        });
    }

    public function test_daily_sales_search_updates_stats_to_matching_orders(): void
    {
        $cashier = $this->createCashier();
        $first = $this->createMember('Gamma Adhesion', 'GAM001');
        $second = $this->createMember('Delta Adhesion', 'DEL001');
        $this->createOrder($cashier, $first, [
            'order_number' => 'POS-DAY-SEARCH1',
            'total' => 30,
            'subtotal' => 30,
        ]);
        $this->createOrder($cashier, $second, [
            'order_number' => 'POS-DAY-SEARCH2',
            'total' => 40,
            'subtotal' => 40,
        ]);

        $page = $this->actingAs($cashier)->get(route('cashier.daily-sales', [
            'search' => 'SEARCH1',
        ]));

        $page->assertOk();
        $page->assertSee('POS-DAY-SEARCH1', false);
        $page->assertDontSee('POS-DAY-SEARCH2', false);
        $page->assertViewHas('stats', function (array $stats) {
            return (int) $stats['total_orders'] === 1
                && (float) $stats['total_amount'] === 30.0
                && (float) $stats['average_order'] === 30.0;
        });
    }

    public function test_cashier_sales_screens_hide_other_cashiers_orders(): void
    {
        $cashier = $this->createCashier();
        $other = $this->createCashier();
        $ownMember = $this->createMember('Membre Propre', 'OWN001');
        $otherMember = $this->createMember('Membre Autre', 'OTH001');
        $this->createOrder($cashier, $ownMember, ['order_number' => 'POS-OWN-0001']);
        $this->createOrder($other, $otherMember, [
            'order_number' => 'POS-OTH-0001',
            'total' => 80,
            'subtotal' => 80,
        ]);

        $history = $this->actingAs($cashier)->get(route('cashier.history'));
        $history->assertOk();
        $history->assertSee('POS-OWN-0001', false);
        $history->assertDontSee('POS-OTH-0001', false);
        $history->assertViewHas('stats', fn (array $stats) => (int) $stats['total_orders'] === 1
            && (float) $stats['total_sales'] === 30.0);

        $daily = $this->actingAs($cashier)->get(route('cashier.daily-sales'));
        $daily->assertOk();
        $daily->assertSee('POS-OWN-0001', false);
        $daily->assertDontSee('POS-OTH-0001', false);
        $daily->assertViewHas('stats', fn (array $stats) => (int) $stats['total_orders'] === 1
            && (float) $stats['total_amount'] === 30.0);

        $dashboard = $this->actingAs($cashier)->get(route('cashier.dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('POS-OWN-0001', false);
        $dashboard->assertDontSee('POS-OTH-0001', false);
        $dashboard->assertViewHas('stats', fn (array $stats) => (int) $stats['total_orders_today'] === 1
            && (float) $stats['total_sales_today'] === 30.0);

        $otherOrder = Order::where('order_number', 'POS-OTH-0001')->firstOrFail();
        $this->actingAs($cashier)
            ->get(route('cashier.orders.show', $otherOrder->id))
            ->assertForbidden();
    }

    public function test_dashboard_sales_count_completed_orders_only(): void
    {
        $cashier = $this->createCashier();
        $done = $this->createMember('Membre Termine', 'DON001');
        $pending = $this->createMember('Membre Attente', 'PEN001');
        $this->createOrder($cashier, $done, [
            'order_number' => 'POS-DONE-0001',
            'total' => 30,
            'subtotal' => 30,
        ]);
        $this->createOrder($cashier, $pending, [
            'order_number' => 'POS-PEND-0001',
            'status' => 'pending',
            'payment_status' => 'pending',
            'total' => 90,
            'subtotal' => 90,
        ]);

        $page = $this->actingAs($cashier)->get(route('cashier.dashboard'));

        $page->assertOk();
        $page->assertViewHas('stats', function (array $stats) {
            return (int) $stats['total_orders_today'] === 1
                && (float) $stats['total_sales_today'] === 30.0
                && (int) $stats['pending_orders'] === 1;
        });
    }

    public function test_history_and_daily_sales_separate_cash_from_mobile_money(): void
    {
        $cashier = $this->createCashier();
        $cashBuyer = $this->createMember('Client Cash', 'CSH001');
        $mmBuyer = $this->createMember('Client Mobile', 'MOB001');
        $this->createOrder($cashier, $cashBuyer, [
            'order_number' => 'POS-CASH-0001',
            'source' => 'pos',
            'total' => 25,
            'subtotal' => 25,
            'payment_method' => 'cash',
            'metadata' => ['pos_sale' => true],
        ]);
        $this->createOrder($cashier, $mmBuyer, [
            'order_number' => 'POS-MM-0001',
            'source' => 'pos',
            'total' => 40,
            'subtotal' => 40,
            'payment_method' => 'mobile_money',
            'metadata' => ['pos_sale' => true],
        ]);

        $history = $this->actingAs($cashier)->get(route('cashier.history'));
        $history->assertOk();
        $history->assertSee('Total ventes', false);
        $history->assertViewHas('stats', function (array $stats) {
            return (float) $stats['total_sales'] === 65.0
                && (float) $stats['total_cash'] === 25.0;
        });

        $daily = $this->actingAs($cashier)->get(route('cashier.daily-sales'));
        $daily->assertOk();
        $daily->assertSee('Total ventes', false);
        $daily->assertViewHas('stats', function (array $stats) {
            return (float) $stats['total_amount'] === 65.0
                && (float) $stats['total_cash'] === 25.0;
        });
    }

    public function test_history_shows_cash_or_wallet_payout_on_membership_commission(): void
    {
        $cashier = $this->createCashier();
        $cashSponsor = $this->createMember('Parrain Cash', 'PCASH1');
        $walletSponsor = $this->createMember('Parrain Wallet', 'PWALL1');
        $cashMember = $this->createMember('Filleul Cash', 'FCASH1');
        $walletMember = $this->createMember('Filleul Wallet', 'FWALL1');

        $cashOrder = $this->createOrder($cashier, $cashMember, [
            'order_number' => 'POS-PAY-CASH01',
            'metadata' => [
                'is_membership' => true,
                'sponsor_id' => $cashSponsor->id,
                'sponsor_commission_payout' => 'cash',
            ],
        ]);
        $walletOrder = $this->createOrder($cashier, $walletMember, [
            'order_number' => 'POS-PAY-WALL01',
            'metadata' => [
                'is_membership' => true,
                'sponsor_id' => $walletSponsor->id,
                'sponsor_commission_payout' => 'wallet',
            ],
        ]);
        $this->paySponsorCommission($cashOrder, $cashSponsor, 10);
        $this->paySponsorCommission($walletOrder, $walletSponsor, 10);

        $page = $this->actingAs($cashier)->get(route('cashier.history'));

        $page->assertOk();
        $page->assertSee('POS-PAY-CASH01', false);
        $page->assertSee('POS-PAY-WALL01', false);
        $page->assertSee('Espèces', false);
        $page->assertSee('Portefeuille', false);
        $page->assertViewHas('stats', function (array $stats) {
            return (float) $stats['total_commissions'] === 20.0
                && (float) $stats['total_commissions_cash'] === 10.0
                && (float) $stats['total_commissions_wallet'] === 10.0;
        });
    }
}
