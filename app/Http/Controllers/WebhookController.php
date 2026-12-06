<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\BinancePayService;
use App\Services\MobileMoneyService;
use App\Services\MLM\MonthlyCommissionService;
use App\Services\OptGatewayService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    protected MonthlyCommissionService $commissionService;

    protected PaymentService $paymentService;

    protected MobileMoneyService $mobileMoneyService;

    protected OptGatewayService $optGatewayService;

    protected BinancePayService $binancePayService;

    public function __construct(
        MonthlyCommissionService $commissionService,
        PaymentService $paymentService,
        MobileMoneyService $mobileMoneyService,
        OptGatewayService $optGatewayService,
        BinancePayService $binancePayService
    ) {
        $this->commissionService = $commissionService;
        $this->paymentService = $paymentService;
        $this->mobileMoneyService = $mobileMoneyService;
        $this->optGatewayService = $optGatewayService;
        $this->binancePayService = $binancePayService;
    }

    /**
     * FlexPay retiré — utiliser POST /webhook/optgateway.
     */
    public function flexpay(Request $request): JsonResponse
    {
        Log::info('FlexPay webhook reçu mais désactivé — migrer vers OPTGateway');

        return response()->json([
            'success' => false,
            'message' => 'FlexPay désactivé. Utilisez POST /webhook/optgateway.',
        ], 410);
    }

    /**
     * Webhook OPTGateway (signature via middleware webhook.optgateway).
     * Crédit / solde commande idempotent dans OptGatewayService::processWebhook.
     */
    public function optgateway(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);
        if (! is_array($payload)) {
            $payload = $request->all();
        }

        Log::info('OPTGateway webhook received', [
            'type' => $payload['type'] ?? null,
            'id' => $payload['id'] ?? null,
            'reference' => data_get($payload, 'data.reference') ?? ($payload['reference'] ?? null),
        ]);

        try {
            $result = $this->optGatewayService->processWebhook($payload);

            if (($result['already_processed'] ?? false) === false
                && ($result['status'] ?? null) === 'completed'
                && ! empty($result['transaction_id'])
            ) {
                $eventId = (string) ($payload['id']
                    ?? data_get($payload, 'data.reference')
                    ?? $result['transaction_id']);
                $this->markWebhookProcessed('optgateway', $eventId);
            }

            return response()->json([
                'success' => (bool) ($result['success'] ?? false),
                'message' => $result['message'] ?? 'Webhook reçu',
                'status' => $result['status'] ?? null,
                'already_processed' => (bool) ($result['already_processed'] ?? false),
                'transaction_id' => $result['transaction_id'] ?? null,
            ], (int) ($result['http_status'] ?? 200));
        } catch (\Throwable $e) {
            Log::error('OPTGateway Webhook Error', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Internal server error',
                'message' => 'Erreur lors du traitement du webhook',
            ], 500);
        }
    }

    /**
     * Webhook Binance Pay (signature via middleware webhook.binance).
     */
    public function binancepay(Request $request): JsonResponse
    {
        Log::info('Binance Pay webhook received', [
            'bizStatus' => $request->input('bizStatus'),
            'bizType' => $request->input('bizType'),
        ]);

        try {
            $result = $this->binancePayService->processCallback($request);

            return response()->json([
                'returnCode' => $result['returnCode'] ?? 'FAIL',
                'returnMessage' => $result['returnMessage'] ?? null,
            ], (int) ($result['http_status'] ?? 200));
        } catch (\Throwable $e) {
            Log::error('Binance Pay Webhook Error', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'returnCode' => 'FAIL',
                'returnMessage' => 'Internal error',
            ], 200);
        }
    }

    /**
     * Webhook Crypto (legacy) — HMAC obligatoire + réconciliation pending.
     */
    public function crypto(Request $request): JsonResponse
    {
        Log::info('Crypto webhook received', [
            'transaction_id' => $request->input('transaction_id'),
            'status' => $request->input('status'),
        ]);

        $data = $request->validate([
            'transaction_id' => 'required|string',
            'amount' => 'required|numeric',
            'currency' => 'required|string',
            'network' => 'required|string',
            'status' => 'required|string|in:confirmed,pending,failed,completed',
            'tx_hash' => 'nullable|string',
            'order_id' => 'nullable|string',
            'user_id' => 'nullable|integer',
        ]);

        return $this->settleLegacyPendingWebhook(
            providerLabel: 'crypto',
            reference: $data['transaction_id'],
            payloadAmount: (float) $data['amount'],
            payloadCurrency: strtoupper($data['currency']),
            successStatuses: ['confirmed', 'completed'],
            status: $data['status'],
            orderId: $data['order_id'] ?? null,
            extraMeta: [
                'network' => $data['network'],
                'tx_hash' => $data['tx_hash'] ?? null,
            ]
        );
    }

    /**
     * Webhook Mobile Money (legacy) — HMAC obligatoire + réconciliation pending.
     */
    public function mobileMoney(Request $request): JsonResponse
    {
        Log::info('Mobile Money webhook received', [
            'transaction_id' => $request->input('transaction_id'),
            'status' => $request->input('status'),
            'provider' => $request->input('provider'),
        ]);

        $data = $request->validate([
            'transaction_id' => 'required|string',
            'amount' => 'required|numeric',
            'currency' => 'nullable|string',
            'provider' => 'required|string|in:Airtel,Orange,M-Pesa',
            'phone_number' => 'required|string',
            'status' => 'required|string|in:success,pending,failed',
            'order_id' => 'nullable|string',
            'user_id' => 'nullable|integer',
        ]);

        return $this->settleLegacyPendingWebhook(
            providerLabel: 'mobile_money',
            reference: $data['transaction_id'],
            payloadAmount: (float) $data['amount'],
            payloadCurrency: strtoupper((string) ($data['currency'] ?? 'USD')),
            successStatuses: ['success'],
            status: $data['status'],
            orderId: $data['order_id'] ?? null,
            extraMeta: [
                'provider' => $data['provider'],
                'phone_number' => $data['phone_number'],
            ]
        );
    }

    /**
     * Webhook générique (legacy) — HMAC obligatoire + réconciliation pending.
     */
    public function payment(Request $request): JsonResponse
    {
        Log::info('Payment webhook received', [
            'transaction_id' => $request->input('transaction_id'),
            'status' => $request->input('status'),
            'payment_method' => $request->input('payment_method'),
        ]);

        $data = $request->validate([
            'transaction_id' => 'required|string',
            'amount' => 'required|numeric',
            'currency' => 'nullable|string',
            'status' => 'required|in:completed,pending,failed',
            'payment_method' => 'required|string',
            'order_id' => 'nullable|string',
            'user_id' => 'nullable|integer',
            'metadata' => 'nullable|array',
        ]);

        return $this->settleLegacyPendingWebhook(
            providerLabel: 'payment',
            reference: $data['transaction_id'],
            payloadAmount: (float) $data['amount'],
            payloadCurrency: strtoupper((string) ($data['currency'] ?? 'USD')),
            successStatuses: ['completed'],
            status: $data['status'],
            orderId: $data['order_id'] ?? null,
            extraMeta: array_merge($data['metadata'] ?? [], [
                'payment_method' => $data['payment_method'],
            ])
        );
    }

    /**
     * Crédite uniquement une transaction pending existante, après contrôle montant/devise.
     * Ignore user_id du payload (source de vérité = ligne en base).
     */
    protected function settleLegacyPendingWebhook(
        string $providerLabel,
        string $reference,
        float $payloadAmount,
        string $payloadCurrency,
        array $successStatuses,
        string $status,
        ?string $orderId,
        array $extraMeta = []
    ): JsonResponse {
        try {
            $result = DB::transaction(function () use (
                $providerLabel,
                $reference,
                $payloadAmount,
                $payloadCurrency,
                $successStatuses,
                $status,
                $orderId,
                $extraMeta
            ) {
                $transaction = Transaction::query()
                    ->where('reference', $reference)
                    ->lockForUpdate()
                    ->first();

                if (! $transaction) {
                    Log::warning('Legacy webhook: transaction pending introuvable', [
                        'provider' => $providerLabel,
                        'reference' => $reference,
                    ]);

                    return [
                        'success' => false,
                        'http_status' => 404,
                        'message' => 'Transaction introuvable',
                    ];
                }

                if ($transaction->status === 'completed') {
                    return [
                        'success' => true,
                        'http_status' => 200,
                        'message' => 'Transaction already processed',
                        'already_processed' => true,
                        'transaction_id' => $transaction->id,
                    ];
                }

                if (in_array($transaction->status, ['failed', 'cancelled'], true)) {
                    return [
                        'success' => true,
                        'http_status' => 200,
                        'message' => 'Transaction déjà clôturée',
                        'already_processed' => true,
                        'transaction_id' => $transaction->id,
                    ];
                }

                if (! in_array($status, $successStatuses, true)) {
                    if ($status === 'failed') {
                        $transaction->status = 'failed';
                        $meta = is_array($transaction->metadata) ? $transaction->metadata : [];
                        $transaction->metadata = array_merge($meta, ['legacy_webhook' => $extraMeta]);
                        $transaction->save();
                    }

                    return [
                        'success' => true,
                        'http_status' => 200,
                        'message' => 'Statut non créditable enregistré',
                        'transaction_id' => $transaction->id,
                    ];
                }

                $expectedAmount = (float) $transaction->amount;
                $expectedCurrency = strtoupper((string) (
                    data_get($transaction->metadata, 'currency') ?? 'USD'
                ));

                if (abs($payloadAmount - $expectedAmount) > 0.01) {
                    Log::error('Legacy webhook: montant divergent', [
                        'provider' => $providerLabel,
                        'reference' => $reference,
                        'expected' => $expectedAmount,
                        'payload' => $payloadAmount,
                    ]);

                    return [
                        'success' => false,
                        'http_status' => 422,
                        'message' => 'Montant incohérent avec la transaction en attente',
                    ];
                }

                if ($payloadCurrency !== $expectedCurrency) {
                    Log::error('Legacy webhook: devise divergente', [
                        'provider' => $providerLabel,
                        'reference' => $reference,
                        'expected' => $expectedCurrency,
                        'payload' => $payloadCurrency,
                    ]);

                    return [
                        'success' => false,
                        'http_status' => 422,
                        'message' => 'Devise incohérente avec la transaction en attente',
                    ];
                }

                $wallet = Wallet::query()
                    ->whereKey($transaction->wallet_id)
                    ->lockForUpdate()
                    ->first();

                if (! $wallet) {
                    return [
                        'success' => false,
                        'http_status' => 404,
                        'message' => 'Portefeuille introuvable',
                    ];
                }

                $balanceBefore = (float) $wallet->balance;
                $wallet->balance = $balanceBefore + $expectedAmount;
                $wallet->total_deposited = (float) $wallet->total_deposited + $expectedAmount;
                $wallet->save();

                $meta = is_array($transaction->metadata) ? $transaction->metadata : [];
                $transaction->status = 'completed';
                $transaction->balance_before = $balanceBefore;
                $transaction->balance_after = $wallet->balance;
                $transaction->completed_at = now();
                $transaction->metadata = array_merge($meta, [
                    'legacy_webhook' => $extraMeta,
                    'settled_via' => $providerLabel,
                ]);
                $transaction->save();

                if ($orderId) {
                    $user = User::query()->find($transaction->user_id);
                    if ($user) {
                        $this->processOrderPayment($user, $orderId);
                    }
                }

                return [
                    'success' => true,
                    'http_status' => 200,
                    'message' => 'Webhook processed successfully',
                    'already_processed' => false,
                    'transaction_id' => $transaction->id,
                ];
            });

            if (($result['already_processed'] ?? false) === false
                && ($result['success'] ?? false) === true
                && ! empty($result['transaction_id'])
            ) {
                $this->markWebhookProcessed($providerLabel, $reference);
            }

            return response()->json([
                'success' => (bool) ($result['success'] ?? false),
                'message' => $result['message'] ?? 'Webhook reçu',
                'already_processed' => (bool) ($result['already_processed'] ?? false),
                'transaction_id' => $result['transaction_id'] ?? null,
            ], (int) ($result['http_status'] ?? 200));
        } catch (\Throwable $e) {
            Log::error('Legacy webhook error', [
                'provider' => $providerLabel,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Internal server error',
                'message' => 'Erreur lors du traitement du webhook',
            ], 500);
        }
    }

    /**
     * Traiter le paiement d'une commande liée (legacy).
     */
    private function processOrderPayment(User $user, string|int $orderId): void
    {
        $order = Order::query()
            ->where('order_number', $orderId)
            ->orWhere('id', $orderId)
            ->first();

        if (! $order) {
            Log::warning('Order not found', ['order_id' => $orderId]);

            return;
        }

        if ((int) $order->user_id !== (int) $user->id) {
            Log::warning('Order does not belong to user', [
                'order_id' => $order->id,
                'order_user' => $order->user_id,
                'user' => $user->id,
            ]);

            return;
        }

        if (in_array($order->payment_status, ['completed', 'paid'], true)) {
            return;
        }

        $order->payment_status = 'completed';
        $order->paid_at = now();
        $order->save();

        Log::info('Order paid successfully', [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'user_id' => $user->id,
        ]);

        try {
            if (class_exists(\App\Services\MLM\MonthlyCommissionService::class)) {
                $this->commissionService->calculateOrderCommissions($order);
            }
        } catch (\Exception $e) {
            Log::error('Error calculating commissions', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }

        try {
            $user->notify(new \App\Notifications\PaymentReceivedNotification(
                $order->total,
                'Payment',
                $order->id
            ));
        } catch (\Exception $e) {
            Log::error('Error sending payment notification', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Idempotence cache : true si l'événement peut être enregistré.
     */
    protected function markWebhookProcessed(string $provider, string $eventId): bool
    {
        $key = 'webhook:'.$provider.':'.hash('sha256', $eventId);

        return Cache::add($key, true, now()->addDays(7));
    }
}
