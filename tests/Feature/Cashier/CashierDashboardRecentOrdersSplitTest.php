<?php

namespace Tests\Feature\Cashier;

use App\Models\Order;
use App\Models\Pharmacy\Patient;
use App\Models\Pharmacy\Sale;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CashierDashboardRecentOrdersSplitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Queue::fake();

        Role::firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']);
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

    public function test_dashboard_splits_product_sales_and_memberships(): void
    {
        $cashier = $this->createCashier();

        $parrain = User::factory()->create([
            'name' => 'Parrain Adhesion Test',
            'sponsor_id' => 'PAR001',
            'user_type' => 'member',
            'is_active' => true,
            'phone' => 'parrain-'.Str::random(8),
        ]);

        $saleMember = User::factory()->create([
            'name' => 'Membre Vente Test',
            'sponsor_id' => 'MEM001',
            'user_type' => 'member',
            'is_active' => true,
            'phone' => 'membre-'.Str::random(8),
        ]);

        $patient = User::factory()->create([
            'name' => 'Patient Comptoir Test',
            'user_type' => 'client',
            'is_active' => true,
            'phone' => 'patient-'.Str::random(8),
            'parrain_id' => $saleMember->id,
        ]);

        $newMember = User::factory()->create([
            'name' => 'Nouveau Membre Test',
            'sponsor_id' => 'NEW001',
            'user_type' => 'member',
            'is_active' => true,
            'phone' => 'nouveau-'.Str::random(8),
            'parrain_id' => $parrain->id,
        ]);

        $productOrder = Order::create([
            'user_id' => $patient->id,
            'cashier_id' => $cashier->id,
            'created_by' => $cashier->id,
            'order_number' => 'POS-PROD-TEST01',
            'subtotal' => 25,
            'tax' => 0,
            'shipping' => 0,
            'discount' => 0,
            'total' => 25,
            'total_pv' => 10,
            'status' => 'completed',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'source' => 'pos',
            'metadata' => [
                'sponsor_id' => $saleMember->id,
                'pos_sale' => true,
            ],
        ]);

        if (Schema::hasTable('pharmacy_patients') && Schema::hasTable('pharmacy_sales')) {
            $pharmacyPatient = Patient::create([
                'name' => 'Jean Patient Pharmacie',
                'phone' => '0999000111',
                'is_active' => true,
            ]);

            Sale::create([
                'order_id' => $productOrder->id,
                'sold_at' => now()->toDateString(),
                'ticket_number' => 'PH-TEST-001',
                'patient_id' => $pharmacyPatient->id,
                'customer_name' => 'Jean Patient Pharmacie',
                'payment_method' => 'cash',
                'total_amount' => 25,
                'patient_amount' => 25,
                'user_id' => $cashier->id,
            ]);
        }

        $membershipOrder = Order::create([
            'user_id' => $newMember->id,
            'cashier_id' => $cashier->id,
            'created_by' => $cashier->id,
            'order_number' => 'POS-ADH-TEST01',
            'subtotal' => 50,
            'tax' => 0,
            'shipping' => 0,
            'discount' => 0,
            'total' => 50,
            'total_pv' => 20,
            'status' => 'completed',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'source' => 'membership',
            'metadata' => [
                'sponsor_id' => $parrain->id,
                'is_membership' => true,
            ],
        ]);

        $dashboard = $this->actingAs($cashier)->get(route('cashier.dashboard'));

        $dashboard->assertOk();
        $dashboard->assertSee('Ventes produits', false);
        $dashboard->assertSee('Adhésions', false);
        $dashboard->assertSee('Patient', false);
        $dashboard->assertSee('Parrain', false);
        $dashboard->assertSee('POS-PROD-TEST01', false);
        $dashboard->assertSee('POS-ADH-TEST01', false);
        $dashboard->assertSee('MEM001 : Membre Vente Test', false);
        $dashboard->assertSee('NEW001 : Nouveau Membre Test', false);
        $dashboard->assertSee('PAR001 : Parrain Adhesion Test', false);

        if (Schema::hasTable('pharmacy_sales')) {
            $dashboard->assertSee('Jean Patient Pharmacie', false);
        } else {
            $dashboard->assertSee('Patient Comptoir Test', false);
        }

        $productDetail = $this->actingAs($cashier)->get(route('cashier.orders.show', $productOrder->id));
        $productDetail->assertOk();
        $productDetail->assertSee('Patient', false);
        $productDetail->assertSee('Membre', false);
        $productDetail->assertSee('MEM001 : Membre Vente Test', false);
        $productDetail->assertDontSee('Parrain', false);
        if (Schema::hasTable('pharmacy_sales')) {
            $productDetail->assertSee('Jean Patient Pharmacie', false);
        } else {
            $productDetail->assertSee('Patient Comptoir Test', false);
        }

        $membershipDetail = $this->actingAs($cashier)->get(route('cashier.orders.show', $membershipOrder->id));
        $membershipDetail->assertOk();
        $membershipDetail->assertSee('Adhésion', false);
        $membershipDetail->assertSee('Membre', false);
        $membershipDetail->assertSee('Parrain', false);
        $membershipDetail->assertSee('NEW001 : Nouveau Membre Test', false);
        $membershipDetail->assertSee('PAR001 : Parrain Adhesion Test', false);
        $membershipDetail->assertDontSee('>Patient<', false);

        $ordersIndex = $this->actingAs($cashier)->get(route('cashier.orders'));
        $ordersIndex->assertOk();
        $ordersIndex->assertSee('Ventes produits', false);
        $ordersIndex->assertSee('Adhésions', false);
        $ordersIndex->assertSee('Patient', false);
        $ordersIndex->assertSee('Parrain', false);
        $ordersIndex->assertSee('POS-PROD-TEST01', false);
        $ordersIndex->assertSee('POS-ADH-TEST01', false);
        $ordersIndex->assertSee('MEM001 : Membre Vente Test', false);
        $ordersIndex->assertSee('NEW001 : Nouveau Membre Test', false);
        $ordersIndex->assertSee('PAR001 : Parrain Adhesion Test', false);
        $ordersIndex->assertDontSee('>Client<', false);

        $productOrders = $this->actingAs($cashier)->get(route('cashier.orders', ['source' => 'pos']));
        $productOrders->assertOk();
        $productOrders->assertSee('Ventes produits', false);
        $productOrders->assertSee('POS-PROD-TEST01', false);
        $productOrders->assertDontSee('POS-ADH-TEST01', false);
        $productOrders->assertSee('Patient', false);

        $membershipIndex = $this->actingAs($cashier)->get(route('cashier.orders', ['source' => 'membership']));
        $membershipIndex->assertOk();
        $membershipIndex->assertSee('Adhésions', false);
        $membershipIndex->assertSee('POS-ADH-TEST01', false);
        $membershipIndex->assertDontSee('POS-PROD-TEST01', false);
        $membershipIndex->assertSee('Parrain', false);
    }
}
