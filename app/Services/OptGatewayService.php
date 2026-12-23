<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Passerelle principale OPTGateway — Mobile Money RDC + illicocash + cartes.
 *
 * Doc : https://docs.optgateway.com
 * - POST /v1/checkout/sessions
 * - GET  /v1/checkout/sessions/:id
 * - Webhook header OPTGateway-Signature (t=…,v1=… HMAC-SHA256 sur "t.body")
 */
class OptGatewayService
{
    public const SUCCESS_EVENTS = [
        'checkout.session.completed',
        'payment.succeeded',
    ];

    public const FAILURE_EVENTS = [
        'payment.failed',
        'payment.expired',
        'payment.cancelled',
        'checkout.session.expired',
        'checkout.session.cancelled',
    ];

    public const REFUND_EVENTS = [
        'payment.refunded',
    ];

    /**
     * Crée une transaction pending locale puis une session checkout OPTGateway.
     *
     * @param  array{
     *     currency?: string,
     *     phone?: string|null,
     *     channel?: string|null,
     *     methods?: array<int, string>,
     *     order_id?: int|null,
     *     description?: string|null,
     *     provider?: string|null,
     *     metadata?: array<string, mixed>
     * }  $context
     * @return array{
     *     success: bool,
     *     reference?: string,
     *     session_id?: string|null,
     *     checkout_url?: string|null,
     *     transaction?: Transaction,
     *     message?: string,
     *     error?: string
     * }
     */
    public function initiatePayment(User $user, float $amount, array $context = []): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'error' => $this->configurationErrorMessage(),
            ];
        }

        $currency = strtoupper((string) ($context['currency'] ?? 'USD'));
        if (! in_array($currency, ['USD', 'CDF'], true)) {
            return [
                'success' => false,
                'error' => 'Devise non supportée (USD ou CDF).',
            ];
        }

        $orderId = $context['order_id'] ?? null;
        $phone = null;
        if (! empty($context['phone'])) {
            $phone = $this->normalizePhone((string) $context['phone']);
        }
        $reference = 'OG-'.strtoupper(Str::random(12));
        $description = $context['description']
            ?? ($orderId ? 'Paiement commande Salang' : 'Dépôt Mobile Money Salang');
        $methods = $context['methods']
            ?? ['mobile_money', 'illicocash', 'card', 'pepele'];

        $transaction = DB::transaction(function () use (
            $user,
            $amount,
            $currency,
            $phone,
            $reference,
            $orderId,
            $description,
            $context
        ) {
            $wallet = Wallet::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'balance' => 0,
                    'pending_balance' => 0,
                    'total_withdrawn' => 0,
                    'total_deposited' => 0,
                    'currency' => 'USD',
                    'is_active' => true,
                ]
            );

            $wallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            return Transaction::create([
                'user_id' => $user->id,
                'wallet_id' => $wallet->id,
                'order_id' => $orderId,
                'type' => $orderId ? 'payment' : 'deposit',
                'amount' => $amount,
                'fee' => 0,
                'net_amount' => $amount,
                'balance_before' => $wallet->balance,
                'balance_after' => $wallet->balance,
                'status' => 'pending',
                'reference' => $reference,
                'transaction_id' => null,
                'provider' => 'optgateway',
                'description' => $description,
                'metadata' => [
                    'provider' => 'optgateway',
                    'channel' => $context['provider'] ?? 'mobile_money',
                    'phone_tail' => $phone ? substr($phone, -4) : null,
                    'order_id' => $orderId,
                    'user_id' => $user->id,
                    'currency' => $currency,
                    'wallet_ledger' => config('payment.currencies.wallet_ledger', 'USD'),
                ],
            ]);
        });

        $payload = [
            'amount' => $this->formatAmount($amount, $currency),
            'currency' => $currency,
            'reference' => $reference,
            'description' => $description,
            'methods' => array_values($methods),
            'return_url' => route('payment.success', ['reference' => $reference], absolute: true),
            'cancel_url' => route('payment.cancel', ['reference' => $reference], absolute: true),
            'metadata' => array_merge($context['metadata'] ?? [], [
                'order_id' => $orderId,
                'local_transaction_id' => $transaction->id,
            ]),
        ];

        if ($phone) {
            $payload['customer'] = ['phone' => '+'.$phone];
        }

        if (filled(config('services.optgateway.merchant_id'))) {
            $payload['wallet'] = config('services.optgateway.merchant_id');
        }

        try {
            $response = Http::baseUrl($this->baseUrl())
                ->withToken($this->apiKey())
                ->acceptJson()
                ->asJson()
                ->post('/v1/checkout/sessions', $payload);

            if (! $response->successful()) {
                $transaction->status = 'failed';
                $transaction->metadata = array_merge($transaction->metadata ?? [], [
                    'optgateway_init_error' => $response->json('error') ?? ['http' => $response->status()],
                ]);
                $transaction->save();

                Log::warning('OptGatewayService: session refusée', [
                    'reference' => $reference,
                    'http_status' => $response->status(),
                ]);

                return [
                    'success' => false,
                    'error' => 'OPTGateway a refusé la création de session',
                    'reference' => $reference,
                    'transaction' => $transaction,
                ];
            }

            $body = $response->json() ?? [];
            $sessionId = $body['id'] ?? null;
            $checkoutUrl = $body['url'] ?? null;

            $transaction->transaction_id = $sessionId;
            $transaction->metadata = array_merge($transaction->metadata ?? [], [
                'optgateway_session' => [
                    'id' => $sessionId,
                    'status' => $body['status'] ?? null,
                    'currency' => $body['currency'] ?? $currency,
                ],
            ]);
            $transaction->save();

            return [
                'success' => true,
                'reference' => $reference,
                'session_id' => $sessionId,
                'order_number' => $sessionId,
                'checkout_url' => $checkoutUrl,
                'message' => 'Session de paiement créée. Redirigez le client vers OPTGateway.',
                'transaction' => $transaction,
            ];
        } catch (\Throwable $e) {
            $transaction->status = 'failed';
            $transaction->metadata = array_merge($transaction->metadata ?? [], [
                'optgateway_init_error' => 'network',
            ]);
            $transaction->save();

            Log::error('OptGatewayService: initiatePayment erreur', [
                'reference' => $reference,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => 'Impossible de joindre OPTGateway',
                'reference' => $reference,
                'transaction' => $transaction,
            ];
        }
    }

    /**
     * Vérifie OPTGateway-Signature : t=TIMESTAMP,v1=HEX (HMAC-SHA256 de "t.body", ≤ 5 min).
     */
    public function verifyWebhookSignature(Request $request): bool
    {
        $secret = (string) config('services.optgateway.webhook_secret');
        if ($secret === '') {
            Log::error('OptGatewayService: OPTGATEWAY_WEBHOOK_SECRET manquant');

            return false;
        }

        $header = $request->header('OPTGateway-Signature')
            ?? $request->header('X-OPTGateway-Signature')
            ?? '';

        if ($header === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $header) as $segment) {
            [$k, $v] = array_pad(explode('=', trim($segment), 2), 2, null);
            if ($k !== null && $v !== null) {
                $parts[$k] = $v;
            }
        }

        if (! isset($parts['t'], $parts['v1'])) {
            return false;
        }

        $timestamp = (int) $parts['t'];
        if (abs(time() - $timestamp) > 300) {
            Log::warning('OptGatewayService: webhook hors fenêtre 5 min', [
                't' => $timestamp,
            ]);

            return false;
        }

        $expected = hash_hmac('sha256', $parts['t'].'.'.$request->getContent(), $secret);

        return hash_equals($expected, $parts['v1']);
    }

    /**
     * Traite un événement webhook OPTGateway (idempotent, réconciliation montant/devise).
     *
     * @return array{
     *     success: bool,
     *     already_processed?: bool,
     *     status?: string,
     *     message: string,
     *     transaction_id?: int,
     *     http_status: int,
     *     notify?: string|null
     * }
     */
    public function processWebhook(array $payload): array
    {
        $eventType = (string) ($payload['type'] ?? '');
        $eventId = (string) ($payload['id'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        $reference = $data['reference']
            ?? $data['merchant_reference']
            ?? null;

        $foreignMode = $this->foreignWebhookMode($payload, $data);
        if ($foreignMode !== null) {
            Log::warning('OptGatewayService: webhook hors environnement ignoré', [
                'type' => $eventType,
                'id' => $eventId !== '' ? $eventId : null,
                'reference' => $reference,
                'event_mode' => $foreignMode,
                'runtime_mode' => $this->expectsLiveMode() ? 'live' : 'sandbox',
            ]);

            return [
                'success' => true,
                'already_processed' => false,
                'status' => 'ignored',
                'message' => 'Événement d’un autre environnement ignoré',
                'http_status' => 200,
            ];
        }

        // Reversements marchand OPTGateway (GET /v1/payouts) — jamais un dépôt membre.
        if (str_starts_with($eventType, 'payout.')) {
            Log::info('OptGatewayService: événement payout ignoré', [
                'type' => $eventType,
                'id' => $eventId !== '' ? $eventId : null,
            ]);

            return [
                'success' => true,
                'already_processed' => false,
                'status' => 'ignored',
                'message' => 'Événement payout marchand ignoré',
                'http_status' => 200,
            ];
        }

        $dataStatus = strtolower((string) ($data['status'] ?? ''));
        $isRefund = in_array($eventType, self::REFUND_EVENTS, true)
            || $dataStatus === 'refunded';
        $eventIsSuccess = in_array($eventType, self::SUCCESS_EVENTS, true);
        $eventIsFailure = in_array($eventType, self::FAILURE_EVENTS, true);
        $isSuccess = ! $isRefund && (
            $eventIsSuccess
            || (! $eventIsFailure && in_array($dataStatus, ['succeeded', 'completed', 'paid'], true))
        );
        $isFailure = ! $isRefund && ! $isSuccess && (
            $eventIsFailure
            || in_array($dataStatus, ['failed', 'expired', 'cancelled'], true)
        );

        // ping / événements non actionnables (test dashboard) : ack 200 même sans référence.
        if (! $isSuccess && ! $isFailure && ! $isRefund) {
            Log::info('OptGatewayService: événement ignoré', [
                'type' => $eventType,
                'id' => $eventId !== '' ? $eventId : null,
                'reference' => $reference,
            ]);

            return [
                'success' => true,
                'already_processed' => false,
                'status' => 'ignored',
                'message' => 'Événement non créditable ignoré',
                'http_status' => 200,
            ];
        }

        if (! $reference) {
            return [
                'success' => false,
                'message' => 'Référence manquante',
                'http_status' => 400,
            ];
        }

        $result = DB::transaction(function () use (
            $reference,
            $data,
            $eventId,
            $eventType,
            $isFailure,
            $isRefund
        ) {
            $transaction = Transaction::query()
                ->where('reference', $reference)
                ->lockForUpdate()
                ->first();

            if (! $transaction) {
                return [
                    'success' => false,
                    'message' => 'Transaction introuvable',
                    'http_status' => 404,
                    'notify' => null,
                ];
            }

            if ($isRefund) {
                return $this->applyRefundWebhook($transaction, $data, $eventId, $eventType);
            }

            if ($transaction->status === 'completed') {
                return [
                    'success' => true,
                    'already_processed' => true,
                    'status' => 'completed',
                    'message' => 'Transaction déjà traitée',
                    'transaction_id' => $transaction->id,
                    'http_status' => 200,
                    'notify' => null,
                ];
            }

            $statusBefore = (string) $transaction->status;
            $wasClosed = in_array($statusBefore, ['failed', 'cancelled'], true);

            // Échec / annulation déjà connus : no-op (sauf succès gateway plus bas → revive).
            if ($wasClosed && $isFailure) {
                return [
                    'success' => true,
                    'already_processed' => true,
                    'status' => $statusBefore,
                    'message' => 'Transaction déjà clôturée',
                    'transaction_id' => $transaction->id,
                    'http_status' => 200,
                    'notify' => null,
                ];
            }

            $meta = is_array($transaction->metadata) ? $transaction->metadata : [];
            $meta['optgateway_event'] = [
                'id' => $eventId !== '' ? $eventId : null,
                'type' => $eventType,
                'keys' => array_keys($data),
            ];

            if ($isFailure) {
                $transaction->status = 'failed';
                $transaction->metadata = $meta;
                $transaction->save();

                return [
                    'success' => true,
                    'already_processed' => false,
                    'status' => 'failed',
                    'message' => 'Paiement échoué',
                    'transaction_id' => $transaction->id,
                    'http_status' => 200,
                    'notify' => 'failed',
                ];
            }

            // Succès gateway après cancel membre / failed prématuré : le client a payé → créditer 1 fois.
            if ($wasClosed) {
                $meta['revived_from'] = $statusBefore;
                $meta['revived_at'] = now()->toIso8601String();
                unset($meta['hidden_by_member'], $meta['hidden_by_member_at']);
            }

            $expectedAmount = (float) $transaction->amount;
            $expectedCurrency = strtoupper((string) ($meta['currency'] ?? 'USD'));
            $gatewayAmount = $data['amount'] ?? null;
            $gatewayCurrency = isset($data['currency']) ? strtoupper((string) $data['currency']) : null;

            // converted_from : comparaison vs prix d'origine si conversion carte CDF.
            if (is_array($data['converted_from'] ?? null)) {
                $converted = $data['converted_from'];
                if (isset($converted['amount'], $converted['currency'])
                    && strtoupper((string) $converted['currency']) === $expectedCurrency
                ) {
                    $gatewayAmount = $converted['amount'];
                    $gatewayCurrency = $expectedCurrency;
                }
            }

            if ($gatewayAmount === null || $gatewayCurrency === null) {
                Log::error('OptGatewayService: montant ou devise absents du webhook succès', [
                    'reference' => $reference,
                    'amount' => $gatewayAmount,
                    'currency' => $gatewayCurrency,
                ]);

                return [
                    'success' => false,
                    'message' => 'Montant ou devise manquants',
                    'http_status' => 422,
                    'notify' => null,
                ];
            }

            if (abs((float) $gatewayAmount - $expectedAmount) > 0.01) {
                Log::error('OptGatewayService: montant divergent', [
                    'reference' => $reference,
                    'expected' => $expectedAmount,
                    'gateway' => $gatewayAmount,
                ]);

                return [
                    'success' => false,
                    'message' => 'Montant gateway incohérent',
                    'http_status' => 422,
                    'notify' => null,
                ];
            }

            if ($gatewayCurrency !== $expectedCurrency) {
                Log::error('OptGatewayService: devise divergente', [
                    'reference' => $reference,
                    'expected' => $expectedCurrency,
                    'gateway' => $gatewayCurrency,
                ]);

                return [
                    'success' => false,
                    'message' => 'Devise gateway incohérente',
                    'http_status' => 422,
                    'notify' => null,
                ];
            }

            $orderId = $meta['order_id'] ?? $transaction->order_id;
            $isOrderPayment = filled($orderId);

            $wallet = Wallet::query()
                ->whereKey($transaction->wallet_id)
                ->lockForUpdate()
                ->first();

            if (! $wallet) {
                return [
                    'success' => false,
                    'message' => 'Portefeuille introuvable',
                    'http_status' => 404,
                    'notify' => null,
                ];
            }

            $balanceBefore = (float) $wallet->balance;

            if (! $isOrderPayment) {
                $wallet->balance = $balanceBefore + $expectedAmount;
                $wallet->total_deposited = (float) $wallet->total_deposited + $expectedAmount;
                $wallet->save();
            }

            if (! empty($data['id']) && ! $transaction->transaction_id) {
                $transaction->transaction_id = (string) $data['id'];
            }

            $transaction->status = 'completed';
            $transaction->type = $isOrderPayment ? 'payment' : ($transaction->type ?: 'deposit');
            $transaction->balance_before = $balanceBefore;
            $transaction->balance_after = $isOrderPayment ? $balanceBefore : $wallet->balance;
            $transaction->completed_at = now();
            $transaction->provider = 'optgateway';
            $transaction->metadata = $meta;
            $transaction->save();

            if ($isOrderPayment) {
                $this->markOrderPaid((int) $orderId, $transaction);
            }

            Log::info('OptGatewayService: paiement confirmé', [
                'transaction_id' => $transaction->id,
                'reference' => $reference,
                'wallet_credited' => ! $isOrderPayment,
                'order_id' => $orderId,
            ]);

            return [
                'success' => true,
                'already_processed' => false,
                'status' => 'completed',
                'message' => $isOrderPayment
                    ? 'Paiement confirmé et commande soldée'
                    : 'Paiement confirmé et wallet crédité',
                'transaction_id' => $transaction->id,
                'http_status' => 200,
                'notify' => 'completed',
            ];
        });

        $notifier = app(PaymentNotificationService::class);
        $notifier->dispatchFromCallbackResult($result, 'OPTGateway');

        if (($result['success'] ?? false) === false) {
            $notifier->recordWebhookFailure(
                'optgateway',
                (string) ($result['message'] ?? 'Échec webhook OPTGateway')
            );
        }

        return $result;
    }

    /**
     * @return array{success: bool, status?: string, paid?: bool, message?: string, raw?: array}
     */
    public function checkStatus(string $sessionOrReference): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'OPTGateway non configuré',
            ];
        }

        try {
            $path = str_starts_with($sessionOrReference, 'cs_')
                || str_starts_with($sessionOrReference, 'OG-')
                ? (str_starts_with($sessionOrReference, 'cs_')
                    ? '/v1/checkout/sessions/'.urlencode($sessionOrReference)
                    : '/v1/payments?reference='.urlencode($sessionOrReference))
                : '/v1/checkout/sessions/'.urlencode($sessionOrReference);

            $response = Http::baseUrl($this->baseUrl())
                ->withToken($this->apiKey())
                ->acceptJson()
                ->get($path);

            if (! $response->successful()) {
                return [
                    'success' => false,
                    'status' => 'unknown',
                    'message' => 'Statut OPTGateway indisponible',
                ];
            }

            $body = $response->json() ?? [];
            // Liste filtrée par reference
            if (isset($body['data']) && is_array($body['data'])) {
                $body = $body['data'][0] ?? $body;
            }

            $status = strtolower((string) ($body['status'] ?? 'unknown'));
            $paid = in_array($status, ['succeeded', 'completed', 'paid'], true);

            return [
                'success' => true,
                'status' => $paid ? 'completed' : $status,
                'paid' => $paid,
                'raw' => [
                    'status' => $status,
                    'amount' => $body['amount'] ?? null,
                    'currency' => $body['currency'] ?? null,
                    'reference' => $body['reference'] ?? null,
                    'transaction' => [
                        'amount' => $body['amount'] ?? null,
                        'currency' => $body['currency'] ?? null,
                    ],
                ],
            ];
        } catch (\Throwable $e) {
            Log::error('OptGatewayService: checkStatus erreur', [
                'lookup' => $sessionOrReference,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'status' => 'unknown',
                'message' => 'Impossible de joindre OPTGateway',
            ];
        }
    }

    /**
     * Crédite le ledger si OPTGateway confirme le paiement (retour checkout / poll statut).
     *
     * @return array{success: bool, status?: string, already_processed?: bool, message?: string}
     */
    public function settleIfGatewayPaid(Transaction $transaction): array
    {
        if ($transaction->status === 'completed') {
            return [
                'success' => true,
                'already_processed' => true,
                'status' => 'completed',
                'message' => 'Transaction déjà traitée',
            ];
        }

        if (! in_array($transaction->status, ['pending', 'failed', 'cancelled'], true)) {
            return [
                'success' => false,
                'status' => (string) $transaction->status,
                'message' => 'Statut local non réconciliable',
            ];
        }

        $lookup = (string) ($transaction->transaction_id ?: $transaction->reference);
        $check = $this->checkStatus($lookup);

        if (! ($check['success'] ?? false) || ! ($check['paid'] ?? false)) {
            return [
                'success' => false,
                'status' => (string) ($check['status'] ?? $transaction->status),
                'message' => (string) ($check['message'] ?? 'Paiement non confirmé'),
            ];
        }

        $gatewayAmount = data_get($check, 'raw.amount');
        $gatewayCurrency = data_get($check, 'raw.currency');
        if ($gatewayAmount === null || $gatewayCurrency === null) {
            return [
                'success' => false,
                'status' => 'pending',
                'message' => 'Montant ou devise gateway absents',
            ];
        }

        return $this->processWebhook([
            'id' => 'return_'.uniqid('', true),
            'type' => 'payment.succeeded',
            'data' => [
                'reference' => $transaction->reference,
                'amount' => $gatewayAmount,
                'currency' => $gatewayCurrency,
                'status' => 'succeeded',
                'id' => $transaction->transaction_id,
            ],
        ]);
    }

    public function isConfigured(): bool
    {
        return $this->apiKey() !== '' && $this->credentialsMatchRuntime();
    }

    /**
     * Production = paiements live uniquement. Local / tests = sandbox uniquement.
     */
    public function expectsLiveMode(): bool
    {
        return $this->appEnvironmentIsProduction();
    }

    public function credentialsMatchRuntime(): bool
    {
        $key = $this->apiKey();
        if ($key === '') {
            return false;
        }

        $env = strtolower((string) config('services.optgateway.environment', 'sandbox'));

        if ($this->expectsLiveMode()) {
            return str_starts_with($key, 'sk_live_') && $env === 'live';
        }

        return str_starts_with($key, 'sk_test_') && $env !== 'live';
    }

    protected function configurationErrorMessage(): string
    {
        if ($this->apiKey() === '') {
            return 'OPTGateway non configuré (OPTGATEWAY_KEY / OPTGATEWAY_API_KEY).';
        }

        return $this->expectsLiveMode()
            ? 'OPTGateway production exige OPTGATEWAY_ENV=live et une clé sk_live_.'
            : 'OPTGateway local exige OPTGATEWAY_ENV=sandbox et une clé sk_test_.';
    }

    protected function appEnvironmentIsProduction(): bool
    {
        return app()->environment('production');
    }

    /**
     * Détecte un événement de l’autre mode (test vs live). Null = mode inconnu, traitement normal.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $data
     */
    protected function foreignWebhookMode(array $payload, array $data): ?string
    {
        $mode = $this->detectWebhookMode($payload, $data);
        if ($mode === null) {
            return null;
        }

        $expectsLive = $this->expectsLiveMode();
        if ($expectsLive && $mode === 'sandbox') {
            return 'sandbox';
        }
        if (! $expectsLive && $mode === 'live') {
            return 'live';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $data
     */
    protected function detectWebhookMode(array $payload, array $data): ?string
    {
        foreach ([$payload['livemode'] ?? null, $data['livemode'] ?? null] as $livemode) {
            if ($livemode === false || $livemode === 0 || $livemode === 'false' || $livemode === '0') {
                return 'sandbox';
            }
            if ($livemode === true || $livemode === 1 || $livemode === 'true' || $livemode === '1') {
                return 'live';
            }
        }

        // payment.* envoie l'objet payment (id pay_… + mode test|live), sans cs_test_.
        foreach ([$payload['mode'] ?? null, $data['mode'] ?? null] as $mode) {
            $normalized = strtolower(trim((string) $mode));
            if (in_array($normalized, ['test', 'sandbox'], true)) {
                return 'sandbox';
            }
            if ($normalized === 'live') {
                return 'live';
            }
        }

        $haystack = strtolower($this->flattenWebhookStrings($payload).' '.$this->flattenWebhookStrings($data));

        if (str_contains($haystack, 'cs_test_')
            || str_contains($haystack, 'sk_test_')
            || preg_match('/(?:^|[^a-z])test(?:[^a-z]|$)/', (string) ($data['environment'] ?? $payload['environment'] ?? ''))
        ) {
            return 'sandbox';
        }

        if (str_contains($haystack, 'cs_live_') || str_contains($haystack, 'sk_live_')) {
            return 'live';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    protected function flattenWebhookStrings(array $value): string
    {
        $parts = [];
        array_walk_recursive($value, function ($item) use (&$parts): void {
            if (is_string($item) || is_numeric($item)) {
                $parts[] = (string) $item;
            }
        });

        return implode(' ', $parts);
    }

    public function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[^0-9]/', '', $phone) ?? '';

        if (str_starts_with($phone, '0') && strlen($phone) === 10) {
            $phone = '243'.substr($phone, 1);
        }

        if (! str_starts_with($phone, '243') && strlen($phone) === 9) {
            $phone = '243'.$phone;
        }

        if (strlen($phone) !== 12) {
            throw new \InvalidArgumentException(
                'Le numéro doit être au format 243XXXXXXXXX (12 chiffres).'
            );
        }

        return $phone;
    }

    protected function apiKey(): string
    {
        return (string) (
            config('services.optgateway.api_key')
            ?: config('services.optgateway.key')
            ?: ''
        );
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config('services.optgateway.base_url', 'https://pay.optgateway.com'), '/');
    }

    protected function formatAmount(float $amount, string $currency): string
    {
        if ($currency === 'CDF') {
            return (string) (int) round($amount);
        }

        return number_format($amount, 2, '.', '');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     success: bool,
     *     already_processed?: bool,
     *     status?: string,
     *     message: string,
     *     transaction_id?: int,
     *     http_status: int,
     *     notify?: string|null
     * }
     */
    private function applyRefundWebhook(Transaction $transaction, array $data, string $eventId, string $eventType): array
    {
        $meta = is_array($transaction->metadata) ? $transaction->metadata : [];
        $meta['optgateway_event'] = [
            'id' => $eventId !== '' ? $eventId : null,
            'type' => $eventType,
            'keys' => array_keys($data),
        ];

        if ($transaction->status === 'refunded') {
            return [
                'success' => true,
                'already_processed' => true,
                'status' => 'refunded',
                'message' => 'Remboursement déjà traité',
                'transaction_id' => $transaction->id,
                'http_status' => 200,
                'notify' => null,
            ];
        }

        $orderId = $meta['order_id'] ?? $transaction->order_id;
        $isOrderPayment = filled($orderId);
        $wasCompleted = $transaction->status === 'completed';

        if ($wasCompleted && ! $isOrderPayment) {
            $wallet = Wallet::query()
                ->whereKey($transaction->wallet_id)
                ->lockForUpdate()
                ->first();

            if (! $wallet) {
                return [
                    'success' => false,
                    'message' => 'Portefeuille introuvable',
                    'http_status' => 404,
                    'notify' => null,
                ];
            }

            $amount = (float) $transaction->amount;
            $balanceBefore = (float) $wallet->balance;
            $wallet->balance = $balanceBefore - $amount;
            $wallet->total_deposited = max(0, (float) $wallet->total_deposited - $amount);
            $wallet->save();

            if ($wallet->balance < 0) {
                Log::warning('OptGatewayService: remboursement dépôt avec solde négatif', [
                    'transaction_id' => $transaction->id,
                    'wallet_id' => $wallet->id,
                    'balance' => $wallet->balance,
                ]);
            }

            Transaction::create([
                'user_id' => $transaction->user_id,
                'wallet_id' => $wallet->id,
                'type' => 'refund',
                'amount' => -$amount,
                'fee' => 0,
                'net_amount' => -$amount,
                'balance_before' => $balanceBefore,
                'balance_after' => (float) $wallet->balance,
                'status' => 'completed',
                'reference' => 'RF-'.$transaction->reference,
                'provider' => 'optgateway',
                'description' => 'Remboursement OPTGateway '.$transaction->reference,
                'metadata' => [
                    'original_transaction_id' => $transaction->id,
                    'original_reference' => $transaction->reference,
                ],
                'completed_at' => now(),
            ]);
        }

        $transaction->status = 'refunded';
        $transaction->metadata = $meta;
        $transaction->save();

        if ($isOrderPayment) {
            $order = Order::query()->whereKey((int) $orderId)->lockForUpdate()->first();
            if ($order) {
                $order->payment_status = 'refunded';
                $order->save();
            }
        }

        return [
            'success' => true,
            'already_processed' => false,
            'status' => 'refunded',
            'message' => 'Remboursement enregistré',
            'transaction_id' => $transaction->id,
            'http_status' => 200,
            'notify' => null,
        ];
    }

    protected function markOrderPaid(int $orderId, Transaction $transaction): void
    {
        $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();
        if (! $order || in_array($order->payment_status, ['completed', 'paid'], true)) {
            return;
        }

        $order->status = 'completed';
        $order->payment_status = 'completed';
        $order->payment_method = 'mobile_money';
        $order->paid_at = now();
        $orderMeta = is_array($order->metadata) ? $order->metadata : [];
        $orderMeta['optgateway_reference'] = $transaction->reference;
        $orderMeta['optgateway_session_id'] = $transaction->transaction_id;
        $order->metadata = $orderMeta;
        $order->save();
    }
}
