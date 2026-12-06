<?php

namespace Tests\Feature\Cashier;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PosClientDedupTest extends TestCase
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

    private function createSponsor(string $code): User
    {
        return User::factory()->create([
            'is_active' => true,
            'sponsor_id' => $code,
            'user_type' => 'member',
            'phone' => 'sponsor-'.Str::random(8),
        ]);
    }

    private function createProduct(): Product
    {
        return Product::create([
            'name' => 'Produit dedup',
            'slug' => 'produit-dedup-'.Str::lower(Str::random(6)),
            'price' => 25,
            'cost' => 10,
            'stock' => 50,
            'sku' => 'SKU-'.Str::upper(Str::random(6)),
            'is_active' => true,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function cartFor(Product $product): array
    {
        return [[
            'id' => $product->id,
            'type' => 'product',
            'name' => $product->name,
            'price' => (float) $product->price,
            'source' => 'pos',
            'source_label' => 'POS',
            'pv_value' => 15.0,
            'bv_value' => 0.0,
            'quantity' => 1,
        ]];
    }

    public function test_checkout_does_not_merge_homonyms_with_different_phones(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('DEDUP01');
        $product = $this->createProduct();

        $existing = User::factory()->create([
            'name' => 'Kahindo Tatu',
            'phone' => '98474883839',
            'email' => '98474883839@client.pos.local',
            'user_type' => 'client',
            'sponsor_id' => 'CLTOLD001',
            'parrain_id' => $sponsor->id,
            'is_active' => true,
        ]);
        Wallet::create([
            'user_id' => $existing->id,
            'balance' => 0,
            'pending_balance' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $response = $this->actingAs($cashier)
            ->withSession(['pos_cart' => $this->cartFor($product)])
            ->post(route('cashier.checkout.order'), [
                'name' => 'kahindo  tatu',
                'phone' => '976959709',
                'sponsor_code' => $sponsor->sponsor_id,
                'commission_amount' => 0,
            ]);

        $response->assertRedirect();
        $this->assertSame(2, User::where('user_type', 'client')->count());
        $this->assertSame(1, Order::count());
        $this->assertNotSame($existing->id, Order::first()->user_id);
    }

    public function test_checkout_reuses_existing_client_by_normalized_phone(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('DEDUP02');
        $product = $this->createProduct();

        $existing = User::factory()->create([
            'name' => 'Client Phone',
            'phone' => '243975746419',
            'email' => 'phone.client@test.com',
            'user_type' => 'client',
            'sponsor_id' => 'CLTPH001',
            'parrain_id' => $sponsor->id,
            'is_active' => true,
        ]);

        $this->actingAs($cashier)
            ->withSession(['pos_cart' => $this->cartFor($product)])
            ->post(route('cashier.checkout.order'), [
                'name' => 'Autre Nom',
                'phone' => '+243 975 746 419',
                'sponsor_code' => $sponsor->sponsor_id,
                'commission_amount' => 0,
            ])
            ->assertRedirect();

        $this->assertSame(1, User::where('user_type', 'client')->count());
        $this->assertSame($existing->id, Order::first()->user_id);
    }

    public function test_create_customer_reuses_by_phone_not_by_name(): void
    {
        $cashier = $this->createCashier();

        $existing = User::factory()->create([
            'name' => 'Alice Client',
            'phone' => '+243988877766',
            'email' => 'alice.client@test.com',
            'user_type' => 'client',
            'sponsor_id' => 'CLTALICE1',
            'is_active' => true,
        ]);

        // Même téléphone normalisé → réutilise
        $samePhone = $this->actingAs($cashier)
            ->postJson(route('cashier.customers.store'), [
                'name' => 'Alice Autre',
                'email' => 'alice.phone@test.com',
                'phone' => '243988877766',
            ]);

        $samePhone->assertOk()
            ->assertJson([
                'success' => true,
                'already_exists' => true,
                'customer' => ['id' => $existing->id],
            ]);

        // Même nom, autre téléphone → nouvelle fiche
        $newPhone = $this->actingAs($cashier)
            ->postJson(route('cashier.customers.store'), [
                'name' => 'Alice Client',
                'email' => 'alice.autre@test.com',
                'phone' => '0990000111',
            ]);

        $newPhone->assertOk()
            ->assertJson([
                'success' => true,
                'already_exists' => false,
            ]);

        $this->assertSame(2, User::where('user_type', 'client')->count());
        $this->assertDatabaseHas('users', ['email' => 'alice.autre@test.com']);
    }
}
