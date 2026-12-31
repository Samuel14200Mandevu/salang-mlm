<?php

namespace Tests\Feature\Cashier;

use App\Models\Order;
use App\Models\Package;
use App\Models\Rank;
use App\Models\User;
use App\Models\Wallet;
use App\Services\CashierDailyCashService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PosClientAdhesionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Queue::fake();

        Rank::create([
            'level' => 1,
            'name' => 'Distributeur',
            'slug' => 'distributor',
            'min_pv' => 0,
            'min_bv' => 0,
            'bonus_percentage' => 6,
            'is_active' => true,
        ]);

        Role::firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);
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

    public function test_search_pos_clients_returns_only_clients(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('SPON001');

        $client = User::factory()->create([
            'name' => 'Alice Client',
            'phone' => '+243988877766',
            'email' => 'alice.client@test.com',
            'user_type' => 'client',
            'sponsor_id' => 'CLTALICE1',
            'parrain_id' => $sponsor->id,
            'is_active' => true,
        ]);

        User::factory()->create([
            'name' => 'Alice Membre',
            'phone' => '+243988877700',
            'user_type' => 'member',
            'sponsor_id' => '123456',
            'is_active' => true,
        ]);

        $response = $this->actingAs($cashier)
            ->getJson(route('cashier.members.pos-clients', ['q' => 'Alice']));

        $response->assertOk();
        $data = $response->json();
        $this->assertCount(1, $data);
        $this->assertSame($client->id, $data[0]['id']);
        $this->assertSame('CLTALICE1', $data[0]['client_code']);
        $this->assertSame('SPON001', $data[0]['member_code']);
    }

    public function test_adhesion_upgrades_existing_pos_client_to_member(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('SPON002');
        $package = Package::where('slug', 'bronze')->firstOrFail();

        $client = User::factory()->create([
            'name' => 'Bob Client',
            'phone' => '+243977766655',
            'email' => 'bob.client@test.com',
            'user_type' => 'client',
            'sponsor_id' => 'CLTBOB001',
            'parrain_id' => $sponsor->id,
            'is_active' => true,
            'rank_level' => 0,
        ]);

        Wallet::create([
            'user_id' => $client->id,
            'balance' => 0,
            'pending_balance' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $response = $this->actingAs($cashier)->from(route('cashier.members.create'))->post(route('cashier.members.store'), [
            'name' => 'Bob Nouveau Membre',
            'phone' => '+243977766655',
            'email' => 'bob.member@test.com',
            'sponsor_code' => 'SPON002',
            'member_code' => '654321',
            'package_id' => $package->id,
            'pos_client_id' => $client->id,
        ]);

        $response->assertRedirect(route('cashier.members.show', $client->id));

        $upgraded = $client->fresh();
        $this->assertSame('member', $upgraded->user_type);
        $this->assertSame('654321', $upgraded->sponsor_id);
        $this->assertSame($sponsor->id, $upgraded->parrain_id);
        $this->assertSame('Bob Nouveau Membre', $upgraded->name);
        $this->assertSame($package->id, $upgraded->package_id);
        $this->assertTrue($upgraded->hasRole('member'));
        $this->assertSame(1, User::where('phone', '+243977766655')->count());

        $order = Order::query()->where('user_id', $client->id)->where('source', 'membership')->first();
        $this->assertNotNull($order);
        $this->assertSame('cash', data_get($order->metadata, 'sponsor_commission_payout', 'cash'));
        $this->assertSame(0.0, (float) (Wallet::query()->where('user_id', $sponsor->id)->value('balance') ?? 0));
    }

    public function test_adhesion_form_prefills_pos_client(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('SPON003');
        $client = User::factory()->create([
            'name' => 'Carla Client',
            'phone' => '+243966655544',
            'user_type' => 'client',
            'sponsor_id' => 'CLTCRL001',
            'parrain_id' => $sponsor->id,
            'is_active' => true,
        ]);

        $response = $this->actingAs($cashier)
            ->get(route('cashier.members.create', ['pos_client' => $client->id]));

        $response->assertOk();
        $response->assertSee('Carla Client');
        $response->assertSee('CLTCRL001');
        $response->assertSee('name="pos_client_id"', false);
        $response->assertSee((string) $client->id);
        $html = $response->getContent();
        $response->assertSee('name="sponsor_commission_payout"', false);
        $response->assertSee('Espèces au parrain', false);
        $response->assertSee('Portefeuille du parrain', false);
        $response->assertSee('Versement de la commission', false);
        $response->assertSee('Recherche par code parrain', false);
        $response->assertDontSee('Commission du parrain', false);
        $response->assertDontSee('Recherchez par code ou nom', false);
        $response->assertSee('Téléphone', false);
        $response->assertDontSee('Téléphone <span class="required">*</span>', false);
        $this->assertNotFalse(strpos($html, 'id="sponsor_search"'));
        $this->assertNotFalse(strpos($html, 'name="sponsor_commission_payout"'));
        $this->assertLessThan(
            strpos($html, 'name="sponsor_commission_payout"'),
            strpos($html, 'id="sponsor_search"')
        );
    }

    public function test_cashier_adhesion_wallet_payout_credits_sponsor_wallet_and_keeps_full_cash(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('SPONWAL');
        $sponsor->forceFill(['rank_level' => 1, 'monthly_pv' => 0])->save();
        $package = Package::where('slug', 'starter')->firstOrFail();

        $response = $this->actingAs($cashier)->from(route('cashier.members.create'))->post(route('cashier.members.store'), [
            'name' => 'Nouveau Filleul Wallet',
            'phone' => '+243955544433',
            'email' => 'filleul.wallet@test.com',
            'sponsor_code' => 'SPONWAL',
            'member_code' => '778899',
            'package_id' => $package->id,
            'sponsor_commission_payout' => 'wallet',
        ]);

        $member = User::query()->where('sponsor_id', '778899')->first();
        $this->assertNotNull($member);
        $response->assertRedirect(route('cashier.members.show', $member->id));

        $order = Order::query()->where('user_id', $member->id)->where('source', 'membership')->first();
        $this->assertNotNull($order);
        $this->assertSame('wallet', data_get($order->metadata, 'sponsor_commission_payout'));
        $this->assertSame(10.0, (float) Wallet::query()->where('user_id', $sponsor->id)->value('balance'));

        $ledger = app(CashierDailyCashService::class)->forCashier($cashier->id, today());
        $this->assertSame(30.0, $ledger['membership_cash_in']);
        $this->assertSame(0.0, $ledger['adhesion_commissions_out']);
        $this->assertSame(10.0, $ledger['adhesion_wallet']);
        $this->assertSame(30.0, $ledger['cash_in']);
        $this->assertSame(0.0, $ledger['cash_out']);
    }

    public function test_cashier_adhesion_succeeds_without_phone(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('SPONNOPH');
        $package = Package::where('slug', 'starter')->firstOrFail();

        $response = $this->actingAs($cashier)->from(route('cashier.members.create'))->post(route('cashier.members.store'), [
            'name' => 'Membre Sans Telephone',
            'email' => 'sans.telephone@test.com',
            'sponsor_code' => 'SPONNOPH',
            'member_code' => '112233',
            'package_id' => $package->id,
            'sponsor_commission_payout' => 'cash',
        ]);

        $member = User::query()->where('sponsor_id', '112233')->first();
        $this->assertNotNull($member);
        $response->assertRedirect(route('cashier.members.show', $member->id));
        $this->assertNull($member->phone);
    }
}
