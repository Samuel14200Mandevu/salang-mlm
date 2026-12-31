<?php

namespace App\Http\Controllers\Cashier;


use App\Support\LoginIdentifier;
use App\Support\MlmPeriod;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Consultation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Package;
use App\Models\Commission;
use App\Models\Wallet;
use App\Models\Transaction;
use App\Models\CommissionPeriod;
use App\Models\PVHistory;
use App\Models\Withdrawal;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use App\Models\Genealogy;
use App\Models\Rank;
use App\Http\Controllers\Admin\AdminCashierController;
use App\Http\Controllers\Concerns\AllocatesCommissionPeriodWithdrawals;
use App\Http\Controllers\Concerns\DispatchesMlmRecalculation;
use App\Http\Controllers\Concerns\GeneratesPdfSafely;
use App\Notifications\CashierMemberRegisteredNotification;
use App\Notifications\CommissionPaidNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Barryvdh\DomPDF\Facade\Pdf;

use App\Models\ActivityEntry;
use App\Services\ActivityRegisterService;
use App\Services\ConsultationSaleService;
use App\Services\MLM\MemberCommissionDetailedPdfService;
use App\Models\Pharmacy\Insurer;
use App\Models\Pharmacy\Patient;
use App\Models\Pharmacy\Sale;
use App\Services\Pharmacy\PharmacyOpsService;
use App\Services\ProductStockService;
use App\Services\PvManagementService;

class CashierController extends Controller
{
    use AllocatesCommissionPeriodWithdrawals;
    use DispatchesMlmRecalculation;
    use GeneratesPdfSafely;

    protected $pvService;

    protected ProductStockService $stockService;

    protected PharmacyOpsService $pharmacyOps;

    public function __construct(
        PvManagementService $pvService,
        ProductStockService $stockService,
        PharmacyOpsService $pharmacyOps
    ) {
        // INITIALISER LE SERVICE
        $this->pvService = $pvService;
        $this->stockService = $stockService;
        $this->pharmacyOps = $pharmacyOps;
        
        $this->middleware(['auth', 'active']);
        
        // it_manager a son propre portail (ItManager\*) — volontairement hors caisse POS.
        $this->middleware(function ($request, $next) {
            if (!auth()->user()->hasRole('cashier') && !auth()->user()->hasRole('admin')) {
                abort(403, 'Accès réservé aux caissiers.');
            }
            return $next($request);
        });
    }

/**
 * Dashboard du caissier
 */
public function dashboard()
{
    $todaySales = Order::query()
        ->whereDate('created_at', today())
        ->whereIn('source', ['pos', 'membership']);
    $this->restrictToCurrentCashierSales($todaySales);

    $stats = [
        'total_orders_today' => (clone $todaySales)->where('status', 'completed')->count(),
        'total_sales_today' => (clone $todaySales)->where('status', 'completed')->sum('total'),
        'customers_today' => User::whereDate('created_at', today())
            ->where('user_type', 'client')
            ->count(),
        'pending_orders' => (clone $todaySales)->where('status', 'pending')->count(),
    ];

    $recentWith = ['user.parrain'];
    if (Schema::hasTable('pharmacy_sales')) {
        $recentWith[] = 'pharmacySale.patient';
    }
    if (Schema::hasTable('consultations')) {
        $recentWith[] = 'consultation';
    }

    $recentProductOrders = Order::with($recentWith)
        ->productSales()
        ->orderBy('created_at', 'desc');
    $this->restrictToCurrentCashierSales($recentProductOrders);
    $recentProductOrders = $recentProductOrders->limit(10)->get();

    $recentMembershipOrders = Order::with(['user.parrain'])
        ->membershipOrders()
        ->orderBy('created_at', 'desc');
    $this->restrictToCurrentCashierSales($recentMembershipOrders);
    $recentMembershipOrders = $recentMembershipOrders->limit(10)->get();

    $sponsorIds = $recentProductOrders
        ->concat($recentMembershipOrders)
        ->map(fn ($order) => data_get($order->metadata, 'sponsor_id'))
        ->filter()
        ->unique()
        ->values();
    $sponsorsById = $sponsorIds->isEmpty()
        ? collect()
        : User::query()->whereIn('id', $sponsorIds)->get()->keyBy('id');

    return view('cashier.dashboard', compact(
        'stats',
        'recentProductOrders',
        'recentMembershipOrders',
        'sponsorsById'
    ));
}
    /**
     * Point de vente - Liste des produits
     */
    public function pos()
    {
        $products = Product::where('is_active', true)->get();
        $packages = Package::where('is_active', true)->get();
        $sessionCart = array_values(session()->get('pos_cart', []));
        $sessionCartCount = (int) collect($sessionCart)->sum(fn ($item) => (int) ($item['quantity'] ?? 1));

        return view('cashier.pos', compact('products', 'packages', 'sessionCart', 'sessionCartCount'));
    }

    /**
     * Ancienne vente produit unique → panier session + checkout unifié.
     */
    public function posSale(Product $product)
    {
        if (! $product->is_active) {
            abort(404);
        }

        try {
            $this->seedPosCartForProduct($product, 1);
        } catch (\RuntimeException $e) {
            return redirect()->route('cashier.pos')->with('error', $e->getMessage());
        }

        return redirect()->route('cashier.checkout');
    }

    /**
     * Trouver un produit par son ID (fallback scanner)
     */
    public function findProduct($id)
    {
        $product = Product::where('is_active', true)->find($id);
        
        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Produit non trouvé (ID: ' . $id . ')'
            ], 404);
        }
        
        return response()->json([
            'success' => true,
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'price' => $product->price,
                'pv_value' => $product->pv_value,
                'stock' => $product->stock,
                'sku' => $product->sku,
            ]
        ]);
    }

    /**
     * Trouver un produit par son SKU (code-barres douchette)
     */
    public function findProductBySku($sku)
    {
        $sku = trim((string) $sku);

        $product = Product::where('is_active', true)
            ->where(function ($query) use ($sku) {
                $query->where('sku', $sku)
                    ->orWhere('ean', $sku)
                    ->orWhere('metadata->barcode_content', $sku);
            })
            ->first();

        if (! $product) {
            return response()->json([
                'success' => false,
                'message' => 'Produit non trouvé (SKU: '.$sku.')',
            ], 404);
        }
        
        return response()->json([
            'success' => true,
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'price' => $product->price,
                'pv_value' => $product->pv_value,
                'stock' => $product->stock,
                'sku' => $product->sku,
            ]
        ]);
    }

/**
 * Créer une commande POS directement (single product)
 */
public function createOrder(Request $request)
{
    // Legacy single-product POS sale: never bill here — force unified checkout (priceForPos / portions).
    $validated = $request->validate([
        'product_id' => 'required|exists:products,id',
        'quantity' => 'nullable|integer|min:1',
        'price_tier' => 'nullable|string|in:normal,member',
    ]);

    $product = Product::where('is_active', true)->find($validated['product_id']);
    if (! $product) {
        return redirect()
            ->route('cashier.pos')
            ->with('error', 'Produit non trouvé ou inactif.');
    }

    $this->seedPosCartForProduct(
        $product,
        (int) ($validated['quantity'] ?? 1),
        $validated['price_tier'] ?? null
    );

    return redirect()
        ->route('cashier.checkout')
        ->with('info', 'Finalisez la vente via Passer la commande (tarifs et portions unifiés).');
}

    /**
     * Exporter les commissions en PDF
     */
    public function exportPdf(Request $request)
    {
        if (! $request->boolean('pdf')) {
            $query = collect($request->except(['pdf', 'download', 't']))->filter(fn ($v) => $v !== null && $v !== '')->all();

            return view('partials.pdf.preview-shell', $this->pdfPreviewShellData(
                'Rapport des Commissions',
                route('cashier.commissions', $query),
                $request->url(),
                $query
            ));
        }

        $period = $request->input('period', MlmPeriod::current());
        
        $excludedTypes = ['pos_transaction', 'purchase', 'new_client'];
        
        $commissions = Commission::with(['user', 'fromUser'])
            ->where('period', $period)
            ->where('status', 'paid')
            ->whereNotIn('type', $excludedTypes)
            ->get();

        $members = [];
        $totals = [
            'sponsor' => 0,
            'direct' => 0,
            'indirect' => 0,
            'leadership' => 0,
            'cash_pos' => 0,
            'grand_total' => 0,
        ];

        foreach ($commissions as $commission) {
            $userId = $commission->user_id;
            if (!isset($members[$userId])) {
                $members[$userId] = [
                    'user' => $commission->user,
                    'period' => $period,
                    'sponsor' => 0,
                    'direct' => 0,
                    'indirect' => 0,
                    'leadership' => 0,
                    'cash_pos' => 0,
                    'monthly_pv' => $commission->user?->monthly_pv ?? 0,
                ];
            }

            $type = $commission->type;
            if (isset($members[$userId][$type])) {
                $members[$userId][$type] += $commission->amount;
                $totals[$type] += $commission->amount;
                $totals['grand_total'] += $commission->amount;
            }
        }

        foreach ($members as &$member) {
            $member['total'] = $member['sponsor'] + $member['direct'] + 
                               $member['indirect'] + $member['leadership'] + 
                               $member['cash_pos'];
        }

        $logoBase64 = $this->loadPdfLogoBase64();
        $date = now();

        $html = view('cashier.commissions-pdf', compact(
            'members',
            'totals',
            'period',
            'logoBase64',
            'date'
        ))->render();

        $this->preparePdfExport(300, '512M');
        $pdf = Pdf::loadHTML($html)
            ->setPaper('A4', 'landscape')
            ->setOptions($this->safePdfOptions());

        return $this->streamOrDownloadPdfBinary(
            $request->boolean('download'),
            $pdf->output(),
            'rapport_commissions_'.$period.'_'.now()->format('Ymd_His').'.pdf'
        );
    }

    /**
     * Rapport GLOBAL des commissions (même gabarit / impression que l’admin).
     */
    public function exportGlobalCommissionPdf(Request $request, \App\Services\MLM\GlobalCommissionReportPdf $reportPdf)
    {
        $period = $request->filled('period') ? (string) $request->period : 'all';
        if ($period === '') {
            $period = 'all';
        }

        $query = collect($request->except(['pdf', 'download']))->filter(fn ($v) => $v !== null && $v !== '')->all();

        if (! $request->boolean('pdf')) {
            return view('partials.pdf.preview-shell', [
                'title' => 'Rapport Global des Commissions',
                'backUrl' => route('cashier.commissions', $request->except(['pdf', 'download'])),
                'pdfUrl' => $request->url().'?'.http_build_query(array_merge($query, ['pdf' => 1])),
                'downloadUrl' => $request->url().'?'.http_build_query(array_merge($query, ['pdf' => 1, 'download' => 1])),
            ]);
        }

        try {
            $commissions = $reportPdf->loadCommissions($period, function ($q) use ($request) {
                if ($request->filled('search')) {
                    $search = $request->search;
                    $q->whereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('sponsor_id', 'like', "%{$search}%");
                    });
                }

                if ($request->filled('type') && $request->type !== 'all') {
                    $q->where('type', $request->type);
                }

                if ($request->filled('status') && $request->status !== 'all') {
                    $q->where('status', $request->status);
                }
            });

            if ($commissions->isEmpty()) {
                return back()->with('error', 'Aucune commission trouvée pour ce rapport.');
            }

            $built = $reportPdf->buildFromRows($commissions, $period);

            return $this->streamOrDownloadPdfView(
                $request->boolean('download'),
                'admin.pv.commission-global-pdf',
                [
                    'period' => $period,
                    'commissionsCount' => $built['commissionsCount'],
                    'totals' => $built['totals'],
                    'typeStats' => $built['typeStats'],
                    'beneficiaires' => $built['beneficiaires'],
                    'citySections' => $built['citySections'] ?? [],
                    'logoBase64' => $this->loadPdfLogoBase64(),
                    'letterheadBase64' => $this->loadPdfLetterheadBase64(),
                    'date_generated' => now()->format('d/m/Y H:i'),
                ],
                $reportPdf->filename($period),
                'a4',
                'landscape',
                300,
                '512M'
            );
        } catch (\Throwable $e) {
            $this->logPdfFailure('cashier.commissions.exportGlobalPDF', $e);

            return back()->with('error', 'Erreur lors de la génération du rapport global.');
        }
    }

/**
 * Legacy multi-order : délègue au checkout unifié (évite double logique / stock).
 */
