<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductStockService
{
    /**
     * Unités de stock à consommer : flacon = qty, ½ = qty × 0.5.
     */
    public static function unitsForPortion(int|float $quantity, ?string $portion): float
    {
        $qty = max(0.0, (float) $quantity);
        $portion = ConsultationSaleService::resolvePortion($portion);

        if ($portion === ConsultationSaleService::PORTION_HALF) {
            return round($qty * 0.5, 2);
        }

        return round($qty, 2);
    }

    /**
     * Décrémente le stock pour une vente (atomique) et journalise.
     */
    public function consumeForSale(
        int $productId,
        int|float $quantity,
        ?Order $order = null,
        ?string $productName = null,
        ?string $portion = null
    ): void {
        $units = self::unitsForPortion($quantity, $portion);
        if ($units <= 0) {
            return;
        }

        DB::transaction(function () use ($productId, $units, $order, $productName, $portion) {
            $product = Product::query()->whereKey($productId)->lockForUpdate()->first();
            if (! $product) {
                throw new RuntimeException('Produit introuvable pour la décrémentation de stock.');
            }

            $before = round((float) $product->stock, 2);
            if ($before + 0.00001 < $units) {
                $label = $productName ?: $product->name;
                $portionLabel = $portion === ConsultationSaleService::PORTION_HALF ? ' (½)' : '';

                throw new RuntimeException(
                    "Stock insuffisant pour {$label}{$portionLabel} (disponible: {$before}, demandé: {$units})."
                );
            }

            $after = round($before - $units, 2);
            $product->update(['stock' => $after]);

            $this->record(
                product: $product,
                type: StockMovement::TYPE_SALE,
                delta: -$units,
                before: $before,
                after: $after,
                reason: $order
                    ? 'Vente #'.$order->order_number.($portion === ConsultationSaleService::PORTION_HALF ? ' (½)' : '')
                    : 'Vente POS',
                userId: Auth::id(),
                reference: $order
            );
        });
    }

    /**
     * Remet en stock les lignes produit d'une commande annulée.
     */
    public function restoreForCancelledOrder(Order $order): void
    {
        $order->loadMissing('items');

        DB::transaction(function () use ($order) {
            foreach ($order->items as $item) {
                if (! $item->product_id) {
                    continue;
                }

                $portion = is_array($item->options) ? ($item->options['portion'] ?? null) : null;
                $units = self::unitsForPortion((float) ($item->quantity ?? 0), $portion);
                if ($units <= 0) {
                    continue;
                }

                $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
                if (! $product) {
                    continue;
                }

                $before = round((float) $product->stock, 2);
                $after = round($before + $units, 2);
                $product->update(['stock' => $after]);

                $this->record(
                    product: $product,
                    type: StockMovement::TYPE_SALE_CANCEL,
                    delta: $units,
                    before: $before,
                    after: $after,
                    reason: 'Annulation commande #'.$order->order_number
                        .($portion === ConsultationSaleService::PORTION_HALF ? ' (½)' : ''),
                    userId: Auth::id(),
                    reference: $order
                );
            }
        });
    }

    /**
     * Entrée manuelle (réception / réapprovisionnement).
     */
    public function receive(Product $product, int|float $quantity, string $reason, ?User $actor = null): StockMovement
    {
        $quantity = round((float) $quantity, 2);
        if ($quantity <= 0) {
            throw new RuntimeException('La quantité d’entrée doit être supérieure à 0.');
        }

        return $this->applyDelta(
            product: $product,
            delta: $quantity,
            type: StockMovement::TYPE_ENTRY,
            reason: $reason !== '' ? $reason : 'Entrée de stock',
            actor: $actor
        );
    }

    /**
     * Sortie manuelle (perte, casse, don…).
     */
    public function remove(Product $product, int|float $quantity, string $reason, ?User $actor = null): StockMovement
    {
        $quantity = round((float) $quantity, 2);
        if ($quantity <= 0) {
            throw new RuntimeException('La quantité de sortie doit être supérieure à 0.');
        }

        return $this->applyDelta(
            product: $product,
            delta: -$quantity,
            type: StockMovement::TYPE_EXIT,
            reason: $reason !== '' ? $reason : 'Sortie de stock',
            actor: $actor
        );
    }

    /**
     * Ajuste le stock à une valeur absolue (inventaire).
     */
    public function adjustTo(Product $product, int|float $newStock, string $reason, ?User $actor = null): StockMovement
    {
        $newStock = round((float) $newStock, 2);
        if ($newStock < 0) {
            throw new RuntimeException('Le stock ne peut pas être négatif.');
        }

        return DB::transaction(function () use ($product, $newStock, $reason, $actor) {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $before = round((float) $locked->stock, 2);
            $delta = round($newStock - $before, 2);

            if (abs($delta) < 0.00001) {
                throw new RuntimeException('Le stock est déjà à cette valeur.');
            }

            $locked->update(['stock' => $newStock]);

            return $this->record(
                product: $locked,
                type: StockMovement::TYPE_ADJUSTMENT,
                delta: $delta,
                before: $before,
                after: $newStock,
                reason: $reason !== '' ? $reason : 'Ajustement inventaire',
                userId: $actor?->id ?? Auth::id()
            );
        });
    }

    /**
     * Enregistre le stock initial à la création produit (si > 0).
     */
    public function recordInitial(Product $product, int|float $quantity, ?User $actor = null): ?StockMovement
    {
        $quantity = round((float) $quantity, 2);
        if ($quantity <= 0) {
            return null;
        }

        return $this->record(
            product: $product,
            type: StockMovement::TYPE_INITIAL,
            delta: $quantity,
            before: 0,
            after: $quantity,
            reason: 'Stock initial à la création',
            userId: $actor?->id ?? Auth::id()
        );
    }

    protected function applyDelta(
        Product $product,
        int|float $delta,
        string $type,
        string $reason,
        ?User $actor = null
    ): StockMovement {
        $delta = round((float) $delta, 2);

        return DB::transaction(function () use ($product, $delta, $type, $reason, $actor) {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $before = round((float) $locked->stock, 2);
            $after = round($before + $delta, 2);

            if ($after < -0.00001) {
                throw new RuntimeException(
                    "Stock insuffisant (disponible: {$before}, demandé: ".abs($delta).').'
                );
            }

            $after = max(0, $after);
            $locked->update(['stock' => $after]);

            return $this->record(
                product: $locked,
                type: $type,
                delta: $delta,
                before: $before,
                after: $after,
                reason: $reason,
                userId: $actor?->id ?? Auth::id()
            );
        });
    }

    protected function record(
        Product $product,
        string $type,
        int|float $delta,
        int|float $before,
        int|float $after,
        ?string $reason = null,
        ?int $userId = null,
        ?Order $reference = null
    ): StockMovement {
        return StockMovement::query()->create([
            'product_id' => $product->id,
            'user_id' => $userId,
            'type' => $type,
            'quantity_delta' => round((float) $delta, 2),
            'quantity_before' => round((float) $before, 2),
            'quantity_after' => round((float) $after, 2),
            'reason' => $reason,
            'reference_type' => $reference ? $reference->getMorphClass() : null,
            'reference_id' => $reference?->id,
        ]);
    }
}
