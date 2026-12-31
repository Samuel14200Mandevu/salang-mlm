<?php

namespace App\Services;

use App\Models\CashierReport;
use App\Models\Commission;
use App\Models\Expense;
use App\Models\Order;
use App\Models\User;
use App\Models\Withdrawal;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CashierDailyCashService
{
    /**
     * Journal de caisse d'un caissier pour une date.
     *
     * Les commissions cash POS restent au portefeuille : elles ne sortent
     * du tiroir qu'au retrait guichet, pour éviter un double comptage.
     *
     * @return array<string, mixed>
     */
    public function forCashier(int $cashierId, Carbon $date): array
    {
        $orders = $this->dayOrders($cashierId, $date);
        $productOrders = $orders->filter(fn (Order $order) => ! $order->isMembershipOrder())->values();
        $membershipOrders = $orders->filter(fn (Order $order) => $order->isMembershipOrder())->values();

        $productOrderIds = $productOrders->pluck('id');
        $membershipOrderIds = $membershipOrders->pluck('id');

        $cashExpenses = $this->approvedExpenses($cashierId, $date, cashOnly: true);
        $allExpenses = $this->approvedExpenses($cashierId, $date, cashOnly: false);
        $guichetWithdrawals = $this->completedGuichetWithdrawals($cashierId, $date);
        $allAdhesionCommissions = $this->paidCommissions($membershipOrderIds, 'sponsor');
        $adhesionWalletCommissions = $allAdhesionCommissions
            ->filter(fn (Commission $commission) => $this->isWalletAdhesionCommission($commission))
            ->values();
        $adhesionCommissions = $allAdhesionCommissions
            ->reject(fn (Commission $commission) => $this->isWalletAdhesionCommission($commission))
            ->values();
        $cashPosCommissions = $this->paidCommissions($productOrderIds, 'cash_pos');

        $productCashIn = $this->sumByPayment($productOrders, 'cash');
        $membershipCashIn = $this->sumByPayment($membershipOrders, 'cash');
        $cashIn = $productCashIn + $membershipCashIn;

        $cashExpensesUsd = (float) $cashExpenses->where('currency', 'USD')->sum('amount');
        $cashExpensesCdf = (float) $cashExpenses->where('currency', 'CDF')->sum('amount');
        $allExpensesUsd = (float) $allExpenses->where('currency', 'USD')->sum('amount');
        $allExpensesCdf = (float) $allExpenses->where('currency', 'CDF')->sum('amount');

        $guichetOut = (float) $guichetWithdrawals->sum('amount');
        $adhesionOut = (float) $adhesionCommissions->sum('amount');
        $adhesionWallet = (float) $adhesionWalletCommissions->sum('amount');
        $cashPosWallet = (float) $cashPosCommissions->sum('amount');

        $cashOut = $cashExpensesUsd + $guichetOut + $adhesionOut;
        $cashOutCdf = $cashExpensesCdf;
        $netDay = $cashIn - $cashOut;
        $netDayCdf = 0 - $cashOutCdf;

        $totalPos = (float) $productOrders->where('source', 'pos')->sum('total');
        $totalMlm = (float) $productOrders->where('source', 'mlm')->sum('total');
        $totalMembership = (float) $membershipOrders->sum('total');
        $totalSales = $totalPos + $totalMlm + $totalMembership;

        $netBalance = $totalSales - $allExpensesUsd - $adhesionOut - $guichetOut;
        $netBalanceCdf = 0 - $allExpensesCdf;

        $existingReport = CashierReport::query()
            ->where('user_id', $cashierId)
            ->whereDate('report_date', $date)
            ->whereIn('status', ['draft', 'submitted', 'approved', 'rejected'])
            ->latest('id')
            ->first();

        $movements = $this->buildMovements(
            $productOrders,
            $membershipOrders,
            $cashExpenses,
            $guichetWithdrawals,
            $adhesionCommissions
        );

        $horsTiroir = $this->horsTiroirMovements($orders, $allExpenses, $adhesionWalletCommissions);

        $productsSold = $this->productsSold($cashierId, $date);

        return [
            'date' => $date->toDateString(),
            'orders' => $orders,
            'product_orders' => $productOrders,
            'membership_orders' => $membershipOrders,
            'total_sales' => $totalSales,
            'total_pos' => $totalPos,
            'total_mlm' => $totalMlm,
            'total_membership' => $totalMembership,
            'total_sales_cdf' => 0.0,
            'total_pos_cdf' => 0.0,
            'total_mlm_cdf' => 0.0,
            'total_orders' => $orders->count(),
            'total_pv' => (float) $orders->sum('total_pv'),
            'total_bv' => (float) $orders->sum('total_bv'),
            'cash_amount' => $cashIn,
            'mobile_money_amount' => $this->sumByPayment($orders, 'mobile_money'),
            'bank_amount' => $this->sumByPayment($orders, 'bank'),
            'cash_amount_cdf' => 0.0,
            'mobile_money_amount_cdf' => 0.0,
            'bank_amount_cdf' => 0.0,
            'product_cash_in' => $productCashIn,
            'membership_cash_in' => $membershipCashIn,
            'cash_in' => $cashIn,
            'cash_in_cdf' => 0.0,
            'total_expenses' => $allExpensesUsd,
            'total_expenses_cdf' => $allExpensesCdf,
            'cash_expenses' => $cashExpensesUsd,
            'cash_expenses_cdf' => $cashExpensesCdf,
            'guichet_out' => $guichetOut,
            'adhesion_commissions_out' => $adhesionOut,
            'adhesion_wallet' => $adhesionWallet,
            'cash_pos_wallet' => $cashPosWallet,
            'total_commissions' => $adhesionOut,
            'total_commissions_cdf' => 0.0,
            'cash_out' => $cashOut,
            'cash_out_cdf' => $cashOutCdf,
            'net_day' => $netDay,
            'net_day_cdf' => $netDayCdf,
            'net_balance' => $netBalance,
            'net_balance_cdf' => $netBalanceCdf,
            'new_members' => User::query()
                ->where('user_type', 'member')
                ->whereDate('created_at', $date)
                ->where('registered_by', $cashierId)
                ->count(),
            'new_clients' => User::query()
                ->where('user_type', 'client')
                ->whereDate('created_at', $date)
                ->whereNotNull('parrain_id')
                ->count(),
            'report' => $existingReport,
            'report_locked' => $existingReport && in_array($existingReport->status, ['submitted', 'approved'], true),
            'movements' => $movements,
            'hors_tiroir' => $horsTiroir,
            'details' => [
                'products_sold' => $productsSold,
                'total_membership' => $totalMembership,
                'total_guichet' => $guichetOut,
                'total_adhesion_commissions' => $adhesionOut,
                'adhesion_wallet' => $adhesionWallet,
                'cash_pos_wallet' => $cashPosWallet,
                'cash_expenses' => $cashExpensesUsd,
                'cash_expenses_cdf' => $cashExpensesCdf,
                'cash_in' => $cashIn,
                'cash_out' => $cashOut,
                'net_day' => $netDay,
            ],
        ];
    }

    public function theoreticalUsd(array $ledger, float $opening): float
    {
        return $opening + (float) $ledger['cash_in'] - (float) $ledger['cash_out'];
    }

    public function theoreticalCdf(array $ledger, float $opening): float
    {
        return $opening + (float) $ledger['cash_in_cdf'] - (float) $ledger['cash_out_cdf'];
    }

    /**
     * @return Collection<int, Order>
     */
    private function dayOrders(int $cashierId, Carbon $date): Collection
    {
        return Order::query()
            ->with(['user'])
            ->where('cashier_id', $cashierId)
            ->whereDate('created_at', $date)
            ->where('status', 'completed')
            ->where(function ($query) {
                $query->whereIn('source', ['pos', 'mlm', 'membership'])
                    ->orWhere('metadata->is_membership', true);
            })
            ->orderBy('created_at')
            ->get();
    }

    /**
     * @return Collection<int, Expense>
     */
    private function approvedExpenses(int $cashierId, Carbon $date, bool $cashOnly): Collection
    {
        $query = Expense::query()
            ->where('user_id', $cashierId)
            ->whereDate('expense_date', $date)
            ->where('status', 'approved');

        if ($cashOnly) {
            $query->where('payment_method', 'cash');
        }

        return $query->orderBy('created_at')->get();
    }

    /**
     * @return Collection<int, Withdrawal>
     */
    private function completedGuichetWithdrawals(int $cashierId, Carbon $date): Collection
    {
        return Withdrawal::query()
            ->with(['user'])
            ->where('method', 'guichet')
            ->where('status', 'completed')
            ->where('cashier_id', $cashierId)
            ->whereDate('completed_at', $date)
            ->orderBy('completed_at')
            ->get();
    }

    /**
     * @param  Collection<int, int|string>  $orderIds
     * @return Collection<int, Commission>
     */
    private function paidCommissions(Collection $orderIds, string $type): Collection
    {
        if ($orderIds->isEmpty()) {
            return collect();
        }

        return Commission::query()
            ->with(['user', 'order'])
            ->whereIn('order_id', $orderIds)
            ->where('type', $type)
            ->where('status', 'paid')
            ->orderBy('created_at')
            ->get();
    }

    private function isWalletAdhesionCommission(Commission $commission): bool
    {
        return data_get($commission->order?->metadata, 'sponsor_commission_payout') === 'wallet';
    }

    /**
     * @param  Collection<int, Order>  $orders
     */
    private function sumByPayment(Collection $orders, string $method): float
    {
        return (float) $orders->where('payment_method', $method)->sum('total');
    }

    /**
     * @param  Collection<int, Order>  $productOrders
     * @param  Collection<int, Order>  $membershipOrders
     * @param  Collection<int, Expense>  $cashExpenses
     * @param  Collection<int, Withdrawal>  $guichetWithdrawals
     * @param  Collection<int, Commission>  $adhesionCommissions
     * @return list<array<string, mixed>>
     */
    private function buildMovements(
        Collection $productOrders,
        Collection $membershipOrders,
        Collection $cashExpenses,
        Collection $guichetWithdrawals,
        Collection $adhesionCommissions
    ): array {
        $rows = [];

        foreach ($productOrders as $order) {
            if ($order->payment_method !== 'cash') {
                continue;
            }
            $rows[] = [
                'at' => $order->created_at,
                'direction' => 'in',
                'type' => 'sale',
                'type_label' => 'Vente produit',
                'label' => 'Vente '.$order->order_number,
                'reference' => $order->order_number,
                'party' => $order->user?->name,
                'amount' => (float) $order->total,
                'currency' => 'USD',
                'url' => route('cashier.orders.show', $order->id),
            ];
        }

        foreach ($membershipOrders as $order) {
            if ($order->payment_method !== 'cash') {
                continue;
            }
            $rows[] = [
                'at' => $order->created_at,
                'direction' => 'in',
                'type' => 'membership',
                'type_label' => 'Adhésion',
                'label' => 'Adhésion '.$order->order_number,
                'reference' => $order->order_number,
                'party' => $order->user?->name,
                'amount' => (float) $order->total,
                'currency' => 'USD',
                'url' => route('cashier.orders.show', $order->id),
            ];
        }

        foreach ($cashExpenses as $expense) {
            $rows[] = [
                'at' => $expense->created_at ?? $expense->expense_date,
                'direction' => 'out',
                'type' => 'expense',
                'type_label' => 'Dépense',
                'label' => $expense->title,
                'reference' => $expense->reference,
                'party' => $expense->category_label,
                'amount' => (float) $expense->amount,
                'currency' => $expense->currency ?: 'USD',
                'url' => route('cashier.expenses.show', $expense->id),
            ];
        }

        foreach ($guichetWithdrawals as $withdrawal) {
            $rows[] = [
                'at' => $withdrawal->completed_at ?? $withdrawal->created_at,
                'direction' => 'out',
                'type' => 'guichet',
                'type_label' => 'Retrait guichet',
                'label' => 'Retrait guichet '.($withdrawal->user?->name ?? ''),
                'reference' => $withdrawal->receipt_number,
                'party' => $withdrawal->user?->name,
                'amount' => (float) $withdrawal->amount,
                'currency' => 'USD',
                'url' => route('cashier.guichet.show', $withdrawal->id),
            ];
        }

        foreach ($adhesionCommissions as $commission) {
            $rows[] = [
                'at' => $commission->paid_at ?? $commission->created_at,
                'direction' => 'out',
                'type' => 'adhesion_commission',
                'type_label' => 'Commission adhésion',
                'label' => $commission->description ?: 'Commission parrain adhésion',
                'reference' => $commission->order?->order_number,
                'party' => $commission->user?->name,
                'amount' => (float) $commission->amount,
                'currency' => 'USD',
                'url' => $commission->order_id ? route('cashier.orders.show', $commission->order_id) : null,
            ];
        }

        usort($rows, function (array $a, array $b) {
            return ($a['at']?->timestamp ?? 0) <=> ($b['at']?->timestamp ?? 0);
        });

        return $rows;
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @param  Collection<int, Expense>  $expenses
     * @param  Collection<int, Commission>  $adhesionWalletCommissions
     * @return list<array<string, mixed>>
     */
    private function horsTiroirMovements(Collection $orders, Collection $expenses, Collection $adhesionWalletCommissions): array
    {
        $rows = [];

        foreach ($orders as $order) {
            if ($order->payment_method === 'cash' || $order->payment_method === null) {
                continue;
            }
            $rows[] = [
                'at' => $order->created_at,
                'direction' => 'in',
                'type_label' => $order->isMembershipOrder() ? 'Adhésion' : 'Vente produit',
                'label' => $order->order_number,
                'method' => $order->payment_method,
                'amount' => (float) $order->total,
                'currency' => 'USD',
            ];
        }

        foreach ($expenses as $expense) {
            if ($expense->payment_method === 'cash') {
                continue;
            }
            $rows[] = [
                'at' => $expense->created_at ?? $expense->expense_date,
                'direction' => 'out',
                'type_label' => 'Dépense',
                'label' => $expense->title,
                'method' => $expense->payment_method,
                'amount' => (float) $expense->amount,
                'currency' => $expense->currency ?: 'USD',
            ];
        }

        foreach ($adhesionWalletCommissions as $commission) {
            $rows[] = [
                'at' => $commission->paid_at ?? $commission->created_at,
                'direction' => 'out',
                'type_label' => 'Commission adhésion',
                'label' => $commission->description ?: 'Commission parrain adhésion',
                'method' => 'wallet',
                'amount' => (float) $commission->amount,
                'currency' => 'USD',
            ];
        }

        usort($rows, function (array $a, array $b) {
            return ($a['at']?->timestamp ?? 0) <=> ($b['at']?->timestamp ?? 0);
        });

        return $rows;
    }

    private function productsSold(int $cashierId, Carbon $date): Collection
    {
        return DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.cashier_id', $cashierId)
            ->whereDate('orders.created_at', $date)
            ->where('orders.status', 'completed')
            ->whereIn('orders.source', ['pos', 'mlm'])
            ->select(
                'order_items.name',
                DB::raw("'USD' as currency"),
                DB::raw('SUM(order_items.quantity) as total_quantity'),
                DB::raw('SUM(order_items.total) as total_amount')
            )
            ->groupBy('order_items.name')
            ->get();
    }
}