public function createMultiOrder(Request $request)
{
    Log::info('=== CREATION COMMANDE POS (MULTI-PRODUITS) → checkout unifié ===');

    return $this->createCheckoutOrder($request);
}

    /**
     * Sauvegarder les données pour l'impression
     */
    protected function saveOrderData($order, $commissionAmount)
    {
        $data = [
            'date' => now()->format('d/m/Y H:i'),
            'items' => $order->items->map(function($item) {
                return [
                    'name' => $item->name,
                    'quantity' => $item->quantity,
                    'price' => $item->price,
                ];
            })->toArray(),
            'total' => $order->total,
            'commission' => $commissionAmount ?? 0,
        ];
        
        session(['last_order_data' => $data]);
        return $data;
    }

    /**
     * Vérification du code parrain (AJAX)
     */
    public function checkSponsor(Request $request)
    {
        $code = $request->get('code');
        
        if (!$code) {
            return response()->json([
                'valid' => false,
                'message' => 'Code requis'
            ]);
        }
        
        $sponsor = $this->resolvePosSponsor($code);
            
        if ($sponsor) {
            return response()->json([
                'valid' => true,
                'sponsor' => [
                    'id' => $sponsor->id,
                    'name' => $sponsor->name,
                    'email' => $sponsor->email,
                    'phone' => $sponsor->phone,
                    'rank' => $sponsor->rank ?? 'Membre',
                ]
            ]);
        }
        
        return response()->json([
            'valid' => false,
            'message' => 'Code parrain invalide ou non membre'
        ]);
    }

    /**
     * Ajouter un article au panier (AJAX)
     */
    public function addToCart(Request $request)
    {
        $request->validate([
            'product_id' => 'required|integer',
            'type' => 'required|string|in:product,package',
            'quantity' => 'nullable|integer|min:1',
        ]);
        
        $cart = session()->get('pos_cart', []);
        $productId = $request->product_id;
        $type = $request->type;
        $quantity = $request->quantity ?? 1;

        $key = $type.'_'.$productId;

        if ($type === 'product') {
            $product = Product::where('is_active', true)->find($productId);
            if (! $product) {
                return response()->json(['success' => false, 'message' => 'Produit non trouvé'], 404);
            }
            // Recontrôle systématique (y compris incrément d'une ligne déjà présente).
            if ($product->isExpired()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Produit périmé (péremption '
                        .optional($product->expires_at)->format('d/m/Y')
                        .'). Impossible de l’ajouter au panier.',
                ], 422);
            }

            if (isset($cart[$key])) {
                $cart[$key]['quantity'] += $quantity;
            } else {
                $cart[$key] = $this->enrichPosCartItem([
                    'id' => $product->id,
                    'type' => 'product',
                    'name' => $product->name,
                    'image' => $product->image,
                    'source' => 'pos',
                    'source_label' => 'POS',
                    'bv_value' => $product->bv_value ?? 0,
                    'quantity' => $quantity,
                    'portion' => ConsultationSaleService::PORTION_FULL,
                ]);
            }
        } elseif (isset($cart[$key])) {
            $cart[$key]['quantity'] += $quantity;
        } else {
            // Vente package = adhésion membre (pas de panier POS)
            $package = Package::where('is_active', true)->find($productId);
            if (! $package) {
                return response()->json(['success' => false, 'message' => 'Package non trouvé'], 404);
            }

            return response()->json([
                'success' => true,
                'redirect' => route('cashier.members.create', ['package_id' => $package->id]),
                'message' => 'Redirection vers le formulaire d\'adhésion',
            ]);
        }
        
        session()->put('pos_cart', $cart);
        
        $totalItems = array_sum(array_column($cart, 'quantity'));
        
        return response()->json([
            'success' => true,
            'message' => 'Article ajouté au panier',
            'total_items' => $totalItems,
            'cart' => $cart,
        ]);
    }

    /**
     * Bascule tarif public / membre pour tout le panier POS.
     */
    public function updateCartPriceTier(Request $request)
    {
        $data = $request->validate([
            'price_tier' => ['required', 'string', 'in:normal,member'],
        ]);

        $tier = $data['price_tier'] === 'member' ? 'member' : 'normal';
        session(['pos_price_tier' => $tier]);

        $cart = array_values(session()->get('pos_cart', []));
        $cart = array_map(function ($item) use ($tier) {
            $row = is_array($item) ? $item : (array) $item;
            $row['price_tier'] = $tier;

            return $this->enrichPosCartItem($row, $tier);
        }, $cart);
        session()->put('pos_cart', $cart);

        $total = collect($cart)->sum(fn ($row) => ((float) ($row['price'] ?? 0)) * ((int) ($row['quantity'] ?? 1)));
        $cashPos = $this->cashPosCommissionBounds($tier, $cart);

        return response()->json([
            'success' => true,
            'price_tier' => $tier,
            'cart' => $cart,
            'cash_pos' => $cashPos,
            'totals' => [
                'total' => round($total, 2),
                'count' => count($cart),
            ],
        ]);
    }

    /**
     * Applique Complet / 1/2 sur une ligne du panier POS (checkout).
     */
    public function updateCartPortion(Request $request)
    {
        $data = $request->validate([
            'index' => ['required', 'integer', 'min:0'],
            'portion' => ['required', 'string', 'in:full,half'],
        ]);

        $cart = array_values(session()->get('pos_cart', []));
        $index = (int) $data['index'];

        if (! isset($cart[$index])) {
            return response()->json(['success' => false, 'message' => 'Ligne introuvable.'], 404);
        }

        $item = $cart[$index];
        if (($item['type'] ?? 'product') !== 'product') {
            return response()->json(['success' => false, 'message' => 'Portion disponible uniquement pour les produits.'], 422);
        }

        $product = Product::query()->find($item['id'] ?? null);
        if ($data['portion'] === ConsultationSaleService::PORTION_HALF
            && (! $product || ! $product->hasHalfOption())) {
            return response()->json(['success' => false, 'message' => 'Ce produit ne se vend pas en 1/2.'], 422);
        }

        $item['portion'] = ConsultationSaleService::resolvePortion($data['portion']);
        $cart[$index] = $this->enrichPosCartItem($item);
        session()->put('pos_cart', $cart);

        $consultationCheckout = session('consultation_checkout');
        if (is_array($consultationCheckout) && ! empty($cart[$index]['consultation_line_key'])) {
            $lineKey = $cart[$index]['consultation_line_key'];
            $details = $consultationCheckout['purchase_details'] ?? [];
            $details[$lineKey] = [
                'portion' => $cart[$index]['portion'] ?? ConsultationSaleService::PORTION_FULL,
                'prix' => $cart[$index]['price'] ?? 0,
            ];
            $consultationCheckout['purchase_details'] = $details;
            session()->put('consultation_checkout', $consultationCheckout);
        }

        $total = collect($cart)->sum(fn ($row) => ((float) ($row['price'] ?? 0)) * ((int) ($row['quantity'] ?? 1)));
        $totalPv = collect($cart)->sum(fn ($row) => ((int) ($row['pv_value'] ?? 0)) * ((int) ($row['quantity'] ?? 1)));
        $totalBv = collect($cart)->sum(fn ($row) => ((int) ($row['bv_value'] ?? 0)) * ((int) ($row['quantity'] ?? 1)));

        return response()->json([
            'success' => true,
            'item' => $cart[$index],
            'totals' => [
                'total' => round($total, 2),
                'total_pv' => $totalPv,
                'total_bv' => $totalBv,
                'count' => count($cart),
            ],
        ]);
    }

    /**
     * Complète prix / PV / option Complet·1/2 d’une ligne panier depuis le catalogue.
     * L’option 1/2 n’apparaît que si le produit a prix 1/2 (+ PV 1/2) renseignés.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    /**
     * Prépare un panier session à un produit pour le checkout unifié.
     */
    protected function seedPosCartForProduct(Product $product, int $quantity = 1, ?string $priceTier = null): void
    {
        if ($product->isExpired()) {
            throw new \RuntimeException(
                'Produit périmé : '.$product->name.' (péremption '
                .optional($product->expires_at)->format('d/m/Y').').'
            );
        }

        $tier = $this->resolvePosPriceTier($priceTier);
        session(['pos_price_tier' => $tier]);

        $item = $this->enrichPosCartItem([
            'id' => $product->id,
            'type' => 'product',
            'name' => $product->name,
            'image' => $product->image ? $product->image_url : null,
            'source' => 'pos',
            'source_label' => 'POS',
            'bv_value' => $product->bv_value ?? 0,
            'quantity' => max(1, $quantity),
            'portion' => ConsultationSaleService::PORTION_FULL,
            'price_tier' => $tier,
        ], $tier);

        session()->put('pos_cart', [$item]);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function enrichPosCartItem(array $item, ?string $forcedTier = null): array
    {
        if (($item['type'] ?? 'product') !== 'product') {
            return $item;
        }

        $product = Product::query()->find($item['id'] ?? null);
        if (! $product) {
            $item['portion'] = ConsultationSaleService::PORTION_FULL;
            $item['has_half'] = false;

            return $item;
        }

        $hasHalf = $product->hasHalfOption();
        $portion = ConsultationSaleService::resolvePortionForProduct($product, $item['portion'] ?? null);
        $baseName = preg_replace('/\s*\(1\/2\)\s*$/u', '', (string) ($item['name'] ?? $product->name)) ?: $product->name;

        // Tarif session / forcé prime sur l'ancien price_tier de la ligne (évite tarif « collant »).
        $tier = $this->resolvePosPriceTier(
            $forcedTier
            ?? session('pos_price_tier')
            ?? ($item['price_tier'] ?? null)
        );

        $item['portion'] = $portion;
        $item['has_half'] = $hasHalf;
        $item['price_tier'] = $tier;
        $item['has_member_price'] = $product->hasMemberPrice();
        $item['member_price'] = $product->hasMemberPrice() ? round((float) $product->member_price, 2) : null;
        $item['public_price'] = $product->priceForPortion(ConsultationSaleService::PORTION_FULL);
        $item['full_price'] = $product->priceForPos(ConsultationSaleService::PORTION_FULL, $tier);
        $item['half_price'] = $hasHalf
            ? $product->priceForPos(ConsultationSaleService::PORTION_HALF, $tier)
            : null;
        $item['full_pv'] = $product->pvForPortion(ConsultationSaleService::PORTION_FULL);
        $item['half_pv'] = $hasHalf
            ? $product->pvForPortion(ConsultationSaleService::PORTION_HALF)
            : null;
        $item['price'] = $product->priceForPos($portion, $tier);
        $item['pv_value'] = ConsultationSaleService::pvForProduct($product, $portion);
        $item['name'] = ConsultationSaleService::productDisplayName([
            'produit' => $baseName,
            'portion' => $portion,
        ]);

        return $item;
    }

    protected function resolvePosPriceTier(?string $tier = null): string
    {
        $candidate = $tier ?: session('pos_price_tier', 'normal');

        return $candidate === 'member' ? 'member' : 'normal';
    }

    /**
     * Tarif effectif pour le cash POS : « member » uniquement si au moins un
     * produit du panier a un member_price réellement appliqué.
     *
     * @param  array<int, array<string, mixed>>|null  $cart
     */
    protected function effectiveCashPosTier(?string $tier = null, ?array $cart = null): string
    {
        $tier = $this->resolvePosPriceTier($tier);
        if ($tier !== 'member') {
            return 'normal';
        }

        $cart = $cart ?? array_values(session()->get('pos_cart', []));
        $usesMemberPrice = collect($cart)->contains(function ($item) {
            if (($item['type'] ?? 'product') !== 'product') {
                return false;
            }

            return ($item['price_tier'] ?? '') === 'member'
                && ! empty($item['has_member_price']);
        });

        return $usesMemberPrice ? 'member' : 'normal';
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $cart
     * @return array{min:float,max:float,tier:string,enabled:bool}
     */
    protected function cashPosCommissionBounds(?string $tier = null, ?array $cart = null): array
    {
        $tier = $this->effectiveCashPosTier($tier, $cart);
        $cfg = config('commission.cash_pos.'.$tier, []);
        $enabled = (bool) ($cfg['enabled'] ?? ($tier === 'normal'));

        return [
            'tier' => $tier,
            'enabled' => $enabled,
            'min' => $enabled ? (float) ($cfg['min'] ?? 4) : 0.0,
            'max' => $enabled ? (float) ($cfg['max'] ?? 15) : 0.0,
        ];
    }

    /**
     * Vider le panier POS (session) et renvoyer au Point de Vente.
     */
    public function clearCart()
    {
        session()->forget('pos_cart');
        session()->forget('consultation_checkout');
        session()->forget('pos_price_tier');

        return redirect()
            ->route('cashier.pos')
            ->with('success', 'Panier vidé.');
    }

    /**
     * Afficher la fiche de paie d'un membre
     */
    public function memberPaySlip($id)
    {
        $member = $this->cashierMembersQuery()
            ->with(['package', 'parrain'])
            ->findOrFail($id);
        
        $period = request()->input('period', MlmPeriod::current());
        
        $commissions = Commission::where('user_id', $member->id)
            ->where('period', $period)
            ->where('status', 'paid')
            ->get();
        
        $totals = [
            'sponsor' => $commissions->where('type', 'sponsor')->sum('amount'),
            'direct' => $commissions->where('type', 'direct')->sum('amount'),
            'indirect' => $commissions->where('type', 'indirect')->sum('amount'),
            'leadership' => $commissions->where('type', 'leadership')->sum('amount'),
            'cash_pos' => $commissions->where('type', 'cash_pos')->sum('amount'),
        ];
        
        $totalCommissions = array_sum($totals);
        $monthlyPv = $member->monthly_pv ?? 0;
        $teamPv = $member->team_pv ?? 0;
        $directSponsors = User::where('parrain_id', $member->id)->where('user_type', 'member')->count();
        $posClients = User::where('parrain_id', $member->id)->where('user_type', 'client')->count();
        
        $commissionDetails = $commissions->groupBy('from_user_id')->map(function($items) {
            $user = $items->first()->fromUser;
            return [
                'user' => $user,
                'user_type' => $user?->user_type ?? 'inconnu',
                'sponsor' => $items->where('type', 'sponsor')->sum('amount'),
                'direct' => $items->where('type', 'direct')->sum('amount'),
                'indirect' => $items->where('type', 'indirect')->sum('amount'),
                'leadership' => $items->where('type', 'leadership')->sum('amount'),
                'cash_pos' => $items->where('type', 'cash_pos')->sum('amount'),
                'total' => $items->sum('amount'),
            ];
        });
        
        $periods = Commission::where('user_id', $member->id)
            ->where('status', 'paid')
            ->distinct()
            ->pluck('period')
            ->sort()
            ->reverse()
            ->values();
        
        return view('cashier.members.pay-slip', compact(
            'member',
            'period',
            'totals',
            'totalCommissions',
            'monthlyPv',
            'teamPv',
            'directSponsors',
            'posClients',
            'commissionDetails',
            'periods'
        ));
    }

    /**
     * Générer la fiche de paie en PDF
     */
    public function memberPaySlipPdf($id)
    {
        $member = $this->cashierMembersQuery()
            ->with(['package', 'parrain'])
            ->findOrFail($id);
        
        $period = request()->input('period', MlmPeriod::current());
        
        $commissions = Commission::where('user_id', $member->id)
            ->where('period', $period)
            ->where('status', 'paid')
            ->get();
        
        $totals = [
            'sponsor' => $commissions->where('type', 'sponsor')->sum('amount'),
            'direct' => $commissions->where('type', 'direct')->sum('amount'),
            'indirect' => $commissions->where('type', 'indirect')->sum('amount'),
            'leadership' => $commissions->where('type', 'leadership')->sum('amount'),
            'cash_pos' => $commissions->where('type', 'cash_pos')->sum('amount'),
        ];
        
        $totalCommissions = array_sum($totals);
        $monthlyPv = $member->monthly_pv ?? 0;
        $teamPv = $member->team_pv ?? 0;
        $directSponsors = User::where('parrain_id', $member->id)->where('user_type', 'member')->count();
        $posClients = User::where('parrain_id', $member->id)->where('user_type', 'client')->count();
        
        $commissionDetails = $commissions->groupBy('from_user_id')->map(function($items) {
            $user = $items->first()->fromUser;
            return [
                'user' => $user,
                'user_type' => $user?->user_type ?? 'inconnu',
                'sponsor' => $items->where('type', 'sponsor')->sum('amount'),
                'direct' => $items->where('type', 'direct')->sum('amount'),
                'indirect' => $items->where('type', 'indirect')->sum('amount'),
                'leadership' => $items->where('type', 'leadership')->sum('amount'),
                'cash_pos' => $items->where('type', 'cash_pos')->sum('amount'),
                'total' => $items->sum('amount'),
            ];
        });
        
        $logoBase64 = $this->loadPdfLogoBase64();
        $date = now();

        return $this->downloadPdfView(
            'cashier.members.pay-slip-pdf',
            compact(
                'member',
                'period',
                'totals',
                'totalCommissions',
                'monthlyPv',
                'teamPv',
                'directSponsors',
                'posClients',
                'commissionDetails',
                'logoBase64',
                'date'
            ),
            'fiche_paie_'.($member->sponsor_id ?: $member->id).'_'.$period.'.pdf',
            'a4',
            'portrait',
            180,
            '512M'
        );
    }

    /**
     * Page de checkout - Récupère les items depuis l'URL (?items=) ou la session
     */
    public function checkout(Request $request)
    {
        $itemsParam = $request->query('items', '');

        Log::info('=== CHECKOUT ===');
        Log::info('itemsParam: ' . $itemsParam);
        
        $cartItems = collect();
        $total = 0;
        $totalPv = 0;
        $totalBv = 0;
        
        if (!empty($itemsParam)) {
            $cart = [];
            $parts = explode(',', $itemsParam);
            
            foreach ($parts as $part) {
                if (empty($part)) continue;
                $data = explode(':', $part);
                if (count($data) < 2 || count($data) > 3) {
                    continue;
                }

                $type = $data[0];
                $id = (int) $data[1];
                $quantity = max(1, (int) ($data[2] ?? 1));

                if ($type === 'product') {
                    $product = Product::where('is_active', true)->find($id);
                    if ($product) {
                        $cart[] = $this->enrichPosCartItem([
                            'id' => $product->id,
                            'type' => 'product',
                            'name' => $product->name,
                            'image' => $product->image ? $product->image_url : null,
                            'source' => 'pos',
                            'source_label' => 'POS',
                            'bv_value' => $product->bv_value ?? 0,
                            'quantity' => $quantity,
                            'portion' => ConsultationSaleService::PORTION_FULL,
                        ]);
                    }
                } elseif ($type === 'package') {
                    $package = Package::where('is_active', true)->find($id);
                    if ($package) {
                        $cart[] = [
                            'id' => $package->id,
                            'type' => 'package',
                            'name' => $package->name,
                            'price' => $package->price,
                            'image' => null,
                            'source' => 'pos',
                            'source_label' => 'Package',
                            'pv_value' => $package->pv_value ?? 0,
                            'bv_value' => $package->bv_value ?? 0,
                            'quantity' => $quantity,
                        ];
                    }
                }
            }
            
            $cartItems = collect($cart);
        }
        
        if ($cartItems->isEmpty()) {
            $cart = session()->get('pos_cart', []);
            if (!empty($cart)) {
                $cartItems = collect($cart);
            }
        }
        
        // Package = adhésion : rediriger vers le formulaire membre
        $packageItem = $cartItems->first(fn ($item) => ($item['type'] ?? null) === 'package');
        if ($packageItem) {
            return redirect()
                ->route('cashier.members.create', ['package_id' => $packageItem['id']])
                ->with('info', 'La vente d\'un package se fait via le formulaire d\'adhésion membre.');
        }

        $cartItems = $cartItems
            ->values()
            ->map(fn ($item) => $this->enrichPosCartItem(is_array($item) ? $item : (array) $item));

        $total = $cartItems->sum(function ($item) {
            return ((float) ($item['price'] ?? 0)) * ((int) ($item['quantity'] ?? 1));
        });

        $totalPv = $cartItems->sum(function ($item) {
            return ((int) ($item['pv_value'] ?? 0)) * ((int) ($item['quantity'] ?? 1));
        });

        $totalBv = $cartItems->sum(function ($item) {
            return ((int) ($item['bv_value'] ?? 0)) * ((int) ($item['quantity'] ?? 1));
        });

        if ($cartItems->isNotEmpty()) {
            session()->put('pos_cart', $cartItems->values()->toArray());
        }
        
        Log::info('Affichage de la vue checkout avec ' . $cartItems->count() . ' articles');

        $consultationCheckout = session('consultation_checkout');
        $linkedConsultation = null;
        if (! empty($consultationCheckout['consultation_id'])) {
            $linkedConsultation = Consultation::with('client')->find($consultationCheckout['consultation_id']);
            if ($linkedConsultation && empty($consultationCheckout['pv_member_code'])) {
                $consultationCheckout['pv_member_code'] = $linkedConsultation->code_id;
                $consultationCheckout['pv_member_name'] = $linkedConsultation->client?->name
                    ?? User::where('sponsor_id', $linkedConsultation->code_id)->value('name');
                session()->put('consultation_checkout', $consultationCheckout);
            }
        }

        $pharmacyPatients = Patient::query()
            ->where('is_active', true)
            ->with('insurer:id,name,coverage_rate')
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'insurer_id', 'member_number']);

        $pharmacyInsurers = Insurer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'coverage_rate']);

        $priceTier = $this->resolvePosPriceTier();
        $cashPosBounds = $this->cashPosCommissionBounds(
            $priceTier,
            $cartItems->values()->map(fn ($i) => is_array($i) ? $i : (array) $i)->all()
        );

        return view('cashier.checkout', compact(
            'cartItems',
            'total',
            'totalPv',
            'totalBv',
            'consultationCheckout',
            'linkedConsultation',
            'pharmacyPatients',
            'pharmacyInsurers',
            'priceTier',
            'cashPosBounds'
        ));
    }

/**
 * Créer une commande depuis le checkout (panier multi-produits)
 */
