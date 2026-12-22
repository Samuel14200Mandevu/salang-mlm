<?php
// app/Http/Controllers/Admin/WithdrawalController.php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Services\WithdrawalPayoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WithdrawalController extends Controller
{
    public function __construct(
        private readonly WithdrawalPayoutService $payouts,
    ) {}

    /**
     * Liste des retraits avec recherche et filtres
     */
    public function index(Request $request)
    {
        $query = Withdrawal::with(['user', 'wallet']);

        // Recherche par nom d'utilisateur
        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('user', function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Filtre par statut
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filtre par méthode
        if ($request->filled('method')) {
            $query->where('method', $request->method);
        }

        // Filtre par montant min/max
        if ($request->filled('min_amount')) {
            $query->where('amount', '>=', $request->min_amount);
        }

        if ($request->filled('max_amount')) {
            $query->where('amount', '<=', $request->max_amount);
        }

        // Filtre par date
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $query->orderBy('created_at', 'desc');
        // Mobile : liste complète sans pagination ; desktop : pages de 20
        $withdrawalsAll = (clone $query)->get();
        $withdrawals = $query->paginate(20)->withQueryString();

        // Statistiques
        $stats = [
            'pending' => Withdrawal::where('status', 'pending')->count(),
            'processing' => Withdrawal::where('status', 'processing')->count(),
            'approved' => Withdrawal::where('status', 'approved')->count(),
            'total_amount' => Withdrawal::where('status', 'completed')->sum('amount'),
            'total_fees' => Withdrawal::where('status', 'completed')->sum('fee'),
        ];

        // Méthodes disponibles pour le filtre
        $methods = Withdrawal::distinct()->pluck('method')->filter()->values();

        return view('admin.withdrawals.index', compact('withdrawals', 'withdrawalsAll', 'stats', 'methods'));
    }

    /**
     * Afficher les détails d'un retrait
     */
    public function show($id)
    {
        $withdrawal = Withdrawal::with(['user', 'user.wallet', 'wallet', 'cashier'])
            ->findOrFail($id);

        $userWithdrawals = Withdrawal::where('user_id', $withdrawal->user_id)
            ->where('id', '!=', $id)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        return view('admin.withdrawals.show', compact('withdrawal', 'userWithdrawals'));
    }

    /**
     * Prendre un retrait Mobile Money en traitement (fonds toujours réservés).
     */
    public function process(Request $request, $id)
    {
        $withdrawal = Withdrawal::query()->findOrFail($id);
        $result = $this->payouts->markProcessing($withdrawal, (int) auth()->id());

        if (! ($result['ok'] ?? false)) {
            return back()->with('error', $result['message']);
        }

        return redirect()->route('admin.withdrawals.show', $withdrawal->id)
            ->with('success', $result['message']);
    }

    /**
     * Approuver un retrait.
     * Au-delà du seuil dual_approval : 1ʳᵉ validation → status approved,
     * 2ᵉ validation par un autre admin → transfert autorisé (processing),
     * puis confirmation de la référence d’envoi → completed.
     */
    public function approve(Request $request, $id)
    {
        $actorId = (int) auth()->id();

        try {
            $firstPass = DB::transaction(function () use ($id, $actorId) {
                $withdrawal = Withdrawal::query()->whereKey($id)->lockForUpdate()->firstOrFail();

                if ($withdrawal->method === 'guichet') {
                    return ['handled' => true, 'error' => 'Retrait guichet : le caissier remet les espèces au comptoir.'];
                }

                if (in_array($withdrawal->status, ['pending', 'processing'], true)
                    && $withdrawal->requiresDualApproval()
                    && ! $withdrawal->awaitsTransferConfirmation()
                ) {
                    $meta = is_array($withdrawal->metadata) ? $withdrawal->metadata : [];
                    $meta['first_approver_id'] = $actorId;
                    $meta['first_approved_at'] = now()->toIso8601String();
                    $meta['dual_approval_threshold'] = Withdrawal::dualApprovalThreshold();
                    $withdrawal->status = 'approved';
                    $withdrawal->processed_at = now();
                    $withdrawal->notes = trim(($withdrawal->notes ? $withdrawal->notes.' | ' : '')
                        .'1ʳᵉ validation par '.auth()->user()->name);
                    $withdrawal->metadata = $meta;
                    $withdrawal->save();

                    return ['handled' => true, 'dual_first' => true, 'withdrawal' => $withdrawal];
                }

                return ['handled' => false, 'withdrawal' => $withdrawal];
            });

            if (($firstPass['error'] ?? null) !== null) {
                return back()->with('error', $firstPass['error']);
            }

            if ($firstPass['dual_first'] ?? false) {
                $withdrawal = $firstPass['withdrawal'];
                $this->notifyOtherAdminsDualApproval($withdrawal->fresh(['user']), auth()->user());

                Log::info('Retrait 1re validation (dual approval)', [
                    'withdrawal_id' => $withdrawal->id,
                    'admin_id' => $actorId,
                    'amount' => $withdrawal->amount,
                ]);

                return redirect()->route('admin.withdrawals')
                    ->with(
                        'success',
                        "Retrait #{$withdrawal->id} : 1ʳᵉ validation enregistrée. "
                        .'Un autre administrateur doit autoriser le transfert (seuil $'
                        .number_format(Withdrawal::dualApprovalThreshold(), 0).').'
                    );
            }

            $withdrawal = $firstPass['withdrawal'];

            if ($withdrawal->status === 'approved' && $withdrawal->requiresDualApproval()) {
                $firstId = $withdrawal->firstApproverId();
                if ($firstId && $firstId === $actorId) {
                    return back()->with(
                        'error',
                        'La 2ᵉ validation doit être faite par un autre administrateur.'
                    );
                }

                $result = $this->payouts->authorizePayout(
                    $withdrawal,
                    $actorId,
                    isSecondApproval: true,
                    notes: $request->input('notes')
                );

                return $this->redirectPayoutResult($result, $withdrawal->id);
            }

            if (! in_array($withdrawal->status, ['pending', 'processing'], true)
                || $withdrawal->awaitsTransferConfirmation()
            ) {
                return redirect()->route('admin.withdrawals')
                    ->with('error', $withdrawal->awaitsTransferConfirmation()
                        ? 'Transfert déjà autorisé. Confirmez avec la référence d’envoi.'
                        : 'Ce retrait ne peut pas être approuvé.');
            }

            $result = $this->payouts->authorizePayout(
                $withdrawal,
                $actorId,
                isSecondApproval: false,
                notes: $request->input('notes')
            );

            return $this->redirectPayoutResult($result, $withdrawal->id);
        } catch (\Exception $e) {
            Log::error('Erreur approbation retrait', [
                'withdrawal_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Erreur: '.$e->getMessage());
        }
    }

    public function confirm(Request $request, $id)
    {
        $request->validate([
            'transfer_reference' => 'required|string|min:3|max:80',
            'notes' => 'nullable|string|max:500',
        ]);

        $withdrawal = Withdrawal::query()->findOrFail($id);
        $alreadyCompleted = $withdrawal->status === 'completed';
        $result = $this->payouts->confirmTransfer(
            $withdrawal,
            (int) auth()->id(),
            (string) $request->input('transfer_reference'),
            $request->input('notes')
        );

        if (! ($result['ok'] ?? false)) {
            return back()->withInput()->with('error', $result['message']);
        }

        Log::info('Retrait Mobile Money confirmé', [
            'withdrawal_id' => $withdrawal->id,
            'admin_id' => auth()->id(),
            'transfer_reference' => $request->input('transfer_reference'),
        ]);

        $fresh = $withdrawal->fresh(['user']);
        if (! $alreadyCompleted && $fresh?->user) {
            try {
                $fresh->user->notifyNow(new \App\Notifications\WithdrawalApprovedNotification(
                    $fresh->amount,
                    $fresh->method,
                    $fresh->net_amount,
                    $fresh->id
                ));
            } catch (\Throwable $e) {
                Log::error('Notification retrait confirmé impossible', [
                    'withdrawal_id' => $fresh->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return redirect()->route('admin.withdrawals')
            ->with('success', $result['message']);
    }

    public function batchApprove(Request $request)
    {
        return back()->with(
            'error',
            'L’approbation en lot est désactivée : chaque retrait Mobile Money doit être autorisé puis confirmé avec sa référence de transfert.'
        );
    }

    public function stats()
    {
        return response()->json([
            'pending' => Withdrawal::where('status', 'pending')->count(),
            'processing' => Withdrawal::where('status', 'processing')->count(),
            'approved' => Withdrawal::where('status', 'approved')->count(),
            'completed' => Withdrawal::where('status', 'completed')->count(),
            'failed' => Withdrawal::where('status', 'failed')->count(),
        ]);
    }

    /**
     * @param  array{ok: bool, message: string}  $result
     */
    private function redirectPayoutResult(array $result, int $withdrawalId)
    {
        if (! ($result['ok'] ?? false)) {
            return back()->with('error', $result['message']);
        }

        return redirect()->route('admin.withdrawals.show', $withdrawalId)
            ->with('success', $result['message']);
    }

    /**
     * Rejeter un retrait
     */
    public function reject(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ]);

        DB::beginTransaction();

        try {
            $withdrawal = Withdrawal::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if (! in_array($withdrawal->status, ['pending', 'processing', 'approved'], true)) {
                DB::rollBack();

                return redirect()->route('admin.withdrawals')
                    ->with('error', 'Ce retrait ne peut pas être rejeté.');
            }

            if ($withdrawal->awaitsTransferConfirmation()) {
                DB::rollBack();

                return back()->with(
                    'error',
                    'Transfert déjà autorisé : confirmez la référence d’envoi, ou contactez le support avant tout rejet.'
                );
            }

            $wallet = Wallet::query()->whereKey($withdrawal->wallet_id)->lockForUpdate()->first();

            if ($wallet) {
                $alreadyRefunded = Transaction::query()
                    ->where('user_id', $withdrawal->user_id)
                    ->where('type', 'refund')
                    ->where('status', 'completed')
                    ->where(function ($q) use ($withdrawal) {
                        $q->where('metadata->withdrawal_id', $withdrawal->id)
                            ->orWhere('description', 'like', '%retrait rejeté #'.$withdrawal->id.'%')
                            ->orWhere('description', 'like', '%retrait annulé #'.$withdrawal->id.'%')
                            ->orWhere('description', 'like', '%retrait guichet annulé #'.$withdrawal->id.'%');
                    })
                    ->exists();

                if (! $alreadyRefunded) {
                    $balanceBefore = $wallet->balance;
                    $wallet->balance += $withdrawal->amount;
                    $wallet->pending_balance = max(0, (float) $wallet->pending_balance - (float) $withdrawal->amount);
                    $wallet->save();

                    Transaction::create([
                        'user_id' => $withdrawal->user_id,
                        'wallet_id' => $wallet->id,
                        'type' => 'refund',
                        'amount' => $withdrawal->amount,
                        'fee' => 0,
                        'net_amount' => $withdrawal->amount,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $wallet->balance,
                        'status' => 'completed',
                        'description' => 'Remboursement pour retrait rejeté #'.$withdrawal->id,
                        'metadata' => [
                            'withdrawal_id' => $withdrawal->id,
                            'admin_id' => auth()->id(),
                            'reason' => $request->reason,
                        ],
                        'completed_at' => now(),
                    ]);
                } else {
                    $wallet->pending_balance = max(0, (float) $wallet->pending_balance - (float) $withdrawal->amount);
                    $wallet->save();
                }
            }

            $withdrawal->status = 'failed';
            $withdrawal->processed_at = now();
            $withdrawal->notes = 'Rejeté: '.$request->reason;
            $withdrawal->save();

            // Aligner la ligne ledger portefeuille (sinon reste « En attente »).
            $pendingTx = $this->findPendingWithdrawalLedger($withdrawal);

            if ($pendingTx) {
                $pendingTx->status = 'failed';
                $pendingTx->description = 'Retrait refusé #'.$withdrawal->id.' — '.$request->reason;
                $pendingTx->save();
            }

            DB::commit();

            Log::info('Retrait rejeté', [
                'withdrawal_id' => $withdrawal->id,
                'user_id' => $withdrawal->user_id,
                'amount' => $withdrawal->amount,
                'reason' => $request->reason,
                'admin_id' => auth()->id(),
            ]);

            if ($withdrawal->user) {
                try {
                    $withdrawal->user->notifyNow(new \App\Notifications\WithdrawalRejectedNotification(
                        $withdrawal->amount,
                        $request->reason,
                        $withdrawal->id
                    ));
                } catch (\Throwable $e) {
                    Log::error('Notification retrait rejeté impossible', [
                        'withdrawal_id' => $withdrawal->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return redirect()->route('admin.withdrawals')
                ->with('success', "Retrait #{$withdrawal->id} rejeté.");

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur rejet retrait', [
                'withdrawal_id' => $id,
                'error' => $e->getMessage()
            ]);
            return back()->with('error', 'Erreur: ' . $e->getMessage());
        }
    }

    /**
     * Exporter les retraits en CSV
     */
    public function export(Request $request)
    {
        $query = Withdrawal::with(['user']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $withdrawals = $query->orderBy('created_at', 'desc')->get();

        $headers = [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="retraits_' . date('Y-m-d') . '.csv"',
        ];

        $callback = function() use ($withdrawals) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($file, [
                'ID', 'Utilisateur', 'Email', 'Montant', 'Frais', 'Net',
                'Méthode', 'Statut', 'Créé le', 'Traité le', 'Terminé le'
            ]);

            $statusLabels = [
                'pending' => 'En attente',
                'processing' => 'En traitement',
                'completed' => 'Terminé',
                'failed' => 'Échoué',
            ];

            foreach ($withdrawals as $w) {
                fputcsv($file, [
                    $w->id,
                    $w->user->name ?? 'N/A',
                    $w->user->email ?? 'N/A',
                    number_format($w->amount, 2),
                    number_format($w->fee, 2),
                    number_format($w->net_amount, 2),
                    $w->method,
                    $statusLabels[$w->status] ?? $w->status,
                    $w->created_at->format('d/m/Y H:i'),
                    $w->processed_at ? $w->processed_at->format('d/m/Y H:i') : 'En attente',
                    $w->completed_at ? $w->completed_at->format('d/m/Y H:i') : 'En attente',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Ligne ledger withdrawal encore pending liée à ce retrait.
     */
    private function findPendingWithdrawalLedger(Withdrawal $withdrawal): ?Transaction
    {
        return Transaction::query()
            ->where('user_id', $withdrawal->user_id)
            ->where('type', 'withdrawal')
            ->where('status', 'pending')
            ->where(function ($q) use ($withdrawal) {
                $q->where('metadata->withdrawal_id', $withdrawal->id)
                    ->orWhere(function ($inner) use ($withdrawal) {
                        $inner->whereBetween('created_at', [
                            $withdrawal->created_at->copy()->subMinutes(5),
                            $withdrawal->created_at->copy()->addMinutes(5),
                        ])->where('amount', -1 * (float) $withdrawal->amount);
                    });
            })
            ->latest('id')
            ->first();
    }

    private function notifyOtherAdminsDualApproval(Withdrawal $withdrawal, $firstApprover): void
    {
        $admins = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'it_manager']))
            ->where('id', '!=', $firstApprover->id)
            ->get();

        foreach ($admins as $admin) {
            try {
                $admin->notifyNow(new \App\Notifications\WithdrawalDualApprovalAdminNotification(
                    $withdrawal,
                    $firstApprover
                ));
            } catch (\Throwable $e) {
                Log::error('Dual approval notify failed', [
                    'admin_id' => $admin->id,
                    'withdrawal_id' => $withdrawal->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}