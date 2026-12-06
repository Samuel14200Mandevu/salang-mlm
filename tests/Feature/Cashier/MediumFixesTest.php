<?php

namespace Tests\Feature\Cashier;

use App\Models\Consultation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\ConsultationSaleService;
use App\Services\ProductStockService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MediumFixesTest extends TestCase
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

    private function createProduct(float $stock = 10): Product
    {
        return Product::create([
            'name' => 'Produit medium',
            'slug' => 'med-'.Str::lower(Str::random(8)),
            'price' => 40,
            'stock' => $stock,
            'sku' => 'SKU-'.Str::upper(Str::random(6)),
            'is_active' => true,
        ]);
    }

    public function test_half_portion_consumes_half_unit_and_restores_on_cancel(): void
    {
        $product = $this->createProduct(5);
        $user = User::factory()->create();
        $order = Order::query()->create([
            'user_id' => $user->id,
            'order_number' => 'POS-HALF-'.Str::upper(Str::random(5)),
            'subtotal' => 20,
            'total' => 20,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'name' => $product->name.' (1/2)',
            'quantity' => 1,
            'price' => 20,
            'total' => 20,
            'options' => ['portion' => 'half'],
        ]);

        $service = app(ProductStockService::class);
        $service->consumeForSale($product->id, 1, $order, $product->name, 'half');

        $this->assertEqualsWithDelta(4.5, (float) $product->fresh()->stock, 0.01);

        $service->restoreForCancelledOrder($order->fresh());

        $this->assertEqualsWithDelta(5.0, (float) $product->fresh()->stock, 0.01);
    }

    public function test_reopen_consultation_lines_for_cancelled_order(): void
    {
        if (! Schema::hasTable('consultations')) {
            $this->markTestSkipped('Table consultations absente.');
        }

        $cashier = $this->createCashier();
        $lineKey = (string) Str::uuid();
        $orderId = 4242;

        $consultation = Consultation::query()->create([
            'cashier_id' => $cashier->id,
            'nom_complet' => 'Patient Test',
            'status' => 'completed',
            'recommended_products' => [[
                'line_key' => $lineKey,
                'product_id' => 1,
                'produit' => 'Produit',
                'status' => ConsultationSaleService::STATUS_PURCHASED,
                'order_id' => $orderId,
                'purchased_at' => now()->toIso8601String(),
                'portion' => 'full',
                'prix' => 40,
            ]],
        ]);

        ConsultationSaleService::reopenLinesForCancelledOrder($consultation->fresh(), $orderId);

        $consultation->refresh();
        $line = collect($consultation->recommended_products)->firstWhere('line_key', $lineKey);

        $this->assertSame(ConsultationSaleService::STATUS_PENDING, $line['status'] ?? null);
        $this->assertArrayNotHasKey('order_id', $line ?? []);
    }
}