public function createCheckoutOrder(Request $request)
{
    Log::info('=== CREATION COMMANDE CHECKOUT ===');
    Log::info('Données reçues:', $request->all());
    
    try {
        $request->validate([
            'customer_id' => 'nullable|exists:users,id',
            'name' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:20',
            'customer_phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'sponsor_code' => 'required|string|exists:users,sponsor_id',
            'commission_amount' => 'nullable|numeric|min:0|max:15',
            'price_tier' => 'nullable|string|in:normal,member',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'pharmacy_patient_id' => 'nullable|exists:pharmacy_patients,id',
            'pharmacy_customer_name' => 'nullable|string|max:255',
            'payment_method' => 'nullable|in:'.implode(',', array_keys(Sale::PAYMENT_METHODS)),
            'patient_tender' => 'nullable|in:'.implode(',', array_keys(Sale::PATIENT_TENDERS)),
            'pharmacy_insurer_id' => 'nullable|exists:pharmacy_insurers,id',
        ]);

        $paymentMethod = (string) $request->input('payment_method', 'cash');
        if (! array_key_exists($paymentMethod, Sale::PAYMENT_METHODS)) {
            $paymentMethod = 'cash';
        }
        if ($paymentMethod === 'insurance' && ! $request->filled('pharmacy_insurer_id') && ! $request->filled('pharmacy_patient_id')) {
            return redirect()->back()
                ->with('error', 'Pour le tiers payant, sélectionnez un patient assuré ou un assureur.')
                ->withInput();
        }
        if ($paymentMethod === 'insurance' && $request->filled('pharmacy_patient_id') && ! $request->filled('pharmacy_insurer_id')) {
            $patientInsurerId = Patient::query()->whereKey($request->pharmacy_patient_id)->value('insurer_id');
            if (! $patientInsurerId) {
                return redirect()->back()
                    ->with('error', 'Ce patient n’a pas d’assureur lié. Sélectionnez un assureur.')
                    ->withInput();
            }
        }

        $priceTier = $this->resolvePosPriceTier($request->input('price_tier'));
        session(['pos_price_tier' => $priceTier]);

        $cart = array_values(session()->get('pos_cart', []));
        $cart = array_map(fn ($item) => $this->enrichPosCartItem(is_array($item) ? $item : (array) $item), $cart);
        if (! empty($cart)) {
            session()->put('pos_cart', $cart);
        }

        $commissionAmount = $this->validatedCashPosAmount($request, $cart);

        $cartFingerprint = ! empty($cart) ? $this->posCartFingerprint($cart) : null;

        $consultationCheckoutForGuard = session('consultation_checkout');
        $consultationIdForGuard = ! empty($consultationCheckoutForGuard['consultation_id'])
            ? (int) $consultationCheckoutForGuard['consultation_id']
            : null;

        // BB1-rapide — avant le refus panier vide (le 1er POST vide déjà le panier)
        $recentOrderQuery = Order::query()
            ->where('cashier_id', auth()->id())
            ->where('created_at', '>=', now()->subMinutes(2))
            ->where('status', '!=', 'cancelled');

        $recentOrder = null;

        if ($consultationIdForGuard) {
            $candidates = (clone $recentOrderQuery)
                ->where('consultation_id', $consultationIdForGuard)
                ->get();
            $recentOrder = $cartFingerprint
                ? $candidates->first(function (Order $order) use ($cartFingerprint) {
                    $fp = data_get($order->metadata, 'cart_fingerprint');

                    return $fp === null || $fp === $cartFingerprint;
                })
                : $candidates->first();
        } else {
            $guardUserId = $request->input('customer_id');
            if (! $guardUserId && $request->filled('phone')) {
                $guardUserId = User::where('user_type', 'client')->where('phone', $request->phone)->value('id');
            }
            if (! $guardUserId && $request->filled('customer_phone')) {
                $guardUserId = User::where('user_type', 'client')->where('phone', $request->customer_phone)->value('id');
            }
            if ($guardUserId) {
                $candidates = (clone $recentOrderQuery)
                    ->where('user_id', $guardUserId)
                    ->get();
                // Panier vide = double-clic après succès → reprendre la commande récente.
                // Panier rempli = n'intercepter que le même panier (autre vente légitime OK).
                $recentOrder = $cartFingerprint
                    ? $candidates->first(function (Order $order) use ($cartFingerprint) {
                        $fp = data_get($order->metadata, 'cart_fingerprint');

                        return $fp === null || $fp === $cartFingerprint;
                    })
                    : $candidates->first();
            }
        }

        if ($recentOrder) {
            Log::warning('BB1-rapide : checkout récent détecté (double-clic évité)', [
                'existing_order_id' => $recentOrder->id,
                'customer_id' => $request->input('customer_id'),
                'consultation_id' => $consultationIdForGuard,
                'cart_fingerprint' => $cartFingerprint,
            ]);

            return redirect()
                ->route('cashier.orders.show', $recentOrder->id)
                ->with('info', 'Une commande récente existe déjà. Redirection vers la commande existante.');
        }

        if (empty($cart)) {
            return redirect()->back()->with('error', 'Votre panier est vide.');
        }

        // Package = adhésion membre : ne pas encaisser via le checkout POS
        $packageInCart = collect($cart)->first(fn ($item) => ($item['type'] ?? null) === 'package');
        if ($packageInCart) {
            return redirect()
                ->route('cashier.members.create', ['package_id' => $packageInCart['id']])
                ->with('info', 'La vente d\'un package se fait via le formulaire d\'adhésion membre.');
        }

        $consultationCheckout = session('consultation_checkout');
        if (is_array($consultationCheckout)) {
            $details = $consultationCheckout['purchase_details'] ?? [];
            foreach ($cart as $item) {
                if (empty($item['consultation_line_key'])) {
                    continue;
                }
                $details[$item['consultation_line_key']] = [
                    'portion' => $item['portion'] ?? ConsultationSaleService::PORTION_FULL,
                    'prix' => $item['price'] ?? 0,
                ];
            }
            $consultationCheckout['purchase_details'] = $details;
            session()->put('consultation_checkout', $consultationCheckout);
        }
        $consultationId = null;
        $consultationForSale = null;
        if (! empty($consultationCheckout['consultation_id'])) {
            $consultationForSale = Consultation::find($consultationCheckout['consultation_id']);
            if (! $consultationForSale || $consultationForSale->cashier_id !== auth()->id()) {
                return redirect()->back()->with('error', 'Consultation liée invalide.');
            }
            if (! ConsultationSaleService::canCashierSell($consultationForSale)) {
                return redirect()->back()->with('error', 'Cette consultation n\'accepte plus d\'encaissement.');
            }

            $expectedKeys = array_values($consultationCheckout['line_keys'] ?? []);
            $cartKeys = collect($cart)
                ->pluck('consultation_line_key')
                ->filter()
                ->values()
                ->all();

            sort($expectedKeys);
            sort($cartKeys);

            $expectedServices = array_values($consultationCheckout['service_keys'] ?? []);
            $cartServices = collect($cart)
                ->pluck('consultation_service_key')
                ->filter()
                ->values()
                ->all();

            sort($expectedServices);
            sort($cartServices);

            $expectedServicePayments = is_array($consultationCheckout['service_payments'] ?? null)
                ? $consultationCheckout['service_payments']
                : [];
            $cartServiceQty = [];
            foreach ($cart as $cartItem) {
                if (($cartItem['type'] ?? null) !== 'consultation_service') {
                    continue;
                }
                $svcKey = (string) ($cartItem['consultation_service_key'] ?? '');
                if ($svcKey === '') {
                    continue;
                }
                $cartServiceQty[$svcKey] = (int) ($cartItem['consultation_service_seances'] ?? 0);
            }
            ksort($expectedServicePayments);
            ksort($cartServiceQty);
            $expectedQtyMap = [];
            foreach ($expectedServicePayments as $svcKey => $payload) {
                $expectedQtyMap[(string) $svcKey] = (int) (is_array($payload) ? ($payload['seances'] ?? 0) : 0);
            }
            ksort($expectedQtyMap);

            if ($expectedKeys !== $cartKeys || $expectedServices !== $cartServices || $expectedQtyMap !== $cartServiceQty) {
                return redirect()->back()->with('error', 'Le panier ne correspond pas à la sélection de la consultation.');
            }

            if ($expectedKeys === [] && $expectedServices === []) {
                return redirect()->back()->with('error', 'Sélection consultation vide.');
            }

            try {
                if ($expectedKeys !== []) {
                    ConsultationSaleService::resolvePendingLines($consultationForSale, $expectedKeys);
                }
                if ($expectedQtyMap !== []) {
                    ConsultationSaleService::resolvePendingServices($consultationForSale, $expectedQtyMap);
                }
            } catch (\InvalidArgumentException $e) {
                return redirect()->back()->with('error', $e->getMessage());
            }

            $consultationId = $consultationForSale->id;
        }

        if ($consultationForSale && $consultationForSale->code_id
            && $request->sponsor_code !== $consultationForSale->code_id) {
            return redirect()->back()->with(
                'error',
                'Pour une vente consultation, le Code ID doit être celui de la fiche (membre destinataire des PV).'
            );
        }

        $sponsor = $this->resolvePosSponsor($request->sponsor_code);

        if (! $sponsor) {
            return redirect()->back()->with('error', 'Code membre / parrain invalide, inactif ou non membre');
        }

        // Client POS = uniquement user_type=client (réutiliser si déjà en liste).
        $clientName = $request->input('name') ?: $request->input('customer_name');
        $lookupPhone = $request->input('phone') ?: $request->input('customer_phone');

        if ($consultationForSale && ! filled($clientName)) {
            $clientName = $consultationForSale->nom_complet;
        }

        if (filled($lookupPhone)) {
            $memberWithPhone = $this->findMemberByPhone((string) $lookupPhone);

            if ($memberWithPhone) {
                return redirect()->back()->with(
                    'error',
                    'Ce numéro appartient au membre '
                    .($memberWithPhone->sponsor_id ? $memberWithPhone->sponsor_id.' : ' : '')
                    .$memberWithPhone->name
                    .'. Utilisez un autre téléphone client, ou vendez via le compte membre approprié.'
                );
            }
        }

        $existingClient = $this->findExistingPosClient(
            $request->filled('customer_id') ? (int) $request->customer_id : null,
            filled($lookupPhone) ? (string) $lookupPhone : null,
            filled($clientName) ? (string) $clientName : null
        );

        if (! $existingClient && ! filled($clientName)) {
            return redirect()->back()->with('error', 'Veuillez renseigner le nom du client.');
        }

        // Sécurité pharmaceutique : refuser tout produit périmé avant d'ouvrir la transaction.
        foreach ($cart as $item) {
            if (($item['type'] ?? 'product') !== 'product') {
                continue;
            }
            $probe = Product::query()->find($item['id'] ?? null);
            if ($probe && $probe->isExpired()) {
                return redirect()->back()->with(
                    'error',
                    'Produit périmé : '.$probe->name.' (péremption '
                    .optional($probe->expires_at)->format('d/m/Y').'). Retirez-le du panier.'
                )->withInput();
            }
        }

        $subtotal = 0;
        $totalPv = 0;
        $totalBv = 0;
        
        foreach ($cart as $item) {
            $subtotal += $item['price'] * $item['quantity'];
            $totalPv += ($item['pv_value'] ?? 0) * $item['quantity'];
            $totalBv += ($item['bv_value'] ?? 0) * $item['quantity'];
        }
        
        $total = $subtotal;
        
        DB::beginTransaction();
        
        try {
            // Client / patient dans la transaction (rollback si vente échoue).
            $client = $this->resolvePosClientForSale(
                $sponsor,
                $request->filled('customer_id') ? (int) $request->customer_id : null,
                filled($clientName) ? (string) $clientName : null,
                filled($lookupPhone) ? (string) $lookupPhone : null,
                [
                    'email' => $request->email ?: $request->customer_email,
                    'address' => $request->address ?: $request->customer_address,
                    'city' => $request->city ?: $request->customer_city,
                    'country' => $request->country ?: $request->customer_country,
                ]
            );

            $orderNumber = 'POS-' . date('Ymd') . '-' . strtoupper(Str::random(6));
            
            // Vente POS (produit ou package) ≠ adhésion : l'adhésion passe par l'inscription membre.
            $order = Order::create([
                'user_id' => $client->id,
                'cashier_id' => auth()->id(),
                'consultation_id' => $consultationId,
                'created_by' => auth()->id(),
                'order_number' => $orderNumber,
                'subtotal' => $subtotal,
                'tax' => 0,
                'shipping' => 0,
                'discount' => 0,
                'total' => $total,
                'total_pv' => $totalPv,
                'status' => 'completed',
                'payment_status' => 'completed',
                'payment_method' => $paymentMethod,
                'source' => 'pos',
                'shipping_address' => $client->address,
                'billing_address' => $client->address,
                'metadata' => [
                    'cashier_id' => auth()->id(),
                    'sponsor_id' => $sponsor->id,
                    'cashier_name' => auth()->user()->name,
                    'pos_sale' => true,
                    'multi_products' => true,
                    'product_count' => count($cart),
                    'commission_amount' => $commissionAmount,
                    'price_tier' => $priceTier,
                    'consultation_id' => $consultationId,
                    'cart_fingerprint' => $cartFingerprint,
                    'has_package' => collect($cart)->contains(fn ($i) => ($i['type'] ?? '') === 'package'),
                    'pharmacy_payment_method' => $paymentMethod,
                    'pharmacy_patient_id' => $request->input('pharmacy_patient_id'),
                    'pharmacy_insurer_id' => $request->input('pharmacy_insurer_id'),
                ],
                'paid_at' => now(),
            ]);

            if ($consultationId && $consultationForSale && ! empty($consultationCheckout['line_keys'])) {
                ConsultationSaleService::markLinesPurchased(
                    $consultationForSale,
                    $consultationCheckout['line_keys'],
                    $order->id,
                    $consultationCheckout['purchase_details'] ?? []
                );
            }

            if ($consultationId && $consultationForSale && ! empty($consultationCheckout['service_payments'])) {
                ConsultationSaleService::markServicesPurchased(
                    $consultationForSale,
                    $consultationCheckout['service_payments'],
                    $order->id
                );
            }

            $pharmacyProductLines = [];

            foreach ($cart as $item) {
                $type = $item['type'] ?? null;
                $product = null;
                $package = null;

                if ($type === 'consultation_service') {
                    $serviceKey = (string) ($item['consultation_service_key'] ?? 'service');
                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => null,
                        'package_id' => null,
                        'name' => $item['name'],
                        'sku' => 'SVC-'.strtoupper($serviceKey),
                        'quantity' => $item['quantity'],
                        'price' => $item['price'],
                        'total' => $item['price'] * $item['quantity'],
                        'pv_value' => $item['pv_value'] ?? 0,
                        'bv_value' => $item['bv_value'] ?? 0,
                        'options' => [
                            'consultation_service' => true,
                            'service_key' => $serviceKey,
                            'consultation_id' => $item['consultation_id'] ?? $consultationId,
                        ],
                    ]);
                    continue;
                }

                if ($type === 'package') {
                    $package = Package::find($item['id']);
                } elseif ($type === 'product') {
                    $product = Product::find($item['id']);
                } else {
                    // Panier legacy sans type explicite
                    $product = Product::find($item['id']);
                    if (! $product) {
                        $package = Package::find($item['id']);
                    }
                }

                if (! $product && ! $package) {
                    throw new \RuntimeException('Article introuvable dans le panier (id='.$item['id'].').');
                }

                $portion = $item['portion'] ?? ConsultationSaleService::PORTION_FULL;

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product?->id,
                    'package_id' => $package?->id,
                    'name' => $item['name'],
                    'sku' => $product ? 'PROD-'.$product->id : 'PKG-'.$package->id,
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                    'total' => $item['price'] * $item['quantity'],
                    'pv_value' => $item['pv_value'] ?? 0,
                    'bv_value' => $item['bv_value'] ?? 0,
                    'options' => $product ? [
                        'portion' => ConsultationSaleService::resolvePortion($portion),
                        'price_tier' => $item['price_tier'] ?? session('pos_price_tier', 'normal'),
                        'consultation_line_key' => $item['consultation_line_key'] ?? null,
                        'consultation_id' => $item['consultation_id'] ?? $consultationId,
                    ] : null,
                ]);

                if ($product) {
                    if ($product->isExpired()) {
                        throw new \RuntimeException(
                            'Produit périmé : '.$product->name.' (péremption '
                            .optional($product->expires_at)->format('d/m/Y').').'
                        );
                    }

                    $this->decrementProductStock(
                        (int) $product->id,
                        (int) $item['quantity'],
                        $item['name'] ?? $product->name,
                        $order,
                        $portion
                    );
                    $lineQty = max(1, (int) $item['quantity']);
                    $stockUnits = ProductStockService::unitsForPortion($lineQty, $portion);
                    // Prix unitaire = tarif flacon (ligne / unités stock) pour marge COGS exacte en ½.
                    $unitPricePharmacy = $stockUnits > 0
                        ? round(((float) $item['price'] * $lineQty) / $stockUnits, 2)
                        : (float) $item['price'];
                    $pharmacyProductLines[] = [
                        'product_id' => (int) $product->id,
                        'quantity' => $stockUnits,
                        'stock_units' => $stockUnits,
                        'portion' => ConsultationSaleService::resolvePortion($portion),
                        'unit_price' => $unitPricePharmacy,
                        'unit_cost' => (float) ($product->cost ?? 0),
                    ];
                }
            }

            $this->recordPharmacySaleForPosOrder(
                $order,
                $pharmacyProductLines,
                $paymentMethod,
                $request,
                $client->name
            );
            
            // ============================================================
            // GESTION DES PV - CHECKOUT (échec = rollback de toute la vente)
            // ============================================================
            if ($totalPv > 0 && $sponsor) {
                $pvCredited = $this->pvService->addPvFromSale($sponsor, $order, [
                    'pv' => $totalPv,
                    'bv' => $totalBv,
                ]);

                if ($pvCredited !== true) {
                    throw new \RuntimeException(
                        'Échec du crédit PV : la vente a été annulée pour éviter une commande partielle.'
                    );
                }

                Log::info('PV ajoutés au PARRAIN (checkout)', [
                    'parrain_id' => $sponsor->id,
                    'parrain_name' => $sponsor->name,
                    'pv_added' => $totalPv,
                    'bv_added' => $totalBv,
                    'client_id' => $client->id,
                ]);
            }
            
            if ($commissionAmount > 0) {
                // Toujours crédit portefeuille ; le parrain retire ensuite (guichet / OPT).
                $commissionNotes = "Montant: $" . number_format($commissionAmount, 2) . " - Tarif normal - "
                    . count($cart) . " produits - Payé en espèce - Crédité wallet";
                if ($consultationId) {
                    $commissionNotes .= " - Consultation #{$consultationId}"
                        . " - Bénéficiaire: {$sponsor->name} ({$sponsor->sponsor_id})";
                }

                $this->createPaidCashPosCommission(
                    $sponsor,
                    $client,
                    $order,
                    $orderNumber,
                    $commissionAmount,
                    $commissionNotes
                );
            }
            
            Commission::create([
                'user_id' => auth()->id(),
                'from_user_id' => $client->id,
                'period' => now()->format('Y-m'),
                'type' => 'pos_transaction',
                'source' => 'pos',
                'amount' => 0,
                'percentage' => 0,
                'description' => "Vente POS - Commande #{$orderNumber}",
                'notes' => "Client: {$client->name} - " . count($cart) . " produit(s) - Total: $" . number_format($total, 2)
                    . ($consultationId ? " - Consultation #{$consultationId}" : ''),
                'order_id' => $order->id,
                'status' => 'completed',
            ]);
            
            if ($client->wasRecentlyCreated) {
                Commission::create([
                    'user_id' => $client->id,
                    'from_user_id' => $sponsor->id,
                    'period' => now()->format('Y-m'),
                    'type' => 'new_client',
                    'source' => 'pos',
                    'amount' => 0,
                    'percentage' => 0,
                    'description' => "Nouveau client - Parrain: {$sponsor->name}",
                    'notes' => "Code parrain: {$sponsor->sponsor_id}",
                    'order_id' => $order->id,
                    'status' => 'completed',
                ]);
            }
            
            Commission::create([
                'user_id' => $client->id,
                'from_user_id' => $sponsor->id,
                'period' => now()->format('Y-m'),
                'type' => 'purchase',
                'source' => 'pos',
                'amount' => $total,
                'percentage' => 0,
                'description' => "Achat POS - Commande #{$orderNumber}",
                'notes' => count($cart) . " produit(s) - Total: $" . number_format($total, 2),
                'order_id' => $order->id,
                'status' => 'completed',
            ]);
            
            // Mise à jour du grade du sponsor (sans team_pv car pas encore distribué)
            // UpdateTeamPV::dispatch($sponsor->id, true);
            // $sponsor->calculateAndUpdateRank();
            
            $this->saveOrderData($order, $commissionAmount);
            
            session()->forget('pos_cart');
            session()->forget('consultation_checkout');
            session()->forget('pos_price_tier');
            
            DB::commit();

            $successMessage = 'Commande #' . $orderNumber . ' validée avec ' . count($cart) . ' produits ! PV disponibles pour distribution.';
            if ($consultationId) {
                $successMessage .= ' Liée à la consultation #' . $consultationId . '.';
            }
            
            return redirect()->route('cashier.orders.invoice', $order->id)
                ->with('success', $successMessage)
                ->with('clear_cart', true);
                
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur création commande checkout: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Erreur: ' . $e->getMessage())->withInput();
        }
        
    } catch (ValidationException $e) {
        throw $e;
    } catch (\Exception $e) {
        Log::error('Erreur validation: ' . $e->getMessage());
        return redirect()->back()->with('error', 'Erreur: ' . $e->getMessage())->withInput();
    }
}

/**
 * Supprimer définitivement le compte du caissier
 */
