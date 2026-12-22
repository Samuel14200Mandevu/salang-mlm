<?php

// app/Services/MLM/CommissionDistributor.php

namespace App\Services\MLM;

use App\Jobs\RecalculateAfterPVImport;
use App\Models\Commission;
use App\Models\CommissionHistory;
use App\Models\CommissionPeriod;
use App\Models\Order;
use App\Models\Package;
use App\Models\Product;
use App\Models\PVHistory;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\CommissionPaidNotification;
use App\Services\PvManagementService;
use App\Support\MlmPeriod;
use Illuminate\Support\Facades\Log;

/**
 * CommissionDistributor — TEMPS RÉEL UNIQUEMENT
 *
 * Ce service ne calcule QUE :
 *   1. PV history + incréments (pv_balance, monthly_pv, team_pv)
 *   2. Cash POS (achat au comptoir)
 *   3. Sponsor bonus (1ère fois qu'un filleul active un package)
 *
 * ⚠️ NE CALCULE PLUS en temps réel :
 *   - Bonus Direct   → calculé en fin de période (PeriodCommissionCalculator)
 *   - Bonus Indirect → calculé en fin de période
 *   - Leadership     → calculé en fin de période
 *
 * Ces 3 types dépendent du PV cumulé du mois MLM (du 8 au 7),
 * qui n'est connu qu'à la fin de la période.
 */
class CommissionDistributor
{
    /**
     * Nombre maximum de générations pour Indirect.
     */
    const MAX_GENERATIONS_INDIRECT = 8;

    /**
     * Nombre maximum de générations pour Leadership.
     */
    const MAX_GENERATIONS_LEADERSHIP = 12;

    /**
     * Nombre maximum absolu parcouru dans l'arbre.
     */
    const MAX_TREE_GENERATIONS = 12;

    // ═══════════════════════════════════════════════════════════════
    // HELPERS ITEM
    // ═══════════════════════════════════════════════════════════════

    private function getItemData($item)
    {
        if ($item instanceof Package || $item instanceof Product) {
            return $item;
        }

        if (is_array($item)) {
            $type = $item['type'] ?? null;
            $id = $item['id'] ?? null;
            if ($type === 'package' && $id) {
                return Package::find($id);
            }
            if ($type === 'product' && $id) {
                return Product::find($id);
            }
        }

        return null;
    }

    private function getItemPV($item): int
    {
        if ($item instanceof Package || $item instanceof Product) {
            return $item->pv_value ?? 0;
        }
        if (is_array($item)) {
            return $item['pv_value'] ?? 0;
        }

        return 0;
    }

    private function getItemPrice($item): float
    {
        if ($item instanceof Package || $item instanceof Product) {
            return $item->price ?? 0;
        }
        if (is_array($item)) {
            return $item['price'] ?? 0;
        }

        return 0;
    }

    private function getItemName($item): string
    {
        if ($item instanceof Package || $item instanceof Product) {
            return $item->name ?? 'Item';
        }
        if (is_array($item)) {
            return $item['name'] ?? 'Item';
        }

        return 'Item';
    }

    private function getItemType($item): string
    {
        if ($item instanceof Package) {
            return 'package';
        }
        if ($item instanceof Product) {
            return 'product';
        }
        if (is_array($item)) {
            return $item['type'] ?? 'unknown';
        }

        return 'unknown';
    }

    private function getItemId($item): ?int
    {
        if ($item instanceof Package || $item instanceof Product) {
            return $item->id;
        }
        if (is_array($item)) {
            return $item['id'] ?? null;
        }

        return null;
    }

    private function getSourceFromOrder(int $orderId): string
    {
        $order = Order::find($orderId);

        return $order ? $order->source : 'unknown';
    }

    private function getCommissionAmountFromOrder(int $orderId): float
    {
        $order = Order::find($orderId);
        if (! $order) {
            return 0;
        }
        if (isset($order->metadata['commission_amount'])) {
            return (float) $order->metadata['commission_amount'];
        }

        return 0;
    }

    private function isCashierAdhesionOrder(int $orderId): bool
    {
        $order = Order::find($orderId);

        return $order && ! empty($order->metadata['cashier_registration']);
    }

    // ═══════════════════════════════════════════════════════════════
    // VÉRIFICATIONS
    // ═══════════════════════════════════════════════════════════════

