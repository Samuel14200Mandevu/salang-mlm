<?php

namespace Tests\Feature\Admin;

use App\Models\Commission;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Package;
use App\Models\Pharmacy\Patient;
use App\Models\Pharmacy\Sale;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminOrdersSplitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_admin_orders_split_product_sales_and_memberships_like_cashier(): void
    {
        $admin = User::factory()->create([
            'is_active' => true,
            'user_type' => 'member',
            'phone' => 'admin-'.Str::random(8),
        ]);
        $admin->assignRole('admin');

        $parrain = User::factory()->create([
            'name' => 'Parrain Adhesion Admin',
            'sponsor_id' => 'PARADM',
            'user_type' => 'member',
            'is_active' => true,
            'phone' => 'parrain-'.Str::random(8),
        ]);

        $saleMember = User::factory()->create([
            'name' => 'Membre Vente Admin',
            'sponsor_id' => 'MEMADM',
            'user_type' => 'member',
            'is_active' => true,
            'phone' => 'membre-'.Str::random(8),
        ]);

        $patient = User::factory()->create([
            'name' => 'Patient Comptoir Admin',
            'user_type' => 'client',
            'is_active' => true,
            'phone' => 'patient-'.Str::random(8),
            'parrain_id' => $saleMember->id,
        ]);

        $newMember = User::factory()->create([
            'name' => 'Nouveau Membre Admin',
            'sponsor_id' => 'NEWADM',
            'user_type' => 'member',
            'is_active' => true,
            'phone' => 'nouveau-'.Str::random(8),
            'parrain_id' => $parrain->id,
        ]);

        $productOrder = Order::create([
            'user_id' => $patient->id,
            'created_by' => $admin->id,
            'order_number' => 'ADM-PROD-TEST01',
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
                'name' => 'Jean Patient Admin',
                'phone' => '0999000222',
                'is_active' => true,
            ]);

            Sale::create([
                'order_id' => $productOrder->id,
                'sold_at' => now()->toDateString(),
                'ticket_number' => 'PH-ADM-001',
                'patient_id' => $pharmacyPatient->id,
                'customer_name' => 'Jean Patient Admin',
                'payment_method' => 'cash',
                'total_amount' => 25,
                'patient_amount' => 25,
                'user_id' => $admin->id,
            ]);
        }

        $membershipOrder = Order::create([
            'user_id' => $newMember->id,
            'created_by' => $admin->id,
            'order_number' => 'ADM-ADH-TEST01',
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

        $package = Package::query()->create([
            'name' => 'Starter Admin Test',
            'slug' => 'starter-admin-test-'.Str::random(6),
            'price' => 50,
            'pv_value' => 20,
            'bv_value' => 10,
            'is_active' => true,
        ]);

        OrderItem::query()->create([
            'order_id' => $membershipOrder->id,
            'package_id' => $package->id,
            'name' => 'Starter Admin Test',
            'quantity' => 1,
            'price' => 50,
            'total' => 50,
            'pv_value' => 20,
            'bv_value' => 10,
        ]);

        Commission::query()->create([
            'user_id' => $parrain->id,
            'from_user_id' => $newMember->id,
            'type' => 'sponsor',
            'amount' => 10,
            'percentage' => 20,
            'order_id' => $membershipOrder->id,
            'package_id' => $package->id,
            'status' => 'pending',
        ]);

        $index = $this->actingAs($admin)->get(route('admin.orders.index'));
        $index->assertOk();
        $index->assertSee('Ventes produits', false);
        $index->assertSee('Adhésions', false);
        $index->assertSee('Patient', false);
        $index->assertSee('Parrain', false);
        $index->assertSee('ADM-PROD-TEST01', false);
        $index->assertSee('ADM-ADH-TEST01', false);
        $index->assertSee('MEMADM : Membre Vente Admin', false);
        $index->assertSee('NEWADM : Nouveau Membre Admin', false);
        $index->assertSee('PARADM : Parrain Adhesion Admin', false);
        $index->assertDontSee('>Client<', false);
        if (Schema::hasTable('pharmacy_sales')) {
            $index->assertSee('Jean Patient Admin', false);
        } else {
            $index->assertSee('Patient Comptoir Admin', false);
        }

        $productDetail = $this->actingAs($admin)->get(route('admin.orders.show', $productOrder));
        $productDetail->assertOk();
        $productDetail->assertSee('Patient', false);
        $productDetail->assertSee('Membre', false);
        $productDetail->assertSee('MEMADM : Membre Vente Admin', false);
        $productDetail->assertDontSee('>Parrain<', false);
        if (Schema::hasTable('pharmacy_sales')) {
            $productDetail->assertSee('Jean Patient Admin', false);
        } else {
            $productDetail->assertSee('Patient Comptoir Admin', false);
        }

        $membershipDetail = $this->actingAs($admin)->get(route('admin.orders.show', $membershipOrder));
        $membershipDetail->assertOk();
        $membershipDetail->assertSee('Adhésion', false);
        $membershipDetail->assertSee('Starter Admin Test', false);
        $membershipDetail->assertSee('Membre', false);
        $membershipDetail->assertSee('Parrain', false);
        $membershipDetail->assertSee('NEWADM : Nouveau Membre Admin', false);
        $membershipDetail->assertSee('PARADM : Parrain Adhesion Admin', false);
        $membershipDetail->assertSee('Vente', false);
        $membershipDetail->assertSee('Commission membre', false);
        $membershipDetail->assertSee('$10.00', false);
        $membershipDetail->assertSee('Espèces', false);
        $membershipDetail->assertSee('20 PV', false);
        $membershipDetail->assertDontSee('>Patient<', false);
        $membershipDetail->assertDontSee('TVA (18%)', false);
        $membershipDetail->assertDontSee('• Package', false);
    }
}
