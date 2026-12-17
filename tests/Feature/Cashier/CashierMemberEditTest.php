<?php

namespace Tests\Feature\Cashier;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CashierMemberEditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cashier', 'user', 'admin'] as $role) {
            Role::findOrCreate($role);
        }
    }

    public function test_cashier_can_edit_member_contact_info(): void
    {
        $cashier = User::factory()->create(['user_type' => 'cashier']);
        $cashier->assignRole('cashier');

        $member = User::factory()->create([
            'user_type' => 'member',
            'name' => 'Ancien Nom',
            'email' => 'ancien@example.com',
            'phone' => '0999000000',
            'city' => 'Goma',
        ]);
        $member->assignRole('user');

        $this->actingAs($cashier)
            ->get(route('cashier.members.edit', $member->id))
            ->assertOk()
            ->assertSee('Modifier le membre')
            ->assertSee('Informations personnelles')
            ->assertSee('Coordonnées bancaires')
            ->assertSee('Ancien Nom');

        $this->actingAs($cashier)
            ->put(route('cashier.members.update', $member->id), [
                'name' => 'Nouveau Nom',
                'email' => 'nouveau@example.com',
                'phone' => '0888111222',
                'birth_date' => '1990-05-15',
                'gender' => 'female',
                'country' => 'RDC',
                'city' => 'Kinshasa',
                'address' => 'Avenue 1',
                'profession' => 'Commerçante',
                'identity_number' => 'ID-123',
                'bank_name' => 'NSIA',
                'account_number' => '001122',
                'account_holder' => 'Nouveau Nom',
                'mobile_money' => '0888111222',
            ])
            ->assertRedirect(route('cashier.members.show', $member->id));

        $member->refresh();
        $this->assertSame('Nouveau Nom', $member->name);
        $this->assertSame('nouveau@example.com', $member->email);
        $this->assertSame('0888111222', $member->phone);
        $this->assertSame('Kinshasa', $member->city);
        $this->assertSame('female', $member->gender);
        $this->assertSame('NSIA', $member->bank_name);
        $this->assertSame('001122', $member->account_number);
        $this->assertSame('0888111222', $member->mobile_money);
    }

    public function test_cashier_cannot_edit_staff_user_via_members_route(): void
    {
        $cashier = User::factory()->create(['user_type' => 'cashier']);
        $cashier->assignRole('cashier');

        $otherCashier = User::factory()->create(['user_type' => 'cashier']);
        $otherCashier->assignRole('cashier');

        $this->actingAs($cashier)
            ->get(route('cashier.members.edit', $otherCashier->id))
            ->assertNotFound();
    }
}
