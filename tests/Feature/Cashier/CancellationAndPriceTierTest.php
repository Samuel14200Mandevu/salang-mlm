<?php

namespace Tests\Feature\Cashier;

use App\Models\Commission;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Pharmacy\CashEntry;
use App\Models\Pharmacy\Insurer;
use App\Models\Pharmacy\Patient;
use App\Models\Pharmacy\Sale;
use App\Models\Product;
use App\Models\User;
use App\Models\Wallet;
use App\Services\PvManagementService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CancellationAndPriceTierTest extends TestCase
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

    private function createAdmin(): User
    {
        $admin = User::factory()->create([
            'is_active' => true,
            'phone' => 'admin-'.Str::random(8),
        ]);
        $admin->assignRole('admin');

        return $admin;
    }

    private function createCashier(): User
    {
        $cashier = User::factory()->create([
            'is_active' => true,
            'phone' => 'cashier-'.Str::random(8),
        ]);
        $cashier->assignRole('cashier');

        return $cashier;
    }

    private function createSponsor(string $code): User
    {
        $sponsor = User::factory()->create([
            'is_active' => true,
            'sponsor_id' => $code,
            'user_type' => 'member',
            'phone' => 'sponsor-'.Str::random(8),
            'kyc_status' => 'verified',
        ]);
        Wallet::create([
            'user_id' => $sponsor->id,
            'balance' => 0,
            'pending_balance' => 0,
            'total_withdrawn' => 0,
            'total_deposited' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        return $sponsor;
    }

    private function ensureMemberPriceColumn(): void
    {
        if (! Schema::hasColumn('products', 'member_price')) {
            Schema::table('products', function ($table) {
                $table->decimal('member_price', 15, 2)->nullable();
            });
        }
    }

    private function createProduct(float $stock = 10, float $price = 40, ?float $memberPrice = null): Product
    {
        if ($memberPrice !== null) {
            $this->ensureMemberPriceColumn();
        }

        $payload = [
            'name' => 'Produit cancel',
            'slug' => 'cancel-'.Str::lower(Str::random(8)),
            'price' => $price,
            'stock' => $stock,
            'sku' => 'SKU-'.Str::upper(Str::random(6)),
            'is_active' => true,
        ];
        if ($memberPrice !== null) {
            $payload['member_price'] = $memberPrice;
        }

        return Product::create($payload);
    }

    public function test_admin_update_status_blocks_direct_cancel_without_request(): void
    {
        $admin = $this->createAdmin();
        $order = Order::query()->create([
            'user_id' => User::factory()->create()->id,
            'order_number' => 'POS-BLK-'.Str::upper(Str::random(5)),
            'subtotal' => 40,
            'total' => 40,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->put(route('admin.orders.update-status', $order), ['status' => 'cancelled'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_admin_handle_cancellation_restores_stock_and_cancels_pharmacy_mirror(): void
    {
        if (! Schema::hasTable('pharmacy_sales')) {
            $this->markTestSkipped('Module pharmacie absent.');
        }

        $admin = $this->createAdmin();
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('CANCSP01');
        $product = $this->createProduct(8, 40);

        $client = User::factory()->create([
            'user_type' => 'client',
            'phone' => '+243900111000',
            'is_active' => true,
        ]);

        $order = Order::query()->create([
            'user_id' => $client->id,
            'cashier_id' => $cashier->id,
            'order_number' => 'POS-CAN-'.Str::upper(Str::random(5)),
            'subtotal' => 40,
            'total' => 40,
            'status' => 'completed',
            'payment_status' => 'completed',
            'source' => 'pos',
            'metadata' => [
                'cancellation_request' => [
                    'status' => 'pending',
                    'reason' => 'Erreur caisse test annulation complete.',
                    'requested_at' => now()->toIso8601String(),
                    'requested_by' => $cashier->id,
                ],
                'commission_amount' => 0,
            ],
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 2,
            'price' => 20,
            'total' => 40,
            'options' => ['portion' => 'full'],
        ]);

        // Simuler stock déjà consommé
        $product->update(['stock' => 6]);

        $insurer = Insurer::query()->create([
            'name' => 'Assureur Test',
            'coverage_rate' => 0.8,
            'is_active' => true,
        ]);
        $patient = Patient::query()->create([
            'name' => 'Patient Test',
            'phone' => '0999888777',
            'insurer_id' => $insurer->id,
        ]);

        $sale = Sale::query()->create([
            'order_id' => $order->id,
            'sold_at' => now()->toDateString(),
            'ticket_number' => 'T-9'.random_int(100, 999),
            'status' => Sale::STATUS_COMPLETED,
            'patient_id' => $patient->id,
            'customer_name' => 'Patient Test',
            'payment_method' => 'insurance',
            'patient_tender' => 'cash',
            'insurer_id' => $insurer->id,
            'coverage_rate' => 0.8,
            'total_amount' => 40,
            'insurance_amount' => 32,
            'patient_amount' => 8,
            'cost_amount' => 10,
            'profit_amount' => 30,
            'user_id' => $cashier->id,
        ]);

        CashEntry::query()->create([
            'entry_date' => now()->toDateString(),
            'label' => 'Recette POS '.$sale->ticket_number,
            'category' => 'sales_receipt',
            'amount_in' => 8,
            'amount_out' => 0,
            'sale_id' => $sale->id,
            'user_id' => $cashier->id,
        ]);

        $this->assertEqualsWithDelta(40.0, $patient->totalPurchases(), 0.01);
        $this->assertEqualsWithDelta(32.0, $insurer->billedAmount(), 0.01);

        $this->actingAs($admin)
            ->put(route('admin.orders.handle-cancellation', $order), [
                'action' => 'approve',
            ])
            ->assertRedirect();

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertEqualsWithDelta(8.0, (float) $product->fresh()->stock, 0.01);

        $sale->refresh();
        $this->assertSame(Sale::STATUS_CANCELLED, $sale->status);
        $this->assertEqualsWithDelta(0.0, $patient->fresh()->totalPurchases(), 0.01);
        $this->assertEqualsWithDelta(0.0, $insurer->fresh()->billedAmount(), 0.01);

        $this->assertTrue(
            CashEntry::query()
                ->where('sale_id', $sale->id)
                ->where('amount_out', 8)
                ->exists()
        );
    }

    public function test_cancellation_rolls_back_when_pv_reverse_fails(): void
    {
        $admin = $this->createAdmin();
        $cashier = $this->createCashier();
        $product = $this->createProduct(5, 40);

        $order = Order::query()->create([
            'user_id' => User::factory()->create()->id,
            'cashier_id' => $cashier->id,
            'order_number' => 'POS-PVF-'.Str::upper(Str::random(5)),
            'subtotal' => 40,
            'total' => 40,
            'status' => 'completed',
            'payment_status' => 'completed',
            'source' => 'pos',
            'metadata' => [
                'cancellation_request' => [
                    'status' => 'pending',
                    'reason' => 'Test rollback PV reverse failure case.',
                    'requested_at' => now()->toIso8601String(),
                    'requested_by' => $cashier->id,
                ],
            ],
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 40,
            'total' => 40,
            'options' => ['portion' => 'full'],
        ]);
        $product->update(['stock' => 4]);

        $this->mock(PvManagementService::class, function ($mock) {
            $mock->shouldReceive('reversePvFromSale')
                ->once()
                ->andThrow(new \RuntimeException('PV reverse mock failure'));
        });

        $this->actingAs($admin)
            ->put(route('admin.orders.handle-cancellation', $order), [
                'action' => 'approve',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('completed', $order->fresh()->status);
        $this->assertEqualsWithDelta(4.0, (float) $product->fresh()->stock, 0.01);
    }

    public function test_price_tier_toggle_recalculates_all_cart_lines(): void
    {
        $cashier = $this->createCashier();
        $this->ensureMemberPriceColumn();
        $product = $this->createProduct(10, 40, 30);

        $cart = [[
            'id' => $product->id,
            'type' => 'product',
            'name' => $product->name,
            'price' => 40.0,
            'quantity' => 1,
            'portion' => 'full',
            'price_tier' => 'normal',
            'pv_value' => 0,
            'bv_value' => 0,
        ]];

        $response = $this->actingAs($cashier)
            ->withSession([
                'pos_cart' => $cart,
                'pos_price_tier' => 'normal',
            ])
            ->postJson(route('cashier.cart.price-tier'), [
                'price_tier' => 'member',
            ]);

        $response->assertOk()
            ->assertJsonPath('price_tier', 'member')
            ->assertJsonPath('cart.0.price_tier', 'member');

        $this->assertEqualsWithDelta(30.0, (float) $response->json('cart.0.price'), 0.01);
        $this->assertSame('member', session('pos_price_tier'));
    }
}
