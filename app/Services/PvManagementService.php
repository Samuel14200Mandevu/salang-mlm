<?php

// app/Services/PvManagementService.php

namespace App\Services;

use App\Jobs\RecalculateAfterPVImport;
use App\Models\Commission;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PvAllocation;
use App\Models\PVHistory;
use App\Models\PvTransaction;
use App\Models\User;
use App\Models\UserPvBalance;
use App\Support\MlmPeriod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PvManagementService
{
    /**
     * ═══════════════════════════════════════════════════════════════════
     * Ajouter des PV à un membre suite à une vente
     * Les PV sont ajoutés UNIQUEMENT dans user_pv_balances
     * Ils seront synchronisés vers users UNIQUEMENT après distribution + approbation
     * ═══════════════════════════════════════════════════════════════════
     */
    public function addPvFromSale(User $user, Order $order, array $pvData): bool
    {
        try {
            DB::beginTransaction();

            $totalPv = $pvData['pv'] ?? 0;
            $totalBv = $pvData['bv'] ?? 0;

            if ($totalPv <= 0) {
                DB::rollBack();

                return true;
            }

            // ============================================================
            // 1. UNIQUEMENT user_pv_balances
            //    PAS de mise à jour de users ici !
            // ============================================================
            $balance = UserPvBalance::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'total_pv' => 0,
                    'allocated_pv' => 0,
                    'pending_pv' => 0,
                    'available_pv' => 0,
                    'total_bv' => 0,
                    'allocated_bv' => 0,
                    'pending_bv' => 0,
                    'available_bv' => 0,
                ]
            );

            $balance->total_pv += $totalPv;
            $balance->available_pv += $totalPv;

            if ($totalBv > 0) {
                $balance->total_bv += $totalBv;
                $balance->available_bv += $totalBv;
            }

            $balance->last_updated_at = now();
            $balance->save();

            // ============================================================
            // 2. Enregistrer la transaction
            // ============================================================
            $mlmPeriod = MlmPeriod::forDate($order->paid_at ?? $order->created_at ?? now());

            PvTransaction::create([
                'user_id' => $user->id,
                'order_id' => $order->id,
                'type' => 'credit',
                'source' => 'sale',
                'pv_amount' => $totalPv,
                'bv_amount' => $totalBv,
                'description' => "PV crédités suite à la vente #{$order->order_number} (portefeuille période {$mlmPeriod})",
                'metadata' => [
                    'order_number' => $order->order_number,
                    'order_total' => $order->total,
                    'buyer_id' => $order->user_id,
                    'buyer_name' => $order->user?->name,
                    'mlm_period' => $mlmPeriod,
                    'status' => 'available_for_distribution',
                ],
            ]);

            DB::commit();

            Log::info('PV ajoutés à user_pv_balances (en attente de distribution)', [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'pv_added' => $totalPv,
                'available_pv' => $balance->available_pv,
            ]);

            return true;

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur ajout PV: '.$e->getMessage(), [
                'user_id' => $user->id,
                'order_id' => $order->id,
            ]);

            throw new \RuntimeException(
                'Échec du crédit PV pour la vente #'.($order->order_number ?? $order->id).' : '.$e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * Crédite les PV d'adhésion / package dans les PV disponibles.
     * Comme les PV d'achat, ils attendent la distribution puis la clôture
     * avant d'entrer dans pv_history (Calculer les bonus).
     */
    public function addPvFromAdhesion(
        User $user,
        ?Order $order,
        float $pv,
        float $bv = 0,
        ?string $description = null
    ): bool {
        if ($pv <= 0 || $user->user_type === 'client') {
            return true;
        }

        try {
            DB::beginTransaction();

            if ($order) {
                $alreadyCredited = PvTransaction::query()
                    ->where('order_id', $order->id)
                    ->where('user_id', $user->id)
                    ->where('type', 'credit')
                    ->where('source', 'adhesion')
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyCredited) {
                    DB::commit();

                    return true;
                }
            }

            $balance = UserPvBalance::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'total_pv' => 0,
                    'allocated_pv' => 0,
                    'pending_pv' => 0,
                    'available_pv' => 0,
                    'total_bv' => 0,
                    'allocated_bv' => 0,
                    'pending_bv' => 0,
                    'available_bv' => 0,
                ]
            );

            $balance = UserPvBalance::query()->whereKey($balance->id)->lockForUpdate()->firstOrFail();
            $balance->total_pv += $pv;
            $balance->available_pv += $pv;

            if ($bv > 0) {
                $balance->total_bv += $bv;
                $balance->available_bv += $bv;
            }

            $balance->last_updated_at = now();
            $balance->save();

            $mlmPeriod = MlmPeriod::forDate($order?->paid_at ?? $order?->created_at ?? now());

            PvTransaction::create([
                'user_id' => $user->id,
                'order_id' => $order?->id,
                'type' => 'credit',
                'source' => 'adhesion',
                'pv_amount' => $pv,
                'bv_amount' => $bv,
                'description' => $description ?: (
                    $order
                        ? "PV adhésion crédités (portefeuille période {$mlmPeriod}) — commande #{$order->order_number}"
                        : "PV adhésion crédités (portefeuille période {$mlmPeriod})"
                ),
                'metadata' => [
                    'order_number' => $order?->order_number,
                    'mlm_period' => $mlmPeriod,
                    'status' => 'available_for_distribution',
                ],
            ]);

            DB::commit();

            Log::info('PV adhésion ajoutés à user_pv_balances (en attente de clôture)', [
                'user_id' => $user->id,
                'order_id' => $order?->id,
                'pv_added' => $pv,
                'available_pv' => $balance->available_pv,
            ]);

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur ajout PV adhésion: '.$e->getMessage(), [
                'user_id' => $user->id,
                'order_id' => $order?->id,
            ]);

            throw new \RuntimeException(
                'Échec du crédit PV d\'adhésion : '.$e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * Replace les PV d'adhésion déjà postés sur la période ouverte
     * dans les PV disponibles, tant que Direct / Indirect / Leadership
     * n'ont pas encore été calculés.
     *
     * @return array{period: string, moved: int, skipped: bool, reason?: string}
     */
    public function reclassifyOpenPeriodAdhesionPv(?string $periodValue = null): array
    {
        $periodValue = $periodValue ?: MlmPeriod::current();

        $alreadyCalculated = Commission::query()
            ->where('period', $periodValue)
            ->whereIn('type', ['direct', 'indirect', 'leadership'])
            ->exists();

        if ($alreadyCalculated) {
            return [
                'period' => $periodValue,
                'moved' => 0,
                'skipped' => true,
                'reason' => 'period_already_calculated',
            ];
        }

        $packageOrderIds = OrderItem::query()
            ->whereNotNull('package_id')
            ->pluck('order_id')
            ->unique()
            ->filter()
            ->values();

        $rows = PVHistory::query()
            ->where('period', $periodValue)
            ->where('amount', '>', 0)
            ->where(function ($q) use ($packageOrderIds) {
                $q->whereIn('order_id', $packageOrderIds)
                    ->orWhere('notes', 'like', '%Adhésion package%')
                    ->orWhere('notes', 'like', '%(source: membership)%');
            })
            ->where(function ($q) {
                $q->whereNull('notes')
                    ->orWhere('notes', 'not like', '%Clôture période%');
            })
            ->orderBy('id')
            ->get();

        $moved = 0;

        foreach ($rows as $history) {
            DB::transaction(function () use ($history, &$moved) {
                $locked = PVHistory::query()->whereKey($history->id)->lockForUpdate()->first();
                if (! $locked) {
                    return;
                }

                $user = User::query()->whereKey($locked->user_id)->lockForUpdate()->first();
                if (! $user) {
                    $locked->delete();

                    return;
                }

                $pv = (float) $locked->amount;
                $order = $locked->order_id ? Order::query()->find($locked->order_id) : null;

                $user->pv_balance = max(0, (float) $user->pv_balance - $pv);
                $user->monthly_pv = max(0, (float) $user->monthly_pv - $pv);
                $user->saveQuietly();

                $locked->delete();

                $this->addPvFromAdhesion(
                    $user->fresh(),
                    $order,
                    $pv,
                    0,
                    'Reclassement PV adhésion période ouverte vers PV disponibles'
                );

                $moved++;
            });
        }

        return [
            'period' => $periodValue,
            'moved' => $moved,
            'skipped' => false,
        ];
    }

    /**
     * Annule les PV encore disponibles crédités pour une vente (stockés dans user_pv_balances).
     * Ne touche pas aux PV déjà alloués / distribués.
     */
    public function reversePvFromSale(Order $order): bool
    {
        try {
            DB::beginTransaction();

            $credits = PvTransaction::query()
                ->where('order_id', $order->id)
                ->where('type', 'credit')
                ->where('source', 'sale')
                ->lockForUpdate()
                ->get();

            if ($credits->isEmpty()) {
                DB::commit();

                return true;
            }

            foreach ($credits as $credit) {
                $alreadyReversed = PvTransaction::query()
                    ->where('order_id', $order->id)
                    ->where('type', 'debit')
                    ->where('source', 'sale_reversal')
                    ->where('user_id', $credit->user_id)
                    ->exists();

                if ($alreadyReversed) {
                    continue;
                }

                $pvToReverse = (float) $credit->pv_amount;
                $bvToReverse = (float) ($credit->bv_amount ?? 0);

                $balance = UserPvBalance::query()
                    ->where('user_id', $credit->user_id)
                    ->lockForUpdate()
                    ->first();

                if ($balance) {
                    $pvToReverse = min($pvToReverse, (float) $balance->available_pv);
                    $bvToReverse = min($bvToReverse, (float) $balance->available_bv);

                    $balance->available_pv = max(0, (float) $balance->available_pv - $pvToReverse);
                    $balance->total_pv = max(0, (float) $balance->total_pv - $pvToReverse);

                    if ($bvToReverse > 0) {
                        $balance->available_bv = max(0, (float) $balance->available_bv - $bvToReverse);
                        $balance->total_bv = max(0, (float) $balance->total_bv - $bvToReverse);
                    }

                    $balance->last_updated_at = now();
                    $balance->save();
                }

                if ($pvToReverse <= 0 && $bvToReverse <= 0) {
                    continue;
                }

                PvTransaction::create([
                    'user_id' => $credit->user_id,
                    'order_id' => $order->id,
                    'type' => 'debit',
                    'source' => 'sale_reversal',
                    'pv_amount' => $pvToReverse,
                    'bv_amount' => $bvToReverse,
                    'description' => "PV annulés suite à l'annulation de la vente #{$order->order_number}",
                    'metadata' => [
                        'order_number' => $order->order_number,
                        'reversed_credit_id' => $credit->id,
                        'reason' => 'order_cancellation',
                    ],
                ]);
            }

            DB::commit();

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur reverse PV vente: '.$e->getMessage(), [
                'order_id' => $order->id,
            ]);

            throw new \RuntimeException(
                'Échec de la réversion PV pour la vente #'.($order->order_number ?? $order->id).' : '.$e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * ═══════════════════════════════════════════════════════════════════
     * Distribuer les PV d'un membre vers son réseau
     * ═══════════════════════════════════════════════════════════════════
     */
    public function distributePv(User $distributor, array $distributions): array
    {
        $result = [
            'success' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        try {
            DB::beginTransaction();

            $distributorBalance = UserPvBalance::where('user_id', $distributor->id)->first();

            if (! $distributorBalance) {
                throw new \Exception('Membre sans solde PV');
            }

            $totalPvToAllocate = array_sum(array_column($distributions, 'pv_amount'));
            $totalBvToAllocate = array_sum(array_column($distributions, 'bv_amount'));

            // Vérifier que le distributeur a assez de PV disponibles
            if ($distributorBalance->available_pv < $totalPvToAllocate) {
                throw new \Exception(
                    "PV disponibles insuffisants. Disponible: {$distributorBalance->available_pv}, Demandé: {$totalPvToAllocate}"
                );
            }

            foreach ($distributions as $distribution) {
                $recipient = User::find($distribution['user_id']);

                if (! $recipient) {
                    $result['failed']++;
                    $result['errors'][] = "Destinataire introuvable: ID {$distribution['user_id']}";

                    continue;
                }

                $pvAmount = $distribution['pv_amount'] ?? 0;
                $bvAmount = $distribution['bv_amount'] ?? 0;

                if ($pvAmount <= 0) {
                    $result['failed']++;
                    $result['errors'][] = "PV invalide pour {$recipient->name}";

                    continue;
                }

                // Vérifier que le destinataire fait partie du réseau du distributeur
                if (! $this->isInNetwork($distributor, $recipient)) {
                    $result['failed']++;
                    $result['errors'][] = "{$recipient->name} ne fait pas partie de votre réseau";

                    continue;
                }

                // Créer l'allocation
                $allocation = PvAllocation::create([
                    'order_id' => null,
                    'user_id' => $recipient->id,
                    'distributor_id' => $distributor->id,
                    'pv_amount' => $pvAmount,
                    'bv_amount' => $bvAmount,
                    'distribution_type' => 'manual',
                    'notes' => $distribution['notes'] ?? null,
                    'status' => 'pending',
                    'allocated_at' => now(),
                ]);

                // Déduire des PV disponibles du distributeur
                $distributorBalance->available_pv -= $pvAmount;
                $distributorBalance->allocated_pv += $pvAmount;

                if ($bvAmount > 0) {
                    $distributorBalance->available_bv -= $bvAmount;
                    $distributorBalance->allocated_bv += $bvAmount;
                }
                $distributorBalance->save();

                // Ajouter les PV en attente chez le destinataire
                $recipientBalance = UserPvBalance::firstOrCreate(
                    ['user_id' => $recipient->id],
                    [
                        'total_pv' => 0,
                        'allocated_pv' => 0,
                        'pending_pv' => 0,
                        'available_pv' => 0,
                        'total_bv' => 0,
                        'allocated_bv' => 0,
                        'pending_bv' => 0,
                        'available_bv' => 0,
                    ]
                );
                $recipientBalance->total_pv += $pvAmount;
                $recipientBalance->pending_pv += $pvAmount;

                if ($bvAmount > 0) {
                    $recipientBalance->total_bv += $bvAmount;
                    $recipientBalance->pending_bv += $bvAmount;
                }
                $recipientBalance->save();

                // Transaction distributeur (débit)
                PvTransaction::create([
                    'user_id' => $distributor->id,
                    'pv_allocation_id' => $allocation->id,
                    'type' => 'debit',
                    'source' => 'distribution',
                    'pv_amount' => $pvAmount,
                    'bv_amount' => $bvAmount,
                    'description' => "PV distribués à {$recipient->name}",
                    'metadata' => [
                        'recipient_id' => $recipient->id,
                        'recipient_name' => $recipient->name,
                        'status' => 'pending_approval',
                    ],
                ]);

                // Transaction destinataire (crédit - en attente)
                PvTransaction::create([
                    'user_id' => $recipient->id,
                    'pv_allocation_id' => $allocation->id,
                    'type' => 'credit',
                    'source' => 'distribution',
                    'pv_amount' => $pvAmount,
                    'bv_amount' => $bvAmount,
                    'description' => "PV reçus de {$distributor->name} (en attente d'approbation)",
                    'metadata' => [
                        'distributor_id' => $distributor->id,
                        'distributor_name' => $distributor->name,
                        'status' => 'pending_approval',
                    ],
                ]);

                $result['success']++;
            }

            DB::commit();

            return $result;

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur distribution PV: '.$e->getMessage(), [
                'distributor_id' => $distributor->id,
            ]);
            $result['failed']++;
            $result['errors'][] = $e->getMessage();

            return $result;
        }
    }

    /**
     * ═══════════════════════════════════════════════════════════════════
     * Approuver une allocation de PV
     *
     * C'est ICI que les PV sont synchronisés vers users :
     *   - FILLEUL   → pv_balance +, monthly_pv +
     *   - PARRAIN   → team_pv +
     *   - ANCÊTRES  → team_pv +  (via job RecalculateAfterPVImport)
     *
     * ✅ AUCUN appel direct à calculateAndUpdateRank / updateTeamPVOptimized.
     *    Tout passe par RecalculateAfterPVImport dispatché après commit.
     * ═══════════════════════════════════════════════════════════════════
     */
    public function approveAllocation(PvAllocation $allocation, User $approver): bool
    {
        try {
            DB::beginTransaction();

            // ============================================================
            // 1. Mettre à jour le statut de l'allocation
            // ============================================================
            $allocation->update([
                'status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $approver->id,
            ]);

            // ============================================================
            // 2. Récupérer le filleul et le parrain
            // ============================================================
            $filleul = User::find($allocation->user_id);
            $parrain = User::find($allocation->distributor_id);

            if (! $filleul || ! $parrain) {
                throw new \Exception('Destinataire ou distributeur introuvable');
            }

            // ============================================================
            // 3. Mettre à jour user_pv_balances (filleul)
            // ============================================================
            $filleulBalance = UserPvBalance::where('user_id', $filleul->id)->first();
            if ($filleulBalance) {
                $filleulBalance->available_pv += $allocation->pv_amount;
                $filleulBalance->pending_pv -= $allocation->pv_amount;

                if ($allocation->bv_amount > 0) {
                    $filleulBalance->available_bv += $allocation->bv_amount;
                    $filleulBalance->pending_bv -= $allocation->bv_amount;
                }
                $filleulBalance->save();
            }

            // ============================================================
            // 4. SYNCHRONISATION VERS users (FILLEUL)
            //    pv_balance +, monthly_pv +, bv_balance +, monthly_bv +
            // ============================================================
            $filleul->increment('pv_balance', $allocation->pv_amount);
            $filleul->increment('monthly_pv', $allocation->pv_amount);

            if ($allocation->bv_amount > 0) {
                $filleul->increment('bv_balance', $allocation->bv_amount);
                $filleul->increment('monthly_bv', $allocation->bv_amount);
            }

            Log::info('SYNCHRONISATION FILLEUL → users', [
                'filleul_id' => $filleul->id,
                'filleul_name' => $filleul->name,
                'pv_amount' => $allocation->pv_amount,
            ]);

            // ============================================================
            // 5. SYNCHRONISATION VERS users (PARRAIN)
            //    On incrémente team_pv du parrain DIRECT.
            //    Les ancêtres plus hauts seront recalculés par le job.
            // ============================================================
            $parrain->increment('team_pv', $allocation->pv_amount);

            if ($allocation->bv_amount > 0) {
                $parrain->increment('team_bv', $allocation->bv_amount);
            }

            Log::info('SYNCHRONISATION PARRAIN → users', [
                'parrain_id' => $parrain->id,
                'parrain_name' => $parrain->name,
                'pv_amount' => $allocation->pv_amount,
            ]);

            // ============================================================
            // 6. Mettre à jour la transaction du filleul
            // ============================================================
            PvTransaction::where('pv_allocation_id', $allocation->id)
                ->where('user_id', $filleul->id)
                ->update([
                    'description' => "PV reçus de {$parrain->name} (approuvé)",
                    'metadata' => [
                        'approved_at' => now(),
                        'approved_by' => $approver->id,
                        'approved_by_name' => $approver->name,
                        'added_to_monthly_pv' => true,
                    ],
                ]);

            // ============================================================
            // 7. Traitement additionnel (hook optionnel)
            // ============================================================
            $this->processAllocationApproval($allocation);

            DB::commit();

            // ============================================================
            // 8. ✅ UN SEUL JOB APRÈS COMMIT
            //
            // Ce job va :
            //   - Recalculer team_pv du filleul (via TeamPVCalculator)
            //   - Recalculer team_pv du parrain et de TOUS les ancêtres
            //   - Recalculer les grades de tous ces users
            //
            // Pas besoin d'appeler manuellement calculateAndUpdateRank,
            // le job s'en charge.
            // ============================================================
            RecalculateAfterPVImport::dispatch(
                [$filleul->id, $parrain->id],
                MlmPeriod::current()
            )->onQueue('rank-recalculation');

            // ============================================================
            // 9. Nettoyer le cache
            // ============================================================
            $this->clearUserCache($filleul);
            $this->clearUserCache($parrain);

            Log::info('Allocation approuvée et synchronisée', [
                'allocation_id' => $allocation->id,
                'pv_amount' => $allocation->pv_amount,
                'bv_amount' => $allocation->bv_amount,
                'filleul_id' => $filleul->id,
                'parrain_id' => $parrain->id,
                'approver_id' => $approver->id,
            ]);

            return true;

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur approbation allocation: '.$e->getMessage(), [
                'allocation_id' => $allocation->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }

    /**
     * Recherche un membre par code (sponsor_id) et vérifie qu’il est
     * dans le réseau (downline) du distributeur, à n’importe quelle profondeur.
     *
     * @return array{ok: bool, message?: string, member?: array}
     */
    public function findNetworkMemberByCode(User $distributor, string $code): array
    {
        $code = trim($code);

        if ($code === '') {
            return [
                'ok' => false,
                'message' => 'Veuillez saisir un code membre.',
            ];
        }

        $member = User::query()
            ->where('sponsor_id', $code)
            ->where('user_type', 'member')
            ->first();

        if (! $member) {
            return [
                'ok' => false,
                'message' => "Aucun membre trouvé avec le code « {$code} ».",
            ];
        }

        if ((int) $member->id === (int) $distributor->id) {
            return [
                'ok' => false,
                'message' => 'Impossible de distribuer des PV à soi-même.',
            ];
        }

        $level = $this->networkDepth($distributor, $member);

        if ($level === null) {
            return [
                'ok' => false,
                'message' => "Le membre {$member->name} (code {$code}) ne fait pas partie du réseau de {$distributor->name}.",
            ];
        }

        return [
            'ok' => true,
            'member' => [
                'id' => $member->id,
                'name' => $member->name,
                'sponsor_id' => $member->sponsor_id,
                'phone' => $member->phone,
                'level' => $level,
                'pv_balance' => (int) round((float) ($member->pv_balance ?? 0)),
            ],
        ];
    }

    /**
     * Vérifier si un membre est dans le réseau d'un autre (toute profondeur).
     */
    public function isInNetwork(User $distributor, User $recipient): bool
    {
        return $this->networkDepth($distributor, $recipient) !== null;
    }

    /**
     * Niveau du destinataire sous le distributeur (1 = filleul direct), ou null hors réseau.
     */
    public function networkDepth(User $distributor, User $recipient): ?int
    {
        if ((int) $distributor->id === (int) $recipient->id) {
            return null;
        }

        $current = $recipient;
        $depth = 0;
        $maxDepth = 100;
        $processed = [];

        while ($current->parrain_id && $depth < $maxDepth) {
            if (in_array($current->id, $processed, true)) {
                break;
            }
            $processed[] = $current->id;
            $depth++;

            if ((int) $current->parrain_id === (int) $distributor->id) {
                return $depth;
            }

            $current = User::query()->find($current->parrain_id);
            if (! $current) {
                break;
            }
        }

        return null;
    }

    /**
     * ═══════════════════════════════════════════════════════════════════
     * Traitement additionnel après approbation (hook optionnel)
     * ═══════════════════════════════════════════════════════════════════
     */
    private function processAllocationApproval(PvAllocation $allocation): void
    {
        Log::info('Allocation PV approuvée', [
            'allocation_id' => $allocation->id,
            'recipient' => $allocation->user_id,
            'distributor' => $allocation->distributor_id,
            'pv_amount' => $allocation->pv_amount,
        ]);
    }

    /**
     * ═══════════════════════════════════════════════════════════════════
     * Nettoyer le cache pour un utilisateur
     * ═══════════════════════════════════════════════════════════════════
     */
    private function clearUserCache(?User $user): void
    {
        if (! $user) {
            return;
        }

        Cache::forget("user_rank_{$user->id}");
        Cache::forget("rank_calculation_{$user->id}");
        Cache::forget("descendants_{$user->id}");
        Cache::forget("descendants_count_{$user->id}");
        Cache::forget("team_pv_{$user->id}");
    }
}
