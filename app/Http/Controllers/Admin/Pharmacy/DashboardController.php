<?php

namespace App\Http\Controllers\Admin\Pharmacy;

use App\Http\Controllers\Controller;
use App\Models\Pharmacy\CashEntry;
use App\Models\Pharmacy\Insurer;
use App\Models\Pharmacy\InsurerPayment;
use App\Models\Pharmacy\Patient;
use App\Models\Pharmacy\Purchase;
use App\Models\Pharmacy\Sale;
use App\Models\Pharmacy\SaleItem;
use App\Models\Pharmacy\Setting;
use App\Models\Pharmacy\Supplier;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $from = $request->date('from')?->toDateString()
            ?? now()->startOfMonth()->toDateString();
        $to = $request->date('to')?->toDateString()
            ?? now()->toDateString();

        $purchasesPeriod = Purchase::query()
            ->whereDate('purchased_at', '>=', $from)
            ->whereDate('purchased_at', '<=', $to);

        $salesPeriod = Sale::query()
            ->whereDate('sold_at', '>=', $from)
            ->whereDate('sold_at', '<=', $to);

        $purchasesTotal = (float) (clone $purchasesPeriod)->sum('total_amount');
        $purchasesPaid = (float) (clone $purchasesPeriod)->sum('paid_amount');
        $purchasesCount = (int) (clone $purchasesPeriod)->count();

        $salesTotal = (float) (clone $salesPeriod)->sum('total_amount');
        $salesCount = (int) (clone $salesPeriod)->count();
        $patientCollected = (float) (clone $salesPeriod)->sum('patient_amount');
        $insuranceBilledPeriod = (float) (clone $salesPeriod)->sum('insurance_amount');

        $cogs = (float) SaleItem::query()
            ->whereHas('sale', function ($q) use ($from, $to) {
                $q->whereDate('sold_at', '>=', $from)
                    ->whereDate('sold_at', '<=', $to);
            })
            ->sum('cost_total');
        $profit = round($salesTotal - $cogs, 2);
        $marginRate = $salesTotal > 0
            ? round(($profit / $salesTotal) * 100, 1)
            : 0.0;

        $stockValue = (float) Product::query()
            ->selectRaw('COALESCE(SUM(stock * COALESCE(cost, 0)), 0) as v')
            ->value('v');
        $belowMin = Product::query()->belowMinStock()->count();
        $expired = Product::query()->expired()->count();
        $expiring = Product::query()->expiringSoon()->count();
        $outOfStock = Product::query()->where('stock', '<=', 0)->count();
        $expiryAlert = $expired + $expiring;
        $stockAlert = $outOfStock + $belowMin + $expiryAlert;

        $settings = Setting::current();
        $cashIn = (float) CashEntry::query()
            ->whereDate('entry_date', '>=', $from)
            ->whereDate('entry_date', '<=', $to)
            ->sum('amount_in');
        $cashOut = (float) CashEntry::query()
            ->whereDate('entry_date', '>=', $from)
            ->whereDate('entry_date', '<=', $to)
            ->sum('amount_out');
        $cashBalance = CashEntry::currentBalance((float) $settings->cash_float);

        // Instantané all-time (= somme Insurer::outstandingReceivable sur tous les assureurs)
        $insuranceBilled = (float) Sale::query()->sum('insurance_amount');
        $insurancePaid = (float) InsurerPayment::query()->sum('amount');
        $insuranceReceivable = round($insuranceBilled - $insurancePaid, 2);

        $debtTotal = (float) Purchase::query()
            ->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as d')
            ->value('d');
        $unpaidPurchases = (int) Purchase::query()->whereIn('status', ['unpaid', 'partial'])->count();

        $recentPurchases = Purchase::query()
            ->with(['supplier', 'items'])
            ->orderByDesc('purchased_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        $alertProducts = Product::query()
            ->where(function ($q) {
                $q->where('stock', '<=', 0)
                    ->orWhere(fn ($q2) => $q2->belowMinStock())
                    ->orWhere(fn ($q2) => $q2->expired())
                    ->orWhere(fn ($q2) => $q2->expiringSoon());
            })
            ->get()
            ->sortBy(function (Product $p) {
                $priority = match ($p->pharmacyStatus()) {
                    'expired' => 0,
                    'expiring' => 1,
                    'out' => 2,
                    'reorder' => 3,
                    default => 4,
                };

                return sprintf('%d-%06d', $priority, (int) $p->stock);
            })
            ->take(12)
            ->values();

        $counts = [
            'products' => Product::query()->where('is_active', true)->count(),
            'suppliers' => Supplier::query()->count(),
            'patients' => Patient::query()->count(),
            'insurers' => Insurer::query()->where('is_active', true)->count(),
        ];

        return view('admin.pharmacy.dashboard.index', compact(
            'from', 'to',
            'purchasesTotal', 'purchasesPaid', 'purchasesCount',
            'salesTotal', 'salesCount', 'patientCollected', 'insuranceBilledPeriod',
            'cogs', 'profit', 'marginRate',
            'stockValue', 'stockAlert', 'belowMin', 'expiring', 'expired', 'expiryAlert', 'outOfStock',
            'cashBalance', 'cashIn', 'cashOut',
            'debtTotal', 'unpaidPurchases',
            'insuranceBilled', 'insurancePaid', 'insuranceReceivable',
            'recentPurchases', 'alertProducts', 'counts'
        ));
    }
}
