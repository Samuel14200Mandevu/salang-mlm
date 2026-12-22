<?php

namespace App\Http\Controllers;

use App\Services\OptGatewayService;
use App\Services\PaymentService;
use App\Models\Order;
use App\Models\Transaction;
use App\Support\OptGatewayChannels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    protected PaymentService $paymentService;

    protected OptGatewayService $optGatewayService;

    public function __construct(
        PaymentService $paymentService,
        OptGatewayService $optGatewayService
    ) {
        $this->paymentService = $paymentService;
        $this->optGatewayService = $optGatewayService;
    }

    /**
     * Afficher la page de paiement
     */
    public function index($orderId)
    {
        $order = Order::with('user')->findOrFail($orderId);

        return view('payment.index', compact('order'));
    }

    /**
     * Initier un paiement mobile money (commande)
     */
    public function initierPaiement(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id',
            'phone' => 'required|string|min:9|max:15',
            'provider' => ['required', Rule::in(OptGatewayChannels::selectableKeys())],
        ]);

        try {
            $order = Order::with('user')->findOrFail($request->order_id);
            $user = Auth::user();

            if ((int) $order->user_id !== (int) $user->id && ! $user->hasRole('admin')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Commande non autorisée',
                ], 403);
            }

            if ($order->total <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Le montant de la commande est invalide',
                ], 422);
            }

            if (in_array($order->payment_status, ['completed', 'paid'], true)
                || in_array($order->status, ['completed', 'cancelled'], true)
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cette commande n\'est plus payable.',
                ], 422);
            }

            $result = $this->paymentService->processMobileMoneyPayment(
                $user->id,
                $order->total,
                $request->provider,
                $request->phone,
                $order->id
            );

            if ($result['success']) {
                $order->refresh();
                // Ne jamais réécrire une commande déjà soldée (course webhook).
                if (in_array($order->payment_status, ['completed', 'paid'], true)) {
                    return response()->json([
                        'success' => true,
                        'message' => 'Paiement déjà confirmé pour cette commande.',
                        'data' => [
                            'reference' => $result['reference'] ?? null,
                            'status' => 'completed',
                        ],
                    ]);
                }

                $meta = is_array($order->metadata) ? $order->metadata : [];
                $meta['optgateway_reference'] = $result['reference'] ?? null;
                $meta['optgateway_session_id'] = $result['session_id'] ?? $result['order_number'] ?? null;
                $meta['payment_provider'] = $request->provider;
                $order->payment_method = 'mobile_money';
                $order->payment_status = 'pending';
                $order->metadata = $meta;
                $order->save();

                return response()->json([
                    'success' => true,
                    'message' => 'Session de paiement créée. Redirigez le client vers OPTGateway.',
                    'data' => [
                        'reference' => $result['reference'] ?? null,
                        'session_id' => $result['session_id'] ?? $result['order_number'] ?? null,
                        'checkout_url' => $result['checkout_url'] ?? null,
                        'transaction_id' => $result['session_id'] ?? $result['order_number'] ?? null,
                        'status' => 'pending',
                    ],
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => $result['error'] ?? $result['message'] ?? 'Erreur lors du paiement',
            ], 400);
        } catch (\Exception $e) {
            Log::error('Payment initiation error', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur technique lors de l\'initiation du paiement',
            ], 500);
        }
    }

    /**
     * Vérifier le statut d'un paiement OPTGateway (référence locale ou session_id).
     * Accès limité au propriétaire de la transaction ou à un admin.
     */
    public function verifierStatut($reference)
    {
        try {
            $user = Auth::user();
            $transaction = Transaction::query()
                ->where('reference', $reference)
                ->orWhere('transaction_id', $reference)
                ->first();

            if (! $transaction) {
                return response()->json([
                    'success' => false,
                    'message' => 'Transaction introuvable',
                ], 404);
            }

            if ((int) $transaction->user_id !== (int) $user->id && ! $user->hasRole('admin')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Accès non autorisé',
                ], 403);
            }

            $lookup = $transaction->transaction_id ?: $transaction->reference;
            $result = $this->optGatewayService->checkStatus((string) $lookup);

            if (($result['paid'] ?? false) === true) {
                $this->optGatewayService->settleIfGatewayPaid($transaction);
                $transaction->refresh();
            }

            return response()->json([
                'success' => (bool) ($result['success'] ?? false),
                'status' => $result['status'] ?? 'unknown',
                'paid' => (bool) ($result['paid'] ?? false),
                'reference' => $transaction->reference,
                'local_status' => $transaction->status,
            ]);
        } catch (\Exception $e) {
            Log::error('Status verification error', [
                'reference' => $reference,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la vérification',
            ], 500);
        }
    }

    /**
     * Traiter un paiement (méthode legacy form)
     */
    public function process(Request $request)
    {
        $request->validate([
            'method' => 'required|in:crypto,mobile_money',
            'amount' => 'required|numeric|min:1',
        ]);

        $user = Auth::user();

        if ($request->method === 'crypto') {
            $result = $this->paymentService->processCryptoPayment(
                $user->id,
                (float) $request->amount,
                'USDT'
            );

            if (! ($result['success'] ?? false)) {
                return back()->with('error', $result['error'] ?? $result['message'] ?? 'Erreur Binance Pay');
            }

            return redirect()->away($result['checkout_url']);
        }

        if ($request->method === 'mobile_money') {
            $request->validate([
                'phone' => 'required|string|min:9|max:15',
                'provider' => ['required', 'string', Rule::in(array_merge(
                    OptGatewayChannels::selectableKeys(),
                    ['Airtel Money', 'Orange Money', 'M-Pesa', 'mobile_money']
                ))],
                'order_id' => 'nullable|exists:orders,id',
            ]);

            $provider = OptGatewayChannels::normalize(strtolower(str_replace([' Money', ' money'], '', (string) $request->provider)));
            if ($provider === 'm-pesa') {
                $provider = 'mpesa';
            }
            $amount = (float) $request->amount;
            $orderId = $request->order_id ? (int) $request->order_id : null;

            // Si une commande est liée, le montant serveur fait foi (pas le montant formulaire).
            if ($orderId) {
                $order = Order::query()->findOrFail($orderId);
                if ((int) $order->user_id !== (int) $user->id && ! $user->hasRole('admin')) {
                    return back()->with('error', 'Commande non autorisée');
                }
                $amount = (float) $order->total;
            }

            $result = $this->paymentService->processMobileMoneyPayment(
                $user->id,
                $amount,
                $provider,
                $request->phone,
                $orderId
            );

            if ($result['success']) {
                if (! empty($result['checkout_url'])) {
                    return redirect()->away($result['checkout_url']);
                }

                return redirect()->route('payment.success')
                    ->with('success', 'Paiement initié via OPTGateway. Réf: '.($result['reference'] ?? ''));
            }

            return back()->with('error', $result['error'] ?? $result['message'] ?? 'Erreur lors du paiement');
        }

        return back()->with('error', 'Payment method not supported.');
    }

    public function success(Request $request)
    {
        $isAuthenticated = Auth::check();
        $message = $request->session()->get(
            'success',
            $isAuthenticated
                ? 'Votre paiement a été effectué avec succès.'
                : 'Retour de paiement reçu. Connectez-vous pour vérifier votre solde.'
        );

        $transaction = null;
        $paymentStatus = 'unknown';
        $autoRefreshPending = false;

        // Détails transaction uniquement si session membre active (évite fuite via ?trx-id=)
        if ($isAuthenticated) {
            $trxId = $request->query('trx-id') ?? $request->query('trx_id');
            $reference = $request->query('reference');

            if ($trxId) {
                $transaction = Transaction::query()->find($trxId);
            } elseif ($reference) {
                $transaction = Transaction::query()->where('reference', $reference)->first();
            }

            $user = Auth::user();
            if ($transaction && (int) $transaction->user_id !== (int) $user->id && ! $user->hasRole('admin')) {
                $transaction = null;
            }

            if ($transaction && $transaction->provider === 'optgateway') {
                $this->optGatewayService->settleIfGatewayPaid($transaction);
                $transaction->refresh();
            }

            $paymentStatus = $transaction?->status ?? 'unknown';
            $autoRefreshPending = $paymentStatus === 'pending';

            if ($paymentStatus === 'pending' && ! $request->session()->has('success')) {
                $message = 'Paiement en cours de confirmation. Le solde sera crédité dès validation OPTGateway.';
            } elseif ($paymentStatus === 'completed' && ! $request->session()->has('success')) {
                $message = 'Votre paiement a été confirmé avec succès.';
            }
        }

        return view('payment.success', [
            'message' => $message,
            'transaction' => $transaction,
            'paymentStatus' => $paymentStatus,
            'autoRefreshPending' => $autoRefreshPending,
            'isGuestPaymentReturn' => ! $isAuthenticated,
        ]);
    }

    public function cancel(Request $request)
    {
        $isAuthenticated = Auth::check();
        $reference = $request->query('reference');

        if ($isAuthenticated && filled($reference)) {
            $transaction = Transaction::query()->where('reference', $reference)->first();
            $user = Auth::user();

            if ($transaction
                && ((int) $transaction->user_id === (int) $user->id || $user->hasRole('admin'))
                && $transaction->provider === 'optgateway'
            ) {
                $this->optGatewayService->settleIfGatewayPaid($transaction);
                $transaction->refresh();

                if ($transaction->status === 'completed') {
                    return redirect()->route('payment.success', ['reference' => $transaction->reference]);
                }
            }
        }

        $message = $request->session()->get(
            'error',
            $isAuthenticated
                ? 'Le paiement a été annulé.'
                : 'Paiement annulé. Connectez-vous pour reprendre depuis votre portefeuille.'
        );

        return view('payment.cancel', [
            'message' => $message,
            'isGuestPaymentReturn' => ! $isAuthenticated,
        ]);
    }

    public function confirmPayment(Request $request)
    {
        $request->validate([
            'reference' => 'required|string',
            'provider' => 'required|string',
            'force_admin' => 'sometimes|boolean',
        ]);

        $user = Auth::user();
        $forceAdmin = (bool) $request->boolean('force_admin');

        if ($forceAdmin && ! $user?->hasRole('admin')) {
            abort(403, 'Action réservée aux administrateurs.');
        }

        $owned = Transaction::query()->where('reference', $request->reference)->first();
        if ($owned && (int) $owned->user_id !== (int) $user?->id && ! $user?->hasRole('admin')) {
            abort(403, 'Transaction non autorisée.');
        }

        $result = $this->paymentService->confirmMobilePayment(
            $request->reference,
            $request->provider,
            [
                'actor' => $user,
                'force_admin' => $forceAdmin,
            ]
        );

        if ($result['success'] ?? false) {
            return redirect()->route('payment.success')
                ->with('success', 'Paiement confirmé avec succès');
        }

        return redirect()->route('payment.cancel')
            ->with('error', $result['message'] ?? 'Erreur lors de la confirmation du paiement');
    }
}
