<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\Rank;
use App\Models\Package;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'password' => bcrypt('password'),
        ]);
        $this->admin->assignRole('admin');

        $this->user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'user@test.com',
            'is_active' => true,
        ]);
    }

    private function createRanks(): void
    {
        Rank::create([
            'level' => 1,
            'name' => 'Distributeur',
            'slug' => 'distributor',
            'min_pv' => 0,
            'min_bv' => 0,
            'bonus_percentage' => 6,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_view_users_list(): void
    {
        $this->createRanks();
        $response = $this->actingAs($this->admin)->get('/admin/users');

        $response->assertStatus(200);
        $response->assertSee('Test User');
        $response->assertSee('user@test.com');
    }

    public function test_admin_members_list_excludes_pos_clients(): void
    {
        $this->createRanks();

        User::factory()->create([
            'name' => 'Client POS Visible?',
            'email' => 'client-pos@test.com',
            'user_type' => 'client',
            'sponsor_id' => 'CLTTEST01',
            'is_active' => true,
            'phone' => '+243900000111',
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/users');

        $response->assertStatus(200);
        $response->assertSee('Test User');
        $response->assertDontSee('Client POS Visible?');
        $response->assertDontSee('CLTTEST01');
    }

    public function test_admin_can_filter_members_without_sponsor(): void
    {
        $this->createRanks();

        $sponsor = User::factory()->create([
            'name' => 'Avec Parrain Sponsor',
            'email' => 'avec-parrain-sponsor@test.com',
            'is_active' => true,
            'parrain_id' => null,
        ]);

        $withSponsor = User::factory()->create([
            'name' => 'Membre Avec Parrain',
            'email' => 'avec-parrain@test.com',
            'is_active' => true,
            'parrain_id' => $sponsor->id,
        ]);

        $withoutSponsor = User::factory()->create([
            'name' => 'Membre Sans Parrain',
            'email' => 'sans-parrain@test.com',
            'is_active' => true,
            'parrain_id' => null,
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/users?filter=no_sponsor');

        $response->assertStatus(200);
        $response->assertSee('Sans parrain');
        $response->assertSee('Membre Sans Parrain');
        $response->assertSee('Avec Parrain Sponsor');
        $response->assertDontSee('Membre Avec Parrain');
        $this->assertSame($withoutSponsor->id, $withoutSponsor->fresh()->id);
        $this->assertNotNull($withSponsor->fresh()->parrain_id);
    }

    public function test_admin_can_view_user_details(): void
    {
        $this->createRanks();
        $response = $this->actingAs($this->admin)->get('/admin/users/' . $this->user->id);

        $response->assertStatus(200);
        $response->assertSee('Test User');
        $response->assertSee('user@test.com');
    }

    public function test_admin_can_create_user(): void
    {
        $this->createRanks();
        $rank = Rank::first();

        $response = $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'New User',
            'email' => 'newuser@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'user',
            'rank_id' => $rank?->id,
            'is_active' => 1,
        ]);

        $response->assertRedirect(route('admin.users'));

        $this->assertDatabaseHas('users', [
            'name' => 'New User',
            'email' => 'newuser@test.com',
        ]);
    }

    public function test_admin_can_create_user_with_custom_member_code(): void
    {
        $this->createRanks();
        $rank = Rank::first();

        $response = $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Coded User',
            'email' => 'coded@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'user',
            'sponsor_id' => '519999',
            'rank_id' => $rank?->id,
            'is_active' => 1,
        ]);

        $response->assertRedirect(route('admin.users'));

        $this->assertDatabaseHas('users', [
            'email' => 'coded@test.com',
            'sponsor_id' => '519999',
        ]);
    }

    public function test_admin_can_update_user(): void
    {
        $this->createRanks();
        $rank = Rank::first();

        $response = $this->actingAs($this->admin)->put(route('admin.users.update', $this->user), [
            'name' => 'Updated User',
            'email' => 'updated@test.com',
            'role' => 'user',
            'rank_id' => $rank?->id,
            'is_active' => 1,
        ]);

        $response->assertRedirect(route('admin.users.show', $this->user));

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
            'name' => 'Updated User',
            'email' => 'updated@test.com',
        ]);
    }

    public function test_admin_can_toggle_user_status(): void
    {
        $this->createRanks();
        $this->assertTrue($this->user->is_active);

        $response = $this->actingAs($this->admin)->get('/admin/users/' . $this->user->id . '/toggle-status');

        $response->assertRedirect('/admin/users');

        $user = User::find($this->user->id);
        $this->assertFalse($user->is_active);
    }

    public function test_admin_can_delete_user(): void
    {
        $this->createRanks();
        $response = $this->actingAs($this->admin)->delete('/admin/users/' . $this->user->id);

        $response->assertRedirect('/admin/users');

        $this->assertDatabaseMissing('users', [
            'id' => $this->user->id,
        ]);
    }

    public function test_admin_delete_via_form_method_spoof_redirects_to_index(): void
    {
        $this->createRanks();

        $parrain = User::factory()->create(['is_active' => true]);
        $member = User::factory()->create([
            'is_active' => true,
            'parrain_id' => $parrain->id,
        ]);

        $response = $this->actingAs($this->admin)
            ->from(route('admin.users.show', $member->id))
            ->post(route('admin.users.destroy', $member->id), [
                '_method' => 'DELETE',
            ]);

        $response->assertRedirect(route('admin.users'));
        $this->assertDatabaseMissing('users', ['id' => $member->id]);
    }

    public function test_admin_delete_already_missing_user_redirects_without_404(): void
    {
        $this->createRanks();

        $response = $this->actingAs($this->admin)
            ->from(route('admin.users'))
            ->delete('/admin/users/999999');

        $response->assertRedirect(route('admin.users'));
        $response->assertSessionHas('info');
        $this->assertSame(302, $response->status());
    }

    public function test_non_admin_cannot_access_admin_panel(): void
    {
        $response = $this->actingAs($this->user)->get('/admin/users');

        $response->assertStatus(403);
    }
}