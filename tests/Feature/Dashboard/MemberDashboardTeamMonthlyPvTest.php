<?php

namespace Tests\Feature\Dashboard;

use App\Models\PVHistory;
use App\Models\User;
use App\Services\WalletCommissionBreakdown;
use App\Support\MlmPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MemberDashboardTeamMonthlyPvTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_monthly_pv_sums_entire_network_for_the_given_period(): void
    {
        [$leader, $direct, $nested] = $this->network();

        $this->creditPv($leader, '2026-10', 40);
        $this->creditPv($direct, '2026-10', 120);
        $this->creditPv($nested, '2026-10', 80);
        $this->creditPv($direct, '2026-11', 15);

        $this->assertSame(200.0, $leader->getTeamMonthlyPV('2026-10'));
        $this->assertSame(15.0, $leader->getTeamMonthlyPV('2026-11'));
        $this->assertSame(0.0, $leader->getTeamMonthlyPV('2026-12'));
    }

    public function test_dashboard_team_monthly_pv_follows_the_selected_month(): void
    {
        [$leader, $direct, $nested] = $this->network();
        $months = array_keys(array_slice(
            app(WalletCommissionBreakdown::class)->bonusMonthOptions(),
            -4,
            4,
            true
        ));
        $this->assertGreaterThanOrEqual(2, count($months));

        $selectedMonth = $months[0];
        $currentMonth = MlmPeriod::current();

        $this->creditPv($leader, $selectedMonth, 50);
        $this->creditPv($direct, $selectedMonth, 1357);
        $this->creditPv($nested, $selectedMonth, 2468);
        $this->creditPv($direct, $currentMonth, 91);

        $response = $this->actingAs($leader)->get(route('dashboard', [
            'bonus_month' => $selectedMonth,
        ]));

        $response->assertOk();
        $response->assertSee('PV Mensuel équipe', false);
        $response->assertSee('data-pv-mensuel-equipe', false);
        $response->assertSee(number_format(3825), false);
        $response->assertViewHas('bonusMonth', $selectedMonth);
        $response->assertViewHas('pvMensuelEquipe', 3825.0);
        $response->assertViewHas('rankProgress', function (array $rankProgress) {
            return (float) ($rankProgress['monthly_pv'] ?? -1) === 50.0;
        });
    }

    public function test_dashboard_shows_worked_downlines_over_whole_network(): void
    {
        [$leader, $direct, $nested] = $this->network();
        $months = array_keys(app(WalletCommissionBreakdown::class)->bonusMonthOptions());
        $selectedMonth = $months[count($months) - 2];
        $report = app(\App\Services\MLM\MemberDownlinePeriodReport::class);

        $this->creditPv($leader, $selectedMonth, 50);
        $this->creditPv($nested, $selectedMonth, 80);
        $this->creditPv($nested, $selectedMonth, 20);
        $this->creditPv($direct, MlmPeriod::current(), 10);
        User::whereKey($nested->id)->update(['monthly_pv' => 30]);

        $response = $this->actingAs($leader)->get(route('dashboard', ['bonus_month' => $selectedMonth]));
        $response->assertOk();
        $response->assertSee('Filleuls actifs mois', false);
        $response->assertViewHas('downlineActivity', ['worked' => 1, 'total' => 2]);

        $this->assertSame(['worked' => 2, 'total' => 2], $report->countWorked($leader, MlmPeriod::current()));
        $this->assertCount(2, $report->buildRows($leader, MlmPeriod::current()));
        $this->assertSame(['worked' => 0, 'total' => 0], $report->countWorked($nested, $selectedMonth));
    }

    public function test_front_bonus_is_the_sum_of_both_back_totals(): void
    {
        [$leader] = $this->network();
        $rows = [];
        foreach (['sponsor' => 100, 'cash_pos' => 20, 'direct' => 300, 'indirect' => 40, 'leadership' => 5] as $key => $total) {
            $rows[$key] = ['label' => $key, 'short' => $key, 'total' => (float) $total, 'count' => 1];
        }
        $this->partialMock(WalletCommissionBreakdown::class, fn ($mock) => $mock->shouldReceive('paidByType')->andReturn($rows));

        $this->actingAs($leader)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('bonusTotal', 465.0)
            ->assertSee('<span data-bonus-amount>$465.00</span>', false);
    }

    /**
     * @return array{0: User, 1: User, 2: User}
     */
    private function network(): array
    {
        $leader = User::factory()->create([
            'user_type' => 'member',
            'is_active' => true,
            'phone' => 'lead-'.Str::random(8),
            'monthly_pv' => 0,
        ]);
        $direct = User::factory()->create([
            'user_type' => 'member',
            'is_active' => true,
            'parrain_id' => $leader->id,
            'phone' => 'dir-'.Str::random(8),
            'monthly_pv' => 0,
        ]);
        $nested = User::factory()->create([
            'user_type' => 'member',
            'is_active' => true,
            'parrain_id' => $direct->id,
            'phone' => 'nst-'.Str::random(8),
            'monthly_pv' => 0,
        ]);

        return [$leader, $direct, $nested];
    }

    private function creditPv(User $user, string $period, float $amount): void
    {
        PVHistory::query()->create([
            'user_id' => $user->id,
            'amount' => $amount,
            'date' => $period.'-10',
            'period' => $period,
            'type' => 'personal',
        ]);
    }
}
