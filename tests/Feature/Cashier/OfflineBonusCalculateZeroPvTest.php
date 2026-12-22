<?php

namespace Tests\Feature\Cashier;

use App\Models\PVHistory;
use App\Models\User;
use App\Support\MlmPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OfflineBonusCalculateZeroPvTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cashier', 'user', 'admin'] as $role) {
            Role::findOrCreate($role);
        }
    }

    public function test_calculate_page_hides_members_with_zero_pv(): void
    {
        $cashier = User::factory()->create(['user_type' => 'cashier', 'is_active' => true]);
        $cashier->assignRole('cashier');

        $period = MlmPeriod::current();

        $withPv = User::factory()->create([
            'name' => 'Membre Avec PV',
            'user_type' => 'member',
            'is_active' => true,
            'sponsor_id' => '516657',
        ]);
        $withPv->forceFill(['monthly_pv' => 200, 'pv_balance' => 200])->saveQuietly();

        $zeroPv = User::factory()->create([
            'name' => 'Membre Zero PV',
            'user_type' => 'member',
            'is_active' => true,
            'sponsor_id' => '516662',
        ]);
        $zeroPv->forceFill(['monthly_pv' => 0, 'pv_balance' => 0])->saveQuietly();

        PVHistory::create([
            'user_id' => $withPv->id,
            'amount' => 200,
            'date' => now()->toDateString(),
            'period' => $period,
            'type' => 'personal',
            'notes' => 'Adhésion package Bronze (source: membership)',
            'created_by' => $withPv->id,
        ]);
        PVHistory::create([
            'user_id' => $zeroPv->id,
            'amount' => 0,
            'date' => now()->toDateString(),
            'period' => $period,
            'type' => 'personal',
            'notes' => 'Adhésion package Starter (source: membership)',
            'created_by' => $zeroPv->id,
        ]);

        $this->actingAs($cashier)
            ->get(route('cashier.offline-bonus.calculate', ['period' => $period]))
            ->assertOk()
            ->assertSee('Membre Avec PV')
            ->assertDontSee('Membre Zero PV')
            ->assertSee('1 ligne(s) PV');

        $this->assertSame(0.0, (float) $zeroPv->fresh()->monthly_pv);
        $this->assertSame(0.0, (float) $zeroPv->fresh()->pv_balance);
        $this->assertSame(200.0, (float) $withPv->fresh()->monthly_pv);
        $this->assertDatabaseHas('pv_history', [
            'user_id' => $zeroPv->id,
            'period' => $period,
            'amount' => 0,
        ]);
    }
}
