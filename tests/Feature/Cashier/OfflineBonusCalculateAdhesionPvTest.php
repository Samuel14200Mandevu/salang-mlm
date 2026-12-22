<?php

namespace Tests\Feature\Cashier;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Package;
use App\Models\PVHistory;
use App\Models\User;
use App\Models\UserPvBalance;
use App\Services\PvManagementService;
use App\Support\MlmPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OfflineBonusCalculateAdhesionPvTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cashier', 'user', 'admin'] as $role) {
            Role::findOrCreate($role);
        }
    }

    public function test_calculate_page_hides_zero_pv_adhesions(): void
    {
        $cashier = User::factory()->create(['user_type' => 'cashier', 'is_active' => true]);
        $cashier->assignRole('cashier');

        $period = MlmPeriod::current();

        $bronze = User::factory()->create([
            'name' => 'Membre Bronze PV',
            'user_type' => 'member',
            'is_active' => true,
            'sponsor_id' => '516657',
        ]);
        $starter = User::factory()->create([
            'name' => 'Membre Starter Zero',
            'user_type' => 'member',
            'is_active' => true,
            'sponsor_id' => '516662',
        ]);

        PVHistory::create([
            'user_id' => $bronze->id,
            'amount' => 200,
            'date' => now()->toDateString(),
            'period' => $period,
            'type' => 'personal',
            'notes' => 'Adhésion package Bronze (source: membership)',
            'created_by' => $bronze->id,
        ]);
        PVHistory::create([
            'user_id' => $starter->id,
            'amount' => 0,
            'date' => now()->toDateString(),
            'period' => $period,
            'type' => 'personal',
            'notes' => 'Adhésion package Starter (source: membership)',
            'created_by' => $starter->id,
        ]);

        $this->actingAs($cashier)
            ->get(route('cashier.offline-bonus.calculate', ['period' => $period]))
            ->assertOk()
            ->assertSee('Membre Bronze PV')
            ->assertDontSee('Membre Starter Zero')
            ->assertSee('1 ligne(s) PV');
    }

    public function test_open_period_adhesion_history_is_reclassified_to_available_pv(): void
    {
        $period = MlmPeriod::current();
        $package = Package::where('slug', 'bronze')->firstOrFail();

        $buyer = User::factory()->create([
            'user_type' => 'member',
            'is_active' => true,
            'pv_balance' => 200,
            'monthly_pv' => 200,
        ]);

        $order = Order::withoutEvents(function () use ($buyer, $package) {
            return Order::create([
                'user_id' => $buyer->id,
                'order_number' => 'ADH-RECLASS-'.uniqid(),
                'subtotal' => $package->price,
                'total' => $package->price,
                'status' => 'completed',
                'payment_status' => 'completed',
                'source' => 'membership',
                'paid_at' => now(),
                'metadata' => ['is_membership' => true, 'cashier_registration' => true],
            ]);
        });

        OrderItem::create([
            'order_id' => $order->id,
            'package_id' => $package->id,
            'name' => $package->name,
            'quantity' => 1,
            'price' => $package->price,
            'total' => $package->price,
            'pv_value' => $package->pv_value,
            'bv_value' => $package->bv_value,
        ]);

        $history = PVHistory::create([
            'user_id' => $buyer->id,
            'amount' => 200,
            'date' => now()->toDateString(),
            'period' => $period,
            'type' => 'personal',
            'notes' => 'Commande #'.$order->id.' - Bronze (source: membership)',
            'created_by' => $buyer->id,
        ]);
        $history->order_id = $order->id;
        $history->status = 'posted';
        $history->saveQuietly();

        $result = app(PvManagementService::class)->reclassifyOpenPeriodAdhesionPv($period);

        $this->assertFalse($result['skipped']);
        $this->assertSame(1, $result['moved']);
        $this->assertDatabaseMissing('pv_history', ['id' => $history->id]);
        $this->assertSame(0.0, (float) $buyer->fresh()->monthly_pv);
        $this->assertSame(0.0, (float) $buyer->fresh()->pv_balance);
        $this->assertSame(200.0, (float) UserPvBalance::where('user_id', $buyer->id)->value('available_pv'));
    }
}
