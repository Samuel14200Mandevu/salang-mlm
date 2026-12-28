<?php

namespace App\Services\MLM;

use App\Models\CommissionPeriod;
use App\Support\MlmPeriod;
use Illuminate\Support\Facades\Schema;

class RankPromotionPolicy
{
    public const IMMEDIATE_MAX_LEVEL = 6;

    public const DELAYED_MIN_LEVEL = 7;

    /**
     * @return array{applied_level:int, pending_level:?int, pending_period:?string}
     */
    public function decide(
        int $currentLevel,
        int $qualifiedLevel,
        ?int $pendingLevel,
        ?string $pendingPeriod,
        ?string $currentPeriod = null,
        ?bool $qualificationPeriodReady = null
    ): array {
        $currentLevel = max(1, $currentLevel);
        $qualifiedLevel = max(1, $qualifiedLevel);
        $currentPeriod ??= MlmPeriod::current();
        $pendingLevel = $pendingLevel && $pendingLevel > 0 ? $pendingLevel : null;
        $pendingPeriod = $pendingPeriod ?: null;

        if ($qualifiedLevel < $currentLevel) {
            return [
                'applied_level' => $qualifiedLevel,
                'pending_level' => null,
                'pending_period' => null,
            ];
        }

        $appliedLevel = $currentLevel;

        if ($qualifiedLevel > $appliedLevel) {
            $immediateCap = min($qualifiedLevel, self::IMMEDIATE_MAX_LEVEL);
            if ($immediateCap > $appliedLevel) {
                $appliedLevel = $immediateCap;
            }
        }

        $ready = $qualificationPeriodReady;
        if ($ready === null) {
            $ready = $this->qualificationPeriodReady($pendingPeriod, $currentPeriod);
        }

        if (
            $pendingLevel
            && $pendingLevel >= self::DELAYED_MIN_LEVEL
            && $pendingPeriod
            && $pendingPeriod < $currentPeriod
            && $ready
        ) {
            $realizable = min($qualifiedLevel, $pendingLevel);
            if ($realizable > $appliedLevel) {
                $appliedLevel = $realizable;
            }
        }

        if ($qualifiedLevel >= self::DELAYED_MIN_LEVEL && $qualifiedLevel > $appliedLevel) {
            $keepOriginalPeriod = $pendingLevel === $qualifiedLevel && $pendingPeriod;

            return [
                'applied_level' => $appliedLevel,
                'pending_level' => $qualifiedLevel,
                'pending_period' => $keepOriginalPeriod ? $pendingPeriod : $currentPeriod,
            ];
        }

        return [
            'applied_level' => $appliedLevel,
            'pending_level' => null,
            'pending_period' => null,
        ];
    }

    public function qualificationPeriodReady(?string $pendingPeriod, ?string $currentPeriod = null): bool
    {
        $currentPeriod ??= MlmPeriod::current();

        if (! $pendingPeriod || $pendingPeriod >= $currentPeriod) {
            return false;
        }

        if (! Schema::hasTable('commission_periods')) {
            return true;
        }

        $period = CommissionPeriod::query()->where('period', $pendingPeriod)->first();
        if (! $period) {
            return true;
        }

        if (
            Schema::hasColumn('commission_periods', 'commissions_calculated_at')
            && $period->commissions_calculated_at
        ) {
            return true;
        }

        return in_array($period->status, ['paid', 'closed'], true);
    }
}
