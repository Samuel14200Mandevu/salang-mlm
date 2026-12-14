<?php
// app/Http/Controllers/WithdrawalController.php

namespace App\Http\Controllers;

use App\Models\Withdrawal;
use App\Models\Wallet;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\GuichetWithdrawalRequestedNotification;
use App\Services\MemberTrashService;
use App\Services\MobileMoneyService;
use App\Services\OptGatewayService;
use App\Support\OptGatewayChannels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

class WithdrawalController extends Controller
{
    public function __construct(
        private readonly MobileMoneyService $mobileMoneyService,
        private readonly OptGatewayService $optGatewayService,
        private readonly MemberTrashService $memberTrashService,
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

        $query = Withdrawal::where('user_id', $user->id)->visibleToMember();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $withdrawals = $query->orderBy('created_at', 'desc')->paginate(20);

        $pendingWithdrawals = Withdrawal::where('user_id', $user->id)
            ->where('status', 'pending')
            ->sum('amount');

        $stats = [
            'total_withdrawn' => Withdrawal::where('user_id', $user->id)
                ->where('status', 'completed')
                ->sum('amount'),
            'total_pending' => $pendingWithdrawals,
            'total_requests' => Withdrawal::where('user_id', $user->id)->count(),
            'completed_count' => Withdrawal::where('user_id', $user->id)
                ->where('status', 'completed')
                ->count(),
            'pending_count' => Withdrawal::where('user_id', $user->id)
                ->where('status', 'pending')
                ->count(),
        ];

        // Guichet = méthode active aujourd'hui (pas d'API pour les autres encore)
        $methods = ['guichet', 'crypto', 'mobile_money', 'bank'];

        return view('withdrawal.index', compact(
            'withdrawals',
            'balance',
            'stats',
            'methods',
            'pendingWithdrawals'
        ));
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $wallet = $user->wallet;

        $payoutChannelKeys = OptGatewayChannels::payoutOperatorKeys();

        $rules = [
            'amount' => 'required|numeric|min:2|max:10000',
            'method' => 'required|in:guichet,crypto,mobile_money,bank',
            'address' => 'required_if:method,crypto|nullable|string|max:255',
            'bank_details' => 'required_if:method,bank|nullable|string|max:255',
        ];

        if ($request->input('method') === 'mobile_money') {
            $rules['provider'] = ['required', Rule::in($payoutChannelKeys)];
            $rules['phone'] = 'required|string|min:9|max:20';
        } else {
            $rules['provider'] = 'nullable|string';
            $rules['phone'] = 'nullable|string|max:20';
        }

        $request->validate($rules);

        // Crypto / banque : pas encore branchés. Guichet + Mobile Money OPTGateway actifs.
        if (! in_array($request->method, ['guichet', 'mobile_money'], true)) {
            return $this->redirectWithdrawalFailed(
                'Cette méthode n’est pas encore disponible. Utilisez le guichet ou Mobile Money (OPTGateway).',
                true
            );
        }

        if (! $wallet) {
            return $this->redirectWithdrawalFailed('Portefeuille introuvable.', true);
        }

        $amount = (float) $request->amount;
        $provider = null;
        $phoneNormalized = null;
        $channelLabel = null;

        if ($request->method === 'mobile_money') {
            $provider = OptGatewayChannels::normalize((string) $request->input('provider'));
            $channel = OptGatewayChannels::get($provider);

            if ($channel === null || empty($channel['requires_phone'])) {
                return $this->redirectWithdrawalFailed(
                    'Choisissez un canal Mobile Money OPTGateway valide.',
                    true
                );
            }

            $min = OptGatewayChannels::minAmount($provider, 'USD');
            $max = OptGatewayChannels::maxAmount($provider, 'USD');
            if ($amount < $min || $amount > $max) {
                return $this->redirectWithdrawalFailed(
                    sprintf(
                        'Montant hors limites pour %s : min $%s, max $%s.',
                        OptGatewayChannels::label($provider),
                        number_format($min, 2),
                        number_format($max, 2)
                    ),
                    true
                );
            }

            try {
                $phoneNormalized = $this->optGatewayService->normalizePhone((string) $request->input('phone'));
            } catch (\InvalidArgumentException $e) {
                return $this->redirectWithdrawalFailed($e->getMessage(), true);
            }

            if (OptGatewayChannels::validatesOperatorPrefix($provider)
                && ! $this->mobileMoneyService->validateNumberForOperator($phoneNormalized, $provider)
            ) {
                return $this->redirectWithdrawalFailed(
                    'Le numéro ne correspond pas à l’opérateur sélectionné.',
                    true
                );
            }

            $channelLabel = OptGatewayChannels::label($provider);
        }

        if ((float) $wallet->balance < $amount) {
            return $this->redirectWithdrawalFailed(
                'Solde insuffisant. Disponible : $'.number_format((float) $wallet->balance, 2),
                true
            );
        }

        $threshold = config('commission.kyc.withdrawal_threshold', 5000);
        $totalWithdrawn = Withdrawal::where('user_id', $user->id)
            ->where('status', 'completed')
            ->sum('amount');

        if (($totalWithdrawn + $amount) >= $threshold && $user->kyc_status !== 'verified') {
            return $this->redirectWithdrawalFailed(
                'Vous devez compléter le KYC pour retirer plus de $'.number_format($threshold, 0).'.',
                true
            );
        }

        $todayWithdrawals = Withdrawal::where('user_id', $user->id)
            ->whereDate('created_at', today())
            ->where('status', 'pending')
            ->sum('amount');

        if ($todayWithdrawals + $amount > 5000) {
            return $this->redirectWithdrawalFailed('Plafond journalier de retraits atteint (5 000 USD).', true);
        }

        // Guichet et Mobile Money : 0 frais côté membre (envoi manuel / comptoir).
        $fee = 0;
        $netAmount = $amount - $fee;

        DB::beginTransaction();

        try {
            $wallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            if ((float) $wallet->balance < $amount) {
                DB::rollBack();

                return $this->redirectWithdrawalFailed(
                    'Solde insuffisant. Disponible : $'.number_format((float) $wallet->balance, 2),
                    true
                );
            }

            $balanceBefore = (float) $wallet->balance;
            $wallet->balance = $balanceBefore - $amount;
            $wallet->pending_balance = (float) $wallet->pending_balance + $amount;
            $wallet->save();

            $metadata = [
                'source' => 'member_withdrawal',
            ];
            if ($provider) {
                $metadata['provider'] = $provider;
                $metadata['channel_label'] = $channelLabel;
                $metadata['gateway'] = 'optgateway';
            }

            $withdrawal = Withdrawal::create([
                'user_id' => $user->id,
                'wallet_id' => $wallet->id,
                'amount' => $amount,
                'fee' => $fee,
                'net_amount' => $netAmount,
                'method' => $request->method,
                'payment_address' => $request->method === 'mobile_money' ? $provider : $request->address,
                'phone_number' => $phoneNormalized ?? $request->phone,
                'bank_details' => $request->bank_details,
                'status' => 'pending',
                'notes' => $request->method === 'guichet'
                    ? 'Retrait guichet — en attente remise espèces'
                    : 'Retrait Mobile Money OPTGateway ('.$channelLabel.') — en attente validation',
                'metadata' => $metadata,
            ]);

            Transaction::create([
                'user_id' => $user->id,
                'wallet_id' => $wallet->id,
                'type' => 'withdrawal',
                'amount' => -$amount,
                'fee' => $fee,
                'net_amount' => -$netAmount,
                'balance_before' => $balanceBefore,
                'balance_after' => (float) $wallet->balance,
                'status' => 'pending',
                'provider' => $request->method === 'mobile_money' ? 'optgateway' : $request->method,
                'description' => $request->method === 'guichet'
                    ? 'Demande retrait guichet (espèces)'
                    : 'Demande retrait Mobile Money OPTGateway ('.$channelLabel.')',
                'metadata' => [
                    'withdrawal_id' => $withdrawal->id,
                    'provider' => $provider,
                    'phone_tail' => $phoneNormalized ? substr($phoneNormalized, -4) : null,
                ],
                'completed_at' => null,
            ]);

            DB::commit();

            if ($request->method === 'guichet') {
                $cashiers = User::role('cashier')->get();
                if ($cashiers->isNotEmpty()) {
                    Notification::send($cashiers, new GuichetWithdrawalRequestedNotification($withdrawal->fresh('user')));
                }
            }

            Log::info('Withdrawal request', [
                'user_id' => $user->id,
                'withdrawal_id' => $withdrawal->id,
                'amount' => $amount,
                'method' => $request->method,
                'provider' => $provider,
            ]);

            $msg = $request->method === 'guichet'
                ? 'Présentez-vous au comptoir : le caissier a été notifié et vous remettra l’argent + le reçu.'
                : 'Demande Mobile Money enregistrée ('.$channelLabel.' · '.$phoneNormalized.'). Le transfert sera effectué après validation.';

            return redirect()->route('withdrawal.index')->with('withdrawal_result', [
                'status' => 'success',
                'title' => $request->method === 'guichet' ? 'Demande guichet enregistrée' : 'Demande Mobile Money enregistrée',
                'message' => $msg,
                'amount' => (float) $withdrawal->amount,
                'date' => $withdrawal->created_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i'),
                'reference' => '#WD-'.str_pad((string) $withdrawal->id, 6, '0', STR_PAD_LEFT),
                'url' => route('withdrawal.show', $withdrawal->id),
                'button' => 'Terminé',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error processing withdrawal', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return $this->redirectWithdrawalFailed('Erreur: '.$e->getMessage(), true);
        }
    }

    public function show($id)
    {
        $user = Auth::user();
        $withdrawal = Withdrawal::where('id', $id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        return view('withdrawal.show', compact('withdrawal'));
    }

    public function cancel($id)
    {
        $user = Auth::user();

        $result = DB::transaction(function () use ($user, $id) {
            $withdrawal = Withdrawal::query()
                ->whereKey($id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $withdrawal) {
                return ['ok' => false, 'message' => 'Retrait introuvable.', 'status' => 404];
            }

            if ($withdrawal->status === 'processing') {
                return [
                    'ok' => false,
                    'message' => 'Ce retrait est en cours de traitement et ne peut pas être retiré.',
                    'status' => 422,
                ];
            }

            $meta = is_array($withdrawal->metadata) ? $withdrawal->metadata : [];
            $statusBefore = $withdrawal->status;

            // Pending / 1ʳᵉ validation (pas encore payé) : recréditer. Autres : masquer.
            if (in_array($withdrawal->status, ['pending', 'approved'], true)) {
                $wallet = Wallet::query()->whereKey($withdrawal->wallet_id)->lockForUpdate()->first();
                if (! $wallet) {
                    return ['ok' => false, 'message' => 'Portefeuille introuvable.', 'status' => 404];
                }

                $amount = (float) $withdrawal->amount;

                $alreadyRefunded = Transaction::query()
                    ->where('user_id', $user->id)
                    ->where('type', 'refund')
                    ->where('status', 'completed')
                    ->where(function ($q) use ($withdrawal) {
                        $q->where('metadata->withdrawal_id', $withdrawal->id)
                            ->orWhere('description', 'like', '%#'.$withdrawal->id.'%');
                    })
                    ->exists();

                $pendingTx = Transaction::query()
                    ->where('user_id', $user->id)
                    ->where('type', 'withdrawal')
                    ->where('status', 'pending')
                    ->where('amount', -1 * $amount)
                    ->where(function ($q) use ($withdrawal) {
                        $q->where('metadata->withdrawal_id', $withdrawal->id)
                            ->orWhere(function ($inner) use ($withdrawal) {
                                $inner->whereNull('metadata->withdrawal_id')
                                    ->whereBetween('created_at', [
                                        $withdrawal->created_at->copy()->subMinutes(2),
                                        $withdrawal->created_at->copy()->addMinutes(2),
                                    ]);
                            });
                    })
                    ->latest('id')
                    ->first();

                if ($pendingTx) {
                    $pendingTx->status = 'cancelled';
                    $pendingTx->description = 'Retrait annulé par le membre #'.$withdrawal->id;
                    $pendingTx->save();
                }

                if (! $alreadyRefunded) {
                    $balanceBefore = (float) $wallet->balance;
                    $wallet->balance = $balanceBefore + $amount;
                    $wallet->pending_balance = max(0, (float) $wallet->pending_balance - $amount);
                    $wallet->save();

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
                        'description' => 'Recréditation retrait annulé #'.$withdrawal->id,
                        'metadata' => [
                            'withdrawal_id' => $withdrawal->id,
                            'cancelled_by' => 'member',
                        ],
                        'completed_at' => now(),
                    ]);
                } else {
                    $wallet->pending_balance = max(0, (float) $wallet->pending_balance - $amount);
                    $wallet->save();
                }

                $meta['cancelled_by'] = 'member';
                $meta['cancelled_at'] = now()->toIso8601String();
                $withdrawal->status = 'cancelled';
                $withdrawal->notes = trim(($withdrawal->notes ? $withdrawal->notes.' | ' : '').'Annulé par le membre');
                $withdrawal->metadata = $meta;
                $withdrawal->save();

                $message = $alreadyRefunded
                    ? 'Retrait annulé. Les fonds avaient déjà été remis sur votre solde.'
                    : 'Retrait annulé. $'.number_format($amount, 2).' remis sur votre solde.';
                $this->memberTrashService->recordWithdrawalDismiss($user, $withdrawal, [
                    'action' => 'cancelled',
                    'status_before' => $statusBefore,
                    'status_after' => $withdrawal->status,
                    'summary' => $message,
                ]);

                return [
                    'ok' => true,
                    'message' => $message,
                    'redirect' => route('withdrawal.index'),
                ];
            }

            if (! in_array($withdrawal->status, ['failed', 'cancelled', 'rejected', 'completed', 'approved'], true)) {
                return [
                    'ok' => false,
                    'message' => 'Ce retrait ne peut pas être retiré de l’historique.',
                    'status' => 422,
                ];
            }

            $meta['hidden_by_member'] = true;
            $meta['hidden_by_member_at'] = now()->toIso8601String();
            $withdrawal->metadata = $meta;
            $withdrawal->save();

            // Masquer aussi la/les transaction(s) portefeuille liées pour l’historique wallet.
            Transaction::query()
                ->where('user_id', $user->id)
                ->where('type', 'withdrawal')
                ->where(function ($q) use ($withdrawal) {
                    $q->where('metadata->withdrawal_id', $withdrawal->id)
                        ->orWhere(function ($inner) use ($withdrawal) {
                            $inner->where('amount', -1 * (float) $withdrawal->amount)
                                ->whereBetween('created_at', [
                                    $withdrawal->created_at->copy()->subMinutes(10),
                                    $withdrawal->created_at->copy()->addMinutes(10),
                                ]);
                        });
                })
                ->get()
                ->each(function (Transaction $tx) {
                    if ($tx->isHiddenByMember()) {
                        return;
                    }
                    $txMeta = is_array($tx->metadata) ? $tx->metadata : [];
                    $txMeta['hidden_by_member'] = true;
                    $txMeta['hidden_by_member_at'] = now()->toIso8601String();
                    $tx->metadata = $txMeta;
                    $tx->save();
                });

            $message = 'Retrait retiré de votre historique.';
            $this->memberTrashService->recordWithdrawalDismiss($user, $withdrawal, [
                'action' => 'hidden',
                'status_before' => $statusBefore,
                'status_after' => $withdrawal->status,
                'summary' => $message,
            ]);

            return [
                'ok' => true,
                'message' => $message,
                'redirect' => route('withdrawal.index'),
            ];
        });

        if (! ($result['ok'] ?? false)) {
            return $this->redirectWithdrawalFailed($result['message'] ?? 'Action impossible.');
        }

        Log::info('Withdrawal dismissed by member', [
            'user_id' => $user->id,
            'withdrawal_id' => $id,
        ]);

        return redirect()
            ->to($result['redirect'] ?? route('withdrawal.index'))
            ->with('success', $result['message'] ?? 'Retrait mis à jour.');
    }

    /**
     * Écran / flash d’échec (mockup paiement) — clé hors ConvertFlashToNotification.
     */
    private function redirectWithdrawalFailed(string $message, bool $withInput = false)
    {
        $redirect = redirect()->route('withdrawal.index')->with('withdrawal_result', [
            'status' => 'failed',
            'title' => 'Paiement échoué !',
            'message' => $message,
            'url' => route('withdrawal.index'),
            'button' => 'Retour',
        ]);

        return $withInput ? $redirect->withInput() : $redirect;
    }

    public function apiStore(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:10|max:10000',
            'method' => 'required|in:crypto,mobile_money,bank',
            'address' => 'required_if:method,crypto|string|max:255',
            'phone' => 'required_if:method,mobile_money|string|max:20',
            'bank_details' => 'required_if:method,bank|string|max:255',
        ]);

        $user = Auth::user();
        $wallet = $user->wallet;

        if (!$wallet || $wallet->balance < $request->amount) {
            return response()->json([
                'success' => false,
                'message' => 'Insufficient balance.'
            ], 400);
        }

        $amount = $request->amount;
        $fee = $amount * 0.025;
        $netAmount = $amount - $fee;

        DB::beginTransaction();

        try {
            $withdrawal = Withdrawal::create([
                'user_id' => $user->id,
                'wallet_id' => $wallet->id,
                'amount' => $amount,
                'fee' => $fee,
                'net_amount' => $netAmount,
                'method' => $request->method,
                'payment_address' => $request->address,
                'phone_number' => $request->phone,
                'bank_details' => $request->bank_details,
                'status' => 'pending',
                'notes' => 'API withdrawal request',
            ]);

            $wallet->balance -= $amount;
            $wallet->pending_balance += $amount;
            $wallet->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Withdrawal request submitted',
                'data' => $withdrawal,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error API withdrawal', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage()
            ], 500);
        }
    }
}