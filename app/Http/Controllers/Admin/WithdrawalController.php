<?php
// app/Http/Controllers/Admin/WithdrawalController.php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Withdrawal;
use App\Models\Wallet;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WithdrawalController extends Controller
{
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

        $withdrawals = $query->orderBy('created_at', 'desc')->paginate(20);

        // Statistiques
        $stats = [
            'pending' => Withdrawal::where('status', 'pending')->count(),
            'processing' => Withdrawal::where('status', 'processing')->count(),
            'total_amount' => Withdrawal::where('status', 'completed')->sum('amount'),
            'total_fees' => Withdrawal::where('status', 'completed')->sum('fee'),
        ];

        // Méthodes disponibles pour le filtre
        $methods = Withdrawal::distinct()->pluck('method')->filter()->values();

        return view('admin.withdrawals.index', compact('withdrawals', 'stats', 'methods'));
    }

    /**
     * Afficher les détails d'un retrait
     */
    public function show($id)
    {
        $withdrawal = Withdrawal::with(['user', 'user.wallet', 'wallet'])
            ->findOrFail($id);

        $userWithdrawals = Withdrawal::where('user_id', $withdrawal->user_id)
            ->where('id', '!=', $id)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        return view('admin.withdrawals.show', compact('withdrawal', 'userWithdrawals'));
    }

    /**
     * Approuver un retrait
     */
    public function approve(Request $request, $id)
    {
        DB::beginTransaction();

        try {
            $withdrawal = Withdrawal::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if (! in_array($withdrawal->status, ['pending', 'processing'], true)) {
                DB::rollBack();

                return redirect()->route('admin.withdrawals')
                    ->with('error', 'Ce retrait ne peut pas être approuvé.');
            }

            $wallet = Wallet::query()->whereKey($withdrawal->wallet_id)->lockForUpdate()->first();

            if (! $wallet) {
                DB::rollBack();

                return back()->with('error', 'Portefeuille non trouvé.');
            }

            // Solde déjà réservé à la demande (balance → pending_balance) : ne pas redébiter.
            if ((float) $wallet->pending_balance < (float) $withdrawal->amount) {
                DB::rollBack();

                return back()->with('error', 'Montant en attente insuffisant pour ce retrait.');
            }

            $balanceBefore = $wallet->balance;
            $wallet->pending_balance = max(0, (float) $wallet->pending_balance - (float) $withdrawal->amount);
            $wallet->total_withdrawn += $withdrawal->amount;
            $wallet->save();

            // Aligner la ligne pending d’origine (évite 2e ligne completed + fantôme « En attente »).
            $pendingTx = $this->findPendingWithdrawalLedger($withdrawal);

            if ($pendingTx) {
                $meta = is_array($pendingTx->metadata) ? $pendingTx->metadata : [];
                $meta['withdrawal_id'] = $withdrawal->id;
                $meta['admin_id'] = auth()->id();
                $pendingTx->status = 'completed';
                $pendingTx->fee = $withdrawal->fee;
                $pendingTx->net_amount = -1 * (float) $withdrawal->net_amount;
                $pendingTx->balance_before = $balanceBefore;
                $pendingTx->balance_after = $wallet->balance;
                $pendingTx->description = "Retrait approuvé via {$withdrawal->method}";
                $pendingTx->metadata = $meta;
                $pendingTx->completed_at = now();
                $pendingTx->save();
            } else {
                Transaction::create([
                    'user_id' => $withdrawal->user_id,
                    'wallet_id' => $wallet->id,
                    'type' => 'withdrawal',
                    'amount' => -$withdrawal->amount,
                    'fee' => $withdrawal->fee,
                    'net_amount' => -$withdrawal->net_amount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $wallet->balance,
                    'status' => 'completed',
                    'description' => "Retrait approuvé via {$withdrawal->method}",
                    'metadata' => [
                        'withdrawal_id' => $withdrawal->id,
                        'admin_id' => auth()->id(),
                    ],
                    'completed_at' => now(),
                ]);
            }

            $withdrawal->status = 'completed';
            $withdrawal->processed_at = now();
            $withdrawal->completed_at = now();
            $withdrawal->notes = $request->notes ?? 'Retrait approuvé par l\'administrateur';
            $withdrawal->save();

            DB::commit();

            Log::info('Retrait approuvé', [
                'withdrawal_id' => $withdrawal->id,
                'user_id' => $withdrawal->user_id,
                'amount' => $withdrawal->amount,
                'admin_id' => auth()->id(),
            ]);

            return redirect()->route('admin.withdrawals')
                ->with('success', "Retrait #{$withdrawal->id} approuvé avec succès.");

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur approbation retrait', [
                'withdrawal_id' => $id,
                'error' => $e->getMessage()
            ]);
            return back()->with('error', 'Erreur: ' . $e->getMessage());
        }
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

            if (! in_array($withdrawal->status, ['pending', 'processing'], true)) {
                DB::rollBack();

                return redirect()->route('admin.withdrawals')
                    ->with('error', 'Ce retrait ne peut pas être rejeté.');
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
}