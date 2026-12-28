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

class CashierDailySalesAndHistorySplitTest extends TestCase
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

    /**
     * @return array{0: Order, 1: Order, 2: User, 3: User, 4: User, 5: User}
     */
    private function seedSplitOrders(User $cashier): array
    {
        $parrain = User::factory()->create([
            'name' => 'Parrain Adhesion Test',
            'sponsor_id' => 'PAR001',
            'user_type' => 'member',
            'is_active' => true,
            'phone' => 'parrain-'.Str::random(8),
            'team_pv' => 2695,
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

        return [$productOrder, $membershipOrder, $parrain, $saleMember, $patient, $newMember];
    }

    public function test_daily_sales_splits_product_sales_and_memberships(): void
    {
        $cashier = $this->createCashier();
        $this->seedSplitOrders($cashier);

        $page = $this->actingAs($cashier)->get(route('cashier.daily-sales'));

        $page->assertOk();
        $page->assertSee('Ventes produits', false);
        $page->assertSee('Adhésions', false);
        $page->assertSee('Patient', false);
        $page->assertSee('Parrain', false);
        $page->assertSee('POS-PROD-TEST01', false);
        $page->assertSee('POS-ADH-TEST01', false);
        $page->assertSee('MEM001 : Membre Vente Test', false);
        $page->assertSee('NEW001 : Nouveau Membre Test', false);
        $page->assertSee('PAR001 : Parrain Adhesion Test', false);
        $page->assertDontSee('>Client<', false);

        if (Schema::hasTable('pharmacy_sales')) {
            $page->assertSee('Jean Patient Pharmacie', false);
        } else {
            $page->assertSee('Patient Comptoir Test', false);
        }
    }

    public function test_history_splits_product_sales_and_memberships(): void
    {
        $cashier = $this->createCashier();
        $this->seedSplitOrders($cashier);

        $page = $this->actingAs($cashier)->get(route('cashier.history'));

        $page->assertOk();
        $page->assertSee('Ventes produits', false);
        $page->assertSee('Adhésions', false);
        $page->assertSee('Patient', false);
        $page->assertSee('Parrain', false);
        $page->assertSee('POS-PROD-TEST01', false);
        $page->assertSee('POS-ADH-TEST01', false);
        $page->assertSee('MEM001 : Membre Vente Test', false);
        $page->assertSee('NEW001 : Nouveau Membre Test', false);
        $page->assertSee('PAR001 : Parrain Adhesion Test', false);
        $page->assertDontSee('>Client<', false);
        $page->assertDontSee('Sponsor:', false);

        if (Schema::hasTable('pharmacy_sales')) {
            $page->assertSee('Jean Patient Pharmacie', false);
        } else {
            $page->assertSee('Patient Comptoir Test', false);
        }
    }
}
