<?php

namespace Tests\Feature\Cashier;

use App\Models\Commission;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Notifications\CommissionPaidNotification;
use App\Notifications\GuichetWithdrawalCompletedNotification;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CashPosRemittanceTest extends TestCase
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

    private function createProduct(): Product
    {
        return Product::create([
            'name' => 'Produit cash pos',
            'slug' => 'cash-pos-'.Str::lower(Str::random(6)),
            'price' => 40,
            'cost' => 15,
            'stock' => 20,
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
            'pv_value' => 10.0,
            'bv_value' => 0.0,
            'quantity' => 1,
        ]];
    }

    public function test_member_tier_with_member_price_does_not_create_cash_pos(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('CASHMEM01');
        $product = $this->createProduct();
        if (\Illuminate\Support\Facades\Schema::hasColumn('products', 'member_price')) {
            $product->forceFill(['member_price' => 32])->save();
        } else {
            \Illuminate\Support\Facades\Schema::table('products', function ($table) {
                $table->decimal('member_price', 15, 2)->nullable();
            });
            $product->forceFill(['member_price' => 32])->save();
        }

        $this->actingAs($cashier)
            ->withSession(['pos_cart' => $this->cartFor($product)])
            ->post(route('cashier.checkout.order'), [
                'name' => 'Client Membre',
                'phone' => '+243900777888',
                'sponsor_code' => $sponsor->sponsor_id,
                'price_tier' => 'member',
                'commission_amount' => 10,
            ])
            ->assertRedirect();

        $this->assertSame(0, Commission::where('type', 'cash_pos')->where('user_id', $sponsor->id)->count());
        $this->assertEqualsWithDelta(0.0, (float) $sponsor->fresh()->wallet->balance, 0.01);
    }

    public function test_member_tier_without_member_price_allows_cash_pos_as_normal(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('CASHMEM02');
        $product = $this->createProduct();

        $this->actingAs($cashier)
            ->withSession(['pos_cart' => $this->cartFor($product)])
            ->post(route('cashier.checkout.order'), [
                'name' => 'Client Sans Prix Membre',
                'phone' => '+243900777889',
                'sponsor_code' => $sponsor->sponsor_id,
                'price_tier' => 'member',
                'commission_amount' => 10,
            ])
            ->assertRedirect();

        $this->assertSame(1, Commission::where('type', 'cash_pos')->where('user_id', $sponsor->id)->count());
        $this->assertEqualsWithDelta(10.0, (float) $sponsor->fresh()->wallet->balance, 0.01);
    }

    public function test_absent_sponsor_credits_wallet_without_immediate_withdrawal(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('CASHABS01');
        $product = $this->createProduct();

        $this->actingAs($cashier)
            ->withSession(['pos_cart' => $this->cartFor($product)])
            ->post(route('cashier.checkout.order'), [
                'name' => 'Client Abs',
                'phone' => '+243900111222',
                'sponsor_code' => $sponsor->sponsor_id,
                'price_tier' => 'normal',
                'commission_amount' => 10,
            ])
            ->assertRedirect();

        $commission = Commission::where('type', 'cash_pos')->where('user_id', $sponsor->id)->first();
        $this->assertNotNull($commission);
        $this->assertSame('paid', $commission->status);
        $this->assertEqualsWithDelta(10.0, (float) $sponsor->fresh()->wallet->balance, 0.01);
        $this->assertSame(0, Withdrawal::where('user_id', $sponsor->id)->count());
    }

    public function test_present_sponsor_remits_cash_immediately_at_sale(): void
    {
        Notification::fake();

        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('CASHPRES01');
        $product = $this->createProduct();

        $this->actingAs($cashier)
            ->withSession(['pos_cart' => $this->cartFor($product)])
            ->post(route('cashier.checkout.order'), [
                'name' => 'Client Pres',
                'phone' => '+243900333444',
                'sponsor_code' => $sponsor->sponsor_id,
                'price_tier' => 'normal',
                'commission_amount' => 8,
                'sponsor_present_for_cash' => '1',
            ])
            ->assertRedirect();

        $commission = Commission::where('type', 'cash_pos')->where('user_id', $sponsor->id)->first();
        $this->assertNotNull($commission);
        $this->assertSame('paid', $commission->status);

        $wallet = $sponsor->fresh()->wallet;
        $this->assertEqualsWithDelta(0.0, (float) $wallet->balance, 0.01);
        $this->assertEqualsWithDelta(8.0, (float) $wallet->total_withdrawn, 0.01);

        $withdrawal = Withdrawal::where('user_id', $sponsor->id)->where('method', 'guichet')->first();
        $this->assertNotNull($withdrawal);
        $this->assertSame('completed', $withdrawal->status);
        $this->assertStringContainsString('[bonus_phase=cash_pos]', (string) $withdrawal->notes);

        Notification::assertSentTo($sponsor, CommissionPaidNotification::class);
        Notification::assertSentTo($sponsor, GuichetWithdrawalCompletedNotification::class);
    }

    public function test_guichet_can_withdraw_cash_pos_phase_later(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('CASHLAT01');
        $product = $this->createProduct();

        $this->actingAs($cashier)
            ->withSession(['pos_cart' => $this->cartFor($product)])
            ->post(route('cashier.checkout.order'), [
                'name' => 'Client Later',
                'phone' => '+243900555666',
                'sponsor_code' => $sponsor->sponsor_id,
                'price_tier' => 'normal',
                'commission_amount' => 12,
            ])
            ->assertRedirect();

        $this->assertEqualsWithDelta(12.0, (float) $sponsor->fresh()->wallet->balance, 0.01);

        $this->actingAs($cashier)
            ->post(route('cashier.guichet.store'), [
                'user_id' => $sponsor->id,
                'amount' => 12,
                'bonus_phase' => 'cash_pos',
                'paid_on' => now()->toDateString(),
            ])
            ->assertRedirect();

        $withdrawal = Withdrawal::where('user_id', $sponsor->id)
            ->where('notes', 'like', '%[bonus_phase=cash_pos]%')
            ->latest('id')
            ->first();

        $this->assertNotNull($withdrawal);
        $this->assertSame('pending', $withdrawal->status);
        $this->assertEqualsWithDelta(0.0, (float) $sponsor->fresh()->wallet->balance, 0.01);
        $this->assertEqualsWithDelta(12.0, (float) $sponsor->fresh()->wallet->pending_balance, 0.01);
    }
}
