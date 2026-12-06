<?php

namespace Tests\Feature\Cashier;

use App\Models\Consultation;
use App\Models\Order;
use App\Models\Pharmacy\Patient;
use App\Models\Pharmacy\Sale;
use App\Models\Pharmacy\SaleItem;
use App\Models\Product;
use App\Models\User;
use App\Services\ConsultationSaleService;
use App\Services\Pharmacy\PharmacyOpsService;
use App\Services\ProductStockService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PrioritiesFourFiveTest extends TestCase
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
            'phone' => 'cashier-'.Str::random(8),
        ]);
        $cashier->assignRole('cashier');

        return $cashier;
    }

    private function createSponsor(string $code): User
    {
        return User::factory()->create([
            'is_active' => true,
            'sponsor_id' => $code,
            'user_type' => 'member',
            'phone' => 'sponsor-'.Str::random(8),
        ]);
    }

    private function createProduct(array $extra = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Produit P45',
            'slug' => 'p45-'.Str::lower(Str::random(8)),
            'price' => 40,
            'cost' => 10,
            'stock' => 10,
            'sku' => 'SKU-'.Str::upper(Str::random(6)),
            'is_active' => true,
        ], $extra));
    }

    public function test_pharmacy_sale_records_half_quantity_as_point_five(): void
    {
        if (! Schema::hasTable('pharmacy_sales')) {
            $this->markTestSkipped('Module pharmacie absent.');
        }

        $product = $this->createProduct(['cost' => 20]);
        $user = User::factory()->create();
        $order = Order::query()->create([
            'user_id' => $user->id,
            'order_number' => 'POS-HF-'.Str::upper(Str::random(5)),
            'subtotal' => 20,
            'total' => 20,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        // unit_price = tarif flacon ; quantity sera ramenée à 0.5 via portion half.
        $sale = app(PharmacyOpsService::class)->recordPosSale(
            $order,
            [[
                'product_id' => $product->id,
                'quantity' => 1,
                'portion' => 'half',
                'unit_price' => 40,
                'unit_cost' => 20,
            ]],
            [
                'payment_method' => 'cash',
                'customer_name' => 'Client Half',
            ],
            $user
        );

        $this->assertNotNull($sale);
        $item = SaleItem::query()->where('sale_id', $sale->id)->first();
        $this->assertNotNull($item);
        $this->assertEqualsWithDelta(0.5, (float) $item->quantity, 0.01);
        $this->assertEqualsWithDelta(10.0, (float) $item->cost_total, 0.01); // 20 × 0.5
        $this->assertEqualsWithDelta(20.0, (float) $item->line_total, 0.01); // 40 × 0.5
        $this->assertEqualsWithDelta(10.0, (float) $item->profit, 0.01);
    }

    public function test_services_only_consultation_reopens_on_cancel(): void
    {
        if (! Schema::hasTable('consultations')) {
            $this->markTestSkipped('Table consultations absente.');
        }

        $cashier = $this->createCashier();
        $orderId = 5555;

        $consultation = Consultation::query()->create([
            'cashier_id' => $cashier->id,
            'nom_complet' => 'Patient Services',
            'status' => 'completed',
            'recommended_products' => [],
            'seances_ceragem' => 3,
            'prix_ceragem' => 15,
            'services_payment' => [
                'ceragem' => [
                    'status' => ConsultationSaleService::STATUS_PURCHASED,
                    'order_id' => $orderId,
                    'seances_paid' => 2,
                    'amount_paid' => 30,
                    'prix' => 15,
                    'seances' => 3,
                    'payments' => [[
                        'order_id' => $orderId,
                        'seances' => 2,
                        'amount' => 30,
                        'at' => now()->toIso8601String(),
                    ]],
                ],
            ],
        ]);

        ConsultationSaleService::reopenLinesForCancelledOrder($consultation->fresh(), $orderId);
        $consultation->refresh();

        $ceragem = $consultation->services_payment['ceragem'] ?? [];
        $this->assertSame(ConsultationSaleService::STATUS_PENDING, $ceragem['status'] ?? null);
        $this->assertSame(0, (int) ($ceragem['seances_paid'] ?? -1));
    }

    public function test_expired_product_cannot_be_added_to_cart(): void
    {
        $cashier = $this->createCashier();
        $product = $this->createProduct([
            'expires_at' => now()->subDay()->toDateString(),
        ]);

        if (! Schema::hasColumn('products', 'expires_at')) {
            $this->markTestSkipped('Colonne expires_at absente.');
        }

        $response = $this->actingAs($cashier)
            ->postJson(route('cashier.cart.add'), [
                'product_id' => $product->id,
                'type' => 'product',
                'quantity' => 1,
            ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('périmé', (string) $response->json('message'));
    }

    public function test_expired_product_blocked_at_checkout(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('EXPBLOCK1');

        if (! Schema::hasColumn('products', 'expires_at')) {
            $this->markTestSkipped('Colonne expires_at absente.');
        }

        $product = $this->createProduct([
            'expires_at' => now()->subDays(2)->toDateString(),
        ]);

        $cart = [[
            'id' => $product->id,
            'type' => 'product',
            'name' => $product->name,
            'price' => 40,
            'quantity' => 1,
            'pv_value' => 0,
            'bv_value' => 0,
            'portion' => 'full',
            'price_tier' => 'normal',
        ]];

        $response = $this->actingAs($cashier)
            ->withSession(['pos_cart' => $cart])
            ->post(route('cashier.checkout.order'), [
                'name' => 'Client Exp',
                'phone' => '+243900000999',
                'sponsor_code' => $sponsor->sponsor_id,
                'commission_amount' => 0,
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame(0, Order::count());
        $this->assertEqualsWithDelta(10.0, (float) $product->fresh()->stock, 0.01);
    }

    public function test_patient_phone_normalized_unique(): void
    {
        if (! Schema::hasTable('pharmacy_patients')) {
            $this->markTestSkipped('Module pharmacie absent.');
        }

        if (! Schema::hasColumn('pharmacy_patients', 'phone_normalized')) {
            $this->markTestSkipped('Colonne phone_normalized absente.');
        }

        Patient::query()->create([
            'name' => 'Patient A',
            'phone' => '+243 970 111 222',
            'is_active' => true,
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        Patient::query()->create([
            'name' => 'Patient B',
            'phone' => '243970111222',
            'is_active' => true,
        ]);
    }

    public function test_cart_add_rechecks_expiry_on_quantity_increment(): void
    {
        $cashier = $this->createCashier();

        if (! Schema::hasColumn('products', 'expires_at')) {
            $this->markTestSkipped('Colonne expires_at absente.');
        }

        $product = $this->createProduct([
            'expires_at' => now()->addDays(10)->toDateString(),
        ]);

        $key = 'product_'.$product->id;
        $cart = [
            $key => [
                'id' => $product->id,
                'type' => 'product',
                'name' => $product->name,
                'price' => 40,
                'quantity' => 1,
                'portion' => 'full',
                'price_tier' => 'normal',
            ],
        ];

        // Le produit expire après avoir déjà été ajouté.
        $product->update(['expires_at' => now()->subDay()->toDateString()]);

        $response = $this->actingAs($cashier)
            ->withSession(['pos_cart' => $cart])
            ->postJson(route('cashier.cart.add'), [
                'product_id' => $product->id,
                'type' => 'product',
                'quantity' => 1,
            ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('périmé', (string) $response->json('message'));
        $this->assertSame(1, (int) (session('pos_cart')[$key]['quantity'] ?? 0));
    }

    public function test_handle_cancellation_is_idempotent_when_already_cancelled(): void
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create([
            'is_active' => true,
            'phone' => 'admin-'.Str::random(8),
        ]);
        $admin->assignRole('admin');

        $product = $this->createProduct(['stock' => 10]);
        $order = Order::query()->create([
            'user_id' => User::factory()->create()->id,
            'order_number' => 'POS-IDEM-'.Str::upper(Str::random(5)),
            'subtotal' => 40,
            'total' => 40,
            'status' => 'cancelled',
            'payment_status' => 'cancelled',
            'source' => 'pos',
            'metadata' => [
                'cancellation_request' => [
                    'status' => 'pending',
                    'reason' => 'Déjà annulée mais demande encore pending.',
                    'requested_at' => now()->toIso8601String(),
                ],
            ],
        ]);

        $stockBefore = (float) $product->fresh()->stock;

        $this->actingAs($admin)
            ->put(route('admin.orders.handle-cancellation', $order), [
                'action' => 'approve',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertEqualsWithDelta($stockBefore, (float) $product->fresh()->stock, 0.01);
    }

    public function test_pos_client_phone_normalized_unique(): void
    {
        if (! Schema::hasColumn('users', 'phone_normalized')) {
            $this->markTestSkipped('Colonne users.phone_normalized absente.');
        }

        User::factory()->create([
            'user_type' => 'client',
            'phone' => '+243 980 111 222',
            'is_active' => true,
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        User::factory()->create([
            'user_type' => 'client',
            'phone' => '243980111222',
            'is_active' => true,
        ]);
    }

    public function test_cashier_cannot_cancel_another_cashiers_order(): void
    {
        $cashierA = $this->createCashier();
        $cashierB = $this->createCashier();

        $order = Order::query()->create([
            'user_id' => User::factory()->create()->id,
            'cashier_id' => $cashierA->id,
            'created_by' => $cashierA->id,
            'order_number' => 'POS-SCOPE-'.Str::upper(Str::random(5)),
            'subtotal' => 40,
            'total' => 40,
            'status' => 'pending',
            'payment_status' => 'pending',
            'source' => 'pos',
            'metadata' => ['cashier_id' => $cashierA->id],
            'created_at' => now(),
        ]);

        $this->actingAs($cashierB)
            ->post(route('cashier.orders.cancel', $order->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_cashier_cannot_cancel_previous_day_own_order(): void
    {
        $cashier = $this->createCashier();

        $order = Order::query()->create([
            'user_id' => User::factory()->create()->id,
            'cashier_id' => $cashier->id,
            'created_by' => $cashier->id,
            'order_number' => 'POS-OLD-'.Str::upper(Str::random(5)),
            'subtotal' => 40,
            'total' => 40,
            'status' => 'pending',
            'payment_status' => 'pending',
            'source' => 'pos',
            'metadata' => ['cashier_id' => $cashier->id],
        ]);
        $order->forceFill([
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ])->saveQuietly();

        $this->actingAs($cashier)
            ->post(route('cashier.orders.cancel', $order->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_cashier_can_cancel_own_order_same_day(): void
    {
        $cashier = $this->createCashier();
        $product = $this->createProduct(['stock' => 5]);

        $order = Order::query()->create([
            'user_id' => User::factory()->create()->id,
            'cashier_id' => $cashier->id,
            'created_by' => $cashier->id,
            'order_number' => 'POS-OWN-'.Str::upper(Str::random(5)),
            'subtotal' => 40,
            'total' => 40,
            'status' => 'pending',
            'payment_status' => 'pending',
            'source' => 'pos',
            'metadata' => [
                'cashier_id' => $cashier->id,
                'commission_amount' => 0,
            ],
            'created_at' => now(),
        ]);

        \App\Models\OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 40,
            'total' => 40,
            'options' => ['portion' => 'full'],
        ]);
        $product->update(['stock' => 4]);

        $this->actingAs($cashier)
            ->post(route('cashier.orders.cancel', $order->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertEqualsWithDelta(5.0, (float) $product->fresh()->stock, 0.01);
    }
}
