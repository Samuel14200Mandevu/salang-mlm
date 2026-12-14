<?php

namespace Tests\Unit\Support;

use App\Models\User;
use App\Support\CareerQualificationPrizes;
use Tests\TestCase;

class CareerQualificationPrizesTest extends TestCase
{
    public function test_for_wallet_marks_unlocked_levels(): void
    {
        $user = new User(['rank_level' => 6]);

        $items = CareerQualificationPrizes::forWallet($user);

        $this->assertCount(6, $items);
        $this->assertTrue(collect($items)->firstWhere('level', 4)['unlocked']);
        $this->assertTrue(collect($items)->firstWhere('level', 6)['unlocked']);
        $this->assertFalse(collect($items)->firstWhere('level', 7)['unlocked']);
    }

    public function test_level_five_has_smart_tv_image_path(): void
    {
        $user = new User(['rank_level' => 1]);
        $level5 = collect(CareerQualificationPrizes::forWallet($user))->firstWhere('level', 5);
        $url = (string) ($level5['image_url'] ?? '');

        $this->assertNotSame('', $url);
        $this->assertTrue(
            str_contains($url, 'smarttv') || str_contains($url, 'level-5'),
            'Expected smarttv or publications/career/level-5 image, got: '.$url
        );
    }

    public function test_level_four_uses_fifteen_dollar_image(): void
    {
        $user = new User(['rank_level' => 1]);
        $level4 = collect(CareerQualificationPrizes::forWallet($user))->firstWhere('level', 4);
        $url = (string) ($level4['image_url'] ?? '');

        $this->assertNotSame('', $url);
        $this->assertTrue(
            str_contains($url, '15') || str_contains($url, 'level-4'),
            'Expected 15$ or publications/career/level-4 image, got: '.$url
        );
    }

    public function test_member_progress_points_to_next_reward(): void
    {
        $user = new User(['rank_level' => 5]);
        $progress = CareerQualificationPrizes::memberProgress($user);

        $this->assertSame(2, $progress['unlocked_count']);
        $this->assertSame('Smart TV', $progress['current']['reward']);
        $this->assertSame('Moto Boxer', $progress['next']['reward']);
        $this->assertFalse($progress['complete']);
    }

    public function test_member_progress_complete_at_max_level(): void
    {
        $user = new User(['rank_level' => 9]);
        $progress = CareerQualificationPrizes::memberProgress($user);

        $this->assertTrue($progress['complete']);
        $this->assertNull($progress['next']);
        $this->assertSame('Grande voiture', $progress['current']['reward']);
    }
}
