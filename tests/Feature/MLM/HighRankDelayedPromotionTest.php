<?php

namespace Tests\Feature\MLM;

use App\Models\CommissionPeriod;
use App\Models\Rank;
use App\Models\User;
use App\Services\MLM\AdvancedRankCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class HighRankDelayedPromotionTest extends TestCase
{
    use RefreshDatabase;

    private AdvancedRankCalculator $calculator;

    /** @var array<int, Rank> */
    private array $ranks = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->calculator = app(AdvancedRankCalculator::class);

        foreach ([
            1 => 'Distributeur',
            2 => 'Qualification',
            3 => 'Cumul Directeur',
            4 => 'Directeur',
            5 => 'Manager Senior',
            6 => 'Directeur Envolée',
            7 => 'Saphire Manager',
            8 => 'Diamant Bleu',
            9 => 'Perle Diamant',
        ] as $level => $name) {
            $this->ranks[$level] = Rank::create([
                'level' => $level,
                'name' => $name,
                'slug' => 'rank-'.$level,
                'min_pv' => 0,
                'min_bv' => 0,
                'bonus_percentage' => 0,
                'is_active' => true,
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_soaring_can_be_reached_in_the_same_month(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00'));

        $user = $this->memberAtLevel(5, 16000);
        $this->attachQualifiedBranches($user, 5, 3);

        $this->assertTrue($this->calculator->isEligibleForRank($user, $this->ranks[6]));

        $this->calculator->recalculateUserRankLight($user, 'test');
        $user->refresh();

        $this->assertSame(6, (int) $user->rank_level);
        $this->assertNull($user->pending_rank_level);
    }

    public function test_sapphire_qualified_in_december_keeps_previous_rank_until_next_month(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00'));

        $user = $this->memberAtLevel(6, 73000);
        $this->attachQualifiedBranches($user, 6, 3);

        $this->assertTrue($this->calculator->isEligibleForRank($user, $this->ranks[6]));
        $this->assertTrue($this->calculator->isEligibleForRank($user, $this->ranks[7]));

        $this->calculator->recalculateUserRankLight($user, 'test');
        $user->refresh();

        $this->assertSame(6, (int) $user->rank_level);
        $this->assertSame(7, (int) $user->pending_rank_level);
        $this->assertSame('2026-12', $user->pending_rank_period);

        CommissionPeriod::query()->create([
            'period' => '2026-12',
            'start_date' => '2026-12-08',
            'end_date' => '2027-01-07',
            'calculation_date' => '2027-01-08',
            'payment_date' => '2027-01-15',
            'status' => 'active',
        ]);

        Carbon::setTestNow(Carbon::parse('2027-01-08 00:04:00'));
        $this->calculator->recalculateUserRankLight($user, 'test january before commissions');
        $user->refresh();

        $this->assertSame(6, (int) $user->rank_level);
        $this->assertSame(7, (int) $user->pending_rank_level);

        CommissionPeriod::query()->where('period', '2026-12')->update([
            'status' => 'calculated',
            'commissions_calculated_at' => now(),
        ]);

        $this->calculator->applyDueHighRankPromotions();
        $user->refresh();

        $this->assertSame(7, (int) $user->rank_level);
        $this->assertNull($user->pending_rank_level);
    }

    public function test_dashboard_explains_pending_high_rank_bonus(): void
    {
        $user = $this->memberAtLevel(6, 73000);
        $user->forceFill([
            'pending_rank_id' => $this->ranks[7]->id,
            'pending_rank_level' => 7,
            'pending_rank_period' => '2026-12',
        ])->save();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Saphire Manager est qualifié', false)
            ->assertSee('bonus reste sur', false);
    }

    private function memberAtLevel(int $level, float $teamPv): User
    {
        return User::factory()->create([
            'is_active' => true,
            'user_type' => 'member',
            'rank_id' => $this->ranks[$level]->id,
            'rank' => $this->ranks[$level]->name,
            'rank_level' => $level,
            'pv_balance' => 200,
            'team_pv' => $teamPv,
            'monthly_pv' => 100,
        ]);
    }

    private function attachQualifiedBranches(User $sponsor, int $branchLevel, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            User::factory()->create([
                'is_active' => true,
                'user_type' => 'member',
                'parrain_id' => $sponsor->id,
                'rank_id' => $this->ranks[$branchLevel]->id,
                'rank' => $this->ranks[$branchLevel]->name,
                'rank_level' => $branchLevel,
                'pv_balance' => 100,
                'team_pv' => 0,
            ]);
        }
    }
}