    private function hasReceivedSponsorBonus(User $sponsor, User $buyer): bool
    {
        $inCommissions = Commission::where('user_id', $sponsor->id)
            ->where('from_user_id', $buyer->id)
            ->where('type', 'sponsor')
            ->exists();

        if ($inCommissions) {
            return true;
        }

        return CommissionHistory::where('user_id', $sponsor->id)
            ->where('from_user_id', $buyer->id)
            ->where('type', 'sponsor')
            ->exists();
    }

    private function checkPVConditions(User $user, int $rankLevel): bool
    {
        $requirements = [
            1 => ['personal' => 0,   'group' => 0],
            2 => ['personal' => 10,  'group' => 0],
            3 => ['personal' => 20,  'group' => 0],
            4 => ['personal' => 25,  'group' => 0],
            5 => ['personal' => 30,  'group' => 500],
            6 => ['personal' => 50,  'group' => 1000],
            7 => ['personal' => 100, 'group' => 2000],
            8 => ['personal' => 180, 'group' => 3000],
            9 => ['personal' => 300, 'group' => 5000],
        ];
        $req = $requirements[$rankLevel] ?? ['personal' => 0, 'group' => 0];

        if (($user->monthly_pv ?? 0) < $req['personal']) {
            return false;
        }
        if ($req['group'] > 0 && ($user->team_pv ?? 0) < $req['group']) {
            return false;
        }

        return true;
    }

    // ═══════════════════════════════════════════════════════════════
    // POINT D'ENTRÉE PRINCIPAL
    // ═══════════════════════════════════════════════════════════════

    /**
     * Distribuer les commissions TEMPS RÉEL uniquement.
     *
     * TRAITEMENT IMMÉDIAT :
     *   1. PV package → available_pv (clôture) ; PV produit → history + monthly_pv
     *   2. Cash POS
     *   3. Sponsor bonus (une seule fois par filleul)
     *
     * TRAITEMENT DIFFÉRÉ (le 8 à 00h05 via PeriodCommissionCalculator) :
     *   - Bonus Direct (sur monthly_pv total)
     *   - Bonus Indirect (gén. 1-8, sur PV descendant)
     *   - Leadership (gén. 1-12, sur PV descendant)
     */
    public function distributeCommissions(
        User $buyer,
        $item,
        $orderId,
        CommissionPeriod $period,
        bool $commissionsOnly = false
    ): array {
        $commissions = [];

        $itemData = $this->getItemData($item);
        if (! $itemData) {
            return $commissions;
        }

        $itemType = $this->getItemType($item);
        $isPackage = ($itemType === 'package');
        $itemPV = $this->getItemPV($item);
        $sponsor = $buyer->parrain;

        $source = $this->getSourceFromOrder($orderId);
        $isCashierAdhesion = $this->isCashierAdhesionOrder($orderId);
        $isPosSource = ($source === 'pos') && ! $isCashierAdhesion;
        $isMlmSource = in_array($source, ['mlm', 'web', 'online', 'membership'], true)
            || $isCashierAdhesion;

        // ══════════════════════════════════════════════════════════
        // 0. PV
        // team_pv parrain toujours mis à jour (même en mode commissionsOnly)
        // Package / adhésion : PV disponibles jusqu'à la clôture (comme un achat).
        // Produit POS : history + monthly_pv (inchangé).
        // ══════════════════════════════════════════════════════════
        if ($itemPV > 0) {
            if (($isPosSource || $isMlmSource) && $sponsor && $sponsor->is_active) {
                $sponsor->increment('team_pv', $itemPV);
            }

            if ($buyer->user_type === 'member' && ($isPosSource || $isMlmSource)) {
                if ($isPackage) {
                    $order = Order::query()->find($orderId);
                    app(PvManagementService::class)->addPvFromAdhesion(
                        $buyer,
                        $order,
                        (float) $itemPV
                    );
                } else {
                    if (! $commissionsOnly) {
                        $buyer->increment('pv_balance', $itemPV);
                        $buyer->increment('monthly_pv', $itemPV);
                    }
                    $this->recordPVHistory($buyer, $period, $itemPV, $orderId, $item, $source);
                }
            }

            if (! $commissionsOnly) {
                $buyer->refresh();
            }
            if ($sponsor) {
                $sponsor->refresh();
            }
        }

        // ══════════════════════════════════════════════════════════
        // 1. CASH POS
        // ══════════════════════════════════════════════════════════
        if ($isPosSource && $sponsor && $sponsor->is_active) {
            $commissionAmount = $this->getCommissionAmountFromOrder($orderId);

            if ($commissionAmount > 0
                && ! Commission::where('order_id', $orderId)->where('type', 'cash_pos')->exists()) {
                $commission = Commission::create([
                    'user_id' => $sponsor->id,
                    'from_user_id' => $buyer->id,
                    'commission_period_id' => $period->id,
                    'period' => $period->period,
                    'type' => 'cash_pos',
                    'source' => 'pos',
                    'amount' => $commissionAmount,
                    'percentage' => 0,
                    'description' => "Commission CASH POS (\${$commissionAmount}) - Achat POS par {$buyer->name}",
                    'order_id' => $orderId,
                    'package_id' => $isPackage ? $this->getItemId($item) : null,
                    'product_id' => ! $isPackage ? $this->getItemId($item) : null,
                    'generation' => 0,
                    'calculation_type' => 'automatic',
                    'status' => 'paid',
                    'paid_at' => now(),
                ]);
                $this->creditPaidCommission($commission);
                $commissions[] = $commission;
            }
        }

        // ══════════════════════════════════════════════════════════
        // 2. SPONSOR BONUS UNIQUEMENT
        // ══════════════════════════════════════════════════════════
        if ($buyer->user_type === 'member' && $buyer->is_active && $sponsor && $isMlmSource) {

            // --- Sponsor Bonus (1 seule fois par filleul) ---
            if ($isPackage && $sponsor->is_active
                && ! $this->hasReceivedSponsorBonus($sponsor, $buyer)) {
                $sponsorBonus = $this->calculateSponsorBonus($buyer, $itemData, $orderId, $period);
                if ($sponsorBonus) {
                    $commissions[] = $sponsorBonus;
                }
            }

            // ❌ Direct / Indirect / Leadership : RETIRÉS
            //    → Calculés en fin de période par PeriodCommissionCalculator

            if (! $commissionsOnly) {
                $this->triggerRankUpdates($buyer);
            }
        }

        return $commissions;
    }

