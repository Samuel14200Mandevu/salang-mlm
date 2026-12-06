<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\Pharmacy\CashEntry;
use App\Models\Pharmacy\Insurer;
use App\Models\Pharmacy\InsurerPayment;
use App\Models\Pharmacy\Patient;
use App\Models\Pharmacy\Purchase;
use App\Models\Pharmacy\Sale;
use App\Models\Pharmacy\SaleItem;
use App\Models\Pharmacy\Setting;
use App\Models\Pharmacy\Supplier;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Pharmacy\PharmacyOpsService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PharmacyModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function makeProduct(array $attrs = []): Product
    {
        return Product::query()->create(array_merge([
            'name' => 'Médicament Test',
            'slug' => 'med-'.Str::lower(Str::random(8)),
            'price' => 10,
            'cost' => 4,
            'stock' => 5,
            'min_stock' => 2,
            'sku' => 'SKU-'.Str::upper(Str::random(4)),
            'is_active' => true,
        ], $attrs));
    }

    public function test_dashboard_is_reachable(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.pharmacy.dashboard'))
            ->assertOk();
    }

    public function test_dashboard_kpis_use_pharmacy_sales_and_include_expired_alerts(): void
    {
        $product = $this->makeProduct([
            'price' => 50,
            'cost' => 20,
            'stock' => 10,
            'expires_at' => now()->subDays(2)->toDateString(),
        ]);
        $okProduct = $this->makeProduct([
            'name' => 'OK Med',
            'slug' => 'ok-'.Str::lower(Str::random(6)),
            'price' => 40,
            'cost' => 10,
            'stock' => 8,
            'expires_at' => now()->addDays(120)->toDateString(),
        ]);

        $order = Order::query()->create([
            'user_id' => $this->admin->id,
            'cashier_id' => $this->admin->id,
            'order_number' => 'POS-KPI-1',
            'subtotal' => 50,
            'tax' => 0,
            'shipping' => 0,
            'discount' => 0,
            'total' => 50,
            'total_pv' => 0,
            'status' => 'completed',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'source' => 'pos',
            'paid_at' => now(),
        ]);

        app(PharmacyOpsService::class)->recordPosSale(
            $order,
            [['product_id' => $okProduct->id, 'quantity' => 1, 'unit_price' => 50, 'unit_cost' => 20]],
            ['payment_method' => 'cash', 'customer_name' => 'Client KPI'],
            $this->admin
        );

        $response = $this->actingAs($this->admin)
            ->get(route('admin.pharmacy.dashboard', [
                'from' => now()->startOfMonth()->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk();

        $response->assertViewHas('salesTotal', 50.0);
        $response->assertViewHas('cogs', 20.0);
        $response->assertViewHas('profit', 30.0);
        $response->assertViewHas('marginRate', 60.0);
        $response->assertViewHas('patientCollected', 50.0);
        $response->assertViewHas('expired', fn ($v) => (int) $v >= 1);
        $response->assertSee('Chiffre d’affaires', false);
        $response->assertSee('Bénéfice brut', false);
        $response->assertSee('Créances assurances', false);
        $response->assertSee('PÉRIMÉ', false);
        $response->assertSee($product->name, false);

        $this->assertTrue(Product::query()->expired()->whereKey($product->id)->exists());
        $this->assertTrue(Product::query()->expiringSoon()->whereKey($okProduct->id)->doesntExist());
    }

    public function test_purchase_auto_generates_invoice_when_empty(): void
    {
        $supplier = Supplier::query()->create(['name' => 'Dist Auto', 'is_active' => true]);
        $product = $this->makeProduct(['stock' => 1, 'cost' => 2]);

        $this->actingAs($this->admin)->post(route('admin.pharmacy.purchases.store'), [
            'purchased_at' => now()->toDateString(),
            'invoice_number' => '',
            'supplier_id' => $supplier->id,
            'paid_amount' => 0,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 3],
            ],
        ])->assertRedirect();

        $purchase = Purchase::query()->latest('id')->first();
        $this->assertNotNull($purchase);
        $this->assertNotEmpty($purchase->invoice_number);
        $this->assertStringStartsWith('ACH-', $purchase->invoice_number);
        $this->assertSame('unpaid', $purchase->status);
        $this->assertEqualsWithDelta(6.0, $purchase->remainingAmount(), 0.01);
    }

    public function test_purchase_receives_stock_and_updates_cost(): void
    {
        $supplier = Supplier::query()->create(['name' => 'Pharma Dist', 'is_active' => true]);
        $product = $this->makeProduct(['stock' => 5, 'cost' => 4]);

        $response = $this->actingAs($this->admin)->post(route('admin.pharmacy.purchases.store'), [
            'purchased_at' => now()->toDateString(),
            'invoice_number' => 'F-100',
            'supplier_id' => $supplier->id,
            'paid_amount' => 50,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 5],
            ],
        ]);

        $purchase = Purchase::query()->first();
        $this->assertNotNull($purchase);
        $response->assertRedirect(route('admin.pharmacy.purchases.show', $purchase));

        $product->refresh();
        $this->assertSame(15, (int) $product->stock);
        $this->assertEquals(5.0, (float) $product->cost);
        $this->assertSame('paid', $purchase->status);
        $this->assertTrue(
            StockMovement::query()
                ->where('product_id', $product->id)
                ->where('type', StockMovement::TYPE_ENTRY)
                ->exists()
        );
    }

    public function test_registers_and_insurers_crud(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.pharmacy.registers.suppliers.store'), [
                'name' => 'Grossiste B',
                'phone' => '099',
            ])
            ->assertRedirect(route('admin.pharmacy.registers.index', ['tab' => 'suppliers']));

        $this->assertDatabaseHas('pharmacy_suppliers', ['name' => 'Grossiste B']);

        $this->actingAs($this->admin)
            ->post(route('admin.pharmacy.insurers.store'), [
                'name' => 'SONAS',
                'coverage_rate' => 0.7,
            ])
            ->assertRedirect();

        $insurer = Insurer::query()->where('name', 'SONAS')->first();
        $this->assertNotNull($insurer);

        $this->actingAs($this->admin)
            ->post(route('admin.pharmacy.registers.patients.store'), [
                'name' => 'Patient X',
                'insurer_id' => $insurer->id,
            ])
            ->assertRedirect(route('admin.pharmacy.registers.index', ['tab' => 'patients']));

        $this->assertDatabaseHas('pharmacy_patients', ['name' => 'Patient X']);
    }

    public function test_record_pos_sale_snapshots_cost_profit_and_insurance_split(): void
    {
        $insurer = Insurer::query()->create([
            'name' => 'MUTUELLE 80',
            'coverage_rate' => 0.8,
            'is_active' => true,
        ]);
        $patient = Patient::query()->create([
            'name' => 'Jean Assuré',
            'insurer_id' => $insurer->id,
            'is_active' => true,
        ]);
        $product = $this->makeProduct(['price' => 100, 'cost' => 40, 'stock' => 20]);

        $order = Order::query()->create([
            'user_id' => $this->admin->id,
            'cashier_id' => $this->admin->id,
            'order_number' => 'POS-TEST-001',
            'subtotal' => 100,
            'tax' => 0,
            'shipping' => 0,
            'discount' => 0,
            'total' => 100,
            'total_pv' => 0,
            'status' => 'completed',
            'payment_status' => 'completed',
            'payment_method' => 'insurance',
            'source' => 'pos',
            'paid_at' => now(),
        ]);

        $sale = app(PharmacyOpsService::class)->recordPosSale(
            $order,
            [[
                'product_id' => $product->id,
                'quantity' => 1,
                'unit_price' => 100,
                'unit_cost' => 40,
            ]],
            [
                'payment_method' => 'insurance',
                'patient_tender' => 'cash',
                'patient_id' => $patient->id,
                'insurer_id' => $insurer->id,
                'customer_name' => $patient->name,
            ],
            $this->admin
        );

        $this->assertInstanceOf(Sale::class, $sale);
        $this->assertSame($order->id, (int) $sale->order_id);
        $this->assertEqualsWithDelta(100.0, (float) $sale->total_amount, 0.01);
        $this->assertEqualsWithDelta(80.0, (float) $sale->insurance_amount, 0.01);
        $this->assertEqualsWithDelta(20.0, (float) $sale->patient_amount, 0.01);
        $this->assertEqualsWithDelta(40.0, (float) $sale->cost_amount, 0.01);
        $this->assertEqualsWithDelta(60.0, (float) $sale->profit_amount, 0.01);
        $this->assertSame('cash', $sale->patient_tender);

        $item = SaleItem::query()->where('sale_id', $sale->id)->first();
        $this->assertNotNull($item);
        $this->assertEqualsWithDelta(40.0, (float) $item->unit_cost, 0.01);
        $this->assertEqualsWithDelta(60.0, (float) $item->profit, 0.01);
        $this->assertEqualsWithDelta(80.0, (float) $item->insurance_share, 0.01);
        $this->assertEqualsWithDelta(20.0, (float) $item->patient_share, 0.01);

        // Ticket modérateur en espèces → recette caisse = part patient
        $cash = CashEntry::query()->where('sale_id', $sale->id)->first();
        $this->assertNotNull($cash);
        $this->assertSame('sales_receipt', $cash->category);
        $this->assertEqualsWithDelta(20.0, (float) $cash->amount_in, 0.01);

        // Snapshot figé : changer le coût produit ne recalcule pas la vente.
        $product->update(['cost' => 10]);
        $item->refresh();
        $this->assertEqualsWithDelta(40.0, (float) $item->unit_cost, 0.01);
        $this->assertEqualsWithDelta(60.0, (float) $item->profit, 0.01);
    }

    public function test_pos_checkout_creates_pharmacy_sale_linked_to_order(): void
    {
        Role::firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']);
        $cashier = User::factory()->create(['is_active' => true, 'phone' => 'cash-'.Str::random(6)]);
        $cashier->assignRole('cashier');

        $sponsor = User::factory()->create([
            'is_active' => true,
            'sponsor_id' => 'PHARMA01',
            'user_type' => 'member',
            'phone' => 'spon-'.Str::random(6),
        ]);

        $product = $this->makeProduct(['price' => 50, 'cost' => 20, 'stock' => 10]);
        $cart = [[
            'id' => $product->id,
            'type' => 'product',
            'name' => $product->name,
            'price' => 50.0,
            'source' => 'pos',
            'source_label' => 'POS',
            'pv_value' => 0.0,
            'bv_value' => 0.0,
            'quantity' => 2,
        ]];

        $this->actingAs($cashier)
            ->withSession(['pos_cart' => $cart])
            ->post(route('cashier.checkout.order'), [
                'name' => 'Client Pharma',
                'phone' => '+243911111111',
                'sponsor_code' => $sponsor->sponsor_id,
                'commission_amount' => 0,
                'payment_method' => 'mobile_money',
                'pharmacy_customer_name' => 'Client comptoir',
            ])
            ->assertRedirect();

        $order = Order::query()->latest('id')->first();
        $this->assertNotNull($order);
        $this->assertSame('mobile_money', $order->payment_method);

        $sale = Sale::query()->where('order_id', $order->id)->first();
        $this->assertNotNull($sale);
        $this->assertSame('mobile_money', $sale->payment_method);
        $this->assertEqualsWithDelta(100.0, (float) $sale->total_amount, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $sale->insurance_amount, 0.01);
        $this->assertEqualsWithDelta(100.0, (float) $sale->patient_amount, 0.01);
        $this->assertEqualsWithDelta(40.0, (float) $sale->cost_amount, 0.01);
        $this->assertEqualsWithDelta(60.0, (float) $sale->profit_amount, 0.01);

        $product->refresh();
        $this->assertSame(8, (int) $product->stock);

        // Mobile Money : pas d'entrée caisse espèces
        $this->assertFalse(
            CashEntry::query()->where('sale_id', $sale->id)->exists()
        );
    }

    public function test_cash_pos_sale_creates_cash_journal_entry(): void
    {
        Role::firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']);
        $cashier = User::factory()->create(['is_active' => true, 'phone' => 'cash2-'.Str::random(6)]);
        $cashier->assignRole('cashier');
        $sponsor = User::factory()->create([
            'is_active' => true,
            'sponsor_id' => 'PHARMA02',
            'user_type' => 'member',
            'phone' => 'spon2-'.Str::random(6),
        ]);

        Setting::current()->update(['cash_float' => 100]);
        $product = $this->makeProduct(['price' => 25, 'cost' => 10, 'stock' => 5]);

        $this->actingAs($cashier)
            ->withSession(['pos_cart' => [[
                'id' => $product->id,
                'type' => 'product',
                'name' => $product->name,
                'price' => 25.0,
                'source' => 'pos',
                'pv_value' => 0.0,
                'bv_value' => 0.0,
                'quantity' => 1,
            ]]])
            ->post(route('cashier.checkout.order'), [
                'name' => 'Client Cash',
                'phone' => '+243922222222',
                'sponsor_code' => $sponsor->sponsor_id,
                'commission_amount' => 0,
                'payment_method' => 'cash',
            ])
            ->assertRedirect();

        $sale = Sale::query()->latest('id')->first();
        $this->assertNotNull($sale);
        $this->assertSame('cash', $sale->payment_method);

        $entry = CashEntry::query()->where('sale_id', $sale->id)->first();
        $this->assertNotNull($entry);
        $this->assertSame('sales_receipt', $entry->category);
        $this->assertEqualsWithDelta(25.0, (float) $entry->amount_in, 0.01);
        $this->assertEqualsWithDelta(125.0, CashEntry::currentBalance(), 0.01);
    }

    public function test_insurer_payment_reduces_outstanding_receivable(): void
    {
        $insurer = Insurer::query()->create([
            'name' => 'SONAS PAY',
            'coverage_rate' => 0.5,
            'is_active' => true,
        ]);
        $product = $this->makeProduct(['price' => 100, 'cost' => 30, 'stock' => 10]);

        $order = Order::query()->create([
            'user_id' => $this->admin->id,
            'cashier_id' => $this->admin->id,
            'order_number' => 'POS-TEST-INS',
            'subtotal' => 100,
            'tax' => 0,
            'shipping' => 0,
            'discount' => 0,
            'total' => 100,
            'total_pv' => 0,
            'status' => 'completed',
            'payment_status' => 'completed',
            'payment_method' => 'insurance',
            'source' => 'pos',
            'paid_at' => now(),
        ]);

        app(PharmacyOpsService::class)->recordPosSale(
            $order,
            [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100, 'unit_cost' => 30]],
            [
                'payment_method' => 'insurance',
                'patient_tender' => 'card',
                'insurer_id' => $insurer->id,
                'customer_name' => 'Patient Y',
            ],
            $this->admin
        );

        $this->assertEqualsWithDelta(50.0, $insurer->fresh()->billedAmount(), 0.01);
        $this->assertEqualsWithDelta(50.0, $insurer->fresh()->outstandingReceivable(), 0.01);
        $this->assertFalse(CashEntry::query()->whereHas('sale', fn ($q) => $q->where('insurer_id', $insurer->id))->exists());

        $this->actingAs($this->admin)
            ->post(route('admin.pharmacy.insurers.payments.store', $insurer), [
                'paid_at' => now()->toDateString(),
                'amount' => 30,
                'reference' => 'VIR-001',
            ])
            ->assertRedirect(route('admin.pharmacy.insurers.index'));

        $this->assertDatabaseHas('pharmacy_insurer_payments', [
            'insurer_id' => $insurer->id,
            'amount' => 30,
            'reference' => 'VIR-001',
        ]);
        $this->assertEqualsWithDelta(30.0, $insurer->fresh()->paidAmount(), 0.01);
        $this->assertEqualsWithDelta(20.0, $insurer->fresh()->outstandingReceivable(), 0.01);
        $this->assertSame(1, InsurerPayment::query()->where('insurer_id', $insurer->id)->count());
    }
}
