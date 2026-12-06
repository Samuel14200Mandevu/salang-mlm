<?php

namespace App\Services\Pharmacy;

use App\Models\Order;
use App\Models\Pharmacy\CashEntry;
use App\Models\Pharmacy\Insurer;
use App\Models\Pharmacy\InsurerPayment;
use App\Models\Pharmacy\Patient;
use App\Models\Pharmacy\Purchase;
use App\Models\Pharmacy\PurchaseItem;
use App\Models\Pharmacy\Sale;
use App\Models\Pharmacy\SaleItem;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductStockService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PharmacyOpsService
{
    public function __construct(
        protected ProductStockService $stock
    ) {}

    /**
     * @param  array{purchased_at:string,invoice_number?:?string,supplier_id:int,paid_amount?:float|int|string,notes?:?string,items:list<array{product_id:int,quantity:int,unit_cost:float|int|string}>}  $data
     */
    public function createPurchase(array $data, ?User $actor = null): Purchase
    {
        if (empty($data['items'])) {
            throw new RuntimeException('Ajoutez au moins une ligne produit.');
        }

        return DB::transaction(function () use ($data, $actor) {
            $total = 0.0;
            $normalized = [];

            foreach ($data['items'] as $row) {
                $qty = (int) ($row['quantity'] ?? 0);
                $cost = round((float) ($row['unit_cost'] ?? 0), 2);
                if ($qty < 1 || $cost < 0) {
                    throw new RuntimeException('Quantité ou coût invalide sur une ligne d’achat.');
                }
                $line = round($qty * $cost, 2);
                $total += $line;
                $normalized[] = [
                    'product_id' => (int) $row['product_id'],
                    'quantity' => $qty,
                    'unit_cost' => $cost,
                    'line_total' => $line,
                ];
            }

            $paid = round((float) ($data['paid_amount'] ?? 0), 2);
            $paid = min($paid, round($total, 2));
            $invoiceNumber = trim((string) ($data['invoice_number'] ?? ''));
            if ($invoiceNumber === '') {
                $invoiceNumber = $this->nextPurchaseInvoiceNumber();
            }

            $purchase = Purchase::query()->create([
                'purchased_at' => $data['purchased_at'],
                'invoice_number' => $invoiceNumber,
                'supplier_id' => (int) $data['supplier_id'],
                'total_amount' => round($total, 2),
                'paid_amount' => $paid,
                'status' => Purchase::resolveStatus($total, $paid),
                'notes' => $data['notes'] ?? null,
                'user_id' => $actor?->id,
            ]);

            foreach ($normalized as $line) {
                PurchaseItem::query()->create(array_merge($line, [
                    'purchase_id' => $purchase->id,
                ]));

                $product = Product::query()->findOrFail($line['product_id']);
                $label = $purchase->invoice_number
                    ? 'Réception achat '.$purchase->invoice_number
                    : 'Réception achat #'.$purchase->id;

                $this->stock->receive($product, $line['quantity'], $label, $actor);

                if ($line['unit_cost'] > 0 && (float) $product->cost !== $line['unit_cost']) {
                    $product->update(['cost' => $line['unit_cost']]);
                }
            }

            return $purchase->load(['supplier', 'items.product']);
        });
    }

    /**
     * Enregistre une vente pharmacie liée à une commande POS.
     * Ne décrémente pas le stock (déjà fait via ProductStockService::consumeForSale).
     *
     * @param  list<array{product_id:int,quantity:int|float,portion?:string|null,unit_price:float|int|string,unit_cost?:float|int|string|null}>  $items
     * @param  array{
     *     payment_method?:string,
     *     patient_tender?:string|null,
     *     patient_id?:int|null,
     *     insurer_id?:int|null,
     *     customer_name?:string|null,
     *     sold_at?:string|null,
     *     notes?:string|null,
     * }  $meta
     */
    public function recordPosSale(Order $order, array $items, array $meta = [], ?User $actor = null): ?Sale
    {
        $productLines = [];
        foreach ($items as $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            // quantity peut déjà être en unités stock (0.5 pour ½) ou qty portion + portion.
            if (isset($row['stock_units'])) {
                $qty = round((float) $row['stock_units'], 2);
            } else {
                $qty = ProductStockService::unitsForPortion(
                    (float) ($row['quantity'] ?? 0),
                    $row['portion'] ?? null
                );
            }
            if ($productId < 1 || $qty <= 0) {
                continue;
            }
            $productLines[] = [
                'product_id' => $productId,
                'quantity' => $qty,
                'unit_price' => round((float) ($row['unit_price'] ?? 0), 2),
                'unit_cost' => array_key_exists('unit_cost', $row) && $row['unit_cost'] !== null
                    ? round((float) $row['unit_cost'], 2)
                    : null,
            ];
        }

        if ($productLines === []) {
            return null;
        }

        $existing = Sale::query()->where('order_id', $order->id)->first();
        if ($existing) {
            return $existing->load(['items.product', 'patient', 'insurer']);
        }

        $paymentMethod = (string) ($meta['payment_method'] ?? 'cash');
        if (! array_key_exists($paymentMethod, Sale::PAYMENT_METHODS)) {
            throw new RuntimeException('Mode de paiement pharmacie invalide.');
        }

        $patientId = ! empty($meta['patient_id']) ? (int) $meta['patient_id'] : null;
        $patient = $patientId
            ? Patient::query()->with('insurer')->find($patientId)
            : null;

        $insurerId = ! empty($meta['insurer_id']) ? (int) $meta['insurer_id'] : null;
        $coverageRate = 0.0;

        if ($paymentMethod === 'insurance') {
            if (! $insurerId && $patient?->insurer_id) {
                $insurerId = (int) $patient->insurer_id;
            }
            if (! $insurerId) {
                throw new RuntimeException('Sélectionnez un assureur pour le tiers payant.');
            }
            $insurer = Insurer::query()->find($insurerId);
            if (! $insurer || ! $insurer->is_active) {
                throw new RuntimeException('Assureur invalide ou inactif.');
            }
            $coverageRate = round((float) $insurer->coverage_rate, 4);
        } else {
            $insurerId = null;
            $coverageRate = 0.0;
        }

        $customerName = trim((string) ($meta['customer_name'] ?? ''));
        if ($customerName === '') {
            $customerName = $patient?->name
                ?: (string) ($order->user?->name ?? 'Client comptoir');
        }

        $productIds = array_column($productLines, 'product_id');
        $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');

        $normalized = [];
        $totalAmount = 0.0;
        $costAmount = 0.0;

        foreach ($productLines as $line) {
            $product = $products->get($line['product_id']);
            if (! $product) {
                throw new RuntimeException('Produit introuvable pour la vente pharmacie.');
            }

            $unitCost = $line['unit_cost'] !== null
                ? $line['unit_cost']
                : round((float) ($product->cost ?? 0), 2);
            $unitPrice = $line['unit_price'];
            $qty = $line['quantity'];
            $lineTotal = round($unitPrice * $qty, 2);
            $costTotal = round($unitCost * $qty, 2);
            $profit = round(($unitPrice - $unitCost) * $qty, 2);

            $totalAmount += $lineTotal;
            $costAmount += $costTotal;

            $normalized[] = [
                'product_id' => $product->id,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'unit_cost' => $unitCost,
                'line_total' => $lineTotal,
                'cost_total' => $costTotal,
                'profit' => $profit,
            ];
        }

        $totalAmount = round($totalAmount, 2);
        $costAmount = round($costAmount, 2);
        $profitAmount = round($totalAmount - $costAmount, 2);

        [$insuranceAmount, $patientAmount] = $this->splitCoverage($totalAmount, $coverageRate);
        $normalized = $this->applyLineShares($normalized, $coverageRate, $insuranceAmount, $patientAmount);

        $patientTender = $this->resolvePatientTender($paymentMethod, $meta['patient_tender'] ?? null);

        return DB::transaction(function () use (
            $order,
            $normalized,
            $paymentMethod,
            $patientTender,
            $patientId,
            $insurerId,
            $coverageRate,
            $customerName,
            $totalAmount,
            $insuranceAmount,
            $patientAmount,
            $costAmount,
            $profitAmount,
            $meta,
            $actor
        ) {
            $sale = Sale::query()->create([
                'order_id' => $order->id,
                'sold_at' => $meta['sold_at'] ?? now()->toDateString(),
                'ticket_number' => Sale::nextTicketNumber(),
                'status' => Sale::STATUS_COMPLETED,
                'patient_id' => $patientId,
                'customer_name' => $customerName,
                'payment_method' => $paymentMethod,
                'patient_tender' => $patientTender,
                'insurer_id' => $insurerId,
                'coverage_rate' => $coverageRate,
                'total_amount' => $totalAmount,
                'insurance_amount' => $insuranceAmount,
                'patient_amount' => $patientAmount,
                'cost_amount' => $costAmount,
                'profit_amount' => $profitAmount,
                'notes' => $meta['notes'] ?? ('POS '.$order->order_number),
                'user_id' => $actor?->id ?? $order->cashier_id,
            ]);

            foreach ($normalized as $line) {
                SaleItem::query()->create(array_merge($line, [
                    'sale_id' => $sale->id,
                ]));
            }

            $this->maybeCreateCashReceiptForSale($sale, $actor);

            return $sale->load(['items.product', 'patient', 'insurer']);
        });
    }

    /**
     * Enregistre un remboursement reçu d'un assureur (diminue la créance).
     *
     * @param  array{paid_at:string,amount:float|int|string,reference?:?string,notes?:?string}  $data
     */
    public function recordInsurerPayment(Insurer $insurer, array $data, ?User $actor = null): InsurerPayment
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new RuntimeException('Le montant remboursé doit être positif.');
        }

        return InsurerPayment::query()->create([
            'insurer_id' => $insurer->id,
            'paid_at' => $data['paid_at'] ?? now()->toDateString(),
            'amount' => $amount,
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
            'user_id' => $actor?->id,
        ]);
    }

    /**
     * Annule le miroir pharmacie d'une commande POS (vente + écriture caisse inverse).
     */
    public function cancelSaleForOrder(Order $order, ?User $actor = null): ?Sale
    {
        $sale = Sale::query()->where('order_id', $order->id)->first();
        if (! $sale) {
            return null;
        }

        if ($sale->isCancelled()) {
            return $sale;
        }

        return DB::transaction(function () use ($sale, $order, $actor) {
            $sale->update([
                'status' => Sale::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'notes' => trim(($sale->notes ?? '').' | Annulée avec commande #'.$order->order_number),
            ]);

            $receipts = CashEntry::query()
                ->where('sale_id', $sale->id)
                ->where('category', 'sales_receipt')
                ->where('amount_in', '>', 0)
                ->get();

            foreach ($receipts as $receipt) {
                $alreadyReversed = CashEntry::query()
                    ->where('sale_id', $sale->id)
                    ->where('category', 'sales_receipt')
                    ->where('amount_out', '>', 0)
                    ->where('notes', 'like', '%reversal_of:'.$receipt->id.'%')
                    ->exists();

                if ($alreadyReversed) {
                    continue;
                }

                $amount = round((float) $receipt->amount_in, 2);
                if ($amount <= 0) {
                    continue;
                }

                CashEntry::query()->create([
                    'entry_date' => now()->toDateString(),
                    'label' => 'Annulation recette '.$sale->ticket_number,
                    'category' => 'sales_receipt',
                    'amount_in' => 0,
                    'amount_out' => $amount,
                    'notes' => 'Annulation commande #'.$order->order_number
                        .' · ticket '.$sale->ticket_number
                        .' · reversal_of:'.$receipt->id,
                    'user_id' => $actor?->id ?? $sale->user_id,
                    'sale_id' => $sale->id,
                ]);
            }

            return $sale->fresh();
        });
    }

    /**
     * Crée une recette caisse uniquement si la part patient est encaissée en espèces.
     */
    public function maybeCreateCashReceiptForSale(Sale $sale, ?User $actor = null): ?CashEntry
    {
        if ((float) $sale->patient_amount <= 0) {
            return null;
        }

        $cashCollected = $sale->payment_method === 'cash'
            || ($sale->payment_method === 'insurance' && $sale->patient_tender === 'cash');

        if (! $cashCollected) {
            return null;
        }

        $existing = CashEntry::query()->where('sale_id', $sale->id)->first();
        if ($existing) {
            return $existing;
        }

        return CashEntry::query()->create([
            'entry_date' => $sale->sold_at?->toDateString() ?? now()->toDateString(),
            'label' => 'Recette POS '.$sale->ticket_number,
            'category' => 'sales_receipt',
            'amount_in' => round((float) $sale->patient_amount, 2),
            'amount_out' => 0,
            'notes' => 'Ticket '.$sale->ticket_number
                .($sale->customer_name ? ' · '.$sale->customer_name : '')
                .($sale->payment_method === 'insurance' ? ' · ticket modérateur' : ''),
            'user_id' => $actor?->id ?? $sale->user_id,
            'sale_id' => $sale->id,
        ]);
    }

    protected function resolvePatientTender(string $paymentMethod, mixed $raw): ?string
    {
        if ($paymentMethod !== 'insurance') {
            return null;
        }

        $tender = is_string($raw) ? $raw : 'cash';
        if (! array_key_exists($tender, Sale::PATIENT_TENDERS)) {
            throw new RuntimeException('Mode d’encaissement du ticket modérateur invalide.');
        }

        return $tender;
    }

    public function nextPurchaseInvoiceNumber(): string
    {
        $prefix = 'ACH-'.now()->format('Ymd').'-';
        $last = Purchase::query()
            ->where('invoice_number', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('invoice_number');

        $n = 1;
        if (is_string($last) && preg_match('/(\d+)$/', $last, $m)) {
            $n = ((int) $m[1]) + 1;
        }

        return $prefix.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{0: float, 1: float} [insurance, patient]
     */
    public function splitCoverage(float $total, float $coverageRate): array
    {
        $rate = max(0.0, min(1.0, $coverageRate));
        if ($rate <= 0) {
            return [0.0, round($total, 2)];
        }

        $insurance = round($total * $rate, 2);
        $patient = round($total - $insurance, 2);

        return [$insurance, $patient];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    protected function applyLineShares(array $lines, float $coverageRate, float $insuranceTotal, float $patientTotal): array
    {
        if ($lines === []) {
            return $lines;
        }

        $rate = max(0.0, min(1.0, $coverageRate));
        $count = count($lines);
        $assignedInsurance = 0.0;
        $assignedPatient = 0.0;

        foreach ($lines as $i => $line) {
            $lineTotal = (float) $line['line_total'];
            if ($i === $count - 1) {
                $insuranceShare = round($insuranceTotal - $assignedInsurance, 2);
                $patientShare = round($patientTotal - $assignedPatient, 2);
            } else {
                $insuranceShare = round($lineTotal * $rate, 2);
                $patientShare = round($lineTotal - $insuranceShare, 2);
                $assignedInsurance += $insuranceShare;
                $assignedPatient += $patientShare;
            }

            $lines[$i]['insurance_share'] = $insuranceShare;
            $lines[$i]['patient_share'] = $patientShare;
        }

        return $lines;
    }
}
