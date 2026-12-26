<?php
// app/Http/Controllers/Admin/AdminOrderController.php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Cashier\CashierController;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AdminOrderController extends Controller
{
    public function index(Request $request)
    {
        $with = ['user.parrain', 'cashier', 'items'];
        if (Schema::hasTable('pharmacy_sales')) {
            $with[] = 'pharmacySale.patient';
        }
        if (Schema::hasTable('consultations')) {
            $with[] = 'consultation';
        }

        $applyFilters = function ($query) use ($request) {
            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('order_number', 'LIKE', "%{$search}%")
                        ->orWhereHas('user', function ($sub) use ($search) {
                            $sub->where('name', 'LIKE', "%{$search}%")
                                ->orWhere('email', 'LIKE', "%{$search}%")
                                ->orWhere('phone', 'LIKE', "%{$search}%")
                                ->orWhere('sponsor_id', 'LIKE', "%{$search}%");
                        });
                });
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('payment_status')) {
                $query->where('payment_status', $request->payment_status);
            }

            if ($request->filled('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }

            if ($request->filled('user_id')) {
                $query->where('user_id', $request->user_id);
            }

            return $query;
        };

        $productQuery = Order::with($with)->nonMembershipOrders()->orderBy('created_at', 'desc');
        $applyFilters($productQuery);
        $productOrders = $productQuery->paginate(20, ['*'], 'page')->withQueryString();

        $membershipQuery = Order::with(['user.parrain', 'cashier', 'items'])
            ->membershipOrders()
            ->orderBy('created_at', 'desc');
        $applyFilters($membershipQuery);
        $membershipOrders = $membershipQuery->paginate(20, ['*'], 'membership_page')->withQueryString();

        $orders = $productOrders;

        $sponsorIds = collect()
            ->merge($productOrders->getCollection())
            ->merge($membershipOrders->getCollection())
            ->map(fn ($order) => data_get($order->metadata, 'sponsor_id'))
            ->filter()
            ->unique()
            ->values();
        $sponsorsById = $sponsorIds->isEmpty()
            ? collect()
            : User::query()->whereIn('id', $sponsorIds)->get()->keyBy('id');

        $totalOrders = Order::count();
        $pendingCount = Order::where('status', 'pending')->count();
        $processingCount = Order::where('status', 'processing')->count();
        $completedCount = Order::where('status', 'completed')->count();
        $cancelledCount = Order::where('status', 'cancelled')->count();

        return view('admin.orders.index', compact(
            'orders',
            'productOrders',
            'membershipOrders',
            'sponsorsById',
            'totalOrders',
            'pendingCount',
            'processingCount',
            'completedCount',
            'cancelledCount'
        ));
    }

    public function show(Order $order)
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

        $order->load($with);

        $sponsorCommission = (float) $order->commissions->where('type', 'sponsor')->sum('amount');
        $cashCommission = (float) $order->commissions->where('type', 'cash_pos')->sum('amount');
        $totalCommission = $sponsorCommission + $cashCommission;
        $isMembership = $order->isMembershipOrder();
        $patientName = $isMembership ? null : $order->cashierPatientName();
        $saleMember = $isMembership ? null : $order->cashierSaleMember();
        $adhesionMember = $isMembership ? $order->cashierAdhesionMember() : null;
        $adhesionParrain = $isMembership ? $order->cashierAdhesionParrain() : null;

        return view('admin.orders.show', compact(
            'order',
            'isMembership',
            'patientName',
            'saleMember',
            'adhesionMember',
            'adhesionParrain',
            'sponsorCommission',
            'cashCommission',
            'totalCommission'
        ));
    }

    public function updateStatus(Request $request, Order $order)
    {
        $request->validate([
            'status' => 'required|in:pending,processing,completed,cancelled',
        ]);

        // Annulation directe interdite : passer par handleCancellation (effets métier complets).
        if ($request->status === 'cancelled') {
            $hasPendingRequest = ($order->metadata['cancellation_request']['status'] ?? null) === 'pending';

            if ($hasPendingRequest) {
                $request->merge(['action' => 'approve']);

                return $this->handleCancellation($request, $order);
            }

            return back()->with(
                'error',
                'Impossible d’annuler via le statut seul. Utilisez une demande d’annulation caissier, puis « Approuver ».'
            );
        }

        $oldStatus = $order->status;
        $order->status = $request->status;
        $order->save();

        Log::info('Order status updated by admin', [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'old_status' => $oldStatus,
            'new_status' => $request->status,
            'admin_id' => auth()->id(),
        ]);

        return back()->with('success', 'Statut de la commande mis à jour avec succès.');
    }

    public function invoice(Order $order)
    {
        $order->load(['user.parrain', 'cashier', 'items', 'items.product', 'items.package']);

        $sponsor = $order->resolveInvoiceSponsor();

        $cashier = null;
        if (isset($order->metadata['cashier_id'])) {
            $cashier = User::find($order->metadata['cashier_id']);
        } elseif ($order->cashier) {
            $cashier = $order->cashier;
        }

        $backUrl = route('admin.orders.show', $order);

        return view('cashier.invoice', compact('order', 'sponsor', 'cashier', 'backUrl'));
    }

    /**
     * Traiter une demande d'annulation (idempotent + lockForUpdate).
     */
    public function handleCancellation(Request $request, Order $order)
    {
        $request->validate([
            'action' => 'required|in:approve,reject',
            'admin_notes' => 'nullable|string|max:500',
        ]);

        if ($request->action === 'approve') {
            try {
                DB::beginTransaction();

                $locked = Order::query()
                    ->where('id', $order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Idempotence : double-clic / requête concurrente déjà traitée.
                if ($locked->status === 'cancelled') {
                    DB::commit();

                    return redirect()->route('admin.orders.show', $locked)
                        ->with('success', 'Cette commande est déjà annulée.');
                }

                if (
                    ! isset($locked->metadata['cancellation_request'])
                    || ($locked->metadata['cancellation_request']['status'] ?? null) !== 'pending'
                ) {
                    DB::rollBack();

                    return redirect()->back()->with('error', 'Aucune demande d\'annulation en attente.');
                }

                $metadata = $locked->metadata;
                $metadata['cancellation_request']['status'] = 'approved';
                $metadata['cancellation_request']['processed_at'] = now()->toISOString();
                $metadata['cancellation_request']['processed_by'] = auth()->id();

                app(CashierController::class)->applyPosOrderCancellationEffects($locked);

                $locked->metadata = $metadata;
                $locked->status = 'cancelled';
                $locked->payment_status = 'cancelled';
                if (Schema::hasColumn('orders', 'cancelled_at')) {
                    $locked->cancelled_at = now();
                }
                if (Schema::hasColumn('orders', 'cancelled_by')) {
                    $locked->cancelled_by = auth()->id();
                }
                $locked->save();

                DB::commit();

                Log::info('Demande d\'annulation approuvée', [
                    'order_id' => $locked->id,
                    'order_number' => $locked->order_number,
                    'admin_id' => auth()->id(),
                ]);

                return redirect()->route('admin.orders.show', $locked)
                    ->with('success', 'La commande a été annulée avec succès (stock / PV / commissions traités).');
            } catch (\Throwable $e) {
                DB::rollBack();
                Log::error('Erreur approbation annulation: '.$e->getMessage(), [
                    'order_id' => $order->id,
                ]);

                return redirect()->back()->with('error', 'Erreur lors de l\'annulation: '.$e->getMessage());
            }
        }

        try {
            DB::beginTransaction();

            $locked = Order::query()
                ->where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'cancelled') {
                DB::commit();

                return redirect()->route('admin.orders.show', $locked)
                    ->with('success', 'Cette commande est déjà annulée.');
            }

            if (
                ! isset($locked->metadata['cancellation_request'])
                || ($locked->metadata['cancellation_request']['status'] ?? null) !== 'pending'
            ) {
                DB::rollBack();

                return redirect()->back()->with('error', 'Aucune demande d\'annulation en attente.');
            }

            $metadata = $locked->metadata;
            $metadata['cancellation_request']['status'] = 'rejected';
            $metadata['cancellation_request']['processed_at'] = now()->toISOString();
            $metadata['cancellation_request']['processed_by'] = auth()->id();
            $metadata['cancellation_request']['admin_notes'] = $request->admin_notes;

            $locked->metadata = $metadata;
            $locked->save();

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Erreur rejet annulation: '.$e->getMessage(), [
                'order_id' => $order->id,
            ]);

            return redirect()->back()->with('error', 'Erreur lors du rejet: '.$e->getMessage());
        }

        Log::info('Demande d\'annulation rejetée', [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'admin_id' => auth()->id(),
            'reason' => $request->admin_notes,
        ]);

        return redirect()->route('admin.orders.show', $order)
            ->with('warning', 'La demande d\'annulation a été rejetée.');
    }

    public function export(Request $request)
    {
        $query = Order::with(['user']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $orders = $query->orderBy('created_at', 'desc')->get();

        $filename = 'commandes_' . date('Y-m-d') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function() use ($orders) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($file, [
                'ID', 'N° Commande', 'Client', 'Email',
                'Sous-total', 'TVA', 'Livraison', 'Total',
                'Statut', 'Paiement', 'Date'
            ]);

            foreach ($orders as $order) {
                fputcsv($file, [
                    $order->id,
                    $order->order_number,
                    $order->user?->name ?? 'N/A',
                    $order->user?->email ?? 'N/A',
                    number_format($order->subtotal, 2),
                    number_format($order->tax, 2),
                    number_format($order->shipping, 2),
                    number_format($order->total, 2),
                    $order->status,
                    $order->payment_status,
                    $order->created_at->format('Y-m-d H:i')
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}