<?php
// app/Http/Controllers/WalletController.php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Models\Commission;
use App\Services\BinancePayService;
use App\Services\PaymentService;
use App\Services\WalletCommissionBreakdown;
use App\Support\OptGatewayChannels;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class WalletController extends Controller
{
    public function __construct(
        protected WalletCommissionBreakdown $commissionBreakdown,
        protected PaymentService $paymentService,
        protected BinancePayService $binancePayService,
    ) {
        $this->middleware(function ($request, $next) {
            $user = Auth::user();
            if ($user && ! $user->isWalletEligible()) {
                abort(403, 'Les caissiers et responsables IT n’ont pas de portefeuille.');
            }

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $wallet = $user->wallet;

        $balance = $wallet ? $wallet->balance : 0;
        $pendingBalance = $wallet ? $wallet->pending_balance : 0;
        $totalWithdrawn = $wallet ? $wallet->total_withdrawn : 0;
        $totalDeposited = $wallet ? $wallet->total_deposited : 0;

        $activityPeriod = $request->query('period', 'week');
        if (! in_array($activityPeriod, ['week', 'month', 'all'], true)) {
            $activityPeriod = 'week';
        }
        $activitySince = match ($activityPeriod) {
            'month' => Carbon::now()->startOfMonth(),
            'week' => Carbon::now()->startOfWeek(),
            default => null,
        };
        $activityPeriodLabels = [
            'week' => 'Cette semaine',
            'month' => 'Ce mois',
            'all' => 'Tout',
        ];
        $activityPeriodLabel = $activityPeriodLabels[$activityPeriod];

        $bonusMonths = $this->commissionBreakdown->bonusMonthOptions();
        $defaultBonusMonth = array_key_last($bonusMonths) ?: '';
        $sessionBonusMonth = (string) $request->session()->get('wallet_bonus_month', '');
        $bonusMonth = (string) $request->query(
            'bonus_month',
            array_key_exists($sessionBonusMonth, $bonusMonths) ? $sessionBonusMonth : $defaultBonusMonth
        );
        if (! array_key_exists($bonusMonth, $bonusMonths)) {
            $bonusMonth = $defaultBonusMonth;
        }
        $request->session()->put('wallet_bonus_month', $bonusMonth);
        $bonusMonthLabel = $bonusMonths[$bonusMonth] ?? $bonusMonth;

        // Historique : dépôts, retraits, retours + crédits système (parrainage / Cash POS uniquement).
        // Les bonus Direct / Indirect / Leadership restent dans Mes commissions, pas ici.
        $transactions = Transaction::where('user_id', $user->id)
            ->visibleToMember()
            ->where(function ($query) {
                $query->whereIn('type', ['deposit', 'withdrawal', 'refund'])
                    ->orWhere(function ($commissionQuery) {
                        $commissionQuery->where('type', 'commission')
                            ->where(function ($kindQuery) {
                                $kindQuery->where('metadata->type', 'sponsor')
                                    ->orWhere('metadata->type', 'cash_pos');
                            });
                    });
            })
            ->orderBy('created_at', 'desc')
            ->paginate(15)
            ->appends([
                'period' => $activityPeriod,
                'bonus_month' => $bonusMonth,
            ]);

        $transactionStats = $this->transactionStatsForUser($user->id, null);
        $activityOverview = $this->buildActivityOverview($user->id, $activitySince);

        $monthlyCommissions = Commission::where('user_id', $user->id)
            ->where('status', 'paid')
            ->select(
                DB::raw('DATE_FORMAT(created_at, "%Y-%m") as month'),
                DB::raw('SUM(amount) as total')
            )
            ->groupBy('month')
            ->orderBy('month', 'desc')
            ->limit(6)
            ->get()
            ->reverse()
            ->values();

        // Direct / Indirect / Leadership / Profit POS (y compris cash payé au guichet)
        $bonusByType = $this->commissionBreakdown->paidByType($user->id, $bonusMonth ?: null);
        $careerProgress = \App\Support\CareerQualificationPrizes::memberProgress($user);

        $pendingDeposits = Transaction::query()
            ->where('user_id', $user->id)
            ->where('type', 'deposit')
            ->where('status', 'pending')
            ->where(function ($q) {
                $q->whereIn('provider', array_merge(
                    OptGatewayChannels::keys(),
                    ['optgateway', 'binance']
                ))
                    ->orWhere('reference', 'like', 'FP-%')
                    ->orWhere('reference', 'like', 'BP%');
            })
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $pendingDepositCount = $pendingDeposits->count();
        $autoRefreshPending = $pendingDepositCount > 0;

        return view('wallet.index', compact(
            'balance',
            'pendingBalance',
            'totalWithdrawn',
            'totalDeposited',
            'transactions',
            'transactionStats',
            'monthlyCommissions',
            'bonusByType',
            'careerProgress',
            'bonusMonths',
            'bonusMonth',
            'bonusMonthLabel',
            'activityOverview',
            'activityPeriod',
            'activityPeriodLabel',
            'pendingDepositCount',
            'pendingDeposits',
            'autoRefreshPending'
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function transactionStatsForUser(int $userId, ?Carbon $since): array
    {
        $applySince = function ($query) use ($since) {
            if ($since) {
                $query->where('created_at', '>=', $since);
            }

            return $query;
        };

        return [
            'total_deposit' => $applySince(
                Transaction::where('user_id', $userId)
                    ->where('type', 'deposit')
                    ->where('status', 'completed')
            )->sum('amount'),
            'total_withdrawal' => $applySince(
                Transaction::where('user_id', $userId)
                    ->where('type', 'withdrawal')
                    ->where('status', 'completed')
            )->sum('amount'),
            'total_refund' => $applySince(
                Transaction::where('user_id', $userId)
                    ->where('type', 'refund')
                    ->where('status', 'completed')
                    ->where(function ($q) {
                        $q->whereNull('metadata->double_credit_reversed')
                            ->orWhere('metadata->double_credit_reversed', false);
                    })
            )->sum('amount'),
            'count_deposit' => $applySince(
                Transaction::where('user_id', $userId)
                    ->where('type', 'deposit')
                    ->where('status', 'completed')
            )->count(),
            'count_withdrawal' => $applySince(
                Transaction::where('user_id', $userId)
                    ->where('type', 'withdrawal')
                    ->where('status', 'completed')
            )->count(),
            'count_refund' => $applySince(
                Transaction::where('user_id', $userId)
                    ->where('type', 'refund')
                    ->where('status', 'completed')
                    ->where(function ($q) {
                        $q->whereNull('metadata->double_credit_reversed')
                            ->orWhere('metadata->double_credit_reversed', false);
                    })
            )->count(),
        ];
    }

    /**
     * @return list<array{key: string, label: string, value: string, percent: int, icon: string}>
     */
    private function buildActivityOverview(int $userId, ?Carbon $since): array
    {
        $stats = $this->transactionStatsForUser($userId, $since);
        $operations = ($stats['count_deposit'] ?? 0)
            + ($stats['count_withdrawal'] ?? 0)
            + ($stats['count_refund'] ?? 0);

        $raw = [
            'deposit' => abs((float) ($stats['total_deposit'] ?? 0)),
            'withdrawal' => abs((float) ($stats['total_withdrawal'] ?? 0)),
            'refund' => abs((float) ($stats['total_refund'] ?? 0)),
            'operations' => (float) $operations,
        ];
        $max = max($raw) ?: 0.0;

        $cards = [
            [
                'key' => 'deposit',
                'label' => 'Dépôts',
                'value' => '$'.number_format($raw['deposit'], 2),
                'icon' => 'wallet',
            ],
            [
                'key' => 'withdrawal',
                'label' => 'Retraits',
                'value' => '$'.number_format($raw['withdrawal'], 2),
                'icon' => 'withdraw',
            ],
            [
                'key' => 'refund',
                'label' => 'Retours',
                'value' => '$'.number_format($raw['refund'], 2),
                'icon' => 'wallet',
            ],
            [
                'key' => 'operations',
                'label' => 'Opérations',
                'value' => (string) (int) $raw['operations'],
                'icon' => 'document',
            ],
        ];

        foreach ($cards as $i => $card) {
            $amount = $raw[$card['key']];
            $cards[$i]['percent'] = $max > 0 && $amount > 0
                ? (int) round($amount / $max * 100)
                : 0;
        }

        return $cards;
    }

    public function deposit()
    {
        $user = Auth::user();
        $wallet = $user->wallet;
        $balance = $wallet ? $wallet->balance : 0;

        $deposits = Transaction::where('user_id', $user->id)
            ->where('type', 'deposit')
            ->visibleToMember()
            ->orderBy('created_at', 'desc')
            ->take(20)
            ->get()
            ->reject(fn (Transaction $tx) => $tx->isWithdrawalFundReturn())
            ->take(10)
            ->values();

        $pendingDepositCount = $deposits->where('status', 'pending')->count();
        $autoRefreshPending = $pendingDepositCount > 0;

        return view('wallet.deposit', compact(
            'balance',
            'deposits',
            'pendingDepositCount',
            'autoRefreshPending'
        ));
    }

    public function storeDeposit(Request $request)
    {
        $channelKeys = OptGatewayChannels::selectableKeys();
        $maxDeposit = (float) config('payment.limits.max_deposit', 5000);
        $rules = [
            'amount' => 'required|numeric|min:1|max:'.$maxDeposit,
            'payment_method' => 'required|in:crypto,mobile_money,bank,card',
        ];

        $optGatewayDeposit = in_array($request->payment_method, ['mobile_money', 'card'], true);
        if ($optGatewayDeposit) {
            if ($request->payment_method === 'card') {
                $request->merge(['provider' => 'card']);
            }
            $rules['provider'] = ['required', Rule::in($channelKeys)];
            $provider = OptGatewayChannels::normalize((string) $request->input('provider', 'mpesa'));
            if (OptGatewayChannels::requiresPhone($provider)) {
                $rules['phone_number'] = 'required|string|min:9|max:15';
            } else {
                $rules['phone_number'] = 'nullable|string|min:9|max:15';
            }
        }

        $request->validate($rules);

        $user = Auth::user();
        $amount = (float) $request->amount;
        $paymentMethod = $request->payment_method;

        if ($paymentMethod === 'bank') {
            return back()
                ->withInput()
                ->with('error', 'Le virement bancaire n’est pas encore disponible. Utilisez Mobile Money / carte OPTGateway ou Binance Pay.');
        }

        if ($optGatewayDeposit) {
            $provider = OptGatewayChannels::normalize((string) $request->input('provider', 'mpesa'));
            $currency = OptGatewayChannels::depositCurrency();
            $min = OptGatewayChannels::minAmount($provider, $currency);
            $max = min(
                OptGatewayChannels::maxAmount($provider, $currency),
                (float) config('payment.limits.max_deposit', 5000)
            );
            if ($amount < $min || $amount > $max) {
                return back()
                    ->withInput()
                    ->with('error', sprintf(
                        'Montant hors limites pour %s : min $%s, max $%s.',
                        OptGatewayChannels::label($provider),
                        number_format($min, 2),
                        number_format($max, 2)
                    ));
            }

            $result = $this->paymentService->processMobileMoneyPayment(
                $user->id,
                $amount,
                $provider,
                $request->input('phone_number')
            );

            if (! ($result['success'] ?? false)) {
                return back()
                    ->withInput()
                    ->with('error', $result['error'] ?? $result['message'] ?? 'Erreur OPTGateway');
            }

            Log::info('OPTGateway deposit initiated', [
                'user_id' => $user->id,
                'amount' => $amount,
                'reference' => $result['reference'] ?? null,
                'session_id' => $result['session_id'] ?? $result['order_number'] ?? null,
            ]);

            if (! empty($result['checkout_url'])) {
                return redirect()->away($result['checkout_url']);
            }

            return redirect()->route('wallet.index')
                ->with(
                    'success',
                    'Demande Mobile Money de $'.number_format($amount, 2).
                    ' initiée via OPTGateway. Réf: '.($result['reference'] ?? '')
                );
        }

        if ($paymentMethod === 'crypto') {
            try {
                $result = $this->binancePayService->createOrder($user, $amount, [
                    'goods_name' => 'Depot portefeuille Salang',
                    'goods_detail' => 'Depot USDT via Binance Pay',
                    'currency_label' => 'USDT',
                    'note' => $request->crypto_address,
                ]);
            } catch (\Throwable $e) {
                Log::error('Binance Pay deposit error', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

                return back()
                    ->withInput()
                    ->with('error', 'Erreur Binance Pay. Réessayez plus tard.');
            }

            if (! ($result['success'] ?? false)) {
                return back()
                    ->withInput()
                    ->with('error', $result['error'] ?? $result['message'] ?? 'Erreur Binance Pay');
            }

            Log::info('Binance Pay deposit initiated', [
                'user_id' => $user->id,
                'amount' => $amount,
                'reference' => $result['reference'] ?? null,
                'prepay_id' => $result['prepay_id'] ?? null,
            ]);

            return redirect()->away($result['checkout_url']);
        }

        $wallet = $user->wallet;
        if (! $wallet) {
            $wallet = Wallet::create([
                'user_id' => $user->id,
                'balance' => 0,
                'pending_balance' => 0,
                'total_withdrawn' => 0,
                'total_deposited' => 0,
                'currency' => 'USD',
                'is_active' => true,
            ]);
        }

        DB::beginTransaction();

        try {
            // Ne jamais créditer avant confirmation paiement (webhook / admin).
            $transaction = Transaction::create([
                'user_id' => $user->id,
                'wallet_id' => $wallet->id,
                'type' => 'deposit',
                'amount' => $amount,
                'fee' => 0,
                'net_amount' => $amount,
                'balance_before' => $wallet->balance,
                'balance_after' => $wallet->balance,
                'status' => 'pending',
                'reference' => 'DEP-'.strtoupper(uniqid()),
                'provider' => $paymentMethod,
                'description' => 'Deposit via '.ucfirst(str_replace('_', ' ', $paymentMethod)),
                'metadata' => [
                    'payment_method' => $paymentMethod,
                    'crypto_address' => $request->crypto_address,
                    'bank_details' => $request->bank_details,
                ],
            ]);

            DB::commit();

            Log::info('Deposit requested (pending payment)', [
                'user_id' => $user->id,
                'amount' => $amount,
                'method' => $paymentMethod,
                'transaction_id' => $transaction->id,
            ]);

            return redirect()->route('wallet.index')
                ->with('success', 'Demande de dépôt de $'.number_format($amount, 2).' enregistrée. Le solde sera crédité après confirmation du paiement.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error depositing', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Erreur lors de l\'enregistrement du dépôt.');
        }
    }

    /**
     * Annule un dépôt pending, ou retire de l'historique un dépôt failed/cancelled/completed.
     * N'altère jamais le solde wallet (y compris pour un dépôt completed masqué).
     */
    public function cancelDeposit(Request $request, Transaction $transaction)
    {
        $user = Auth::user();

        $result = DB::transaction(function () use ($user, $transaction) {
            $locked = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || (int) $locked->user_id !== (int) $user->id) {
                return ['ok' => false, 'message' => 'Dépôt introuvable.', 'status' => 404];
            }

            if ($locked->type !== 'deposit') {
                return ['ok' => false, 'message' => 'Seuls les dépôts peuvent être gérés ici.', 'status' => 422];
            }

            if ($locked->isWithdrawalFundReturn()) {
                return ['ok' => false, 'message' => 'Utilisez la suppression du remboursement.', 'status' => 422];
            }

            if (! in_array($locked->status, ['pending', 'failed', 'cancelled', 'completed'], true)) {
                return [
                    'ok' => false,
                    'message' => 'Ce dépôt ne peut pas être retiré (statut '.$locked->status.').',
                    'status' => 422,
                ];
            }

            $meta = is_array($locked->metadata) ? $locked->metadata : [];
            $statusBefore = $locked->status;

            if ($locked->status === 'pending') {
                $meta['cancelled_by'] = 'member';
                $meta['cancelled_at'] = now()->toIso8601String();
                $locked->status = 'cancelled';
                $action = 'cancelled';
                $message = 'Dépôt annulé. Il n’attend plus de confirmation réseau.';
            } else {
                // failed / cancelled / completed : masquage historique uniquement (solde intact).
                $meta['hidden_by_member'] = true;
                $meta['hidden_by_member_at'] = now()->toIso8601String();
                $action = 'hidden';
                $message = 'Dépôt retiré de votre historique.';
            }

            $locked->metadata = $meta;
            $locked->save();

            app(\App\Services\MemberTrashService::class)->recordDepositDismiss($user, $locked, [
                'action' => $action,
                'status_before' => $statusBefore,
                'status_after' => $locked->status,
                'summary' => $message,
            ]);

            Log::info('Wallet deposit dismissed by member', [
                'user_id' => $user->id,
                'transaction_id' => $locked->id,
                'reference' => $locked->reference,
                'status' => $locked->status,
                'trash_action' => $action,
            ]);

            return ['ok' => true, 'message' => $message, 'status' => 200];
        });

        if (! ($result['ok'] ?? false)) {
            return back()->with('error', $result['message'] ?? 'Action impossible.');
        }

        return redirect()
            ->route('wallet.index')
            ->with('success', $result['message'] ?? 'Dépôt mis à jour.');
    }

    /**
     * Retire un remboursement / retour de fonds de l’historique membre (solde inchangé).
     */
    public function dismissRefund(Request $request, Transaction $transaction)
    {
        $user = Auth::user();

        $result = DB::transaction(function () use ($user, $transaction) {
            $locked = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || (int) $locked->user_id !== (int) $user->id) {
                return ['ok' => false, 'message' => 'Opération introuvable.', 'status' => 404];
            }

            if (! $locked->isRefundLike() && $locked->type !== 'refund') {
                return ['ok' => false, 'message' => 'Seuls les remboursements peuvent être gérés ici.', 'status' => 422];
            }

            // Legacy : recrédit retrait stocké en type deposit — masquer via le même flux.
            if ($locked->type === 'deposit' && $locked->isWithdrawalFundReturn()) {
                if (! $locked->canBeDismissedByMember()) {
                    return ['ok' => false, 'message' => 'Cette opération ne peut pas être retirée.', 'status' => 422];
                }
            } elseif ($locked->type !== 'refund' || ! $locked->canBeDismissedByMember()) {
                return ['ok' => false, 'message' => 'Cette opération ne peut pas être retirée.', 'status' => 422];
            }

            $meta = is_array($locked->metadata) ? $locked->metadata : [];
            $statusBefore = $locked->status;
            $meta['hidden_by_member'] = true;
            $meta['hidden_by_member_at'] = now()->toIso8601String();
            $locked->metadata = $meta;
            $locked->save();

            $label = $locked->type_label;
            $message = $label.' retiré de votre historique.';

            app(\App\Services\MemberTrashService::class)->recordRefundDismiss($user, $locked, [
                'action' => 'hidden',
                'status_before' => $statusBefore,
                'status_after' => $locked->status,
                'summary' => $message,
            ]);

            Log::info('Wallet refund dismissed by member', [
                'user_id' => $user->id,
                'transaction_id' => $locked->id,
                'type' => $locked->type,
            ]);

            return ['ok' => true, 'message' => $message, 'status' => 200];
        });

        if (! ($result['ok'] ?? false)) {
            return back()->with('error', $result['message'] ?? 'Action impossible.');
        }

        return redirect()
            ->route('wallet.index')
            ->with('success', $result['message'] ?? 'Opération retirée.');
    }

    /**
     * Annuler / masquer un retrait affiché dans l’historique portefeuille
     * quand la ligne Withdrawal liée est absente ou introuvable.
     */
    public function cancelWithdrawalTransaction(Request $request, Transaction $transaction)
    {
        $user = Auth::user();

        $result = DB::transaction(function () use ($user, $transaction) {
            $locked = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || (int) $locked->user_id !== (int) $user->id) {
                return ['ok' => false, 'message' => 'Opération introuvable.', 'status' => 404];
            }

            if ($locked->type !== 'withdrawal') {
                return ['ok' => false, 'message' => 'Seuls les retraits peuvent être gérés ici.', 'status' => 422];
            }

            if ($locked->isHiddenByMember()) {
                return ['ok' => false, 'message' => 'Cette opération est déjà retirée de l’historique.', 'status' => 422];
            }

            // Si le retrait métier est encore gérable, déléguer au flux dédié.
            $related = $locked->relatedWithdrawal();
            if ($related && $related->canBeDismissedByMember()) {
                return [
                    'ok' => false,
                    'delegate_withdrawal_id' => $related->id,
                    'status' => 302,
                ];
            }

            if (! in_array($locked->status, ['pending', 'failed', 'cancelled', 'completed'], true)) {
                return [
                    'ok' => false,
                    'message' => 'Ce retrait ne peut pas être retiré (statut '.$locked->status.').',
                    'status' => 422,
                ];
            }

            $meta = is_array($locked->metadata) ? $locked->metadata : [];
            $statusBefore = $locked->status;
            $amount = abs((float) $locked->amount);
            $withdrawalId = data_get($meta, 'withdrawal_id') ?: ($related?->id);

            // Retrait métier déjà tranché (échec / annulation / payé) ou déjà recrédité :
            // masquer seulement — jamais un 2ᵉ crédit (bug $2 → $4).
            $alreadySettled = $related && $related->status !== 'pending';
            $alreadyRefunded = $withdrawalId
                ? Transaction::query()
                    ->where('user_id', $user->id)
                    ->where('type', 'refund')
                    ->where('status', 'completed')
                    ->where(function ($q) use ($withdrawalId, $locked) {
                        $q->where('metadata->withdrawal_id', (int) $withdrawalId)
                            ->orWhere('metadata->source_transaction_id', $locked->id)
                            ->orWhere('description', 'like', '%#'.(int) $withdrawalId.'%');
                    })
                    ->exists()
                : false;

            if ($locked->status === 'pending' && ! $alreadySettled && ! $alreadyRefunded) {
                $wallet = Wallet::query()
                    ->where('user_id', $user->id)
                    ->when($locked->wallet_id, fn ($q) => $q->whereKey($locked->wallet_id))
                    ->lockForUpdate()
                    ->first();

                if (! $wallet) {
                    return ['ok' => false, 'message' => 'Portefeuille introuvable.', 'status' => 404];
                }

                $balanceBefore = (float) $wallet->balance;
                $wallet->balance = $balanceBefore + $amount;
                $wallet->pending_balance = max(0, (float) $wallet->pending_balance - $amount);
                $wallet->save();

                $meta['cancelled_by'] = 'member';
                $meta['cancelled_at'] = now()->toIso8601String();
                $meta['orphan_ledger_cancel'] = true;
                $locked->status = 'cancelled';
                $locked->description = trim(($locked->description ? $locked->description.' | ' : '').'Annulé par le membre');
                $action = 'cancelled';
                $message = 'Retrait annulé. Le montant a été remis sur votre solde.';

                Transaction::create([
                    'user_id' => $user->id,
                    'wallet_id' => $wallet->id,
                    'type' => 'refund',
                    'amount' => $amount,
                    'fee' => 0,
                    'net_amount' => $amount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => (float) $wallet->balance,
                    'status' => 'completed',
                    'description' => 'Recréditation retrait annulé (historique)',
                    'metadata' => [
                        'cancelled_by' => 'member',
                        'source_transaction_id' => $locked->id,
                        'withdrawal_id' => $withdrawalId ? (int) $withdrawalId : null,
                    ],
                    'completed_at' => now(),
                ]);
            } else {
                if ($locked->status === 'pending' && ($alreadySettled || $alreadyRefunded)) {
                    $locked->status = $alreadySettled && $related
                        ? (in_array($related->status, ['failed', 'rejected'], true) ? 'failed' : 'cancelled')
                        : 'cancelled';
                    $locked->description = trim(($locked->description ? $locked->description.' | ' : '').'Aligné (fonds déjà remis)');
                }
                $meta['hidden_by_member'] = true;
                $meta['hidden_by_member_at'] = now()->toIso8601String();
                $action = 'hidden';
                $message = 'Retrait retiré de votre historique.';
            }

            $locked->metadata = $meta;
            $locked->save();

            app(\App\Services\MemberTrashService::class)->recordWithdrawalLedgerDismiss($user, $locked, [
                'action' => $action,
                'status_before' => $statusBefore,
                'status_after' => $locked->status,
                'summary' => $message,
                'metadata' => ['ledger_withdrawal' => true],
            ]);

            Log::info('Wallet withdrawal ledger dismissed by member', [
                'user_id' => $user->id,
                'transaction_id' => $locked->id,
                'status' => $locked->status,
                'trash_action' => $action,
            ]);

            return ['ok' => true, 'message' => $message, 'status' => 200];
        });

        if (! empty($result['delegate_withdrawal_id'])) {
            return app(WithdrawalController::class)->cancel((int) $result['delegate_withdrawal_id']);
        }

        if (! ($result['ok'] ?? false)) {
            return back()->with('error', $result['message'] ?? 'Action impossible.');
        }

        return redirect()
            ->route('wallet.index')
            ->with('success', $result['message'] ?? 'Retrait mis à jour.');
    }

    public function showTransaction(int $id)
    {
        $user = Auth::user();

        $transaction = Transaction::query()
            ->where('user_id', $user->id)
            ->whereNotIn('type', ['pv_credit', 'bv_credit'])
            ->findOrFail($id);

        // Retrait : renvoyer vers l’écran dédié si on retrouve la demande liée
        if ($transaction->type === 'withdrawal') {
            $relatedWithdrawal = $transaction->relatedWithdrawal();
            if ($relatedWithdrawal) {
                return redirect()->route('withdrawal.show', $relatedWithdrawal->id);
            }
        }

        return view('wallet.transaction-show', compact('transaction'));
    }

    public function transactions(Request $request)
    {
        $user = Auth::user();

        $query = Transaction::where('user_id', $user->id)
            ->whereNotIn('type', ['pv_credit', 'bv_credit']); // 🔥 EXCLURE PV/BV

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $transactions = $query->orderBy('created_at', 'desc')->paginate(20);

        $types = Transaction::where('user_id', $user->id)
            ->whereNotIn('type', ['pv_credit', 'bv_credit'])
            ->distinct()
            ->pluck('type');
            
        $statuses = ['pending', 'completed', 'failed', 'cancelled'];

        return view('wallet.transactions', compact('transactions', 'types', 'statuses'));
    }

    public function export(Request $request)
    {
        $user = Auth::user();

        $transactions = Transaction::where('user_id', $user->id)
            ->whereNotIn('type', ['pv_credit', 'bv_credit']) // 🔥 EXCLURE PV/BV
            ->when($request->filled('type'), function($query) use ($request) {
                return $query->where('type', $request->type);
            })
            ->when($request->filled('date_from'), function($query) use ($request) {
                return $query->whereDate('created_at', '>=', $request->date_from);
            })
            ->when($request->filled('date_to'), function($query) use ($request) {
                return $query->whereDate('created_at', '<=', $request->date_to);
            })
            ->orderBy('created_at', 'desc')
            ->get();

        $filename = 'transactions_' . date('Y-m-d') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function() use ($transactions) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($file, [
                'ID', 'Type', 'Amount', 'Fee', 'Net',
                'Balance Before', 'Balance After', 'Status', 'Description', 'Date'
            ]);

            foreach ($transactions as $t) {
                fputcsv($file, [
                    $t->id,
                    ucfirst($t->type),
                    number_format($t->amount, 2),
                    number_format($t->fee, 2),
                    number_format($t->net_amount, 2),
                    number_format($t->balance_before, 2),
                    number_format($t->balance_after, 2),
                    ucfirst($t->status),
                    $t->description ?? '',
                    $t->created_at->format('Y-m-d H:i:s'),
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function apiBalance()
    {
        $user = Auth::user();
        $wallet = $user->wallet;

        return response()->json([
            'success' => true,
            'balance' => $wallet ? $wallet->balance : 0,
            'pending_balance' => $wallet ? $wallet->pending_balance : 0,
            'total_withdrawn' => $wallet ? $wallet->total_withdrawn : 0,
            'total_deposited' => $wallet ? $wallet->total_deposited : 0,
        ]);
    }

    public function apiTransactions(Request $request)
    {
        $user = Auth::user();

        $transactions = Transaction::where('user_id', $user->id)
            ->whereNotIn('type', ['pv_credit', 'bv_credit']) // EXCLURE PV/BV
            ->when($request->filled('type'), function($query) use ($request) {
                return $query->where('type', $request->type);
            })
            ->orderBy('created_at', 'desc')
            ->limit($request->input('limit', 20))
            ->get();

        return response()->json([
            'success' => true,
            'data' => $transactions,
        ]);
    }
}