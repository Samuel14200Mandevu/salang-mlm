<?php

namespace Tests\Feature\Cashier;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\PvManagementService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PosSaleCriticalFixesTest extends TestCase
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

    private function ensureProductPvColumn(): void
    {
        if (! Schema::hasColumn('products', 'pv_value')) {
            Schema::table('products', function (Blueprint $table) {
                $table->integer('pv_value')->default(0);
            });
        }
    }

    private function createProduct(int $stock = 10, float $price = 40.00, int $pv = 0): Product
    {
        if ($pv > 0) {
            $this->ensureProductPvColumn();
        }

        $payload = [
            'name' => 'Produit critique',
            'slug' => 'crit-'.Str::lower(Str::random(8)),
            'price' => $price,
            'stock' => $stock,
            'sku' => 'SKU-'.Str::upper(Str::random(6)),
            'is_active' => true,
        ];

        if ($pv > 0) {
            $payload['pv_value'] = $pv;
        }

        return Product::create($payload);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function cartFor(Product $product, int $qty = 1, float $pv = 20.0): array
    {
        return [[
            'id' => $product->id,
            'type' => 'product',
            'name' => $product->name,
            'price' => (float) $product->price,
            'source' => 'pos',
            'source_label' => 'POS',
            'pv_value' => $pv,
            'bv_value' => 0.0,
            'quantity' => $qty,
            'portion' => 'full',
            'price_tier' => 'normal',
        ]];
    }

    public function test_pos_sale_route_redirects_to_checkout_with_session_cart(): void
    {
        $cashier = $this->createCashier();
        $product = $this->createProduct();

        $response = $this->actingAs($cashier)
            ->get(route('cashier.pos.sale', $product));

        $response->assertRedirect(route('cashier.checkout'));
        $this->assertSame(0, Order::count());
        $this->assertSame($product->id, (int) (session('pos_cart')[0]['id'] ?? 0));
    }

    public function test_checkout_ignores_forged_cart_query_parameter(): void
    {
        $cashier = $this->createCashier();
        $product = $this->createProduct();

        $forged = base64_encode(json_encode([[
            'id' => $product->id,
            'type' => 'product',
            'name' => 'Prix pirate',
            'price' => 0.01,
            'pv_value' => 999,
            'quantity' => 1,
        ]]));

        $response = $this->actingAs($cashier)
            ->get(route('cashier.checkout', ['cart' => $forged]));

        $response->assertOk();
        $this->assertTrue(
            empty(session('pos_cart')),
            'Le paramètre ?cart= ne doit plus remplir la session'
        );
        $response->assertDontSee('Prix pirate');
    }

    public function test_pv_credit_failure_rolls_back_entire_checkout_order(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('PVFAIL01');
        $product = $this->createProduct(5, 40.00, 20);

        $this->mock(PvManagementService::class, function ($mock) {
            $mock->shouldReceive('addPvFromSale')
                ->once()
                ->andThrow(new \RuntimeException('PV mock failure'));
            $mock->shouldReceive('reversePvFromSale')->never();
        });

        $response = $this->actingAs($cashier)
            ->withSession(['pos_cart' => $this->cartFor($product, 1, 20.0)])
            ->post(route('cashier.checkout.order'), [
                'name' => 'Client PV Fail',
                'phone' => '+243955555555',
                'sponsor_code' => $sponsor->sponsor_id,
                'price_tier' => 'normal',
                'commission_amount' => 0,
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame(0, Order::count());
        $this->assertSame(5, (int) $product->fresh()->stock);
    }
}
