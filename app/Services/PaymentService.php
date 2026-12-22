<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Package;
use App\Models\Wallet;
use App\Models\Transaction;
use App\Models\Withdrawal;
use App\Services\MLM\CommissionDistributor;
use App\Services\MobileMoneyService;
use App\Services\OptGatewayService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentService
{
    protected MobileMoneyService $mobileMoneyService;

    protected OptGatewayService $optGatewayService;

    public function __construct(
        MobileMoneyService $mobileMoneyService,
        OptGatewayService $optGatewayService
    ) {
        $this->mobileMoneyService = $mobileMoneyService;
        $this->optGatewayService = $optGatewayService;
    }

    /**
     * Traiter un paiement crypto via Binance Pay (jamais de crédit immédiat).
     *
     * @return array{success: bool, checkout_url?: string, reference?: string, message?: string, error?: string}
     */
    public function processCryptoPayment($userId, $amount, $cryptoType = 'USDT', $address = null)
    {
        // SECURITY: ne jamais créditer le wallet ici — uniquement après webhook Binance signé.
        Log::info('Crypto payment redirected to Binance Pay', [
            'user_id' => $userId,
            'amount' => $amount,
            'crypto' => $cryptoType,
        ]);

        $user = User::find($userId);
        if (! $user) {
            return [
                'success' => false,
                'error' => 'Utilisateur introuvable',
                'message' => 'Utilisateur introuvable',
            ];
        }

        return app(BinancePayService::class)->createOrder($user, (float) $amount, [
            'currency_label' => $cryptoType,
            'note' => $address,
        ]);
    }

    /**
     * Traiter un paiement Mobile Money / carte via OPTGateway.
     *
     * @param  int|null  $orderId
     * @return array{
     *     success: bool,
     *     reference?: string|null,
     *     order_number?: string|null,
     *     session_id?: string|null,
     *     checkout_url?: string|null,
     *     transaction_id?: string|null,
     *     message?: string,
     *     error?: string,
     *     transaction?: mixed
     * }
     */
    public function processMobileMoneyPayment($userId, $amount, $provider, $phoneNumber, $orderId = null)
    {
        $provider = \App\Support\OptGatewayChannels::normalize((string) $provider);
        $currency = \App\Support\OptGatewayChannels::depositCurrency();
        $channel = \App\Support\OptGatewayChannels::get($provider);

        $phoneDigits = preg_replace('/\D+/', '', (string) $phoneNumber) ?? '';

        Log::info('OPTGateway payment initiated', [
            'user_id' => $userId,
            'amount' => $amount,
            'provider' => $provider,
            'phone_tail' => $phoneDigits !== '' ? substr($phoneDigits, -4) : null,
            'order_id' => $orderId,
        ]);

        if ($channel === null) {
            return [
                'success' => false,
                'error' => 'Moyen non supporté. Choisissez un canal OPTGateway valide.',
                'message' => 'Moyen non supporté. Choisissez un canal OPTGateway valide.',
            ];
        }

        $amount = (float) $amount;
        $min = \App\Support\OptGatewayChannels::minAmount($provider, $currency);
        $max = \App\Support\OptGatewayChannels::maxAmount($provider, $currency);
        if ($amount < $min || $amount > $max) {
            return [
                'success' => false,
                'error' => sprintf(
                    'Montant hors limites pour %s (%s) : min %s, max %s.',
                    \App\Support\OptGatewayChannels::label($provider),
                    $currency,
                    $min,
                    $max
                ),
                'message' => sprintf(
                    'Montant hors limites pour %s (%s) : min %s, max %s.',
                    \App\Support\OptGatewayChannels::label($provider),
                    $currency,
                    $min,
                    $max
                ),
            ];
        }

        $requiresPhone = \App\Support\OptGatewayChannels::requiresPhone($provider);
        if ($requiresPhone && $phoneDigits === '') {
            return [
                'success' => false,
                'error' => 'Le numéro de téléphone est obligatoire pour ce moyen de paiement.',
                'message' => 'Le numéro de téléphone est obligatoire pour ce moyen de paiement.',
            ];
        }

        if ($requiresPhone
            && \App\Support\OptGatewayChannels::validatesOperatorPrefix($provider)
            && ! $this->mobileMoneyService->validateNumberForOperator($phoneNumber, $provider)
        ) {
            return [
                'success' => false,
                'error' => 'Le numéro de téléphone ne correspond pas à l\'opérateur sélectionné.',
                'message' => 'Le numéro de téléphone ne correspond pas à l\'opérateur sélectionné.',
            ];
        }

        $user = User::find($userId);
        if (! $user) {
            return [
                'success' => false,
                'error' => 'Utilisateur introuvable',
                'message' => 'Utilisateur introuvable',
            ];
        }

        $methods = \App\Support\OptGatewayChannels::apiMethods($provider);
        $label = \App\Support\OptGatewayChannels::label($provider);

        $context = [
            'provider' => $provider,
            'order_id' => $orderId,
            'currency' => $currency,
            'methods' => $methods,
            'description' => $orderId
                ? 'Paiement commande via '.$label
                : 'Dépôt via '.$label,
        ];

        // Carte / Pepele : saisie téléphone gérée sur le checkout OPTGateway.
        if ($requiresPhone && $phoneDigits !== '') {
            $context['phone'] = (string) $phoneNumber;
        }

        try {
            $result = $this->optGatewayService->initiatePayment($user, $amount, $context);
        } catch (\InvalidArgumentException $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'message' => $e->getMessage(),
            ];
        }

        if ($result['success'] ?? false) {
            return [
                'success' => true,
                'reference' => $result['reference'] ?? null,
                'order_number' => $result['session_id'] ?? $result['order_number'] ?? null,
                'session_id' => $result['session_id'] ?? null,
                'checkout_url' => $result['checkout_url'] ?? null,
                'transaction_id' => $result['session_id'] ?? $result['order_number'] ?? null,
                'message' => $result['message'] ?? 'Paiement initié',
                'transaction' => $result['transaction'] ?? null,
            ];
        }

        return [
            'success' => false,
            'error' => $result['error'] ?? 'Erreur lors du paiement',
            'message' => $result['error'] ?? 'Erreur lors du paiement',
            'reference' => $result['reference'] ?? null,
        ];
    }

    /**
     * Finaliser un paiement — interdit sans confirmation gateway.
     * Conservé pour rétrocompatibilité d'appel ; ne crédite jamais le wallet.
     *
     * @param  array{force_admin?: bool}  $options
     */
    public function completePayment($userId, $amount, $method, array $options = [])
    {
        Log::warning('PaymentService::completePayment bloqué (crédit sans gateway interdit)', [
            'user_id' => $userId,
            'amount' => $amount,
            'method' => $method,
            'actor_id' => auth()->id(),
        ]);

        return [
            'success' => false,
            'message' => 'Crédit refusé : confirmation gateway (webhook / check statut) requise.',
        ];
    }

    /**
     * Traiter un retrait
     */
    public function processWithdrawal($withdrawalId)
    {
        Log::warning('PaymentService::processWithdrawal bloqué (confirmation de transfert requise)', [
            'withdrawal_id' => $withdrawalId,
        ]);

        return [
            'success' => false,
            'message' => 'Paiement refusé : autorisez le retrait puis confirmez la référence du transfert.',
        ];
    }

    /**
     * Créer une demande de retrait
     */
    public function createWithdrawal($userId, $amount, $method, $details)
    {
        Log::warning('PaymentService::createWithdrawal bloqué (utiliser WithdrawalController)', [
            'user_id' => $userId,
        ]);

        return [
            'success' => false,
            'message' => 'Création de retrait via ce service désactivée. Utilisez le flux portefeuille.',
        ];
    }

    /**
     * Confirmer un paiement mobile.
     * Crédit autorisé uniquement si :
     * - le check OPTGateway confirme paid, ou
     * - un administrateur force explicitement (ops / litige).
     *
     * @param  array{force_admin?: bool, actor?: User|null}  $options
     */
    public function confirmMobilePayment($reference, $provider, array $options = [])
    {
        $actor = $options['actor'] ?? auth()->user();
        $forceAdmin = (bool) ($options['force_admin'] ?? false);
        $isAdmin = $actor instanceof User && $actor->hasRole('admin');

        $transaction = Transaction::query()
            ->where('reference', $reference)
            ->first();

        if (! $transaction) {
            Log::warning('confirmMobilePayment: transaction introuvable', ['reference' => $reference]);

            return ['success' => false, 'message' => 'Transaction non trouvée'];
        }

        if ($transaction->status === 'completed') {
            return ['success' => true, 'message' => 'Transaction déjà complétée', 'already_processed' => true];
        }

        $gatewayPaid = false;
        $lookup = $transaction->transaction_id ?: $transaction->reference;
        if (filled($lookup)) {
            $check = $this->optGatewayService->checkStatus((string) $lookup);
            $gatewayPaid = ($check['success'] ?? false) === true && ($check['paid'] ?? false) === true;

            if ($gatewayPaid) {
                $gatewayAmount = data_get($check, 'raw.transaction.amount') ?? data_get($check, 'raw.amount');
                $gatewayCurrency = data_get($check, 'raw.transaction.currency') ?? data_get($check, 'raw.currency');
                $expectedCurrency = strtoupper((string) data_get($transaction->metadata, 'currency', 'USD'));

                if ($gatewayAmount === null || $gatewayCurrency === null) {
                    return [
                        'success' => false,
                        'message' => 'Crédit refusé : montant ou devise gateway absents.',
                    ];
                }

                if (abs((float) $gatewayAmount - (float) $transaction->amount) > 0.01) {
                    Log::error('confirmMobilePayment: montant gateway divergent', [
                        'reference' => $reference,
                        'expected' => $transaction->amount,
                        'gateway' => $gatewayAmount,
                    ]);

                    return [
                        'success' => false,
                        'message' => 'Montant gateway incohérent avec la transaction en attente.',
                    ];
                }

                if (strtoupper((string) $gatewayCurrency) !== $expectedCurrency) {
                    Log::error('confirmMobilePayment: devise gateway divergente', [
                        'reference' => $reference,
                        'expected' => $expectedCurrency,
                        'gateway' => $gatewayCurrency,
                    ]);

                    return [
                        'success' => false,
                        'message' => 'Devise gateway incohérente avec la transaction en attente.',
                    ];
                }
            }
        }

        if (! $gatewayPaid) {
            if (! ($forceAdmin && $isAdmin)) {
                Log::warning('confirmMobilePayment: crédit refusé sans preuve gateway', [
                    'reference' => $reference,
                    'actor_id' => $actor?->id,
                    'force_admin' => $forceAdmin,
                ]);

                return [
                    'success' => false,
                    'message' => 'Crédit refusé : confirmation gateway requise (ou action admin explicite).',
                ];
            }
        }

        return DB::transaction(function () use ($reference, $provider, $gatewayPaid, $forceAdmin, $isAdmin, $actor) {
            $transaction = Transaction::query()
                ->where('reference', $reference)
                ->lockForUpdate()
                ->first();

            if (! $transaction) {
                return ['success' => false, 'message' => 'Transaction non trouvée'];
            }

            if ($transaction->status === 'completed') {
                return ['success' => true, 'message' => 'Transaction déjà complétée', 'already_processed' => true];
            }

            $statusBefore = (string) $transaction->status;
            $meta = is_array($transaction->metadata) ? $transaction->metadata : [];
            $orderId = $meta['order_id'] ?? $transaction->order_id;
            $isOrderPayment = filled($orderId);

            $wallet = Wallet::query()
                ->whereKey($transaction->wallet_id)
                ->lockForUpdate()
                ->first();

            if (! $wallet) {
                return ['success' => false, 'message' => 'Portefeuille non trouvé'];
            }

            $balanceBefore = (float) $wallet->balance;
            $amount = (float) $transaction->amount;

            if (! $isOrderPayment) {
                $wallet->balance = $balanceBefore + $amount;
                $wallet->total_deposited = (float) $wallet->total_deposited + $amount;
                $wallet->save();
            }

            if (in_array($statusBefore, ['failed', 'cancelled'], true)) {
                $meta['revived_from'] = $statusBefore;
                $meta['revived_at'] = now()->toIso8601String();
                unset($meta['hidden_by_member'], $meta['hidden_by_member_at']);
            }

            $transaction->status = 'completed';
            $transaction->type = $isOrderPayment ? 'payment' : ($transaction->type ?: 'deposit');
            $transaction->balance_before = $balanceBefore;
            $transaction->balance_after = $isOrderPayment ? $balanceBefore : $wallet->balance;
            $transaction->completed_at = now();
            $meta['confirm_provider'] = $provider;
            $meta['confirmed_via'] = $gatewayPaid ? 'optgateway_check' : 'admin_force';
            if ($forceAdmin && $isAdmin) {
                $meta['admin_force_by'] = $actor?->id;
            }
            $transaction->metadata = $meta;
            $transaction->save();

            Log::info('Mobile payment confirmed', [
                'reference' => $reference,
                'provider' => $provider,
                'user_id' => $transaction->user_id,
                'via' => $meta['confirmed_via'],
            ]);

            return ['success' => true, 'message' => 'Paiement confirmé'];
        });
    }
}