    // ═══════════════════════════════════════════════════════════════
    // ENREGISTREMENT PV HISTORY
    // ═══════════════════════════════════════════════════════════════

    private function recordPVHistory(
        User $buyer,
        CommissionPeriod $period,
        int $itemPV,
        int $orderId,
        $item,
        string $source
    ): void {
        try {
            if ($orderId > 0
                && PVHistory::query()
                    ->where('user_id', $buyer->id)
                    ->where('order_id', $orderId)
                    ->exists()
            ) {
                return;
            }

            $history = PVHistory::create([
                'user_id' => $buyer->id,
                'amount' => $itemPV,
                'date' => now()->toDateString(),
                'period' => $period->period,
                'type' => 'personal',
                'notes' => "Commande #{$orderId} - ".$this->getItemName($item)." (source: {$source})",
                'created_by' => auth()->id() ?? $buyer->id,
            ]);
            $history->order_id = $orderId;
            $history->status = 'posted';
            $history->saveQuietly();
        } catch (\Exception $e) {
            Log::error('Erreur enregistrement PVHistory', [
                'user_id' => $buyer->id,
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    // ═══════════════════════════════════════════════════════════════
    // SPONSOR BONUS
    // ═══════════════════════════════════════════════════════════════

    private function calculateSponsorBonus(User $buyer, $item, $orderId, CommissionPeriod $period): ?Commission
    {
        $sponsor = $buyer->parrain;
        if (! $sponsor || ! $sponsor->is_active) {
            return null;
        }

        if ($this->getItemType($item) !== 'package') {
            return null;
        }
        if ($this->hasReceivedSponsorBonus($sponsor, $buyer)) {
            return null;
        }

        // rank_level colonne / accessor — ne pas dépendre seul de rank_id (sinon défaut = 1 → $10)
        $rankLevel = (int) ($sponsor->rank_level ?: 1);
        if ($rankLevel < 1) {
            $rankLevel = 1;
        }

        if (! $this->checkPVConditions($sponsor, $rankLevel)) {
            return null;
        }

        $itemName = $this->getItemName($item);
        $itemPrice = $this->getItemPrice($item);
        $itemId = $this->getItemId($item);
        $itemData = $item instanceof Package ? $item : $this->getItemData($item);
        $package = $itemData instanceof Package ? $itemData : null;

        // Starter $30 → $10 fixe ; tout autre package → 30 % (indépendant du grade)
        if ($package instanceof Package && $package->isFixedSponsorBonusPackage()) {
            $amount = 10;
            $percentage = 0;
            $description = "Sponsor bonus (10\$ fixe) pour activation de {$buyer->name} avec {$itemName}";
        } else {
            $amount = $itemPrice * 0.30;
            $percentage = 30;
            $description = "Sponsor bonus (30%) pour activation de {$buyer->name} avec {$itemName}";
        }

        $commission = Commission::create([
            'user_id' => $sponsor->id,
            'from_user_id' => $buyer->id,
            'commission_period_id' => $period->id,
            'period' => $period->period,
            'type' => 'sponsor',
            'source' => 'mlm',
            'amount' => $amount,
            'percentage' => $percentage,
            'description' => $description,
            'order_id' => $orderId,
            'package_id' => $itemId,
            'product_id' => null,
            'generation' => 1,
            'calculation_type' => 'automatic',
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->creditPaidCommission($commission);

        return $commission;
    }

    private function creditPaidCommission(Commission $commission): void
    {
        try {
            Wallet::creditCommissionToUser(
                (int) $commission->user_id,
                (float) $commission->amount,
                $commission->description ?: "Commission {$commission->type} #{$commission->id}",
                ['commission_id' => $commission->id, 'type' => $commission->type]
            );
        } catch (\Throwable $e) {
            Log::error('Échec crédit wallet commission temps réel', [
                'commission_id' => $commission->id,
                'user_id' => $commission->user_id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }

        $this->notifyCommissionCredited($commission);
    }

    /**
     * Mail + notification in-app (Finances) pour le bénéficiaire.
     */
    private function notifyCommissionCredited(Commission $commission): void
    {
        try {
            $beneficiary = User::query()->find($commission->user_id);
            if (! $beneficiary) {
                return;
            }

            $beneficiary->notifyNow(new CommissionPaidNotification(
                (float) $commission->amount,
                (string) $commission->type,
                (int) $commission->id
            ));
        } catch (\Throwable $e) {
            Log::warning('Notification commission créditée échouée', [
                'commission_id' => $commission->id,
                'user_id' => $commission->user_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    // ═══════════════════════════════════════════════════════════════
    // MISE À JOUR DES GRADES
    // ═══════════════════════════════════════════════════════════════

    private function triggerRankUpdates(User $buyer): void
    {
        try {
            $userIds = [$buyer->id];
            $current = $buyer->parrain;
            $depth = 0;
            $processed = [];

            while ($current && $depth < 13 && ! in_array($current->id, $processed)) {
                $processed[] = $current->id;
                $userIds[] = $current->id;
                $current = $current->parrain;
                $depth++;
            }

            RecalculateAfterPVImport::dispatch(
                array_values(array_unique($userIds)),
                MlmPeriod::current()
            )->onQueue('rank-recalculation');
        } catch (\Exception $e) {
            Log::error('Error triggering rank updates', [
                'buyer_id' => $buyer->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    // ═══════════════════════════════════════════════════════════════
    // UTILITAIRE PUBLIC
    // ═══════════════════════════════════════════════════════════════

    public function distributeCommissionsForOrder($order): array
    {
        if (Commission::where('order_id', $order->id)->exists()) {
            Log::warning(
                'BA12 : commissions déjà distribuées pour cette commande',
                ['order_id' => $order->id]
            );

            return [];
        }

        $period = CommissionPeriod::getCurrentPeriod();
        if (! $period) {
            Log::error('Aucune période de commission trouvée');

            return [];
        }

        $commissions = [];

        foreach ($order->items as $item) {
            $itemData = null;
            if ($item->package_id) {
                $itemData = Package::find($item->package_id);
            } elseif ($item->product_id) {
                $itemData = Product::find($item->product_id);
            }

            if ($itemData) {
                $itemCommissions = $this->distributeCommissions(
                    $order->user, $itemData, $order->id, $period
                );
                $commissions = array_merge($commissions, $itemCommissions);
            }
        }

        return $commissions;
    }
}
