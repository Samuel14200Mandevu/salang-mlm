<?php

namespace Tests\Feature\Cashier;

use App\Models\Package;
use App\Models\Rank;
use App\Models\User;
use App\Models\UserPvBalance;
use App\Models\Wallet;
use App\Support\MlmPeriod;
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
        $this->assertSame(0.0, (float) $upgraded->monthly_pv);
        $this->assertSame(0.0, (float) $upgraded->pv_balance);
        $this->assertSame(
            (float) $package->pv_value,
            (float) UserPvBalance::where('user_id', $upgraded->id)->value('available_pv')
        );
        $this->assertDatabaseMissing('pv_history', [
            'user_id' => $upgraded->id,
            'period' => MlmPeriod::current(),
        ]);

        $this->actingAs($cashier)
            ->get(route('cashier.offline-bonus.calculate', ['period' => MlmPeriod::current()]))
            ->assertOk()
            ->assertDontSee('Bob Nouveau Membre');
    }

    public function test_starter_adhesion_with_zero_pv_is_hidden_from_calculate_page(): void
    {
        $cashier = $this->createCashier();
        $sponsor = $this->createSponsor('SPON004');
        $package = Package::where('slug', 'starter')->firstOrFail();

        $response = $this->actingAs($cashier)->from(route('cashier.members.create'))->post(route('cashier.members.store'), [
            'name' => 'Starter Zero PV',
            'phone' => '+243955544433',
            'email' => 'starter.zero@test.com',
            'sponsor_code' => 'SPON004',
            'member_code' => '654322',
            'package_id' => $package->id,
        ]);

        $member = User::where('sponsor_id', '654322')->first();
        $this->assertNotNull($member);
        $response->assertRedirect(route('cashier.members.show', $member->id));
        $this->assertSame(0.0, (float) $member->monthly_pv);
        $this->assertSame(0.0, (float) $member->pv_balance);
        $this->assertDatabaseMissing('pv_history', [
            'user_id' => $member->id,
            'period' => MlmPeriod::current(),
        ]);

        $this->actingAs($cashier)
            ->get(route('cashier.offline-bonus.calculate', ['period' => MlmPeriod::current()]))
            ->assertOk()
            ->assertDontSee('Starter Zero PV');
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
    }
}
