<?php
// app/Http/Controllers/Admin/ProductController.php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\ProductBarcodeService;
use App\Services\ProductImageStorage;
use App\Services\ProductStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function __construct(
        protected ProductStockService $stockService,
        protected ProductBarcodeService $barcodeService,
        protected ProductImageStorage $imageStorage,
    ) {
    }

    private function getDefaultPV(): int
    {
        return config('product.default_pv', 10);
    }

    /**
     * Harmonise prix flacon / prix de base et détecte un POST vidé (image trop lourde).
     */
    private function prepareProductRequest(Request $request): ?\Illuminate\Http\RedirectResponse
    {
        // Si PHP a vidé le body (post_max_size / upload_max_filesize dépassé)
        if (! $request->has('name') && ! $request->has('slug') && ! $request->hasFile('image')) {
            $uploadError = $_FILES['image']['error'] ?? null;
            $hint = 'La photo est trop lourde pour le serveur (limite upload). '
                .'Rechoisissez l’image : elle sera compressée automatiquement sous ~1,5 Mo, puis réessayez.';

            if (is_int($uploadError) && in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                $hint = 'Fichier refusé : dépasse la limite PHP (upload_max_filesize). '
                    .'Rechoisissez la photo pour la compresser automatiquement, puis réessayez.';
            }

            return redirect()
                ->back()
                ->withInput()
                ->with('error', $hint);
        }

        $price = $request->input('price');
        $fullPrice = $request->input('full_price');

        if (($price === null || $price === '') && $fullPrice !== null && $fullPrice !== '') {
            $request->merge(['price' => $fullPrice]);
        }

        if (($fullPrice === null || $fullPrice === '') && $price !== null && $price !== '') {
            $request->merge(['full_price' => $price]);
        }

        // Stock peut être décimal (½ flacons) : normaliser pour la validation
        if ($request->filled('stock')) {
            $request->merge(['stock' => (string) $request->input('stock')]);
        }

        return null;
    }

    private function productValidationRules(?int $productId = null): array
    {
        $uniqueSlug = $productId
            ? 'unique:products,slug,'.$productId
            : 'unique:products,slug';
        $uniqueSku = $productId
            ? 'unique:products,sku,'.$productId
            : 'unique:products,sku';
        $uniqueEan = $productId
            ? 'unique:products,ean,'.$productId
            : 'unique:products,ean';

        return [
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|'.$uniqueSlug,
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'member_price' => 'nullable|numeric|min:0',
            'half_price' => 'nullable|numeric|min:0',
            'half_pv' => 'nullable|integer|min:0',
            'full_price' => 'nullable|numeric|min:0',
            'full_pv' => 'nullable|integer|min:0',
            'pv_value' => 'nullable|integer|min:0|max:1000',
            'cost' => 'nullable|numeric|min:0',
            'stock' => 'required|numeric|min:0',
            'min_stock' => 'nullable|numeric|min:0|max:100000',
            'expires_at' => 'nullable|date',
            'sku' => 'nullable|string|max:255|'.$uniqueSku,
            'ean' => 'nullable|string|max:32|'.$uniqueEan,
            'category' => 'nullable|string|max:255',
            'unit' => 'nullable|string|max:255',
            'packaging' => 'nullable|string|max:255',
            'dosage' => 'nullable|string|max:255',
            // Souple mobile : iOS/Android envoient parfois octet-stream / type vide / HEIC
            'image' => 'nullable|file|max:12288|mimetypes:image/jpeg,image/pjpeg,image/png,image/gif,image/webp,image/heic,image/heif,image/heic-sequence,image/heif-sequence,application/octet-stream',
            'is_active' => 'nullable|boolean',
            'is_featured' => 'nullable|boolean',
        ];
    }

    /**
     * Liste des produits
     */
    public function index(Request $request)
    {
        $query = Product::query();

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        if ($request->filled('stock')) {
            match ($request->stock) {
                'out' => $query->where('stock', '<=', 0),
                'low' => $query->where('stock', '>', 0)->where('stock', '<=', 5),
                'ok' => $query->where('stock', '>', 5),
                default => null,
            };
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $products = $query->orderBy('id', 'desc')->paginate(15)->withQueryString();

        $categories = Product::distinct()->pluck('category')->filter()->values();

        // Statistiques adaptées à votre table
        $totalProducts = Product::count();
        $activeProducts = Product::where('is_active', true)->count();

        $stats = [
            'total' => $totalProducts,
            'active' => $activeProducts,
            'inactive' => max(0, $totalProducts - $activeProducts),
            'featured' => Product::where('is_featured', true)->count(),
            'out_of_stock' => Product::where('stock', '<=', 0)->count(),
            'low_stock' => Product::where('stock', '>', 0)->where('stock', '<=', 5)->count(),
            'total_pv' => Product::sum('pv_value') ?? 0,
        ];

        return view('admin.products.index', compact('products', 'categories', 'stats'));
    }

    /**
     * Fiche détail produit (actions + code-barres).
     */
    public function show($id)
    {
        $product = Product::findOrFail($id);
        $recentMovements = StockMovement::query()
            ->where('product_id', $product->id)
            ->with('user:id,name')
            ->latest()
            ->limit(10)
            ->get();

        $hasBarcode = $this->barcodeService->hasBarcode($product);

        return view('admin.products.show', compact('product', 'recentMovements', 'hasBarcode'));
    }

    /**
     * Formulaire de création
     */
    public function create()
    {
        // Récupérer les catégories existantes dans la table
        $categories = Product::distinct()->pluck('category')->filter()->values()->toArray();
        
        // Catégories par défaut si aucune n'existe
        if (empty($categories)) {
            $categories = [
                'Thés', 
                'Compléments alimentaires', 
                'Gélules', 
                'Crèmes', 
                'Gouttes',
                'Comprimés'
            ];
        }
        
        return view('admin.products.create', compact('categories'));
    }

    /**
     * Créer un produit
     */
    public function store(Request $request)
    {
        if ($redirect = $this->prepareProductRequest($request)) {
            return $redirect;
        }

        $request->validate($this->productValidationRules());

        // Ne jamais mass-assigner l'UploadedFile brut (casse Eloquent / mobile)
        $data = $request->except(['image', '_token']);
        $data['pv_value'] = $request->pv_value ?? $this->getDefaultPV();
        $data['min_stock'] = $request->filled('min_stock') ? (int) $request->min_stock : 10;
        $data['ean'] = $request->filled('ean') ? trim((string) $request->ean) : null;
        $data['expires_at'] = $request->filled('expires_at') ? $request->expires_at : null;
        $data['member_price'] = $request->filled('member_price') ? $request->input('member_price') : null;

        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            try {
                $data['image'] = $this->imageStorage->store(
                    $request->file('image'),
                    (string) $request->input('name', 'product')
                );
            } catch (\InvalidArgumentException $e) {
                return redirect()->back()->withInput()->with('error', $e->getMessage());
            }
        } elseif ($request->hasFile('image')) {
            return redirect()->back()->withInput()->with(
                'error',
                'Échec de l’envoi de la photo (fichier trop lourd ou interrompu). Réessayez avec un JPG/PNG de moins de 10 Mo.'
            );
        }

        $data['is_active'] = $request->has('is_active');
        $data['is_featured'] = $request->has('is_featured');

        $product = Product::create($data);

        $this->stockService->recordInitial($product, (int) $product->stock, Auth::user());

        $this->barcodeService->ensureSku($product->fresh());
        $this->barcodeService->generate($product->fresh());

        return redirect()->route('admin.products')
            ->with('success', "Produit '{$product->name}' créé avec succès !");
    }

    /**
     * Formulaire d'édition
     */
    public function edit($id)
    {
        $product = Product::findOrFail($id);
        
        $categories = Product::distinct()->pluck('category')->filter()->values()->toArray();
        
        if (empty($categories)) {
            $categories = [
                'Thés', 
                'Compléments alimentaires', 
                'Gélules', 
                'Crèmes', 
                'Gouttes',
                'Comprimés'
            ];
        }
        
        return view('admin.products.edit', compact('product', 'categories'));
    }

    /**
     * Mettre à jour un produit
     */
    public function update(Request $request, $id)
    {
        $product = Product::findOrFail($id);

        if ($redirect = $this->prepareProductRequest($request)) {
            return $redirect;
        }

        $request->validate($this->productValidationRules((int) $id));

        $data = $request->except(['image', '_token', '_method']);
        $data['pv_value'] = $request->pv_value ?? $this->getDefaultPV();
        $data['min_stock'] = $request->filled('min_stock') ? (int) $request->min_stock : (int) ($product->min_stock ?? 10);
        $data['ean'] = $request->filled('ean') ? trim((string) $request->ean) : null;
        $data['expires_at'] = $request->filled('expires_at') ? $request->expires_at : null;
        $data['member_price'] = $request->filled('member_price') ? $request->input('member_price') : null;

        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            try {
                $data['image'] = $this->imageStorage->replace($product, $request->file('image'));
            } catch (\InvalidArgumentException $e) {
                return redirect()->back()->withInput()->with('error', $e->getMessage());
            }
        } elseif ($request->hasFile('image')) {
            return redirect()->back()->withInput()->with(
                'error',
                'Échec de l’envoi de la photo (fichier trop lourd ou interrompu). Réessayez avec un JPG/PNG de moins de 10 Mo.'
            );
        }

        $data['is_active'] = $request->has('is_active');
        $data['is_featured'] = $request->has('is_featured');

        $oldStock = (float) $product->stock;
        $newStock = (float) $request->input('stock', $oldStock);
        unset($data['stock']);

        $product->update($data);

        if ($newStock !== $oldStock) {
            try {
                $this->stockService->adjustTo(
                    $product->fresh(),
                    $newStock,
                    'Modification fiche produit',
                    Auth::user()
                );
            } catch (\Throwable $e) {
                return redirect()->back()
                    ->withInput()
                    ->with('error', $e->getMessage());
            }
        }

        $this->barcodeService->generate($product->fresh());

        return redirect()
            ->route('admin.products.show', $product->id)
            ->with('success', "Produit '{$product->name}' mis à jour avec succès !");
    }

    /**
     * Vue stock multi-produits (catalogue → bouton Stock).
     */
    public function stockOverview(Request $request)
    {
        $query = Product::query()->orderBy('name');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('ean', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        if ($request->filled('stock')) {
            match ($request->stock) {
                'out' => $query->outOfStock(),
                'low', 'reorder' => $query->belowMinStock(),
                'expiring' => $query->where(function ($q) {
                    $q->expired()->orWhere(fn ($q2) => $q2->expiringSoon());
                }),
                'ok' => $query->where('stock', '>', 0)
                    ->whereColumn('stock', '>', 'min_stock')
                    ->where(function ($q) {
                        $q->whereNull('expires_at')
                            ->orWhereDate('expires_at', '>', now()->startOfDay()->addDays(Product::EXPIRY_ALERT_DAYS));
                    }),
                default => null,
            };
        }

        // Par défaut (1re visite) : actifs seulement. Sinon suit le paramètre.
        $activeOnly = $request->exists('active_only')
            ? $request->boolean('active_only')
            : true;

        if ($activeOnly) {
            $query->where('is_active', true);
        }

        $products = $query->get([
            'id', 'name', 'sku', 'ean', 'category', 'stock', 'min_stock',
            'expires_at', 'cost', 'is_active', 'image',
        ]);

        $activeBase = Product::query()->where('is_active', true);
        $outOfStock = (clone $activeBase)->outOfStock()->count();
        $reorder = (clone $activeBase)->belowMinStock()->count();
        $expiredCount = (clone $activeBase)->expired()->count();
        $expiringSoonCount = (clone $activeBase)->expiringSoon()->count();
        $expiring = $expiredCount + $expiringSoonCount;
        $stockValue = (float) (clone $activeBase)
            ->selectRaw('COALESCE(SUM(stock * COALESCE(cost, 0)), 0) as value')
            ->value('value');

        $stats = [
            'total' => Product::count(),
            'active' => Product::where('is_active', true)->count(),
            'units' => (int) Product::where('is_active', true)->sum('stock'),
            'stock_value' => $stockValue,
            'low_stock' => $reorder,
            'out_of_stock' => $outOfStock,
            'reorder' => $reorder,
            'expired' => $expiredCount,
            'expiring_soon' => $expiringSoonCount,
            'expiring' => $expiring,
            'low' => $reorder,
            'out' => $outOfStock,
            'listed' => $products->count(),
        ];

        return view('admin.products.stock-overview', compact('products', 'stats'));
    }

    /**
     * Historique global des mouvements de stock.
     */
    public function stockHistory(Request $request)
    {
        $query = StockMovement::query()
            ->with([
                'product:id,name,sku',
                'user:id,name',
            ])
            ->latest();

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhereHas('product', function ($pq) use ($search) {
                        $pq->where('name', 'like', "%{$search}%")
                            ->orWhere('sku', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        $movements = $query->paginate(30)->withQueryString();
        $typeLabels = StockMovement::typeLabels();

        return view('admin.products.stock-history', compact('movements', 'typeLabels'));
    }

    /**
     * Appliquer plusieurs ajustements de stock en une fois.
     */
    public function bulkUpdateStock(Request $request)
    {
        $validated = $request->validate([
            'action' => 'required|in:entry,exit,adjust',
            'reason' => 'nullable|string|max:255',
            'items' => 'required|array',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity' => 'nullable|integer|min:0',
        ]);

        $action = $validated['action'];
        $reason = trim((string) ($validated['reason'] ?? ''));
        $defaultReason = match ($action) {
            'entry' => 'Entrée stock (lot)',
            'exit' => 'Sortie stock (lot)',
            default => 'Inventaire multi-produits',
        };
        $reason = $reason !== '' ? $reason : $defaultReason;
        $actor = Auth::user();

        $updated = 0;
        $skipped = 0;
        $errors = [];

        foreach ($validated['items'] as $row) {
            $qtyRaw = $row['quantity'] ?? null;
            if ($qtyRaw === null || $qtyRaw === '') {
                $skipped++;
                continue;
            }

            $qty = (int) $qtyRaw;
            $product = Product::find($row['product_id']);
            if (! $product) {
                continue;
            }

            if (in_array($action, ['entry', 'exit'], true) && $qty < 1) {
                $skipped++;
                continue;
            }

            if ($action === 'adjust' && $qty === (int) $product->stock) {
                $skipped++;
                continue;
            }

            try {
                match ($action) {
                    'entry' => $this->stockService->receive($product, $qty, $reason, $actor),
                    'exit' => $this->stockService->remove($product, $qty, $reason, $actor),
                    'adjust' => $this->stockService->adjustTo($product, $qty, $reason, $actor),
                };
                $updated++;
            } catch (\Throwable $e) {
                $errors[] = $product->name.': '.$e->getMessage();
            }
        }

        if ($updated === 0 && empty($errors)) {
            return redirect()
                ->route('admin.products.stock-overview', $request->only(['search', 'stock', 'active_only']))
                ->with('error', 'Aucune quantité renseignée à appliquer.');
        }

        $message = "{$updated} produit(s) mis à jour.";
        if (! empty($errors)) {
            $message .= ' Erreurs : '.implode(' · ', array_slice($errors, 0, 5));
        }

        return redirect()
            ->route('admin.products.stock-overview', $request->only(['search', 'stock', 'active_only']))
            ->with(empty($errors) ? 'success' : 'error', $message);
    }

    /**
     * Fiche stock : journal + entrée / sortie / ajustement.
     */
    public function stock($id)
    {
        $product = Product::findOrFail($id);
        $movements = StockMovement::query()
            ->where('product_id', $product->id)
            ->with('user:id,name')
            ->latest()
            ->paginate(25);

        return view('admin.products.stock', compact('product', 'movements'));
    }

    /**
     * Appliquer un mouvement de stock manuel.
     */
    public function updateStock(Request $request, $id)
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'action' => 'required|in:entry,exit,adjust',
            'quantity' => 'required|integer|min:0',
            'reason' => 'nullable|string|max:255',
        ]);

        $qty = (int) $validated['quantity'];
        $reason = trim((string) ($validated['reason'] ?? ''));
        $actor = Auth::user();

        if (in_array($validated['action'], ['entry', 'exit'], true) && $qty < 1) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Indiquez une quantité d’au moins 1.');
        }

        try {
            match ($validated['action']) {
                'entry' => $this->stockService->receive(
                    $product,
                    $qty,
                    $reason !== '' ? $reason : 'Entrée de stock',
                    $actor
                ),
                'exit' => $this->stockService->remove(
                    $product,
                    $qty,
                    $reason !== '' ? $reason : 'Sortie de stock',
                    $actor
                ),
                'adjust' => $this->stockService->adjustTo(
                    $product,
                    $qty,
                    $reason !== '' ? $reason : 'Ajustement inventaire',
                    $actor
                ),
            };
        } catch (\Throwable $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.products.stock', $product->id)
            ->with('success', 'Stock mis à jour.');
    }

    /**
     * Supprimer un produit
     */
    public function destroy($id)
    {
        $product = Product::findOrFail($id);

        $this->imageStorage->delete($product->image);

        $this->barcodeService->deleteFiles($product);

        $name = $product->name;
        $product->delete();

        return redirect()->route('admin.products')
            ->with('success', "Produit '{$name}' supprimé avec succès !");
    }

    /**
     * Activer/Désactiver un produit
     */
    public function toggleStatus($id)
    {
        $product = Product::findOrFail($id);
        $product->is_active = !$product->is_active;
        $product->save();

        $status = $product->is_active ? 'activé' : 'désactivé';

        return redirect()
            ->route('admin.products.show', $product->id)
            ->with('success', "Produit '{$product->name}' {$status} avec succès !");
    }

    /**
     * Mettre en vedette/Retirer la vedette
     */
    public function toggleFeatured($id)
    {
        $product = Product::findOrFail($id);
        $product->is_featured = !$product->is_featured;
        $product->save();

        $status = $product->is_featured ? 'mis en vedette' : 'retiré de la vedette';

        return redirect()
            ->route('admin.products.show', $product->id)
            ->with('success', "Produit '{$product->name}' {$status} avec succès !");
    }

    /**
     * Générer / régénérer le code-barres d’un produit.
     */
    public function generateBarcode($id)
    {
        $product = Product::findOrFail($id);

        if ($this->barcodeService->generate($product)) {
            return redirect()
                ->route('admin.products.show', $product->id)
                ->with('success', "Code-barres généré pour « {$product->name} » (SKU {$product->fresh()->sku}).");
        }

        return redirect()
            ->route('admin.products.show', $product->id)
            ->with('error', 'Impossible de générer le code-barres.');
    }

    /** @deprecated Alias routes QR → code-barres */
    public function generateQrCode($id)
    {
        return $this->generateBarcode($id);
    }

    // ============================================================
    // CODE-BARRES (scanner POS)
    // ============================================================

    public function generateAllBarcodes()
    {
        $products = Product::where('is_active', true)->get();
        $generated = 0;
        $errors = [];

        foreach ($products as $product) {
            if ($this->barcodeService->generate($product)) {
                $generated++;
            } else {
                $errors[] = "Produit #{$product->id}: {$product->name}";
            }
        }

        $message = "{$generated} code(s)-barres généré(s) avec succès.";
        if (! empty($errors)) {
            $message .= ' Erreurs : '.implode(', ', $errors);
        }

        return redirect()->route('admin.products')
            ->with('success', $message);
    }

    /** @deprecated */
    public function generateAllQrCodes()
    {
        return $this->generateAllBarcodes();
    }

    /** @deprecated */
    public function generateQrCodesBatch()
    {
        return $this->generateAllBarcodes();
    }

    public function showBarcodes()
    {
        $products = Product::where('is_active', true)->orderBy('name')->get();

        return view('admin.products.barcodes-list', compact('products'));
    }

    /** @deprecated */
    public function showQrCodes()
    {
        return $this->showBarcodes();
    }

    public function showBarcode($id)
    {
        $product = Product::findOrFail($id);
        $barcodeSvg = $this->barcodeService->svgFor($product);
        $product->refresh();

        return view('admin.products.barcode-single', [
            'product' => $product,
            'barcodeSvg' => $barcodeSvg,
        ]);
    }

    /** @deprecated */
    public function showQrCode($id)
    {
        return $this->showBarcode($id);
    }

    public function downloadBarcode($id)
    {
        $product = Product::findOrFail($id);
        $this->barcodeService->generate($product);
        $product->refresh();

        $path = $product->metadata['barcode_svg'] ?? null;

        if ($path && Storage::disk('public')->exists($path)) {
            return response()->download(
                storage_path('app/public/'.$path),
                'barcode_'.$product->sku.'.svg'
            );
        }

        $svg = $this->barcodeService->svgFor($product);

        return response($svg)
            ->header('Content-Type', 'image/svg+xml')
            ->header('Content-Disposition', 'attachment; filename="barcode_'.($product->sku ?: $product->id).'.svg"');
    }

    /** @deprecated */
    public function downloadQrCode($id)
    {
        return $this->downloadBarcode($id);
    }

    public function printAllBarcodes()
    {
        $products = Product::where('is_active', true)->orderBy('name')->get();

        foreach ($products as $product) {
            if (! $this->barcodeService->hasBarcode($product)) {
                $this->barcodeService->generate($product);
            }
        }

        $products = Product::where('is_active', true)->orderBy('name')->get();

        return view('admin.products.barcodes-print', compact('products'));
    }

    /** @deprecated */
    public function printAllQrCodes()
    {
        return $this->printAllBarcodes();
    }
}