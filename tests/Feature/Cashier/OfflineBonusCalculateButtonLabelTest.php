<?php

namespace Tests\Feature\Cashier;

use App\Models\Commission;
use App\Models\CommissionPeriod;
use App\Models\PVHistory;
use App\Models\User;
use App\Support\MlmPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OfflineBonusCalculateButtonLabelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cashier', 'user', 'admin'] as $role) {
            Role::findOrCreate($role);
        }
    }

    public function test_calculate_button_says_calculer_when_period_has_not_been_calculated(): void
    {
        [$cashier, $period] = $this->cashierWithPeriodPv();

        $this->actingAs($cashier)
            ->get(route('cashier.offline-bonus.calculate', ['period' => $period]))
            ->assertOk()
            ->assertSee('id="offlineCalcBonusSubmit"', false)
            ->assertSee('data-period-calculated="0"', false)
            ->assertSee('Calculer les bonus du mois')
            ->assertDontSee('Recalculer les bonus du mois')
            ->assertDontSee('data-period-calculated="1"', false);
    }

    public function test_calculate_button_becomes_recalculer_when_period_already_calculated(): void
    {
        [$cashier, $period, $member] = $this->cashierWithPeriodPv();

        $periodRecord = CommissionPeriod::findOrCreateForValue($period);
        $periodRecord->status = 'calculated';
        $periodRecord->save();

        Commission::factory()->create([
            'user_id' => $member->id,
            'period' => $period,
            'commission_period_id' => $periodRecord->id,
            'type' => 'direct',
            'amount' => 12.5,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($cashier)
            ->get(route('cashier.offline-bonus.calculate', ['period' => $period]));

        $response->assertOk()
            ->assertSee('id="offlineCalcBonusSubmit"', false)
            ->assertSee('data-period-calculated="1"', false)
            ->assertSee('Recalculer les bonus du mois')
            ->assertSee('Recalculer');

        $this->assertMatchesRegularExpression(
            '/id="offlineCalcBonusSubmit"[^>]*>[\s\S]*Recalculer\s*<\/button>/',
            $response->getContent()
        );
    }

    public function test_button_label_follows_the_selected_month(): void
    {
        [$cashier, $calculatedPeriod, $member] = $this->cashierWithPeriodPv();
        $freshPeriod = MlmPeriod::forDate(now()->subMonthsNoOverflow(2));

        if ($freshPeriod === $calculatedPeriod || $freshPeriod < MlmPeriod::displayFrom()) {
            $freshPeriod = MlmPeriod::forDate(now()->subMonthNoOverflow());
        }

        PVHistory::create([
            'user_id' => $member->id,
            'amount' => 40,
            'date' => now()->toDateString(),
            'period' => $freshPeriod,
            'type' => 'personal',
            'notes' => 'PV mois non calculé',
            'created_by' => $member->id,
        ]);

        $periodRecord = CommissionPeriod::findOrCreateForValue($calculatedPeriod);
        $periodRecord->status = 'calculated';
        $periodRecord->save();

        Commission::factory()->create([
            'user_id' => $member->id,
            'period' => $calculatedPeriod,
            'commission_period_id' => $periodRecord->id,
            'type' => 'direct',
            'amount' => 8,
            'status' => 'pending',
        ]);

        $this->actingAs($cashier)
            ->get(route('cashier.offline-bonus.calculate', ['period' => $calculatedPeriod]))
            ->assertOk()
            ->assertSee('data-period-calculated="1"', false);

        $this->actingAs($cashier)
            ->get(route('cashier.offline-bonus.calculate', ['period' => $freshPeriod]))
            ->assertOk()
            ->assertSee('data-period-calculated="0"', false)
            ->assertSee('Calculer les bonus du mois');
    }

    /**
     * @return array{0: User, 1: string, 2: User}
     */
    private function cashierWithPeriodPv(): array
    {
        $cashier = User::factory()->create(['user_type' => 'cashier', 'is_active' => true]);
        $cashier->assignRole('cashier');

        $period = MlmPeriod::current();
        $member = User::factory()->create([
            'name' => 'Membre Calcul Bonus',
            'user_type' => 'member',
            'is_active' => true,
            'sponsor_id' => '519001',
        ]);

        PVHistory::create([
            'user_id' => $member->id,
            'amount' => 80,
            'date' => now()->toDateString(),
            'period' => $period,
            'type' => 'personal',
            'notes' => 'PV test calcul bonus',
            'created_by' => $member->id,
        ]);

        return [$cashier, $period, $member];
    }
}
