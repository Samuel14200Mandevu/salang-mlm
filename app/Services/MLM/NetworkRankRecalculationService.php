<?php

namespace App\Services\MLM;

use App\Jobs\ProcessNetworkRankRecalculationChunk;
use App\Models\User;
use App\Support\MlmPeriod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NetworkRankRecalculationService
{
    public const STATE_KEY = 'mlm.network_rank_recalc.state';

    public const ORDER_KEY = 'mlm.network_rank_recalc.rank_order';

    public const LOCK_KEY = 'mlm.network_rank_recalc.lock';

    /**
     * @return array{count: int, mode: 'none'|'queue'}
     */
    public function start(string $period): array
    {
        $count = User::query()->where('is_active', true)->count();
        if ($count === 0) {
            return ['count' => 0, 'mode' => 'none'];
        }

        $state = $this->state();
        if (in_array($state['status'] ?? '', ['pending', 'running'], true)) {
            $state['rerun'] = true;
            $state['period'] = $period;
            $state['count'] = $count;
            $this->putState($state);
        } else {
            $this->putState($this->freshState($period, $count));
        }

        $this->dispatchChunk();
        $this->drainAfterResponseWhenNoCloudWorker();

        return ['count' => $count, 'mode' => 'queue'];
    }

    public function processChunk(): void
    {
        $lock = Cache::lock(self::LOCK_KEY, 85);
        if (! $lock->get()) {
            return;
        }

        $shouldContinue = false;

        try {
            $state = $this->state();
            if ($state === [] || ($state['status'] ?? '') === 'done') {
                return;
            }

            $state['status'] = 'running';
            $state['heartbeat'] = now()->timestamp;
            $this->putState($state);

            $budget = (int) config('mlm.rank_recalc_time_budget', 70);
            $deadline = microtime(true) + max(0, $budget);

            if (($state['phase'] ?? 'prepare') === 'prepare') {
                $this->prepare($state);
                $state = $this->state();
            }

            if (($state['phase'] ?? '') === 'team_pv') {
                $this->processTeamPv($state, $deadline);
                $state = $this->state();
            }

            if (($state['phase'] ?? '') === 'ranks') {
                $this->processRanks($state, $deadline);
                $state = $this->state();
            }

            if (($state['status'] ?? '') === 'done' && ! empty($state['rerun'])) {
                $period = (string) ($state['period'] ?? MlmPeriod::current());
                $count = User::query()->where('is_active', true)->count();
                $this->putState($this->freshState($period, $count));
                $shouldContinue = $count > 0;
            } elseif (($state['status'] ?? '') !== 'done') {
                $shouldContinue = true;
            }
        } catch (\Throwable $e) {
            Log::error('Échec recalcul réseau des grades', [
                'error' => $e->getMessage(),
            ]);
            $shouldContinue = true;
        } finally {
            $lock->release();
        }

        if ($shouldContinue) {
            $this->dispatchChunk();
        }
    }

    public function resumeIfStale(int $staleAfterSeconds = 90): void
    {
        $state = $this->state();
        if ($state === [] || ($state['status'] ?? '') === 'done') {
            return;
        }

        $heartbeat = (int) ($state['heartbeat'] ?? 0);
        if ($heartbeat > 0 && (now()->timestamp - $heartbeat) < $staleAfterSeconds) {
            return;
        }

        Log::warning('Reprise du recalcul réseau des grades', [
            'status' => $state['status'] ?? null,
            'phase' => $state['phase'] ?? null,
            'heartbeat' => $heartbeat,
        ]);

        $this->dispatchChunk();
    }

    /**
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $state = Cache::get(self::STATE_KEY);

        return is_array($state) ? $state : [];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function prepare(array $state): void
    {
        $period = (string) ($state['period'] ?? MlmPeriod::current());
        $this->recalcMonthlyFromHistory($period);

        Cache::put(self::ORDER_KEY, $this->rankOrderIds(), now()->addHours(6));

        $state['phase'] = 'team_pv';
        $state['cursor'] = 0;
        $state['offset'] = 0;
        $state['heartbeat'] = now()->timestamp;
        $this->putState($state);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function processTeamPv(array $state, float $deadline): void
    {
        $calculator = app(TeamPVCalculator::class);
        $cursor = (int) ($state['cursor'] ?? 0);
        $processed = 0;

        $users = User::query()
            ->where('is_active', true)
            ->where('id', '>', $cursor)
            ->orderBy('id')
            ->get();

        foreach ($users as $user) {
            try {
                $calculator->updateUser($user);
            } catch (\Throwable $e) {
                Log::error('Erreur team_pv recalcul réseau', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            $cursor = (int) $user->id;
            $processed++;
            $state['cursor'] = $cursor;
            $state['heartbeat'] = now()->timestamp;
            $this->putState($state);

            if ($processed >= 1 && microtime(true) >= $deadline) {
                return;
            }
        }

        $state['phase'] = 'ranks';
        $state['offset'] = 0;
        $state['heartbeat'] = now()->timestamp;
        $this->putState($state);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function processRanks(array $state, float $deadline): void
    {
        $rankCalculator = app(AdvancedRankCalculator::class);
        $order = Cache::get(self::ORDER_KEY);
        if (! is_array($order) || $order === []) {
            $order = $this->rankOrderIds();
            Cache::put(self::ORDER_KEY, $order, now()->addHours(6));
        }

        $offset = (int) ($state['offset'] ?? 0);
        $processed = 0;
        $total = count($order);

        while ($offset < $total) {
            $userId = (int) $order[$offset];
            $user = User::query()->find($userId);

            if ($user && $user->is_active) {
                try {
                    Cache::forget("rank_calculation_{$user->id}");
                    Cache::forget("user_rank_{$user->id}");
                    Cache::forget("descendants_{$user->id}");
                    Cache::forget("descendants_count_{$user->id}");
                    Cache::forget("team_pv_{$user->id}");
                    $rankCalculator->clearCache();
                    $user->refresh();
                    $rankCalculator->recalculateUserRankLight($user, 'Post-import PV réseau');
                } catch (\Throwable $e) {
                    Log::error('Erreur grade recalcul réseau', [
                        'user_id' => $userId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $offset++;
            $processed++;
            $state['offset'] = $offset;
            $state['heartbeat'] = now()->timestamp;
            $this->putState($state);

            if ($processed >= 1 && microtime(true) >= $deadline) {
                return;
            }
        }

        $state['status'] = 'done';
        $state['phase'] = 'done';
        $state['heartbeat'] = now()->timestamp;
        $this->putState($state);

        Log::info('Recalcul réseau des grades terminé', [
            'period' => $state['period'] ?? null,
            'count' => $state['count'] ?? $total,
        ]);
    }

    private function recalcMonthlyFromHistory(string $period): void
    {
        if ($period !== MlmPeriod::current()) {
            return;
        }

        $activeIds = User::query()->where('is_active', true)->pluck('id')->all();
        if ($activeIds === []) {
            return;
        }

        $totals = DB::table('pv_history')
            ->select('user_id', DB::raw('SUM(amount) as total_amount'))
            ->where('period', $period)
            ->whereIn('type', ['personal', 'monthly'])
            ->whereIn('user_id', $activeIds)
            ->groupBy('user_id')
            ->get();

        foreach ($totals as $row) {
            DB::table('users')
                ->where('id', $row->user_id)
                ->update([
                    'monthly_pv' => $row->total_amount,
                    'monthly_bv' => $row->total_amount * 0.8,
                    'updated_at' => now(),
                ]);
        }

        $usersWithPv = $totals->pluck('user_id')->all();
        $usersWithoutPv = array_diff($activeIds, $usersWithPv);
        if ($usersWithoutPv !== []) {
            DB::table('users')
                ->whereIn('id', $usersWithoutPv)
                ->update([
                    'monthly_pv' => 0,
                    'monthly_bv' => 0,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * @return list<int>
     */
    private function rankOrderIds(): array
    {
        $rows = User::query()
            ->where('is_active', true)
            ->get(['id', 'parrain_id']);

        $parent = [];
        foreach ($rows as $row) {
            $parent[(int) $row->id] = $row->parrain_id ? (int) $row->parrain_id : null;
        }

        $depth = [];
        $visiting = [];
        $calcDepth = function (int $id) use (&$calcDepth, &$depth, &$visiting, $parent): int {
            if (isset($depth[$id])) {
                return $depth[$id];
            }
            if (isset($visiting[$id])) {
                return $depth[$id] = 0;
            }

            $visiting[$id] = true;
            $parrainId = $parent[$id] ?? null;
            if (! $parrainId || ! isset($parent[$parrainId]) || $parrainId === $id) {
                unset($visiting[$id]);

                return $depth[$id] = 0;
            }

            $value = 1 + $calcDepth($parrainId);
            unset($visiting[$id]);

            return $depth[$id] = $value;
        };

        $ids = array_keys($parent);
        usort($ids, function (int $a, int $b) use ($calcDepth): int {
            $depthCompare = $calcDepth($b) <=> $calcDepth($a);

            return $depthCompare !== 0 ? $depthCompare : $a <=> $b;
        });

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function freshState(string $period, int $count): array
    {
        return [
            'status' => 'pending',
            'period' => $period,
            'phase' => 'prepare',
            'cursor' => 0,
            'offset' => 0,
            'rerun' => false,
            'heartbeat' => now()->timestamp,
            'count' => $count,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function putState(array $state): void
    {
        Cache::put(self::STATE_KEY, $state, now()->addHours(6));
    }

    private function dispatchChunk(): void
    {
        try {
            ProcessNetworkRankRecalculationChunk::dispatch();
        } catch (\Throwable $e) {
            Log::error('Impossible de lancer le recalcul réseau des grades', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * En local (file database/sync), le worker n'est pas toujours lancé.
     * On termine le réseau après la réponse HTTP. En prod Cloud, la file
     * managée + le scheduler s'en chargent.
     */
    private function drainAfterResponseWhenNoCloudWorker(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        if (config('queue.default') === 'cloud') {
            return;
        }

        app()->terminating(function (): void {
            set_time_limit(0);

            $guard = 0;
            while ($guard < 1000) {
                $state = $this->state();
                if ($state === [] || ($state['status'] ?? '') === 'done') {
                    return;
                }

                $before = json_encode($this->state());
                $this->processChunk();
                if (json_encode($this->state()) === $before) {
                    usleep(200000);
                }
                $guard++;
            }
        });
    }
}
