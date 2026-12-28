<?php

namespace Tests\Unit\MLM;

use App\Services\MLM\RankPromotionPolicy;
use Tests\TestCase;

class RankPromotionPolicyTest extends TestCase
{
    private RankPromotionPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new RankPromotionPolicy;
    }

    public function test_distributor_to_soaring_is_immediate(): void
    {
        $decision = $this->policy->decide(1, 6, null, null, '2026-12', false);

        $this->assertSame(6, $decision['applied_level']);
        $this->assertNull($decision['pending_level']);
    }

    public function test_sapphire_qualification_stays_pending_during_the_same_month(): void
    {
        $decision = $this->policy->decide(6, 7, null, null, '2026-12', false);

        $this->assertSame(6, $decision['applied_level']);
        $this->assertSame(7, $decision['pending_level']);
        $this->assertSame('2026-12', $decision['pending_period']);
    }

    public function test_soaring_can_be_reached_this_month_while_sapphire_waits(): void
    {
        $decision = $this->policy->decide(4, 7, null, null, '2026-12', false);

        $this->assertSame(6, $decision['applied_level']);
        $this->assertSame(7, $decision['pending_level']);
        $this->assertSame('2026-12', $decision['pending_period']);
    }

    public function test_sapphire_is_applied_the_following_month_after_commissions(): void
    {
        $decision = $this->policy->decide(6, 7, 7, '2026-12', '2027-01', true);

        $this->assertSame(7, $decision['applied_level']);
        $this->assertNull($decision['pending_level']);
    }

    public function test_sapphire_stays_pending_until_previous_period_commissions_are_calculated(): void
    {
        $decision = $this->policy->decide(6, 7, 7, '2026-12', '2027-01', false);

        $this->assertSame(6, $decision['applied_level']);
        $this->assertSame(7, $decision['pending_level']);
        $this->assertSame('2026-12', $decision['pending_period']);
    }

    public function test_diamond_waits_another_month_after_sapphire_is_granted(): void
    {
        $decision = $this->policy->decide(6, 8, 7, '2026-12', '2027-01', true);

        $this->assertSame(7, $decision['applied_level']);
        $this->assertSame(8, $decision['pending_level']);
        $this->assertSame('2027-01', $decision['pending_period']);
    }

    public function test_pending_high_rank_is_cleared_if_no_longer_qualified(): void
    {
        $decision = $this->policy->decide(6, 6, 7, '2026-12', '2026-12', false);

        $this->assertSame(6, $decision['applied_level']);
        $this->assertNull($decision['pending_level']);
    }

    public function test_demotion_is_immediate(): void
    {
        $decision = $this->policy->decide(7, 6, 8, '2026-12', '2027-01', true);

        $this->assertSame(6, $decision['applied_level']);
        $this->assertNull($decision['pending_level']);
    }
}
