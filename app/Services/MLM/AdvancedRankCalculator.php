<?php

namespace App\Services\MLM;

use App\Models\User;
use App\Models\Rank;
use App\Models\RankHistory;
use App\Models\QualifiedBranch;
use App\Models\HigherRank;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class AdvancedRankCalculator
{
    protected RankConditionChecker $conditionChecker;
    protected TeamPVCalculator $teamPVCalculator;
    protected RankPromotionPolicy $promotionPolicy;

    public function __construct(
        RankConditionChecker $conditionChecker,
        TeamPVCalculator $teamPVCalculator,
        RankPromotionPolicy $promotionPolicy
    ) {
        $this->conditionChecker = $conditionChecker;
        $this->teamPVCalculator = $teamPVCalculator;
        $this->promotionPolicy = $promotionPolicy;
    }

    public function calculateAdvancedRank(User $user): ?Rank
    {
        // ═══════════════════════════════════════════════════════════
        // ✅ OPTIONNEL : Décommenter pour exclure Administrator (id=1)
        //    du calcul MLM. Utile si c'est un compte système.
        // ═══════════════════════════════════════════════════════════
        // if ($user->id === 1) {
        //     return Rank::where('level', 1)->first();
        // }

        if (!$user->is_active) {
            Log::info('User inactive, skipping rank calculation', ['user_id' => $user->id]);
            return null;
        }

        $ranks = Rank::where('is_active', true)->orderBy('level', 'desc')->get();

        if ($ranks->isEmpty()) {
            Log::warning('No active ranks found');
            return Rank::where('level', 1)->first();
        }

        Log::info('Calculating rank for user', [
            'user_id' => $user->id,
            'user_name' => $user->name,
            'pv_balance' => $user->pv_balance,
            'pv_balance_type' => gettype($user->pv_balance),
            'team_pv' => $user->team_pv,
            'current_rank' => $user->rank ?? 'None',
        ]);

        // ✅ CORRECTION : Logs de diagnostic complets
        foreach ($ranks as $rank) {
            $eligible = $this->isEligibleForRank($user, $rank);

            Log::info('Rank check', [
                'user_id' => $user->id,
                'rank_level' => $rank->level,
                'rank_name' => $rank->name,
                'rank_is_active' => $rank->is_active,
                'eligible' => $eligible,
                'pv_balance' => $user->pv_balance,
                'pv_balance_type' => gettype($user->pv_balance),
                'team_pv' => $user->team_pv,
            ]);

            if ($eligible) {
                Log::info('Rank found for user', [
                    'user_id' => $user->id,
                    'rank_id' => $rank->id,
                    'rank_name' => $rank->name,
                    'rank_level' => $rank->level,
                ]);
                return $rank;
            }
        }

        Log::info('No rank found, returning default level 1', ['user_id' => $user->id]);
        return Rank::where('level', 1)->first();
    }

    public function updateTeamPV(User $user): void
    {
        $this->teamPVCalculator->updateUser($user);

        Log::debug('Team PV mis à jour via TeamPVCalculator', [
            'user_id' => $user->id,
            'team_pv' => $user->team_pv,
            'total_team' => $user->total_team,
        ]);
    }

    public function recalculateUserRank(User $user, ?string $reason = null): void
    {
        if (!$user->is_active) {
            Log::info('User inactive, skipping rank recalculation', ['user_id' => $user->id]);
            return;
        }

        try {
            $this->updateTeamPV($user);
            $this->persistAppliedRank($user, $reason ?? 'Recalcul automatique du grade');
            $this->clearUserCache($user);
        } catch (\Exception $e) {
            Log::error('Erreur lors du recalcul du grade', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function recalculateUserRankLight(User $user, ?string $reason = null): void
    {
        if (!$user->is_active) return;

        try {
            $this->persistAppliedRank($user, $reason ?? 'Recalcul léger du grade');
            $this->clearUserCache($user);
        } catch (\Exception $e) {
            Log::error('Erreur lors du recalcul léger', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function recalculateUserRankWithAncestors(User $user, int $ancestorDepth = 3, ?string $reason = null): void
    {
        $this->recalculateUserRank($user, $reason);

        $current = $user->parrain;
        $level = 1;
        $processed = [];

        while ($current && $level <= $ancestorDepth && !in_array($current->id, $processed)) {
            $processed[] = $current->id;
            $this->recalculateUserRank($current, $reason ? "Ancêtre - {$reason}" : "MAJ descendant");
            $current->refresh();
            $this->clearUserCache($current);
            $current = $current->parrain;
            $level++;
        }
    }

    private function clearUserCache(User $user): void
    {
        Cache::forget("user_rank_{$user->id}");
        Cache::forget("rank_calculation_{$user->id}");
        Cache::forget("descendants_{$user->id}");
        Cache::forget("descendants_count_{$user->id}");
        Cache::forget("team_pv_{$user->id}");
        $this->teamPVCalculator->clearCache($user);
        $this->conditionChecker->clearCache();
    }

    public function applyDueHighRankPromotions(): int
    {
        $updated = 0;

        if (! Schema::hasColumn('users', 'pending_rank_id')) {
            return 0;
        }

        User::query()
            ->where('is_active', true)
            ->whereNotNull('pending_rank_id')
            ->orderBy('id')
            ->chunkById(100, function ($users) use (&$updated) {
                foreach ($users as $user) {
                    $before = (int) ($user->rank_level ?? 1);
                    $this->recalculateUserRankLight($user, 'Promotion grade élevé du mois suivant');
                    $user->refresh();
                    if ((int) ($user->rank_level ?? 1) !== $before) {
                        $updated++;
                    }
                }
            });

        return $updated;
    }

    public function isEligibleForRank(User $user, Rank $rank): bool
    {
        return $this->conditionChecker->checkConditions($user, $rank);
    }

    private function persistAppliedRank(User $user, string $reason): void
    {
        $qualified = $this->calculateAdvancedRank($user);
        if (! $qualified) {
            return;
        }

        $currentLevel = (int) ($user->rank_level ?? 1);
        $hasPendingColumns = Schema::hasColumn('users', 'pending_rank_id');
        $decision = $this->promotionPolicy->decide(
            $currentLevel,
            (int) $qualified->level,
            $hasPendingColumns && $user->pending_rank_level ? (int) $user->pending_rank_level : null,
            $hasPendingColumns ? $user->pending_rank_period : null
        );

        $applied = Rank::query()->where('level', $decision['applied_level'])->where('is_active', true)->first()
            ?? $qualified;
        $pending = $decision['pending_level']
            ? Rank::query()->where('level', $decision['pending_level'])->first()
            : null;

        $oldRankId = $user->rank_id;
        $oldRankName = $user->rank ?? 'Distributeur';
        $rankChanged = (int) $applied->id !== (int) $oldRankId
            || (string) $applied->name !== (string) ($user->rank ?? '')
            || (int) $applied->level !== $currentLevel;

        $pendingChanged = $hasPendingColumns && (
            (int) ($user->pending_rank_id ?? 0) !== (int) ($pending?->id ?? 0)
            || (int) ($user->pending_rank_level ?? 0) !== (int) ($decision['pending_level'] ?? 0)
            || (string) ($user->pending_rank_period ?? '') !== (string) ($decision['pending_period'] ?? '')
        );

        if (! $rankChanged && ! $pendingChanged) {
            $user->last_rank_update = now();
            $user->saveQuietly();

            return;
        }

        $user->rank_id = $applied->id;
        $user->rank = $applied->name;
        $user->rank_level = $applied->level;
        if ($hasPendingColumns) {
            $user->pending_rank_id = $pending?->id;
            $user->pending_rank_level = $decision['pending_level'];
            $user->pending_rank_period = $decision['pending_period'];
        }
        $user->last_rank_update = now();
        $user->saveQuietly();

        if ($rankChanged) {
            $notes = $reason;
            if ($pending) {
                $notes .= ' — '.$pending->name.' qualifié, grade effectif le mois MLM suivant';
            }

            RankHistory::create([
                'user_id' => $user->id,
                'old_rank_id' => $oldRankId,
                'new_rank_id' => $applied->id,
                'old_rank_name' => $oldRankName,
                'new_rank_name' => $applied->name,
                'pv_at_time' => $user->pv_balance,
                'bv_at_time' => $user->bv_balance,
                'monthly_pv_at_time' => $user->monthly_pv,
                'notes' => $notes,
            ]);

            Log::info('Grade mis à jour via recalcul centralisé', [
                'user_id' => $user->id,
                'old_rank' => $oldRankName,
                'new_rank' => $applied->name,
                'pending_rank' => $pending?->name,
            ]);
        }
    }

    public function calculatePrizes(User $user): array
    {
        return \App\Support\CareerQualificationPrizes::earnedPrizesList($user);
    }

    public function getProgress(User $user): array
    {
        $currentRank = $this->getUserRankObject($user);
        $nextRank = $currentRank ? $this->getNextRank($currentRank) : Rank::where('level', 1)->first();

        $personalPV = (float) ($user->pv_balance ?? 0);
        $cumulPV = (float) ($user->team_pv ?? 0);

        if (!$nextRank) {
            return [
                'current_rank' => $currentRank?->name ?? 'Distributeur',
                'current_level' => $currentRank?->level ?? 1,
                'next_rank' => null,
                'next_level' => null,
                'progress_pv' => 100,
                'progress_percentage' => 100,
                'pv_needed' => 0,
                'total_pv_needed' => 0,
                'current_pv' => $personalPV,
                'current_team_pv' => $cumulPV,
                'cumul_pv' => $cumulPV,
                'uses_personal_pv' => false,
                'current_min_pv' => $currentRank?->min_pv ?? 0,
                'next_min_pv' => 0,
            ];
        }

        $nextLevel = (int) $nextRank->level;
        $usesPersonal = in_array($nextLevel, [2, 3], true);
        if ($nextLevel === 4) {
            $hasFilleulWithPv = User::query()
                ->where('parrain_id', $user->id)
                ->where('is_active', true)
                ->where('pv_balance', '>', 0)
                ->exists();
            if (! $hasFilleulWithPv) {
                $usesPersonal = true;
            } else {
                $soloTarget = (float) (config('ranks.level_4_qualification.personal_pv_solo')
                    ?? config('ranks.level_4_qualification.personal_monthly_pv_solo')
                    ?? 1000);
                $usesPersonal = $this->conditionChecker
                    ->qualifiesViaPersonalPvBeforeDownline($user, $soloTarget);
            }
        }

        $progressBase = $usesPersonal ? $personalPV : $cumulPV;
        $currentMinPV = $usesPersonal ? 0.0 : ($currentRank ? (float) $currentRank->min_pv : 0.0);
        $nextMinPV = (float) $nextRank->min_pv;
        if ($usesPersonal && $nextLevel === 4) {
            $nextMinPV = (float) (config('ranks.level_4_qualification.personal_pv_solo')
                ?? config('ranks.level_4_qualification.personal_monthly_pv_solo')
                ?? $nextMinPV
                ?: 1000);
        }

        $pvNeeded = max(0, $nextMinPV - $progressBase);
        $totalPVNeeded = max(1, $nextMinPV - $currentMinPV);
        $progressPercentage = min(100, max(0, (($progressBase - $currentMinPV) / $totalPVNeeded) * 100));

        return [
            'current_rank' => $currentRank?->name ?? 'Distributeur',
            'current_level' => $currentRank?->level ?? 1,
            'next_rank' => $nextRank->name,
            'next_level' => $nextRank->level,
            'progress_pv' => max(0, $progressBase - $currentMinPV),
            'progress_percentage' => round($progressPercentage, 2),
            'pv_needed' => $pvNeeded,
            'total_pv_needed' => $totalPVNeeded,
            'current_pv' => $personalPV,
            'current_team_pv' => $cumulPV,
            'cumul_pv' => $cumulPV,
            'uses_personal_pv' => $usesPersonal,
            'current_min_pv' => $currentMinPV,
            'next_min_pv' => $nextMinPV,
        ];
    }

    private function getNextRank(Rank $currentRank): ?Rank
    {
        return Rank::where('level', '>', $currentRank->level)
            ->where('is_active', true)
            ->orderBy('level', 'asc')
            ->first();
    }

    private function getUserRankObject(User $user): ?Rank
    {
        if ($user->relationLoaded('rank') && $user->rank && !is_string($user->rank)) {
            return $user->rank;
        }
        if ($user->rank_id) {
            return Rank::find($user->rank_id);
        }
        if (is_string($user->rank)) {
            $rank = Rank::where('name', $user->rank)->first();
            if ($rank) return $rank;
            $rank = Rank::where('slug', $user->rank)->first();
            if ($rank) return $rank;
        }
        return Rank::where('level', 1)->first();
    }

    public function calculateQualifiedBranches(User $user, string $period): array
    {
        $qualifiedBranches = [];

        $directChildren = User::where('parrain_id', $user->id)
            ->where('is_active', true)
            ->with('rank')
            ->get();

        foreach ($directChildren as $child) {
            $childRank = $this->getUserRankObject($child);
            $childRankLevel = $childRank?->level ?? 0;

            if ($childRankLevel >= 3) {
                $branchPV = $this->calculateBranchPVOptimized($child);

                QualifiedBranch::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'branch_user_id' => $child->id,
                        'period' => $period,
                    ],
                    [
                        'branch_rank_level' => $childRankLevel,
                        'branch_pv' => $branchPV,
                    ]
                );

                $qualifiedBranches[] = [
                    'user_id' => $child->id,
                    'name' => $child->name,
                    'rank_level' => $childRankLevel,
                    'pv' => $branchPV,
                ];
            }
        }

        return $qualifiedBranches;
    }

    protected function calculateBranchPVOptimized(User $branchRoot): float
    {
        $result = $this->teamPVCalculator->calculateForUser($branchRoot);
        return $result['pv'];
    }

    public function checkHigherRankEligibility(User $user, string $period): array
    {
        $eligibleRanks = [];
        $higherRanks = HigherRank::where('is_active', true)->orderBy('level', 'asc')->get();

        foreach ($higherRanks as $higherRank) {
            if ($this->isEligibleForHigherRank($user, $higherRank, $period)) {
                $eligibleRanks[] = [
                    'id' => $higherRank->id,
                    'name' => $higherRank->name,
                    'slug' => $higherRank->slug,
                    'level' => $higherRank->level,
                    'global_bonus_percentage' => $higherRank->global_bonus_percentage,
                ];
            }
        }
        return $eligibleRanks;
    }

    private function isEligibleForHigherRank(User $user, HigherRank $higherRank, string $period): bool
    {
        $level9Branches = $this->countLevel9Branches($user, $period);
        $diamondBranches = $this->countDiamondBranches($user, $period);

        switch ($higherRank->level) {
            case 1: return $level9Branches >= 2;
            case 2: return $level9Branches >= 3;
            case 3: return $level9Branches >= 4;
            case 4: return $level9Branches >= 5;
            case 5: return $level9Branches >= 6;
            case 6: return $level9Branches >= 7;
            case 7: return $level9Branches >= 8;
            case 8: return $diamondBranches >= 4;
            default: return false;
        }
    }

    public function getCurrentHigherRank(User $user): ?HigherRank
    {
        return $user->higherRanks()->orderBy('level', 'desc')->first();
    }

    public function countLevel9Branches(User $user, string $period): int
    {
        return QualifiedBranch::where('user_id', $user->id)
            ->where('period', $period)
            ->where('branch_rank_level', '>=', 9)
            ->count();
    }

    public function countDiamondBranches(User $user, string $period): int
    {
        return QualifiedBranch::where('user_id', $user->id)
            ->where('period', $period)
            ->where('branch_rank_level', '>=', 9)
            ->count();
    }

    public function clearCache(): void
    {
        $this->conditionChecker->clearCache();
    }
}