public function destroyProfile(Request $request)
{
    $request->validateWithBag('userDeletion', [
        'password' => ['required', 'string', 'current_password'],
    ]);
    
    $user = $request->user();
    
    // Vérifier que l'utilisateur est bien un caissier ou admin
    if (!$user->hasRole('cashier') && !$user->hasRole('admin')) {
        abort(403);
    }
    
    // Sécurité : Empêcher un admin de se supprimer lui-même ?
    // (à adapter selon votre logique métier)
    // if ($user->hasRole('admin')) {
    //     return back()->with('error', 'Un admin ne peut pas supprimer son compte.');
    // }
    
    try {
        DB::beginTransaction();
        
        // Déconnecter l'utilisateur
        auth()->logout();
        
        // Supprimer les données liées (ordre important)
        // Décommentez selon votre schéma
        
        // $user->wishlist()->delete();
        // $user->cart()->delete();
        // $user->notifications()->delete();
        // if ($user->wallet) $user->wallet->delete();
        // Commission::where('user_id', $user->id)->delete();
        // Transaction::where('user_id', $user->id)->delete();
        
        // Supprimer l'avatar si existe
        if ($user->avatar && file_exists(storage_path('app/public/avatars/' . $user->avatar))) {
            unlink(storage_path('app/public/avatars/' . $user->avatar));
        }
        
        // Supprimer l'utilisateur
        $user->delete();
        
        DB::commit();
        
        // Invalider la session
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        
        return redirect()->route('home')
            ->with('success', 'Votre compte a été supprimé avec succès.');
            
    } catch (\Exception $e) {
        DB::rollBack();
        Log::error('Erreur suppression compte caissier: ' . $e->getMessage());
        
        return back()->with('error', 'Erreur lors de la suppression: ' . $e->getMessage());
    }
}

    /**
     * Liste des commandes (POS + En ligne + MLM)
     */
    public function orders(Request $request)
    {
        $with = ['user.parrain', 'cashier'];
        if (Schema::hasTable('pharmacy_sales')) {
            $with[] = 'pharmacySale.patient';
        }
        if (Schema::hasTable('consultations')) {
            $with[] = 'consultation';
        }

        $applyFilters = function ($query) use ($request) {
            $this->restrictToCurrentCashierSales($query);

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('order_number', 'LIKE', "%{$search}%")
                        ->orWhereHas('user', function ($sub) use ($search) {
                            $sub->where('name', 'LIKE', "%{$search}%")
                                ->orWhere('phone', 'LIKE', "%{$search}%");
                        });
                });
            }

            return $query;
        };

        $source = $request->input('source');
        $showProducts = ! $request->filled('source') || $source !== 'membership';
        $showMemberships = ! $request->filled('source') || $source === 'membership';

        $productOrders = null;
        $membershipOrders = null;

        if ($showProducts) {
            $productQuery = Order::with($with)->orderBy('created_at', 'desc');
            if ($source === 'pos') {
                $productQuery->productSales();
            } elseif ($request->filled('source')) {
                $productQuery->where('source', $source)->nonMembershipOrders();
            } else {
                $productQuery->nonMembershipOrders();
            }
            $applyFilters($productQuery);
            $productOrders = $productQuery->paginate(20, ['*'], 'page')->withQueryString();
        }

        if ($showMemberships) {
            $membershipQuery = Order::with(['user.parrain', 'cashier'])
                ->membershipOrders()
                ->orderBy('created_at', 'desc');
            $applyFilters($membershipQuery);
            $membershipPage = $request->filled('source') ? 'page' : 'membership_page';
            $membershipOrders = $membershipQuery->paginate(20, ['*'], $membershipPage)->withQueryString();
        }

        $orders = $productOrders ?? $membershipOrders;

        $sponsorIds = collect()
            ->merge($productOrders?->getCollection() ?? [])
            ->merge($membershipOrders?->getCollection() ?? [])
            ->map(fn ($order) => data_get($order->metadata, 'sponsor_id'))
            ->filter()
            ->unique()
            ->values();
        $sponsorsById = $sponsorIds->isEmpty()
            ? collect()
            : User::query()->whereIn('id', $sponsorIds)->get()->keyBy('id');

        $ordersStatsQuery = Order::query();
        $this->restrictToCurrentCashierSales($ordersStatsQuery);

        $stats = [
            'total' => (clone $ordersStatsQuery)->count(),
            'pos_count' => (clone $ordersStatsQuery)->where('source', 'pos')->count(),
            'web_count' => (clone $ordersStatsQuery)->whereIn('source', ['web', 'online'])->count(),
            'mlm_count' => (clone $ordersStatsQuery)->where('source', 'mlm')->count(),
            'pending' => (clone $ordersStatsQuery)->where('status', 'pending')->count(),
            'completed' => (clone $ordersStatsQuery)->where('status', 'completed')->count(),
            'cancelled' => (clone $ordersStatsQuery)->where('status', 'cancelled')->count(),
        ];

        return view('cashier.orders', compact(
            'orders',
            'productOrders',
            'membershipOrders',
            'showProducts',
            'showMemberships',
            'stats',
            'sponsorsById'
        ));
    }

    /**
     * Détails d'une commande
     */
    public function showOrder(Request $request, $id)
    {
        $with = [
            'user.parrain',
            'cashier',
            'items.product',
            'items.package',
            'commissions' => function ($q) {
                $q->whereIn('type', ['sponsor', 'cash_pos']);
            },
        ];
        if (Schema::hasTable('pharmacy_sales')) {
            $with[] = 'pharmacySale.patient';
        }
        if (Schema::hasTable('consultations')) {
            $with[] = 'consultation';
        }

        $order = Order::with($with)
            ->where(function($query) use ($id) {
                $query->where('id', $id)
                      ->orWhere('order_number', $id);
            })
            ->firstOrFail();

        if (! $this->cashierCanViewOrder($order)) {
            abort(403);
        }

        $fromHistory = $request->query('from') === 'history';
        $sponsorCommission = (float) $order->commissions->where('type', 'sponsor')->sum('amount');
        $cashCommission = (float) $order->commissions->where('type', 'cash_pos')->sum('amount');
        $totalCommission = $sponsorCommission + $cashCommission;
        $isMembership = $order->isMembershipOrder();
        $patientName = $isMembership ? null : $order->cashierPatientName();
        $saleMember = $isMembership ? null : $order->cashierSaleMember();
        $adhesionMember = $isMembership ? $order->cashierAdhesionMember() : null;
        $adhesionParrain = $isMembership ? $order->cashierAdhesionParrain() : null;

        return view('cashier.order-detail', compact(
            'order',
            'fromHistory',
            'sponsorCommission',
            'cashCommission',
            'totalCommission',
            'isMembership',
            'patientName',
            'saleMember',
            'adhesionMember',
            'adhesionParrain'
        ));
    }

    /**
     * Facture d'une commande
     */
    public function invoice($id)
    {
        $order = Order::with(['user.parrain', 'cashier', 'items', 'items.product'])
            ->where(function($query) use ($id) {
                $query->where('id', $id)
                      ->orWhere('order_number', $id);
            })
            ->firstOrFail();

        $sponsor = $order->resolveInvoiceSponsor();

        $cashier = null;
        if (isset($order->metadata['cashier_id'])) {
            $cashier = User::find($order->metadata['cashier_id']);
        }

        return view('cashier.invoice', compact('order', 'sponsor', 'cashier'));
    }

    /**
     * Imprimer la facture
     */
    public function printInvoice($id)
    {
        $order = Order::with(['user', 'cashier', 'items'])
            ->where(function($query) use ($id) {
                $query->where('id', $id)
                      ->orWhere('order_number', $id);
            })
            ->firstOrFail();
        
        $sponsor = null;
        if (isset($order->metadata['sponsor_id'])) {
            $sponsor = User::find($order->metadata['sponsor_id']);
        }
        
        return view('cashier.invoice-print', compact('order', 'sponsor'));
    }

    /**
     * Télécharger la facture en PDF
     */
    public function downloadInvoice($id)
    {
        $order = Order::with(['user', 'cashier', 'items'])
            ->where(function($query) use ($id) {
                $query->where('id', $id)
                      ->orWhere('order_number', $id);
            })
            ->firstOrFail();

        if (! $this->cashierCanViewOrder($order)) {
            abort(403);
        }
        
        $sponsor = null;
        if (isset($order->metadata['sponsor_id'])) {
            $sponsor = User::find($order->metadata['sponsor_id']);
        }
        
        return $this->downloadPdfView(
            'cashier.invoice-pdf',
            compact('order', 'sponsor'),
            'facture_'.$order->order_number.'.pdf',
            'a4',
            'portrait',
            120,
            '256M'
        );
    }

    /**
     * Annuler une commande (pending/processing uniquement — les completed passent par demande admin).
     */
    public function cancelOrder($id)
    {
        DB::beginTransaction();
        try {
            $order = Order::query()
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            // Idempotence sous verrou.
            if ($order->status === 'cancelled') {
                DB::commit();

                return redirect()->back()->with('success', 'Cette commande est déjà annulée.');
            }

            if (! $this->cashierMayCancelOrder($order)) {
                DB::rollBack();

                return redirect()->back()->with(
                    'error',
                    'Seul un administrateur peut annuler une commande d\'un autre caissier ou d\'un jour précédent.'
                );
            }

            if ($order->status === 'completed') {
                DB::rollBack();

                return redirect()->back()->with(
                    'error',
                    'Une commande complétée ne peut pas être annulée directement. Utilisez « Demander l\'annulation » (délai 10 min).'
                );
            }

            if (! in_array($order->status, ['pending', 'processing'], true)) {
                DB::rollBack();

                return redirect()->back()->with('error', 'Cette commande ne peut pas être annulée.');
            }

            $this->applyPosOrderCancellationEffects($order);

            $cancelPayload = [
                'status' => 'cancelled',
                'payment_status' => 'cancelled',
            ];
            if (Schema::hasColumn('orders', 'cancelled_at')) {
                $cancelPayload['cancelled_at'] = now();
            }
            if (Schema::hasColumn('orders', 'cancelled_by')) {
                $cancelPayload['cancelled_by'] = auth()->id();
            }
            $order->update($cancelPayload);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Erreur cancelOrder: '.$e->getMessage(), ['order_id' => $id]);

            return redirect()->back()->with('error', 'Erreur lors de l\'annulation: '.$e->getMessage());
        }

        return redirect()->back()->with('success', 'Commande annulée avec succès.');
    }

    /**
     * Demande d'annulation (POS completed) — validation admin requise.
     */
    public function requestCancellation(Request $request, $id)
    {
        $reason = trim((string) $request->input('reason', ''));
        if (strlen($reason) < 10) {
            return response()->json([
                'success' => false,
                'message' => 'Le motif doit contenir au moins 10 caractères.',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $order = Order::query()
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->status === 'cancelled') {
                DB::commit();

                return response()->json([
                    'success' => false,
                    'message' => 'Cette commande est déjà annulée.',
                ], 422);
            }

            if (! $this->cashierMayCancelOrder($order)) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Seul un administrateur peut traiter une commande d\'un autre caissier ou d\'un jour précédent.',
                ], 403);
            }

            if (! in_array($order->status, ['pending', 'processing', 'completed'], true)) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Cette commande ne peut pas faire l\'objet d\'une demande d\'annulation.',
                ], 422);
            }

            if ($order->created_at->diffInMinutes(now()) > 10) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Le délai de 10 minutes pour demander l\'annulation est dépassé.',
                ], 422);
            }

            $metadata = $order->metadata ?? [];
            $existing = $metadata['cancellation_request'] ?? null;
            if (is_array($existing) && ($existing['status'] ?? null) === 'pending') {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Une demande d\'annulation est déjà en attente.',
                ], 422);
            }

            $metadata['cancellation_request'] = [
                'status' => 'pending',
                'reason' => $reason,
                'requested_at' => now()->toISOString(),
                'requested_by' => auth()->id(),
                'requested_by_name' => auth()->user()->name,
            ];

            $order->metadata = $metadata;
            $order->save();

            DB::commit();

            Log::info('Demande d\'annulation POS créée', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'cashier_id' => auth()->id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Demande d\'annulation envoyée à l\'administrateur.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Erreur requestCancellation: '.$e->getMessage(), ['order_id' => $id]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la demande d\'annulation.',
            ], 500);
        }
    }

    /**
     * Les caissiers ne voient que leurs ventes. L'admin conserve la vue globale.
     */
    protected function restrictToCurrentCashierSales($query)
    {
        $user = auth()->user();
        if (! $user || $user->hasRole('admin')) {
            return $query;
        }

        return $query->forCashier((int) $user->id);
    }

    protected function cashierCanViewOrder(Order $order): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        $cashierId = (int) $user->id;
        if ((int) ($order->cashier_id ?? 0) === $cashierId) {
            return true;
        }

        return (int) ($order->cashier_id ?? 0) === 0
            && (int) data_get($order->metadata, 'cashier_id') === $cashierId;
    }

    protected function commissionPayoutMode(Commission $commission, Order $order): string
    {
        if ($commission->type === 'cash_pos') {
            return 'wallet';
        }

        return data_get($order->metadata, 'sponsor_commission_payout') === 'wallet'
            ? 'wallet'
            : 'cash';
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Order>  $orders
     * @return array{total: float, cash: float, wallet: float}
     */
    protected function summarizePaidSaleCommissions($orders): array
    {
        $total = 0.0;
        $cash = 0.0;
        $wallet = 0.0;

        foreach ($orders as $order) {
            foreach ($order->commissions as $commission) {
                if (($commission->status ?? '') !== 'paid') {
                    continue;
                }
                if (! in_array($commission->type, ['sponsor', 'cash_pos'], true)) {
                    continue;
                }

                $amount = (float) $commission->amount;
                $total += $amount;
                if ($this->commissionPayoutMode($commission, $order) === 'wallet') {
                    $wallet += $amount;
                } else {
                    $cash += $amount;
                }
            }
        }

        return [
            'total' => $total,
            'cash' => $cash,
            'wallet' => $wallet,
        ];
    }

    /**
     * Un caissier n'annule que ses commandes du jour ; l'admin n'a pas cette limite.
     */
    protected function cashierMayCancelOrder(Order $order): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        $cashierId = (int) $user->id;
        $ownsOrder = (int) ($order->cashier_id ?? 0) === $cashierId
            || (int) ($order->created_by ?? 0) === $cashierId
            || (int) data_get($order->metadata, 'cashier_id') === $cashierId;

        if (! $ownsOrder) {
            return false;
        }

        return $order->created_at !== null && $order->created_at->isSameDay(now());
    }

    /**
     * Payer en masse toutes les commissions pending/approved d'un membre.
     */
    public function forcePayAllCommissions($id)
    {
        $member = $this->cashierMembersQuery()->findOrFail($id);

        $commissions = Commission::query()
            ->where('user_id', $member->id)
            ->whereIn('status', ['pending', 'approved'])
            ->where('amount', '>', 0)
            ->get();

        if ($commissions->isEmpty()) {
            return redirect()->back()->with('info', 'Aucune commission à payer pour ce membre.');
        }

        $paid = 0;

        try {
            DB::beginTransaction();

            foreach ($commissions as $commission) {
                $commission->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                ]);

                Wallet::creditCommissionToUser(
                    (int) $member->id,
                    (float) $commission->amount,
                    'Paiement forcé: '.($commission->description ?? 'Commission #'.$commission->id),
                    ['commission_id' => $commission->id, 'forced_by' => auth()->id()]
                );

                $paid++;
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Erreur forcePayAllCommissions: '.$e->getMessage(), ['member_id' => $member->id]);

            return redirect()->back()->with('error', 'Erreur: '.$e->getMessage());
        }

        return redirect()->back()->with(
            'success',
            $paid.' commission(s) payée(s) pour '.$member->name.'.'
        );
    }

    /**
     * Liste des clients
     */
    public function customers(Request $request)
    {
        $query = User::where('user_type', 'client')->with(['parrain:id,name,sponsor_id']);
        
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%")
                  ->orWhere('phone', 'LIKE', "%{$search}%")
                  ->orWhere('sponsor_id', 'LIKE', "%{$search}%");
            });
        }
        
        $customers = $query->orderBy('created_at', 'desc')->paginate(20);
        
        return view('cashier.customers', compact('customers'));
    }

    /**
     * Rechercher un client (AJAX)
     */
    public function searchCustomer(Request $request)
    {
        $search = $request->get('q');

        $customers = User::where('is_active', true)
            ->where('user_type', 'client')
            ->where(function($query) use ($search) {
                $query->where('name', 'LIKE', "%{$search}%")
                    ->orWhere('email', 'LIKE', "%{$search}%")
                    ->orWhere('phone', 'LIKE', "%{$search}%")
                    ->orWhere('sponsor_id', 'LIKE', "%{$search}%");
            })
            ->limit(10)
            ->get(['id', 'name', 'email', 'phone', 'sponsor_id']);

        return response()->json($customers);
    }

    /**
     * Détails d'un client
     */
    public function showCustomer($id)
    {
        $customer = User::with([
            'parrain:id,name,sponsor_id,phone',
            'orders' => fn ($q) => $q->orderByDesc('created_at')->limit(30),
            'orders.items',
        ])
            ->where('user_type', 'client')
            ->findOrFail($id);

        $orders = $customer->orders;
        
        $stats = [
            'total_orders' => $orders->count(),
            'total_spent' => $orders->where('status', '!=', 'cancelled')->sum('total'),
            'completed_orders' => $orders->where('status', 'completed')->count(),
        ];
        
        return view('cashier.customers.show', compact('customer', 'stats', 'orders'));
    }

    /**
     * Créer un client (AJAX)
     */
    public function createCustomer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'phone' => 'required|string|max:20',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $validator->errors()
            ], 422);
        }

        $phone = trim((string) $request->phone);
        $name = trim((string) $request->name);
        if ($phone === '' || strcasecmp($phone, 'N/A') === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Le téléphone client est obligatoire.',
            ], 422);
        }

        $memberWithPhone = $this->findMemberByPhone($phone);

        if ($memberWithPhone) {
            return response()->json([
                'success' => false,
                'message' => 'Ce numéro appartient au membre '
                    .($memberWithPhone->sponsor_id ? $memberWithPhone->sponsor_id.' : ' : '')
                    .$memberWithPhone->name
                    .'. Utilisez un autre téléphone client.',
            ], 422);
        }

        $existing = $this->findExistingPosClient(null, $phone, $name);
        if ($existing) {
            return response()->json([
                'success' => true,
                'already_exists' => true,
                'message' => 'Ce client est déjà dans la liste POS. Aucun doublon créé.',
                'customer' => [
                    'id' => $existing->id,
                    'name' => $existing->name,
                    'email' => $existing->email,
                    'phone' => $existing->phone,
                    'sponsor_id' => $existing->sponsor_id,
                ],
            ]);
        }

        try {
            $user = User::create([
                'name' => $name,
                'email' => $request->email,
                'phone' => $phone,
                'address' => $request->address,
                'city' => $request->city,
                'country' => $request->country,
                'password' => Hash::make(Str::random(12)),
                'is_active' => true,
                'user_type' => 'client',
                'sponsor_id' => 'CLT' . strtoupper(Str::random(6)),
                'kyc_status' => 'not_submitted',
                'pv_balance' => 0,
                'bv_balance' => 0,
                'monthly_pv' => 0,
                'monthly_bv' => 0,
                'team_pv' => 0,
                'team_bv' => 0,
                'total_team' => 0,
            ]);

            Wallet::create([
                'user_id' => $user->id,
                'balance' => 0,
                'pending_balance' => 0,
                'currency' => 'USD',
                'is_active' => true,
            ]);

            return response()->json([
                'success' => true,
                'already_exists' => false,
                'message' => 'Client créé avec succès',
                'customer' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'sponsor_id' => $user->sponsor_id,
                ],
            ]);
        } catch (UniqueConstraintViolationException $e) {
            $existingAfterRace = $this->findExistingPosClient(null, $phone, $name);
            if ($existingAfterRace) {
                return response()->json([
                    'success' => true,
                    'already_exists' => true,
                    'message' => 'Ce client est déjà dans la liste POS. Aucun doublon créé.',
                    'customer' => [
                        'id' => $existingAfterRace->id,
                        'name' => $existingAfterRace->name,
                        'email' => $existingAfterRace->email,
                        'phone' => $existingAfterRace->phone,
                        'sponsor_id' => $existingAfterRace->sponsor_id,
                    ],
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Ce numéro de téléphone est déjà utilisé.',
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage(),
            ], 500);
        }
    }

    // ============================================================
    // GESTION DES MEMBRES - AVEC CommissionDistributor
    // ============================================================

    /**
     * Afficher le formulaire de création d'un nouveau membre
     * (aussi accessible depuis le POS : vente package = adhésion)
     */
    public function memberCreate(Request $request)
    {
        $packages = Package::where('is_active', true)->orderBy('price')->get();
        $selectedPackageId = $request->integer('package_id') ?: (int) old('package_id');

        if ($selectedPackageId && ! $packages->contains('id', $selectedPackageId)) {
            $selectedPackageId = 0;
        }

        $activityEntry = null;
        $entryId = $request->integer('activity_entry') ?: (int) old('activity_entry_id');
        if ($entryId) {
            $activityEntry = ActivityEntry::query()
                ->with(['member:id,name,sponsor_id,phone,email', 'sheet:id,activity_date'])
                ->where('adhesion_done', false)
                ->find($entryId);
        }

        $posClient = null;
        $posClientId = $request->integer('pos_client') ?: (int) old('pos_client_id');
        if ($posClientId) {
            $posClient = User::query()
                ->where('user_type', 'client')
                ->with(['parrain:id,name,sponsor_id'])
                ->find($posClientId);
        }

        return view('cashier.members.create', compact(
            'packages',
            'selectedPackageId',
            'activityEntry',
            'posClient'
        ));
    }

    /**
     * Recherche d’invités du registre IT en attente d’adhésion.
     */
    public function searchActivityGuests(Request $request, ActivityRegisterService $register)
    {
        $guests = $register->searchPendingGuests((string) $request->query('q', ''));

        return response()->json(
            $guests->map(function (ActivityEntry $entry) {
                return [
                    'id' => $entry->id,
                    'name' => $entry->displayName(),
                    'nom' => $entry->participant_nom,
                    'postnom' => $entry->participant_postnom,
                    'prenom' => $entry->participant_prenom,
                    'phone' => $entry->participant_phone,
                    'email' => $entry->participant_email,
                    'birth_date' => $entry->participant_birth_date?->toDateString(),
                    'gender' => $entry->participant_gender,
                    'address' => $entry->participant_address,
                    'profession' => $entry->participant_profession,
                    'identity_number' => $entry->participant_identity_number,
                    'member_code' => $entry->member_code ?? $entry->member?->sponsor_id,
                    'member_name' => $entry->member?->name,
                    'activity_date' => $entry->sheet?->activity_date?->format('d/m/Y'),
                    'url' => route('cashier.members.create', ['activity_entry' => $entry->id]),
                ];
            })->values()
        );
    }

    /**
     * Recherche de clients POS (pas encore membres) pour préremplir l’adhésion.
     */
    public function searchPosClients(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $select = ['id', 'name', 'email', 'phone', 'address', 'sponsor_id', 'parrain_id'];
        foreach (['birth_date', 'gender', 'profession', 'identity_number'] as $optionalCol) {
            if (Schema::hasColumn('users', $optionalCol)) {
                $select[] = $optionalCol;
            }
        }

        $clients = User::query()
            ->where('user_type', 'client')
            ->where('is_active', true)
            ->where(function ($query) use ($q) {
                $query->where('name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('sponsor_id', 'like', "%{$q}%");
            })
            ->with(['parrain:id,name,sponsor_id'])
            ->orderBy('name')
            ->limit(10)
            ->get($select);

        return response()->json(
            $clients->map(function (User $client) {
                return [
                    'id' => $client->id,
                    'name' => $client->name,
                    'phone' => $client->phone,
                    'email' => $client->email,
                    'address' => $client->address,
                    'birth_date' => $client->birth_date?->toDateString(),
                    'gender' => $client->gender,
                    'profession' => $client->profession,
                    'identity_number' => $client->identity_number,
                    'client_code' => $client->sponsor_id,
                    'member_code' => $client->parrain?->sponsor_id,
                    'member_name' => $client->parrain?->name,
                    'url' => route('cashier.members.create', ['pos_client' => $client->id]),
                ];
            })->values()
        );
    }

    /**
     * Enregistrer un nouveau membre (par le caissier)
     * UTILISE UNIQUEMENT CommissionDistributor
     */
    public function memberStore(Request $request)
    {
        Log::info('=== MEMBER STORE START ===');
        Log::info('Données reçues:', $request->all());

        $posClientId = $request->filled('pos_client_id') ? (int) $request->input('pos_client_id') : null;

        $phone = trim((string) $request->input('phone', ''));
        $request->merge(['phone' => $phone !== '' ? $phone : null]);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'phone' => [
                'nullable',
                'string',
                'max:20',
                Rule::unique('users', 'phone')->ignore($posClientId),
            ],
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($posClientId),
            ],
            'sponsor_code' => 'required|string|exists:users,sponsor_id',
            'member_code' => [
                'required',
                'string',
                'regex:/^\d{6}$/',
                Rule::unique('users', 'sponsor_id')->ignore($posClientId),
            ],
            'package_id' => 'required|exists:packages,id',
            'sponsor_commission_payout' => 'nullable|in:cash,wallet',
            'birth_date' => 'nullable|date',
            'gender' => 'nullable|string|in:male,female',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'profession' => 'nullable|string|max:255',
            'identity_number' => 'nullable|string|max:100',
            'bank_name' => 'nullable|string|max:100',
            'account_number' => 'nullable|string|max:100',
            'account_holder' => 'nullable|string|max:255',
            'mobile_money' => 'nullable|string|max:50',
            'signature_name' => 'nullable|string|max:255',
            'signature_date' => 'nullable|date',
            'signature_location' => 'nullable|string|max:255',
            'activity_entry_id' => 'nullable|integer|exists:activity_entries,id',
            'pos_client_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('user_type', 'client')),
            ],
        ]);

        if ($validator->fails()) {
            Log::error('Validation échouée:', $validator->errors()->toArray());
            return redirect()->back()->withErrors($validator)->withInput();
        }

        try {
            DB::beginTransaction();
            Log::info('Transaction DB démarrée');

            // 1. Trouver le parrain
            $sponsor = User::where('sponsor_id', $request->sponsor_code)
                ->where('is_active', true)
                ->where('user_type', 'member')
                ->first();

            if (!$sponsor) {
                Log::error('Parrain non trouvé', ['sponsor_code' => $request->sponsor_code]);
                DB::rollBack();
                return redirect()->back()
                    ->with('error', 'Code parrain invalide ou inactif')
                    ->withInput();
            }

            $sponsorPayout = $request->input('sponsor_commission_payout', 'cash');
            if (! in_array($sponsorPayout, ['cash', 'wallet'], true)) {
                $sponsorPayout = 'cash';
            }
            if ($sponsorPayout === 'wallet' && ! $sponsor->isWalletEligible()) {
                DB::rollBack();

                return redirect()->back()
                    ->with('error', 'Ce parrain n’a pas de portefeuille. Versez la commission en espèces.')
                    ->withInput();
            }

            // 2. Récupérer le package
            $package = Package::find($request->package_id);
            if (!$package) {
                Log::error('Package non trouvé', ['package_id' => $request->package_id]);
                DB::rollBack();
                return redirect()->back()
                    ->with('error', 'Package invalide')
                    ->withInput();
            }

            Log::info('Package sélectionné', [
                'id' => $package->id,
                'name' => $package->name,
                'pv_value' => $package->pv_value ?? 0,
                'price' => $package->price ?? 0,
            ]);

            $existingClient = null;
            if ($posClientId) {
                $existingClient = User::query()
                    ->where('id', $posClientId)
                    ->where('user_type', 'client')
                    ->lockForUpdate()
                    ->first();

                if (! $existingClient) {
                    DB::rollBack();
                    return redirect()->back()
                        ->with('error', 'Client POS introuvable ou déjà membre.')
                        ->withInput();
                }
            }

            // 3. Générer un email si non fourni
            $email = $request->email;
            if (!$email) {
                $nameParts = explode(' ', trim($request->name));
                $localPart = '';
                foreach ($nameParts as $part) {
                    $localPart .= preg_replace('/[^a-z0-9]/', '', strtolower($part));
                }
                if ($localPart === '') {
                    $localPart = 'user';
                }
                $email = $localPart.'@salanggroup.com';

                $counter = 1;
                while (
                    User::where('email', $email)
                        ->when($existingClient, fn ($q) => $q->where('id', '!=', $existingClient->id))
                        ->exists()
                ) {
                    $email = $localPart.$counter.'@salanggroup.com';
                    $counter++;
                }
            }

            $password = Str::password(12);
            $pvValue = $package->pv_value ?? 0;
            $bvValue = $package->bv_value ?? ($pvValue * 0.8);

            // 4. Déterminer le grade
            $rank = Rank::where('min_pv', '<=', $pvValue)
                ->where('is_active', true)
                ->orderBy('min_pv', 'desc')
                ->first();

            if ($rank) {
                $rankId = $rank->id;
                $rankName = $rank->name;
                $rankLevel = $rank->level;
            } else {
                $rankId = 1;
                $rankName = 'Distributeur';
                $rankLevel = 1;
            }

            $memberPayload = [
                'name' => $request->name,
                'email' => $email,
                'phone' => $request->filled('phone') ? $request->phone : null,
                'password' => Hash::make($password),
                'sponsor_id' => $request->member_code,
                'parrain_id' => $sponsor->id,
                'is_active' => true,
                'user_type' => 'member',
                'kyc_status' => 'pending',
                'package_id' => $package->id,
                'rank' => $rankName,
                'rank_id' => $rankId,
                'rank_level' => $rankLevel,
                'pv_balance' => $pvValue,
                'bv_balance' => $bvValue,
                'monthly_pv' => $pvValue,
                'monthly_bv' => $bvValue,
                'team_pv' => 0,
                'team_bv' => 0,
                'total_team' => 0,
                'total_sponsors' => 0,
                'address' => $request->address,
                'city' => $request->city ?? 'Goma',
                'country' => $request->country ?? 'RDC',
                'birth_date' => $request->birth_date,
                'gender' => $request->gender,
                'profession' => $request->profession,
                'identity_number' => $request->identity_number,
                'bank_name' => $request->bank_name,
                'account_number' => $request->account_number,
                'account_holder' => $request->account_holder,
                'mobile_money' => $request->mobile_money,
                'signature_name' => $request->signature_name,
                'signature_date' => $request->signature_date,
                'signature_location' => $request->signature_location,
                'registered_by' => auth()->id(),
                'registered_at' => now(),
                'metadata' => [
                    'package_name' => $package->name,
                    'package_pv' => $pvValue,
                    'rank_name' => $rankName,
                    'rank_level' => $rankLevel,
                    'sponsor_name' => $sponsor->name,
                    'sponsor_code' => $sponsor->sponsor_id,
                    'cashier_id' => auth()->id(),
                    'cashier_name' => auth()->user()->name,
                    'upgraded_from_pos_client' => (bool) $existingClient,
                    'previous_client_code' => $existingClient?->sponsor_id,
                ],
            ];

            // Colonnes absentes selon l’environnement (ex. SQLite tests sans profil étendu).
            $userColumns = array_flip(Schema::getColumnListing('users'));
            $memberPayload = array_filter(
                $memberPayload,
                static fn ($value, $key) => isset($userColumns[$key]),
                ARRAY_FILTER_USE_BOTH
            );

            // 5. CRÉER LE MEMBRE (ou promouvoir un client POS existant)
            if ($existingClient) {
                Log::info('Promotion client POS → membre', [
                    'client_id' => $existingClient->id,
                    'old_code' => $existingClient->sponsor_id,
                ]);
                $existingClient->fill($memberPayload);
                $existingClient->save();
                $member = $existingClient->fresh();

                if (! $member->wallet) {
                    Wallet::create([
                        'user_id' => $member->id,
                        'balance' => 0,
                        'pending_balance' => 0,
                        'currency' => 'USD',
                        'is_active' => true,
                    ]);
                }
            } else {
                Log::info('Tentative de création du membre...');
                $member = User::create($memberPayload);
            }
            
            Log::info('Membre créé avec succès!', [
                'id' => $member->id,
                'name' => $member->name,
                'sponsor_id' => $member->sponsor_id,
                'rank' => $member->rank,
                'upgraded_from_client' => (bool) $existingClient,
            ]);

            // Lier explicitement la fiche invité du registre IT (si fournie)
            if ($request->filled('activity_entry_id')) {
                try {
                    $forcedEntry = ActivityEntry::query()
                        ->where('adhesion_done', false)
                        ->find($request->integer('activity_entry_id'));

                    if ($forcedEntry) {
                        app(ActivityRegisterService::class)->markAdhesion($member, now(), $forcedEntry);
                    }
                } catch (\Throwable $e) {
                    Log::warning('Lien registre activité échoué', [
                        'member_id' => $member->id,
                        'activity_entry_id' => $request->integer('activity_entry_id'),
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // 6. Assigner le rôle
            try {
                $member->assignRole('member');
            } catch (\Exception $e) {
                Log::error('Erreur assignation rôle: ' . $e->getMessage());
            }

            try {
                $level = ($sponsor->genealogy?->level ?? 0) + 1;
                Genealogy::updateOrCreate(
                    ['user_id' => $member->id],
                    [
                        'sponsor_id' => $sponsor->id,
                        'parent_id' => $sponsor->id,
                        'level' => $level,
                        'position' => $this->getPosition($sponsor),
                        'left_count' => 0,
                        'right_count' => 0,
                        'total_children' => 0,
                    ]
                );
            } catch (\Exception $e) {
                Log::error('Erreur création généalogie: '.$e->getMessage());
            }

            $sponsor->increment('total_sponsors');
            $sponsor->increment('total_team');
            $sponsor->save();

            // ============================================================
            // Commande POS + commission parrain (CommissionDistributor)
            // ============================================================
            try {
                Log::info('🔄 Appel de CommissionDistributor pour adhésion...');

                // Créer une période de commission
                $period = CommissionPeriod::firstOrCreate(
                    ['period' => MlmPeriod::current()],
                    [
                        'start_date' => now()->startOfMonth(),
                        'end_date' => now()->endOfMonth(),
                        'status' => 'pending',
                    ]
                );

                $orderNumber = 'POS-'.date('Ymd').'-'.strtoupper(Str::random(6));

                $order = Order::create([
                    'user_id' => $member->id,
                    'cashier_id' => auth()->id(),
                    'created_by' => auth()->id(),
                    'order_number' => $orderNumber,
                    'subtotal' => $package->price ?? 0,
                    'tax' => 0,
                    'shipping' => 0,
                    'discount' => 0,
                    'total' => $package->price ?? 0,
                    'total_pv' => $pvValue,
                    'status' => 'completed',
                    'payment_status' => 'completed',
                    'payment_method' => 'cash',
                    'paid_at' => now(),
                    'source' => 'membership',
                    'metadata' => [
                        'cashier_id' => auth()->id(),
                        'cashier_name' => auth()->user()->name,
                        'sponsor_id' => $sponsor->id,
                        'is_membership' => true,
                        'cashier_registration' => true,
                        'member_code' => $request->member_code,
                        'pos_sale' => false,
                        'sponsor_commission_payout' => $sponsorPayout,
                    ],
                ]);

                // CRÉER L'ITEM DE LA COMMANDE
                OrderItem::create([
                    'order_id' => $order->id,
                    'package_id' => $package->id,
                    'name' => $package->name,
                    'sku' => 'PKG-' . $package->slug,
                    'quantity' => 1,
                    'price' => $package->price ?? 0,
                    'total' => $package->price ?? 0,
                    'pv_value' => $pvValue,
                    'bv_value' => $bvValue,
                    'options' => json_encode([
                        'package_id' => $package->id,
                        'package_name' => $package->name,
                        'membership_type' => 'cashier_registration',
                    ]),
                ]);

                // ============================================================
                // APPEL À CommissionDistributor
                // ============================================================
                $commissionDistributor = app(\App\Services\MLM\CommissionDistributor::class);
                // PV déjà crédités sur le profil membre à la création — sponsor bonus uniquement
                $commissions = $commissionDistributor->distributeCommissions(
                    $member,
                    $package,
                    $order->id,
                    $period,
                    true
                );

                $totalAmount = collect($commissions)->sum('amount');

                Log::info('✅ Commissions calculées par CommissionDistributor', [
                    'user_id' => $member->id,
                    'member_name' => $member->name,
                    'package_id' => $package->id,
                    'package_name' => $package->name,
                    'commissions_count' => count($commissions),
                    'total_amount' => $totalAmount,
                    'commission_types' => collect($commissions)->pluck('type')->unique()->toArray(),
                ]);

            } catch (\Exception $e) {
                Log::error('❌ Erreur CommissionDistributor: ' . $e->getMessage(), [
                    'trace' => $e->getTraceAsString(),
                ]);
            }

            DB::commit();
            Log::info('✅ Transaction DB validée avec succès!');

            $emailSent = false;
            // Mail d’accueil + identifiants uniquement si un e-mail a été renseigné (ex. Gmail)
            if ($request->filled('email') && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                try {
                    $member->notify(new CashierMemberRegisteredNotification(
                        $password,
                        (string) $request->member_code,
                        $sponsor->name,
                        $package->name,
                    ));
                    $emailSent = true;
                } catch (\Throwable $e) {
                    Log::error('Envoi mail adhésion caissier échoué', [
                        'member_id' => $member->id,
                        'email' => $email,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $successMessage = $emailSent
                ? 'Membre enregistré avec succès ! Un e-mail avec les identifiants a été envoyé à '.$email.'.'
                : 'Membre enregistré avec succès !';

            return redirect()->route('cashier.members.show', $member->id)
                ->with('success', $successMessage)
                ->with('password', $password)
                ->with('email', $email)
                ->with('member_code', $request->member_code)
                ->with('package_name', $package->name)
                ->with('rank_name', $rankName)
                ->with('pv_value', $pvValue)
                ->with('email_sent', $emailSent);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('❌ ERREUR CRITIQUE: ' . $e->getMessage());
            Log::error('Trace:', $e->getTrace());
            
            return redirect()->back()
                ->with('error', 'Erreur: ' . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Crée une commission cash_pos payée et crédite le portefeuille du parrain.
     */
    /**
     * Parrain POS = membre actif hors staff (pas client CLT…, pas caissier/admin).
     */
    protected function resolvePosSponsor(?string $code): ?User
    {
        if (! filled($code)) {
            return null;
        }

        $staffRoles = AdminCashierController::STAFF_ROLES;

        return User::query()
            ->where('sponsor_id', $code)
            ->where('is_active', true)
            ->where('user_type', 'member')
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', $staffRoles))
            ->first();
    }

    /**
     * Cash POS : uniquement si le tarif effectivement facturé est « normal »
     * (member_price réel → désactivé ; member sans member_price → normal).
     *
     * @param  array<int, array<string, mixed>>|null  $cart
     */
    protected function validatedCashPosAmount(Request $request, ?array $cart = null): float
    {
        $tier = $this->resolvePosPriceTier(
            $request->input('price_tier') ?: session('pos_price_tier')
        );
        $bounds = $this->cashPosCommissionBounds($tier, $cart);

        if (! $bounds['enabled']) {
            return 0.0;
        }

        $amount = (float) ($request->input('commission_amount') ?? 0);

        if ($amount <= 0) {
            return 0.0;
        }

        if ($amount < $bounds['min'] || $amount > $bounds['max']) {
            throw ValidationException::withMessages([
                'commission_amount' => 'Cash POS (tarif normal) : entre $'
                    .number_format($bounds['min'], 0)
                    .' et $'
                    .number_format($bounds['max'], 0)
                    .' (ou 0 si aucune).',
            ]);
        }

        return $amount;
    }

    /**
     * Empreinte panier pour la garde anti double-clic (même panier ≠ autre vente).
     */
    protected function posCartFingerprint(array $cart): string
    {
        $normalized = collect($cart)
            ->map(fn ($item) => [
                'id' => $item['id'] ?? null,
                'type' => $item['type'] ?? 'product',
                'qty' => (int) ($item['quantity'] ?? 1),
                'price' => round((float) ($item['price'] ?? 0), 2),
                'portion' => $item['portion'] ?? null,
            ])
            ->sortBy(fn ($item) => ($item['type'] ?? '').'-'.($item['id'] ?? ''))
            ->values()
            ->all();

        return hash('sha256', json_encode($normalized));
    }

    /**
     * Miroir pharmacie d'une vente POS (Order conservé pour MLM/PV/commissions).
     *
     * @param  list<array{product_id:int,quantity:int,unit_price:float|int|string,unit_cost?:float|int|string|null}>  $productLines
     */
    protected function recordPharmacySaleForPosOrder(
        Order $order,
        array $productLines,
        string $paymentMethod,
        Request $request,
        ?string $fallbackCustomerName = null
    ): void {
        if ($productLines === []) {
            return;
        }

        $customerName = trim((string) $request->input(
            'pharmacy_customer_name',
            $fallbackCustomerName ?: 'Client comptoir'
        ));
        if ($customerName === '') {
            $customerName = 'Client comptoir';
        }

        $sale = $this->pharmacyOps->recordPosSale($order, $productLines, [
            'payment_method' => $paymentMethod,
            'patient_tender' => $request->input('patient_tender'),
            'patient_id' => $request->input('pharmacy_patient_id'),
            'insurer_id' => $request->input('pharmacy_insurer_id'),
            'customer_name' => $customerName,
            'notes' => 'POS '.$order->order_number,
        ], auth()->user());

        if ($sale) {
            $metadata = is_array($order->metadata) ? $order->metadata : [];
            $metadata['pharmacy_sale_id'] = $sale->id;
            $metadata['pharmacy_ticket'] = $sale->ticket_number;
            $order->update(['metadata' => $metadata]);
        }
    }

    /**
     * Décrémente le stock de façon atomique ; refuse si insuffisant + journal.
     * Portion ½ → 0.5 unité.
     */
    protected function decrementProductStock(
        int $productId,
        int|float $quantity,
        ?string $productName = null,
        ?Order $order = null,
        ?string $portion = null
    ): void {
        $this->stockService->consumeForSale($productId, $quantity, $order, $productName, $portion);
    }

    protected function restoreOrderStock(Order $order): void
    {
        $this->stockService->restoreForCancelledOrder($order);
    }

    /**
     * Annule les commissions cash_pos payées et reverse le crédit wallet (strict).
     */
    protected function reverseOrderCashPosCommissions(Order $order): void
    {
        $commissions = Commission::query()
            ->where('order_id', $order->id)
            ->where('type', 'cash_pos')
            ->where('status', 'paid')
            ->lockForUpdate()
            ->get();

        foreach ($commissions as $commission) {
            $amount = round((float) $commission->amount, 2);
            if ($amount > 0) {
                $this->reverseCashPosFunds($order, $commission, $amount);
            }

            $payload = [
                'status' => 'cancelled',
                'notes' => trim(($commission->notes ?? '').' | Annulée avec la commande'),
            ];
            if (Schema::hasColumn('commissions', 'cancelled_at')) {
                $payload['cancelled_at'] = now();
            }
            if (Schema::hasColumn('commissions', 'cancelled_by')) {
                $payload['cancelled_by'] = auth()->id();
            }
            $commission->update($payload);
        }

        $bulk = ['status' => 'cancelled'];
        if (Schema::hasColumn('commissions', 'cancelled_at')) {
            $bulk['cancelled_at'] = now();
        }
        if (Schema::hasColumn('commissions', 'cancelled_by')) {
            $bulk['cancelled_by'] = auth()->id();
        }

        Commission::query()
            ->where('order_id', $order->id)
            ->whereIn('type', ['pos_transaction', 'purchase', 'new_client'])
            ->where('status', '!=', 'cancelled')
            ->update($bulk);
    }

    /**
     * Débite le wallet, ou annule un retrait guichet cash_pos déjà remis.
     */
    protected function reverseCashPosFunds(Order $order, Commission $commission, float $amount): void
    {
        $wallet = Wallet::query()->where('user_id', $commission->user_id)->lockForUpdate()->first();
        if ($wallet && (float) $wallet->balance + 0.00001 >= $amount) {
            $wallet->debit($amount, 'Annulation commission CASH POS #'.$order->order_number);

            return;
        }

        $withdrawal = Withdrawal::query()
            ->where('user_id', $commission->user_id)
            ->where('method', 'guichet')
            ->where('status', 'completed')
            ->where(function ($q) use ($commission, $order) {
                $q->where('notes', 'like', '%[commission_id='.$commission->id.']%')
                    ->orWhere('notes', 'like', '%Commande #'.($order->order_number ?? '').'%');
            })
            ->lockForUpdate()
            ->first();

        if ($withdrawal) {
            $withdrawal->update([
                'status' => 'cancelled',
                'notes' => trim(($withdrawal->notes ?? '').' | Annulé avec commande #'.$order->order_number),
            ]);

            if ($wallet) {
                $wallet->total_withdrawn = max(0, (float) $wallet->total_withdrawn - $amount);
                $wallet->save();
            }

            return;
        }

        throw new \RuntimeException(
            'Impossible de réverser le cash POS $'.number_format($amount, 2)
            .' (solde wallet insuffisant et aucun retrait guichet lié).'
        );
    }

    /**
     * Effets métier d'une annulation POS approuvée (stock, PV, commissions, pharmacie).
     * Strict : toute erreur doit faire échouer la transaction appelante.
     */
    public function applyPosOrderCancellationEffects(Order $order): void
    {
        $this->restoreOrderStock($order);
        $this->reverseOrderCashPosCommissions($order);

        $pvOk = $this->pvService->reversePvFromSale($order);
        if ($pvOk !== true) {
            throw new \RuntimeException(
                'Échec de la réversion PV : annulation annulée pour éviter un état partiel.'
            );
        }

        $this->pharmacyOps->cancelSaleForOrder($order, auth()->user());
        $this->reopenConsultationLinesForCancelledOrder($order);
    }

    /**
     * Remet les lignes / services consultation à « À payer » après annulation.
     */
    protected function reopenConsultationLinesForCancelledOrder(Order $order): void
    {
        $consultationId = (int) ($order->consultation_id
            ?? (is_array($order->metadata) ? ($order->metadata['consultation_id'] ?? 0) : 0));

        if ($consultationId < 1) {
            return;
        }

        $consultation = Consultation::query()->find($consultationId);
        if (! $consultation) {
            return;
        }

        ConsultationSaleService::reopenLinesForCancelledOrder($consultation, (int) $order->id);
    }

    /**
     * Ne fixe le parrain client que s'il n'en a pas encore (la vente courante
     * utilise toujours le sponsor saisi via metadata / PV / cash_pos).
     */
    protected function syncClientParrainIfMissing(User $client, User $sponsor): void
    {
        if (! $client->parrain_id) {
            $client->parrain_id = $sponsor->id;
        }
    }

    protected function normalizeClientName(string $name): string
    {
        $name = Str::lower(trim($name));

        return preg_replace('/\s+/u', ' ', $name) ?? '';
    }

    protected function findMemberByPhone(string $phone): ?User
    {
        $phone = trim($phone);
        if ($phone === '') {
            return null;
        }

        $exact = User::query()
            ->where('user_type', 'member')
            ->where('phone', $phone)
            ->first(['id', 'name', 'sponsor_id', 'phone']);

        if ($exact) {
            return $exact;
        }

        $digits = LoginIdentifier::digitsOnly($phone);
        if (strlen($digits) < 8) {
            return null;
        }

        $tail = substr($digits, -3);
        $candidates = User::query()
            ->where('user_type', 'member')
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->where('phone', 'like', '%'.$tail.'%')
            ->limit(50)
            ->get(['id', 'name', 'sponsor_id', 'phone']);

        return $candidates->first(function (User $user) use ($digits) {
            $phoneDigits = LoginIdentifier::digitsOnly((string) $user->phone);

            return $phoneDigits !== ''
                && ($phoneDigits === $digits
                    || str_ends_with($phoneDigits, $digits)
                    || str_ends_with($digits, $phoneDigits));
        });
    }

    protected function findPosClientByPhone(string $phone): ?User
    {
        $phone = trim($phone);
        if ($phone === '') {
            return null;
        }

        $digits = LoginIdentifier::digitsOnly($phone);

        if ($digits !== '' && Schema::hasColumn('users', 'phone_normalized')) {
            $byNormalized = User::query()
                ->where('user_type', 'client')
                ->where('phone_normalized', $digits)
                ->orderBy('id')
                ->first();

            if ($byNormalized) {
                return $byNormalized;
            }
        }

        $exact = User::query()
            ->where('user_type', 'client')
            ->where('phone', $phone)
            ->orderBy('id')
            ->first();

        if ($exact) {
            return $exact;
        }

        if (strlen($digits) < 8) {
            return null;
        }

        $tail = substr($digits, -3);
        $candidates = User::query()
            ->where('user_type', 'client')
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->where('phone', 'like', '%'.$tail.'%')
            ->orderBy('id')
            ->limit(50)
            ->get();

        $matches = $candidates->filter(function (User $user) use ($digits) {
            $phoneDigits = LoginIdentifier::digitsOnly((string) $user->phone);

            return $phoneDigits !== ''
                && ($phoneDigits === $digits
                    || str_ends_with($phoneDigits, $digits)
                    || str_ends_with($digits, $phoneDigits));
        });

        $exactDigits = $matches->first(
            fn (User $user) => LoginIdentifier::digitsOnly((string) $user->phone) === $digits
        );

        return $exactDigits ?? $matches->first();
    }

    protected function findPosClientByName(string $name): ?User
    {
        $normalized = $this->normalizeClientName($name);
        if ($normalized === '') {
            return null;
        }

        $tokens = preg_split('/\s+/u', $normalized) ?: [];
        $firstToken = $tokens[0] ?? '';
        if (strlen($firstToken) < 2) {
            return null;
        }

        $candidates = User::query()
            ->where('user_type', 'client')
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->whereRaw('LOWER(name) LIKE ?', [$firstToken.'%'])
            ->orderBy('id')
            ->limit(100)
            ->get();

        return $candidates->first(
            fn (User $user) => $this->normalizeClientName((string) $user->name) === $normalized
        );
    }

    /**
     * Client POS déjà en liste : ID → téléphone normalisé.
     * Le nom seul ne fusionne plus (homonymes = fiches distinctes).
     */
    protected function findExistingPosClient(?int $customerId, ?string $phone, ?string $name = null): ?User
    {
        if ($customerId) {
            $byId = User::query()
                ->where('user_type', 'client')
                ->where('id', $customerId)
                ->first();

            if ($byId) {
                return $byId;
            }
        }

        if (filled($phone)) {
            return $this->findPosClientByPhone($phone);
        }

        return null;
    }

    /**
     * Réutilise un client POS existant ; ne crée que s'il est vraiment nouveau.
     *
     * @param  array{email?: ?string, address?: ?string, city?: ?string, country?: ?string}  $extra
     */
    protected function resolvePosClientForSale(
        User $sponsor,
        ?int $customerId,
        ?string $name,
        ?string $phone,
        array $extra = []
    ): User {
        $client = $this->findExistingPosClient($customerId, $phone, $name);

        if ($client) {
            $this->syncClientParrainIfMissing($client, $sponsor);

            if (filled($phone)) {
                $phoneDigits = LoginIdentifier::digitsOnly($phone);
                $currentDigits = LoginIdentifier::digitsOnly((string) $client->phone);
                if ($phoneDigits !== '' && $phoneDigits !== $currentDigits) {
                    $phoneTakenByClient = $this->findPosClientByPhone($phone);
                    $phoneTakenByMember = $this->findMemberByPhone($phone);
                    if ((! $phoneTakenByClient || $phoneTakenByClient->id === $client->id) && ! $phoneTakenByMember) {
                        $client->phone = $phone;
                    }
                }
            }

            if (filled($name) && $this->normalizeClientName($name) !== $this->normalizeClientName((string) $client->name)) {
                // Conserver le nom déjà enregistré pour éviter de « renommer » un client existant.
            }

            foreach (['address', 'city', 'country'] as $field) {
                if (filled($extra[$field] ?? null)) {
                    $client->{$field} = $extra[$field];
                }
            }

            $client->save();

            Log::info('Client POS réutilisé (pas de doublon)', [
                'client_id' => $client->id,
                'parrain_id' => $client->parrain_id,
            ]);

            return $client;
        }

        $clientName = trim((string) $name);
        $clientPhone = filled($phone) ? trim((string) $phone) : null;

        if ($clientName === '') {
            throw ValidationException::withMessages([
                'name' => 'Le nom du client est obligatoire.',
            ]);
        }

        try {
            $client = User::create([
                'name' => $clientName,
                'email' => filled($extra['email'] ?? null)
                    ? $extra['email']
                    : $this->makeClientPlaceholderEmail((string) ($clientPhone ?? '')),
                'phone' => $clientPhone,
                'password' => bcrypt(Str::random(12)),
                'sponsor_id' => 'CLT'.strtoupper(Str::random(6)),
                'parrain_id' => $sponsor->id,
                'is_active' => true,
                'user_type' => 'client',
                'kyc_status' => 'not_submitted',
                'pv_balance' => 0,
                'bv_balance' => 0,
                'monthly_pv' => 0,
                'monthly_bv' => 0,
                'team_pv' => 0,
                'team_bv' => 0,
                'total_team' => 0,
                'address' => $extra['address'] ?? null,
                'city' => $extra['city'] ?? null,
                'country' => $extra['country'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            $raced = filled($clientPhone) ? $this->findPosClientByPhone($clientPhone) : null;
            if ($raced) {
                $this->syncClientParrainIfMissing($raced, $sponsor);
                $raced->save();

                Log::info('Client POS réutilisé après course d\'insertion', [
                    'client_id' => $raced->id,
                    'parrain_id' => $raced->parrain_id,
                ]);

                return $raced;
            }

            throw ValidationException::withMessages([
                'phone' => 'Ce numéro de téléphone est déjà utilisé.',
            ]);
        }

        Wallet::create([
            'user_id' => $client->id,
            'balance' => 0,
            'pending_balance' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        Log::info('Nouveau client POS créé', [
            'client_id' => $client->id,
            'parrain_id' => $sponsor->id,
        ]);

        return $client;
    }

    /**
     * Email technique unique pour un client POS sans adresse fournie.
     */
    protected function makeClientPlaceholderEmail(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: 'client';
        $email = $digits.'@client.pos.local';

        if (! User::query()->where('email', $email)->exists()) {
            return $email;
        }

        do {
            $email = $digits.'+'.Str::lower(Str::random(6)).'@client.pos.local';
        } while (User::query()->where('email', $email)->exists());

        return $email;
    }

    /**
     * Cash POS : toujours status=paid + crédit portefeuille.
     * Le parrain retire ensuite lui-même (guichet ou OPT) — jamais de remise auto à la vente.
     */
    private function createPaidCashPosCommission(
        User $sponsor,
        User $client,
        Order $order,
        string $orderNumber,
        float $commissionAmount,
        string $notes
    ): Commission {
        $periodValue = MlmPeriod::current();
        $period = CommissionPeriod::findOrCreateForValue($periodValue);

        $commission = Commission::create([
            'user_id' => $sponsor->id,
            'from_user_id' => $client->id,
            'commission_period_id' => $period->id,
            'period' => $periodValue,
            'type' => 'cash_pos',
            'source' => 'pos',
            'amount' => $commissionAmount,
            'percentage' => 0,
            'description' => "Commission CASH POS - Commande #{$orderNumber}",
            'notes' => $notes,
            'order_id' => $order->id,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $wallet = Wallet::creditCommissionToUser(
            (int) $sponsor->id,
            (float) $commissionAmount,
            $commission->description,
            ['commission_id' => $commission->id, 'type' => 'cash_pos']
        );

        if ($wallet === null) {
            Log::info('Commission cash_pos enregistrée sans crédit wallet (bénéficiaire non éligible)', [
                'sponsor_id' => $sponsor->id,
                'commission_id' => $commission->id,
                'amount' => $commissionAmount,
            ]);
        } else {
            try {
                $sponsor->notifyNow(new CommissionPaidNotification(
                    (float) $commissionAmount,
                    'cash_pos',
                    (int) $commission->id
                ));
            } catch (\Throwable $e) {
                Log::warning('Notification cash_pos créditée échouée', [
                    'sponsor_id' => $sponsor->id,
                    'commission_id' => $commission->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $commission;
    }

    /**
     * Déterminer la position dans l'arbre généalogique
     */
    private function getPosition($sponsor): string
    {
        $leftCount = User::where('parrain_id', $sponsor->id)
            ->where('position', 'left')
            ->count();
            
        $rightCount = User::where('parrain_id', $sponsor->id)
            ->where('position', 'right')
            ->count();

        if ($leftCount <= $rightCount) {
            return 'left';
        }
        return 'right';
    }

 /**
 * Historique des ventes POS et ADHÉSIONS
 */
public function history(Request $request)
{
    $with = [
        'user.parrain:id,name,sponsor_id,user_type,team_pv',
        'cashier:id,name',
        'items',
        'commissions' => fn ($q) => $q->whereIn('type', ['sponsor', 'cash_pos']),
    ];
    if (Schema::hasTable('pharmacy_sales')) {
        $with[] = 'pharmacySale.patient';
    }
    if (Schema::hasTable('consultations')) {
        $with[] = 'consultation';
    }

    $applyFilters = function ($query) use ($request) {
        $query->where('status', 'completed');
        $this->restrictToCurrentCashierSales($query);

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'LIKE', "%{$search}%")
                    ->orWhereHas('user', function ($sub) use ($search) {
                        $sub->where('name', 'LIKE', "%{$search}%")
                            ->orWhere('phone', 'LIKE', "%{$search}%");
                    });
            });
        }

        return $query;
    };

    $productQuery = Order::with($with)->productSales()->orderBy('created_at', 'desc');
    $applyFilters($productQuery);
    $productOrders = $productQuery->paginate(20, ['*'], 'page')->withQueryString();

    $membershipQuery = Order::with([
        'user.parrain:id,name,sponsor_id,user_type,team_pv',
        'cashier:id,name',
        'items',
        'commissions' => fn ($q) => $q->whereIn('type', ['sponsor', 'cash_pos']),
    ])->membershipOrders()->orderBy('created_at', 'desc');
    $applyFilters($membershipQuery);
    $membershipOrders = $membershipQuery->paginate(20, ['*'], 'membership_page')->withQueryString();

    $orders = $productOrders;

    $sponsorIds = $productOrders->getCollection()
        ->concat($membershipOrders->getCollection())
        ->map(fn ($order) => data_get($order->metadata, 'sponsor_id'))
        ->filter()
        ->unique()
        ->values();
    $sponsorsById = $sponsorIds->isEmpty()
        ? collect()
        : User::query()
            ->whereIn('id', $sponsorIds)
            ->get(['id', 'name', 'sponsor_id', 'user_type', 'team_pv'])
            ->keyBy('id');

    $allOrdersQuery = Order::with([
        'items',
        'commissions' => fn ($q) => $q->whereIn('type', ['sponsor', 'cash_pos']),
    ])->where(function ($query) {
        $query->where(fn ($product) => $product->productSales())
            ->orWhere(fn ($membership) => $membership->membershipOrders());
    });
    $applyFilters($allOrdersQuery);

    $allOrders = $allOrdersQuery->get();
    $totalPvAll = 0;
    foreach ($allOrders as $order) {
        $totalPvAll += $order->items->sum(function ($item) {
            return ($item->pv_value ?? 0) * $item->quantity;
        });
    }

    $commissionTotals = $this->summarizePaidSaleCommissions($allOrders);

    $stats = [
        'total_orders' => $allOrders->count(),
        'total_sales' => $allOrders->sum('total'),
        'total_cash' => $allOrders->where('payment_method', 'cash')->sum('total'),
        'total_pv' => $totalPvAll,
        'total_commissions' => $commissionTotals['total'],
        'total_commissions_cash' => $commissionTotals['cash'],
        'total_commissions_wallet' => $commissionTotals['wallet'],
        'product_count' => $productOrders->total(),
        'membership_count' => $membershipOrders->total(),
    ];

    return view('cashier.history', compact(
        'orders',
        'productOrders',
        'membershipOrders',
        'stats',
        'sponsorsById'
    ));
}

    /**
     * Rapport PDF de l'historique des ventes POS (filtres de la page historique).
     */
    public function historyExportPdf(Request $request)
    {
        try {
            if (! $request->boolean('pdf')) {
                $query = collect($request->except(['pdf', 'download', 't']))->filter(fn ($v) => $v !== null && $v !== '')->all();

                return view('partials.pdf.preview-shell', $this->pdfPreviewShellData(
                    'Rapport Historique des Ventes POS',
                    route('cashier.history', $query),
                    $request->url(),
                    $query
                ));
            }

            $this->preparePdfExport(300, '512M');

            $with = [
                'user:id,name,phone,sponsor_id,user_type,parrain_id',
                'user.parrain:id,name,sponsor_id',
                'items.product:id,name',
                'items.package:id,name',
                'commissions' => function ($q) {
                    $q->whereIn('type', ['sponsor', 'cash_pos']);
                },
            ];
            if (Schema::hasTable('pharmacy_sales')) {
                $with[] = 'pharmacySale.patient';
            }
            if (Schema::hasTable('consultations')) {
                $with[] = 'consultation';
            }

            $applyFilters = function ($query) use ($request) {
                $query->where('status', 'completed');
                $this->restrictToCurrentCashierSales($query);

                if ($request->filled('date_from')) {
                    $query->whereDate('created_at', '>=', $request->date_from);
                }

                if ($request->filled('date_to')) {
                    $query->whereDate('created_at', '<=', $request->date_to);
                }

                if ($request->filled('search')) {
                    $search = $request->search;
                    $query->where(function ($q) use ($search) {
                        $q->where('order_number', 'LIKE', "%{$search}%")
                            ->orWhereHas('user', function ($sub) use ($search) {
                                $sub->where('name', 'LIKE', "%{$search}%")
                                    ->orWhere('phone', 'LIKE', "%{$search}%");
                            });
                    });
                }

                return $query;
            };

            $productQuery = Order::with($with)->productSales()->orderBy('created_at', 'desc');
            $applyFilters($productQuery);
            $productOrders = $productQuery->limit(3000)->get();

            $membershipQuery = Order::with($with)->membershipOrders()->orderBy('created_at', 'desc');
            $applyFilters($membershipQuery);
            $membershipOrders = $membershipQuery->limit(3000)->get();

            $orders = $productOrders->concat($membershipOrders);

            $sponsorIds = $orders
                ->map(fn ($order) => $order->metadata['sponsor_id'] ?? null)
                ->filter()
                ->unique()
                ->values()
                ->all();

            $sponsors = $sponsorIds
                ? User::whereIn('id', $sponsorIds)->get(['id', 'name', 'sponsor_id'])->keyBy('id')
                : collect();

            $mapRow = function (Order $order) use ($sponsors) {
                $isMembership = ($order->source ?? '') === 'membership'
                    || ! empty($order->metadata['is_membership']);

                $party = $isMembership
                    ? $order->cashierAdhesionMember()
                    : $order->cashierSaleMember($sponsors);
                $parrain = $isMembership
                    ? $order->cashierAdhesionParrain($sponsors)
                    : null;

                $sponsorAmount = (float) $order->commissions->where('type', 'sponsor')->sum('amount');
                $cashAmount = (float) $order->commissions->where('type', 'cash_pos')->sum('amount');
                $commission = $sponsorAmount + $cashAmount;

                $commissionParts = [];
                if ($sponsorAmount > 0) {
                    $commissionParts[] = 'Sponsor $'.number_format($sponsorAmount, 2);
                }
                if ($cashAmount > 0) {
                    $commissionParts[] = 'CASH $'.number_format($cashAmount, 2);
                }

                $price = (float) ($order->subtotal ?? 0);
                $pv = (float) $order->items->sum(function ($item) {
                    return ($item->pv_value ?? 0) * $item->quantity;
                });

                return [
                    'date' => $order->created_at->format('d/m/Y H:i'),
                    'order_number' => $order->order_number,
                    'patient_name' => $isMembership ? null : $order->cashierPatientName(),
                    'member_label' => Order::cashierPartyLabel($party),
                    'parrain_label' => Order::cashierPartyLabel($parrain),
                    'price' => $price,
                    'commission' => $commission,
                    'commission_detail' => implode(' · ', $commissionParts),
                    'paid' => $price,
                    'pv' => $pv,
                ];
            };

            $productRows = $productOrders->map($mapRow);
            $membershipRows = $membershipOrders->map($mapRow);
            $rows = $productRows->concat($membershipRows);

            $totals = [
                'price' => (float) $rows->sum('price'),
                'commission' => (float) $rows->sum('commission'),
                'paid' => (float) $rows->sum('paid'),
                'pv' => (float) $rows->sum('pv'),
            ];

            $periodLabel = 'Toutes les périodes';
            if ($request->filled('date_from') && $request->filled('date_to')) {
                $periodLabel = \Carbon\Carbon::parse($request->date_from)->format('d/m/Y')
                    .' – '.\Carbon\Carbon::parse($request->date_to)->format('d/m/Y');
            } elseif ($request->filled('date_from')) {
                $periodLabel = 'Depuis '.\Carbon\Carbon::parse($request->date_from)->format('d/m/Y');
            } elseif ($request->filled('date_to')) {
                $periodLabel = 'Jusqu\'au '.\Carbon\Carbon::parse($request->date_to)->format('d/m/Y');
            }

            return $this->streamOrDownloadPdfView(
                $request->boolean('download'),
                'cashier.history-pdf',
                [
                    'rows' => $rows,
                    'productRows' => $productRows,
                    'membershipRows' => $membershipRows,
                    'totals' => $totals,
                    'periodLabel' => $periodLabel,
                    'search' => $request->input('search'),
                    'logoBase64' => $this->loadPdfLogoBase64(),
                    'letterheadBase64' => $this->loadPdfLetterheadBase64(),
                    'date_generated' => now()->format('d/m/Y H:i'),
                ],
                'rapport_historique_ventes_pos_'.now()->format('Ymd_His').'.pdf',
                'a4',
                'landscape',
                300,
                '512M'
            );
        } catch (\Throwable $e) {
            $this->logPdfFailure('cashier.historyExportPdf', $e);

            return back()->with('error', 'Erreur lors de la génération du PDF. Réessayez ou réduisez la période.');
        }
    }

    /**
     * Ventes du jour
     */
    public function dailySales(Request $request)
    {
        $with = ['user.parrain'];
        if (Schema::hasTable('pharmacy_sales')) {
            $with[] = 'pharmacySale.patient';
        }
        if (Schema::hasTable('consultations')) {
            $with[] = 'consultation';
        }

        $completedToday = Order::query()
            ->whereDate('created_at', today())
            ->where('status', 'completed');
        $this->restrictToCurrentCashierSales($completedToday);

        $applySearch = function ($query) use ($request) {
            if ($request->filled('search')) {
                $search = ltrim(trim((string) $request->search), '#');
                $query->where('order_number', 'LIKE', "%{$search}%");
            }

            return $query;
        };

        $productSalesQuery = (clone $completedToday)->with($with)->productSales()->orderByDesc('created_at');
        $applySearch($productSalesQuery);
        $productSales = $productSalesQuery->get();

        $membershipSalesQuery = (clone $completedToday)->with(['user.parrain', 'commissions' => fn ($q) => $q->whereIn('type', ['sponsor', 'cash_pos'])])->membershipOrders()->orderByDesc('created_at');
        $applySearch($membershipSalesQuery);
        $membershipSales = $membershipSalesQuery->get();

        $sales = $productSales->concat($membershipSales);
        $allTodayProducts = $productSales;
        $allTodayMemberships = $membershipSales;
        $allToday = $sales;

        $sponsorIds = $sales
            ->map(fn ($sale) => data_get($sale->metadata, 'sponsor_id'))
            ->filter()
            ->unique()
            ->values();
        $sponsorsById = $sponsorIds->isEmpty()
            ? collect()
            : User::query()->whereIn('id', $sponsorIds)->get()->keyBy('id');

        $stats = [
            'total_orders' => $allToday->count(),
            'total_amount' => $allToday->sum('total'),
            'total_cash' => $allToday->where('payment_method', 'cash')->sum('total'),
            'average_order' => $allToday->count() > 0 ? $allToday->sum('total') / $allToday->count() : 0,
            'pos_count' => $allTodayProducts->count(),
            'mlm_count' => $allTodayMemberships->count(),
            'payment_methods' => $allToday->groupBy('payment_method')->map(function ($group) {
                return [
                    'count' => $group->count(),
                    'total' => $group->sum('total'),
                ];
            }),
        ];

        return view('cashier.daily-sales', compact(
            'sales',
            'productSales',
            'membershipSales',
            'stats',
            'sponsorsById'
        ));
    }

    /**
     * Vérifier si un code membre est disponible (AJAX)
     */
    public function checkMemberCode(Request $request)
    {
        $code = $request->get('code', '');
        
        if (empty($code)) {
            return response()->json([
                'available' => false,
                'message' => 'Code requis'
            ]);
        }
        
        $exists = User::where('sponsor_id', $code)->exists();
        
        if ($exists) {
            return response()->json([
                'available' => false,
                'message' => 'Ce code est déjà attribué à un autre membre'
            ]);
        }
        
        return response()->json([
            'available' => true,
            'message' => '✓ Code disponible'
        ]);
    }

    /**
     * Rechercher des parrains existants (AJAX)
     */
    public function searchSponsors(Request $request)
    {
        $query = $request->get('q', '');
        
        if (strlen($query) < 2) {
            return response()->json([]);
        }
        
        $staffRoles = AdminCashierController::STAFF_ROLES;

        $sponsors = User::where('is_active', true)
            ->where('user_type', 'member')
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', $staffRoles))
            ->where(function($q) use ($query) {
                $q->where('name', 'LIKE', "%{$query}%")
                  ->orWhere('email', 'LIKE', "%{$query}%")
                  ->orWhere('phone', 'LIKE', "%{$query}%")
                  ->orWhere('sponsor_id', 'LIKE', "%{$query}%");
            })
            ->limit(10)
            ->get(['id', 'name', 'email', 'phone', 'sponsor_id']);
        
        return response()->json($sponsors);
    }

    /**
     * Membres MLM visibles en caisse (hors employés staff).
     */
    protected function cashierMembersQuery()
    {
        $staffRoles = AdminCashierController::STAFF_ROLES;

        return User::query()
            ->where('user_type', 'member')
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', $staffRoles));
    }

    /**
     * Liste des membres
     */
    public function members(Request $request)
    {
        $query = $this->cashierMembersQuery();
        
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('sponsor_id', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }
        
        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('is_active', true);
            } elseif ($request->status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $members = $query
            ->with([
                'package',
                'parrain:id,sponsor_id',
                'genealogy.sponsor:id,sponsor_id',
            ])
            ->withSum([
                'commissions as pos_cash_paid_total' => function ($q) {
                    $q->where('source', 'pos')->where('type', 'cash_pos')->where('status', 'paid');
                },
            ], 'amount')
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();
        
        $stats = [
            'total' => $this->cashierMembersQuery()->count(),
            'active' => $this->cashierMembersQuery()->where('is_active', true)->count(),
            'inactive' => $this->cashierMembersQuery()->where('is_active', false)->count(),
            'with_commissions' => Commission::where('status', 'paid')->distinct('user_id')->count('user_id'),
            'orders' => Order::where('source', 'pos')->count(),
        ];
        
        return view('cashier.members', compact('members', 'stats'));
    }

    /**
     * Détails d'un membre
     */
    public function memberShow($id)
    {
        $member = $this->cashierMembersQuery()
            ->with(['package', 'orders', 'parrain:id,sponsor_id,name,email,user_type', 'pvBalance'])
            ->findOrFail($id);
        
        $commissionsQuery = Commission::where('user_id', $member->id)
            ->orderBy('created_at', 'desc');
        
        if (request()->filled('type')) {
            $commissionsQuery->where('type', request()->type);
        }
        if (request()->filled('status')) {
            $commissionsQuery->where('status', request()->status);
        }
        if (request()->filled('source')) {
            $commissionsQuery->where('source', request()->source);
        }
        
        $commissions = $commissionsQuery->paginate(15);
        
        $downlines = $this->cashierMembersQuery()
            ->where('parrain_id', $member->id)
            ->with(['package'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);
        
        $stats = [
            'total_commissions' => Commission::where('user_id', $member->id)->where('status', 'paid')->sum('amount'),
            'paid_commissions' => Commission::where('user_id', $member->id)->where('status', 'paid')->sum('amount'),
            'pending_commissions' => Commission::where('user_id', $member->id)->where('status', 'pending')->sum('amount'),
            'approved_commissions' => Commission::where('user_id', $member->id)->where('status', 'approved')->count(),
            'cancelled_commissions' => Commission::where('user_id', $member->id)->where('status', 'cancelled')->count(),
            'total_downlines' => $downlines->total(),
            'active_downlines' => $this->cashierMembersQuery()
                ->where('parrain_id', $member->id)
                ->where('is_active', true)
                ->count(),
        ];
        
        $memberPv = $member->pvSummary();

        return view('cashier.members.show', compact('member', 'commissions', 'stats', 'downlines', 'memberPv'));
    }

    /**
     * Formulaire d’édition des informations membre (caisse).
     */
    public function memberEdit($id)
    {
        $member = $this->cashierMembersQuery()->findOrFail($id);

        return view('cashier.members.edit', compact('member'));
    }

    /**
     * Mettre à jour les informations de contact d’un membre (sans toucher grade / parrain / package).
     */
    public function memberUpdate(Request $request, $id)
    {
        $member = $this->cashierMembersQuery()->findOrFail($id);

        $phone = trim((string) $request->input('phone', ''));
        $request->merge(['phone' => $phone !== '' ? $phone : null]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$member->id,
            'phone' => 'nullable|string|max:20',
            'birth_date' => 'nullable|date',
            'gender' => 'nullable|string|in:male,female',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'profession' => 'nullable|string|max:255',
            'identity_number' => 'nullable|string|max:100',
            'bank_name' => 'nullable|string|max:100',
            'account_number' => 'nullable|string|max:100',
            'account_holder' => 'nullable|string|max:255',
            'mobile_money' => 'nullable|string|max:50',
            'password' => 'nullable|string|min:8|confirmed',
        ], [
            'email.unique' => 'Cet email est déjà utilisé.',
            'password.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
            'password.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
        ]);

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?: null,
            'birth_date' => $validated['birth_date'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'address' => $validated['address'] ?: null,
            'city' => $validated['city'] ?: null,
            'country' => $validated['country'] ?: null,
            'profession' => $validated['profession'] ?: null,
            'identity_number' => $validated['identity_number'] ?: null,
            'bank_name' => $validated['bank_name'] ?: null,
            'account_number' => $validated['account_number'] ?: null,
            'account_holder' => $validated['account_holder'] ?: null,
            'mobile_money' => $validated['mobile_money'] ?: null,
        ];

        if (! empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        // Colonnes absentes selon l’environnement (ex. SQLite tests sans profil étendu).
        $userColumns = array_flip(Schema::getColumnListing('users'));
        $data = array_filter(
            $data,
            static fn ($value, $key) => isset($userColumns[$key]),
            ARRAY_FILTER_USE_BOTH
        );

        $member->update($data);

        Log::info('Membre modifié par caissier', [
            'member_id' => $member->id,
            'cashier_id' => auth()->id(),
            'fields' => array_keys($data),
        ]);

        return redirect()
            ->route('cashier.members.show', $member->id)
            ->with('success', 'Informations du membre mises à jour.');
    }

    /**
     * Commandes d'un membre
     */
    public function memberOrders($id)
    {
        $member = $this->cashierMembersQuery()->findOrFail($id);
        $orders = Order::where('user_id', $member->id)
            ->orderBy('created_at', 'desc')
            ->paginate(20);
        
        return view('cashier.members.orders', compact('member', 'orders'));
    }

    /**
     * Commissions d'un membre
     */
    public function memberCommissions($id)
    {
        $member = $this->cashierMembersQuery()->findOrFail($id);
        
        $commissions = Commission::where('user_id', $member->id)
            ->where('status', 'paid')
            ->orderBy('created_at', 'desc')
            ->paginate(20);
        
        $stats = [
            'total' => Commission::where('user_id', $member->id)->where('status', 'paid')->sum('amount'),
            'paid' => Commission::where('user_id', $member->id)->where('status', 'paid')->sum('amount'),
            'pending' => Commission::where('user_id', $member->id)->where('status', 'pending')->sum('amount'),
            'approved' => Commission::where('user_id', $member->id)->where('status', 'approved')->count(),
        ];
        
        return view('cashier.members.commissions', compact('member', 'commissions', 'stats'));
    }

    // ============================================================
    // COMMISSIONS
    // ============================================================

    /**
     * Liste des commissions agrégées par membre (même structure que l’admin).
     */
    public function commissions(Request $request)
    {
        $coreTypes = ['direct', 'indirect', 'leadership', 'cash_pos'];

        $periods = CommissionPeriod::query()
            ->displayable()
            ->orderBy('period', 'desc')
            ->pluck('period');
        if ($periods->isEmpty()) {
            $periods = Commission::query()
                ->whereIn('type', $coreTypes)
                ->displayablePeriod()
                ->whereNotNull('period')
                ->where('period', '!=', '')
                ->distinct()
                ->orderByDesc('period')
                ->pluck('period');
        }

        if (! $request->filled('period') && $periods->isNotEmpty()) {
            return redirect()->route(
                'cashier.commissions',
                array_merge($request->query(), ['period' => $periods->first()])
            );
        }

        $selectedPeriod = ($request->filled('period') && $request->period !== 'all')
            ? (string) $request->period
            : null;

        if ($selectedPeriod && ! \App\Support\MlmPeriod::isDisplayable($selectedPeriod)) {
            return redirect()->route(
                'cashier.commissions',
                array_merge($request->query(), ['period' => $periods->first() ?? 'all'])
            );
        }

        $query = Commission::query()->whereIn('type', $coreTypes);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('sponsor_id', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($selectedPeriod) {
            $query->where('period', $selectedPeriod);
        }

        $members = (clone $query)
            ->select('user_id')
            ->selectRaw("SUM(CASE WHEN type = 'direct' THEN amount ELSE 0 END) as direct")
            ->selectRaw("SUM(CASE WHEN type = 'indirect' THEN amount ELSE 0 END) as indirect")
            ->selectRaw("SUM(CASE WHEN type = 'leadership' THEN amount ELSE 0 END) as leadership")
            ->selectRaw("SUM(CASE WHEN type = 'cash_pos' THEN amount ELSE 0 END) as cash_pos")
            ->selectRaw("SUM(CASE WHEN status IN ('pending', 'approved') THEN amount ELSE 0 END) as pending_total")
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as wallet_total")
            ->selectRaw('SUM(amount) as total')
            ->groupBy('user_id')
            ->orderByDesc(DB::raw('SUM(amount)'))
            ->paginate(20)
            ->withQueryString();

        $userIds = $members->getCollection()->pluck('user_id')->filter()->values()->all();

        $users = User::query()
            ->with(['parrain:id,name,sponsor_id'])
            ->whereIn('id', $userIds)
            ->select(['id', 'name', 'sponsor_id', 'parrain_id', 'rank_level', 'rank'])
            ->get()
            ->keyBy('id');

        $pvByUser = [];
        if ($selectedPeriod && $userIds !== []) {
            $pvByUser = PVHistory::query()
                ->whereIn('user_id', $userIds)
                ->where('period', $selectedPeriod)
                ->select('user_id', DB::raw('SUM(amount) as total_pv'))
                ->groupBy('user_id')
                ->pluck('total_pv', 'user_id')
                ->toArray();
        }

        // Payé / Reste suivent les retraits confirmés (portefeuille), pas le mois calendaire
        // de completed_at. Avec une période : attribution FIFO des remises sur les périodes.
        $paidByUser = [];
        if ($userIds !== []) {
            $paidByUser = $selectedPeriod
                ? $this->allocateCompletedWithdrawalsToPeriod($userIds, $selectedPeriod, $coreTypes)
                : Withdrawal::query()
                    ->where('status', 'completed')
                    ->whereIn('user_id', $userIds)
                    ->select('user_id', DB::raw('SUM(amount) as total_paid'))
                    ->groupBy('user_id')
                    ->pluck('total_paid', 'user_id')
                    ->map(fn ($v) => (float) $v)
                    ->all();
        }

        $members->setCollection(
            $members->getCollection()->map(function ($row) use ($users, $pvByUser, $paidByUser, $selectedPeriod) {
                $user = $users->get($row->user_id);
                $pendingTotal = (float) ($row->pending_total ?? 0);
                $walletTotal = (float) ($row->wallet_total ?? 0);
                $total = (float) $row->total;
                $paid = min($total, (float) ($paidByUser[$row->user_id] ?? 0));
                $reste = max(0, $total - $paid);
                $bonusTone = $pendingTotal > 0 ? 'pending' : ($walletTotal > 0 ? 'wallet' : 'neutral');

                return (object) [
                    'user_id' => (int) $row->user_id,
                    'user' => $user,
                    'code' => $user?->sponsor_id ?: '—',
                    'name' => $user?->name ?? 'N/A',
                    'grade' => $user?->rank_level ?? '—',
                    'parrain_code' => $user?->parrain?->sponsor_id
                        ?: ($user?->parrainSponsorCode() ?: '—'),
                    'parrain_name' => $user?->parrain?->name ?: '—',
                    'pv' => $selectedPeriod ? (float) ($pvByUser[$row->user_id] ?? 0) : null,
                    'direct' => (float) $row->direct,
                    'indirect' => (float) $row->indirect,
                    'leadership' => (float) $row->leadership,
                    'cash_pos' => (float) $row->cash_pos,
                    'pending_total' => $pendingTotal,
                    'wallet_total' => $walletTotal,
                    'bonus_tone' => $bonusTone,
                    'total' => $total,
                    'paid' => $paid,
                    'reste' => $reste,
                ];
            })
        );

        $commissions = $members;

        $statsBase = Commission::query()->whereIn('type', $coreTypes);
        if ($selectedPeriod) {
            $statsBase->where('period', $selectedPeriod);
        }

        $pendingPayableBase = Commission::query()
            ->whereIn('type', ['direct', 'indirect', 'leadership'])
            ->whereIn('status', ['pending', 'approved'])
            ->where('amount', '>', 0);
        if ($selectedPeriod) {
            $pendingPayableBase->where('period', $selectedPeriod);
        }

        if ($selectedPeriod) {
            $periodUserIds = Commission::query()
                ->whereIn('type', $coreTypes)
                ->where('period', $selectedPeriod)
                ->distinct()
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $totalPaidOut = array_sum(
                $this->allocateCompletedWithdrawalsToPeriod($periodUserIds, $selectedPeriod, $coreTypes)
            );
        } else {
            $totalPaidOut = (float) Withdrawal::query()->where('status', 'completed')->sum('amount');
        }

        // En portefeuille = encore dans le wallet (crédité) après retraits confirmés.
        $paidIntoWallet = (float) (clone $statsBase)->where('status', 'paid')->sum('amount');
        $stillInWallet = round(max(0, $paidIntoWallet - (float) $totalPaidOut), 2);

        $stats = [
            'total_wallet' => $stillInWallet,
            'total_paid_out' => (float) $totalPaidOut,
            'total_pending' => (clone $statsBase)->where('status', 'pending')->sum('amount'),
            'total_pending_payable' => (float) $pendingPayableBase->sum('amount'),
            'member_count' => $members->total(),
            // compat anciennes clés
            'total_commissions' => (clone $statsBase)->sum('amount'),
            'paid_commissions' => $paidIntoWallet,
            'pending_commissions' => (clone $statsBase)->where('status', 'pending')->sum('amount'),
            'total_members' => $members->total(),
        ];

        $types = collect($coreTypes);
        $statuses = [
            'pending' => 'En attente',
            'paid' => 'En portefeuille',
            'cancelled' => 'Annulé',
        ];

        return view('cashier.commission-fixed', compact(
            'commissions',
            'members',
            'stats',
            'types',
            'statuses',
            'periods',
            'selectedPeriod'
        ));
    }

    /**
     * Détail des commissions d’un membre (même structure que l’admin).
     */
    public function commissionsMemberShow(Request $request, int $user)
    {
        $coreTypes = ['direct', 'indirect', 'leadership', 'cash_pos'];
        $member = User::query()
            ->with(['parrain:id,name,sponsor_id'])
            ->findOrFail($user);

        $query = Commission::query()
            ->with(['fromUser:id,name,sponsor_id,rank_level', 'period'])
            ->where('user_id', $member->id)
            ->whereIn('type', $coreTypes);

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('period') && $request->period !== 'all') {
            $query->where('period', $request->period);
        }

        $commissions = $query
            ->orderByRaw("CASE type WHEN 'direct' THEN 1 WHEN 'indirect' THEN 2 WHEN 'leadership' THEN 3 WHEN 'cash_pos' THEN 4 ELSE 5 END")
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->get();

        if ($commissions->isEmpty()) {
            return redirect()
                ->route('cashier.commissions', $request->only(['search', 'type', 'status', 'period']))
                ->with('info', 'Aucune commission pour ce membre avec ces filtres.');
        }

        $selectedPeriod = $request->filled('period') && $request->period !== 'all'
            ? (string) $request->period
            : (
                $commissions->pluck('period')->filter()->unique()->count() === 1
                    ? (string) $commissions->pluck('period')->filter()->first()
                    : null
            );

        $pv = $selectedPeriod
            ? (float) PVHistory::query()
                ->where('user_id', $member->id)
                ->where('period', $selectedPeriod)
                ->sum('amount')
            : null;

        $summary = [
            'direct' => (float) $commissions->where('type', 'direct')->sum('amount'),
            'indirect' => (float) $commissions->where('type', 'indirect')->sum('amount'),
            'leadership' => (float) $commissions->where('type', 'leadership')->sum('amount'),
            'cash_pos' => (float) $commissions->where('type', 'cash_pos')->sum('amount'),
            'total' => (float) $commissions->sum('amount'),
            'line_count' => $commissions->count(),
            'pv' => $pv,
            'pv_period' => $selectedPeriod,
            'grade' => $member->rank_level ?? '—',
            'pending_amount' => (float) $commissions->whereIn('status', ['pending', 'approved'])->sum('amount'),
            'paid_amount' => (float) $commissions->where('status', 'paid')->sum('amount'),
        ];

        $phasePayouts = $this->memberPeriodPhasePayouts(
            (int) $member->id,
            $selectedPeriod,
            $coreTypes,
            $commissions
        );

        $backQuery = $request->only(['search', 'type', 'status', 'period', 'page']);

        return view('cashier.commissions.member-show', compact(
            'member',
            'commissions',
            'summary',
            'phasePayouts',
            'backQuery'
        ));
    }

    /**
     * PDF détaillé des commissions d’un membre (même gabarit que Mes commissions).
     * Sans ?pdf=1 → page d’aperçu (desktop + mobile) ; avec ?pdf=1 → fichier PDF.
     */
    public function exportMemberCommissionPdf(
        Request $request,
        int $user,
        MemberCommissionDetailedPdfService $memberCommissionPdf,
    ) {
        if (! $request->boolean('pdf')) {
            $query = collect($request->except(['pdf', 'download']))->filter(fn ($v) => $v !== null && $v !== '')->all();

            return view('partials.pdf.preview-shell', [
                'title' => 'Rapport des Commissions',
                'backUrl' => route('cashier.commissions.member', array_merge(['user' => $user], $query)),
                'pdfUrl' => $request->url().'?'.http_build_query(array_merge($query, ['pdf' => 1])),
                'downloadUrl' => $request->url().'?'.http_build_query(array_merge($query, ['pdf' => 1, 'download' => 1])),
            ]);
        }

        try {
            $coreTypes = $memberCommissionPdf->coreTypes();
            $member = User::query()->findOrFail($user);

            $period = ($request->filled('period') && $request->period !== 'all')
                ? (string) $request->period
                : null;

            $query = Commission::query()
                ->with(['fromUser:id,name,sponsor_id'])
                ->where('user_id', $member->id)
                ->whereIn('type', $coreTypes);

            if ($request->filled('type')) {
                $query->where('type', $request->type);
            }
            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }
            if ($period) {
                $query->where('period', $period);
            }

            $commissions = $query
                ->orderByRaw("CASE type WHEN 'direct' THEN 1 WHEN 'indirect' THEN 2 WHEN 'leadership' THEN 3 WHEN 'cash_pos' THEN 4 ELSE 5 END")
                ->orderBy('id')
                ->get();

            if ($commissions->isEmpty()) {
                return back()->with('error', 'Aucune commission à exporter pour ce membre.');
            }

            $built = $memberCommissionPdf->build($member, $commissions, $period);
            $args = [
                'admin.pv.commission-pdf',
                $built['data'],
                $built['filename'],
                'a4',
                'portrait',
                300,
                '1024M',
            ];

            return $request->boolean('download')
                ? $this->downloadPdfView(...$args)
                : $this->streamPdfView(...$args);
        } catch (\Throwable $e) {
            $this->logPdfFailure('cashier.commissions.exportMemberPDF', $e, ['user' => $user]);

            return back()->with('error', 'Erreur lors de la génération du PDF membre.');
        }
    }

    /**
     * Ancienne fiche unitaire → détail membre.
     */
    public function commissionShow($id)
    {
        $commission = Commission::query()
            ->select(['id', 'user_id', 'period'])
            ->findOrFail($id);

        return redirect()->route(
            'cashier.commissions.member',
            array_filter([
                'user' => $commission->user_id,
                'period' => $commission->period,
            ])
        );
    }

    /**
     * Approuver une commission
     */
    public function approveCommission($id)
    {
        $commission = Commission::findOrFail($id);
        
        if ($commission->status !== 'pending') {
            return redirect()->back()->with('error', 'Cette commission ne peut pas être approuvée.');
        }
        
        $commission->update([
            'status' => 'approved',
            'approved_at' => now(),
            'approved_by' => auth()->id(),
        ]);
        
        return redirect()->back()->with('success', 'Commission approuvée avec succès.');
    }

    /**
     * Rejeter une commission
     */
    public function rejectCommission($id)
    {
        $commission = Commission::findOrFail($id);
        
        if ($commission->status !== 'pending') {
            return redirect()->back()->with('error', 'Cette commission ne peut pas être rejetée.');
        }
        
        $commission->update([
            'status' => 'rejected',
            'rejected_at' => now(),
            'rejected_by' => auth()->id(),
        ]);
        
        return redirect()->back()->with('success', 'Commission rejetée.');
    }

    /**
     * Payer une commission
     */
    public function commissionPay($id)
    {
        $commission = Commission::findOrFail($id);
        
        if (!in_array($commission->status, ['pending', 'approved'])) {
            return redirect()->back()->with('error', 'Cette commission ne peut pas être payée.');
        }
        
        try {
            DB::beginTransaction();
            
            $commission->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);
            
            $wallet = Wallet::firstOrCreate(
                ['user_id' => $commission->user_id],
                [
                    'balance' => 0,
                    'pending_balance' => 0,
                    'currency' => 'USD',
                    'is_active' => true,
                ]
            );
            $wallet->increment('balance', $commission->amount);
            
            Transaction::create([
                'user_id' => $commission->user_id,
                'type' => 'commission',
                'amount' => $commission->amount,
                'status' => 'completed',
                'description' => 'Paiement de commission: ' . $commission->description,
                'reference' => 'COM-' . Str::upper(Str::random(8)),
                'metadata' => [
                    'commission_id' => $commission->id,
                    'cashier_id' => auth()->id(),
                ],
            ]);
            
            DB::commit();
            
            return redirect()->back()->with('success', 'Commission payée avec succès.');
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur commissionPay: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Erreur: ' . $e->getMessage());
        }
    }

    /**
     * Annuler une commission
     */
    public function commissionCancel($id)
    {
        $commission = Commission::findOrFail($id);
        
        if (!in_array($commission->status, ['pending', 'approved'])) {
            return redirect()->back()->with('error', 'Cette commission ne peut pas être annulée.');
        }
        
        $commission->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancelled_by' => auth()->id(),
        ]);
        
        return redirect()->back()->with('success', 'Commission annulée.');
    }

    /**
 * Générer le formulaire d'adhésion en PDF
 */
public function generateAdhesionForm($id)
{
    try {
        $member = $this->cashierMembersQuery()->with(['package', 'parrain'])->findOrFail($id);
        
        $sponsor = null;
        if ($member->parrain_id) {
            $sponsor = User::find($member->parrain_id);
        }
        
        // Récupérer les métadonnées
        $metadata = $member->metadata ?? [];
        
        $data = [
            'member' => $member,
            'sponsor' => $sponsor,
            'metadata' => $metadata,
            'logoBase64' => $this->loadPdfLogoBase64(),
            'letterheadBase64' => $this->loadPdfLetterheadBase64(),
            'date' => now(),
        ];

        $filename = 'formulaire_adhesion_'.($member->sponsor_id ?: $member->id).'.pdf';

        return $this->downloadPdfView(
            'cashier.adhesion-pdf',
            $data,
            $filename,
            'a4',
            'portrait',
            180,
            '512M'
        );
    } catch (\Throwable $e) {
        $this->logPdfFailure('cashier.adhesion-pdf', $e, ['member_id' => $id]);

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json([
                'message' => 'Erreur lors de la génération du PDF.',
            ], 500);
        }

        return redirect()->back()->with('error', 'Erreur lors de la génération du PDF.');
    }
}

    /**
     * Approuver plusieurs commissions en batch
     */
    public function batchApproveCommissions(Request $request)
    {
        $request->validate([
            'commission_ids' => 'required|array',
            'commission_ids.*' => 'exists:commissions,id',
        ]);
        
        $count = 0;
        $errors = 0;
        
        foreach ($request->commission_ids as $id) {
            $commission = Commission::find($id);
            if ($commission && $commission->status === 'pending') {
                $commission->update([
                    'status' => 'approved',
                    'approved_at' => now(),
                    'approved_by' => auth()->id(),
                ]);
                $count++;
            } else {
                $errors++;
            }
        }
        
        $message = $count . ' commission(s) approuvée(s).';
        if ($errors > 0) {
            $message .= ' ' . $errors . ' commission(s) ignorée(s).';
        }
        
        return redirect()->back()->with('success', $message);
    }

    /**
     * Exporter les commissions en CSV
     */
    public function exportCommissions(Request $request)
    {
        $excludedTypes = ['pos_transaction', 'purchase', 'new_client'];
        
        $query = Commission::with(['user', 'fromUser'])
            ->whereNotIn('type', $excludedTypes);
        
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }
        
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        
        if ($request->filled('source')) {
            $query->where('source', $request->source);
        }
        
        $commissions = $query->orderBy('created_at', 'desc')->get();
        
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="commissions_' . date('Y-m-d') . '.csv"',
        ];
        
        $callback = function() use ($commissions) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            
            fputcsv($file, [
                'ID', 'Membre', 'Email', 'Code Parrain', 'Type', 'Source',
                'Montant', 'Statut', 'Période', 'Crée le', 'Payé le', 'Description'
            ]);
            
            foreach ($commissions as $commission) {
                fputcsv($file, [
                    $commission->id,
                    $commission->user->name ?? 'N/A',
                    $commission->user->email ?? 'N/A',
                    $commission->user->sponsor_id ?? 'N/A',
                    $commission->type,
                    $commission->source,
                    number_format($commission->amount, 2),
                    $commission->status,
                    $commission->period,
                    $commission->created_at->format('Y-m-d H:i'),
                    $commission->paid_at ? $commission->paid_at->format('Y-m-d H:i') : 'N/A',
                    $commission->description,
                ]);
            }
            
            fclose($file);
        };
        
        return response()->stream($callback, 200, $headers);
    }

    /**
     * Statistiques des commissions
     */
    public function commissionsStats()
    {
        $excludedTypes = ['pos_transaction', 'purchase', 'new_client'];
        
        $stats = [
            'total' => Commission::whereNotIn('type', $excludedTypes)->sum('amount'),
            'paid' => Commission::whereNotIn('type', $excludedTypes)->where('status', 'paid')->sum('amount'),
            'pending' => Commission::whereNotIn('type', $excludedTypes)->where('status', 'pending')->sum('amount'),
            'approved' => Commission::whereNotIn('type', $excludedTypes)->where('status', 'approved')->sum('amount'),
            'rejected' => Commission::whereNotIn('type', $excludedTypes)->where('status', 'rejected')->sum('amount'),
            'cancelled' => Commission::whereNotIn('type', $excludedTypes)->where('status', 'cancelled')->sum('amount'),
            'count' => Commission::whereNotIn('type', $excludedTypes)->count(),
            'members' => Commission::whereNotIn('type', $excludedTypes)->distinct('user_id')->count('user_id'),
        ];
        
        $monthlyData = Commission::whereNotIn('type', $excludedTypes)
            ->selectRaw('DATE_FORMAT(created_at, "%Y-%m") as month, SUM(amount) as total, COUNT(*) as count')
            ->groupBy('month')
            ->orderBy('month', 'desc')
            ->limit(12)
            ->get();
        
        $typeData = Commission::whereNotIn('type', $excludedTypes)
            ->selectRaw('type, SUM(amount) as total, COUNT(*) as count')
            ->groupBy('type')
            ->get();
        
        $topMembers = Commission::whereNotIn('type', $excludedTypes)
            ->selectRaw('user_id, SUM(amount) as total')
            ->groupBy('user_id')
            ->orderBy('total', 'desc')
            ->limit(10)
            ->with('user')
            ->get();
        
        return view('cashier.commissions-stats', compact(
            'stats',
            'monthlyData',
            'typeData',
            'topMembers'
        ));
    }

    // ============================================================
    // PROFIL
    // ============================================================

    public function profile()
    {
        $user = auth()->user();
        return view('cashier.profile', compact('user'));
    }

    public function updateProfile(Request $request)
    {
        $user = auth()->user();
        
        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
        ]);
        
        $user->update($request->only(['name', 'phone', 'address', 'city', 'country']));
        
        return back()->with('success', 'Profil mis à jour avec succès.');
    }

    public function updatePassword(Request $request)
    {
        $user = auth()->user();
        
        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);
        
        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'Le mot de passe actuel est incorrect.']);
        }
        
        $user->update([
            'password' => Hash::make($request->password),
        ]);
        
        return back()->with('success', 'Mot de passe mis à jour avec succès.');
    }

    public function updateAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|max:2048|mimes:jpeg,png,jpg,gif',
        ]);
        
        $user = auth()->user();
        
        if ($request->file('avatar')) {
            $avatar = $request->file('avatar');
            $filename = 'avatar_' . $user->id . '_' . time() . '.' . $avatar->getClientOriginalExtension();
            $path = $avatar->storeAs('avatars', $filename, 'public');
            
            if ($user->avatar && file_exists(storage_path('app/public/avatars/' . $user->avatar))) {
                unlink(storage_path('app/public/avatars/' . $user->avatar));
            }
            
            $user->update(['avatar' => $filename]);
            
            return response()->json(['success' => true, 'message' => 'Avatar mis à jour.']);
        }
        
        return response()->json(['success' => false, 'message' => 'Aucun fichier téléchargé.'], 400);
    }

    public function deleteAvatar(Request $request)
    {
        $user = auth()->user();
        
        if ($user->avatar && file_exists(storage_path('app/public/avatars/' . $user->avatar))) {
            unlink(storage_path('app/public/avatars/' . $user->avatar));
        }
        
        $user->update(['avatar' => null]);
        
        return response()->json(['success' => true, 'message' => 'Avatar supprimé.']);
    }

    public function stats()
    {
        $stats = [
            'total_orders' => Order::where('source', 'pos')->count(),
            'total_sales' => Order::where('source', 'pos')->sum('total'),
            'total_commissions' => Commission::where('source', 'pos')->where('status', 'paid')->sum('amount'),
            'total_pv' => Order::where('source', 'pos')->sum('total_pv'),
            'total_customers' => User::where('user_type', 'client')->count(),
            'total_members' => User::where('user_type', 'member')->count(),
        ];
        
        $salesByMonth = Order::where('source', 'pos')
            ->selectRaw('DATE_FORMAT(created_at, "%Y-%m") as month, SUM(total) as total')
            ->groupBy('month')
            ->orderBy('month', 'desc')
            ->limit(12)
            ->get();
        
        return view('cashier.stats', compact('stats', 'salesByMonth'));
    }

    public function exportStats(Request $request)
    {
        $stats = [
            'total_orders' => Order::where('source', 'pos')->count(),
            'total_sales' => Order::where('source', 'pos')->sum('total'),
            'total_commissions' => Commission::where('source', 'pos')->where('status', 'paid')->sum('amount'),
            'total_users' => User::where('user_type', 'member')->count(),
            'total_customers' => User::where('user_type', 'client')->count(),
        ];
        
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="stats_pos_' . date('Y-m-d') . '.csv"',
        ];
        
        $callback = function() use ($stats) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, ['Métrique', 'Valeur']);
            
            foreach ($stats as $key => $value) {
                fputcsv($file, [str_replace('_', ' ', ucfirst($key)), $value]);
            }
            
            fclose($file);
        };
        
        return response()->stream($callback, 200, $headers);
    }

}