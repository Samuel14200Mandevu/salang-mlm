<?php

namespace Tests\Unit\MLM;

use App\Services\MLM\GlobalCommissionReportPdf;
use Illuminate\Support\Collection;
use Tests\TestCase;

class GlobalCommissionReportPdfTest extends TestCase
{
    public function test_resolve_city_bucket_normalizes_variants(): void
    {
        $pdf = new GlobalCommissionReportPdf;

        $this->assertSame('butembo', $pdf->resolveCityBucket('Butembo'));
        $this->assertSame('butembo', $pdf->resolveCityBucket('  BUTEMBO  '));
        $this->assertSame('butembo', $pdf->resolveCityBucket('Ville de Butembo'));
        $this->assertSame('goma', $pdf->resolveCityBucket('Goma'));
        $this->assertSame('goma', $pdf->resolveCityBucket('goma centre'));
        $this->assertSame('autres', $pdf->resolveCityBucket(null));
        $this->assertSame('autres', $pdf->resolveCityBucket(''));
        $this->assertSame('autres', $pdf->resolveCityBucket('Kinshasa'));
    }

    public function test_build_from_rows_splits_butembo_and_goma(): void
    {
        $pdf = new GlobalCommissionReportPdf;

        $rows = new Collection([
            $this->fakeCommission(1, 'direct', 100, 'Butembo', 'Alice'),
            $this->fakeCommission(1, 'indirect', 50, 'Butembo', 'Alice'),
            $this->fakeCommission(2, 'direct', 200, 'Goma', 'Bob'),
            $this->fakeCommission(3, 'leadership', 75, 'Kinshasa', 'Carla'),
        ]);

        $built = $pdf->buildFromRows($rows, 'all');

        $this->assertSame(425.0, $built['totals']['total']);
        $this->assertCount(3, $built['citySections']);
        $this->assertSame(['goma', 'butembo', 'autres'], collect($built['citySections'])->pluck('key')->all());

        $butembo = collect($built['citySections'])->firstWhere('key', 'butembo');
        $goma = collect($built['citySections'])->firstWhere('key', 'goma');
        $autres = collect($built['citySections'])->firstWhere('key', 'autres');

        $this->assertSame(150.0, $butembo['totals']['total']);
        $this->assertSame(200.0, $goma['totals']['total']);
        $this->assertSame(75.0, $autres['totals']['total']);
        $this->assertSame('Alice', $butembo['beneficiaires']->first()['name']);
        $this->assertSame('Bob', $goma['beneficiaires']->first()['name']);
    }

    private function fakeCommission(int $userId, string $type, float $amount, string $city, string $name): object
    {
        $parrain = (object) ['sponsor_id' => 'P-1'];
        $user = (object) [
            'id' => $userId,
            'name' => $name,
            'sponsor_id' => 'M-'.$userId,
            'parrain_id' => 99,
            'rank_level' => 1,
            'pv_balance' => 10,
            'city' => $city,
            'parrain' => $parrain,
        ];

        return (object) [
            'id' => $userId * 10,
            'user_id' => $userId,
            'type' => $type,
            'amount' => $amount,
            'period' => '2026-12',
            'status' => 'pending',
            'user' => $user,
        ];
    }
}
