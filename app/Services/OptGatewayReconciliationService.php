<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Notifications\OptGatewayReconciliationAdminNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Réconciliation OPTGateway ↔ ledger local.
 *
 * 1) Dépôts OPT pending « périmés » → checkStatus API → créditer / échouer
 * 2) Anomalies ledger (solde négatif, pending_balance, double refund)
 */
class OptGatewayReconciliationService
{
    public function __construct(
        private readonly OptGatewayService $optGateway,
    ) {}

    /**
     * @return array{
     *     scanned: int,
     *     settled: int,
     *     failed: int,
     *     skipped: int,
     *     anomalies: list<array{code: string, message: string, meta?: array}>,
     *     actions: list<array{reference: string, action: string, detail: string}>
     * }
     */
    public function run(bool $apply = false, int $staleMinutes = 30, int $lookbackHours = 72): array
    {
        $report = [
            'scanned' => 0,
            'settled' => 0,
            'failed' => 0,
            'skipped' => 0,
            'anomalies' => [],
            'actions' => [],
        ];

        $this->reconcileStalePendingDeposits($report, $apply, $staleMinutes, $lookbackHours);
        $this->detectWalletAnomalies($report);
        $this->detectDoubleRefunds($report, $lookbackHours);

        Log::info('OptGateway reconciliation report', [
            'apply' => $apply,
            'scanned' => $report['scanned'],
            'settled' => $report['settled'],
            'failed' => $report['failed'],
            'skipped' => $report['skipped'],
            'anomalies' => count($report['anomalies']),
        ]);

        return $report;
    }

    /**
     * @param  array{
     *     scanned: int,
     *     settled: int,
     *     failed: int,
     *     skipped: int,
     *     anomalies: list<array{code: string, message: string, meta?: array}>,
     *     actions: list<array{reference: string, action: string, detail: string}>
     * }  $report
     */
    public function notifyAdminsIfNeeded(array $report): void
    {
        $needsAlert = $report['settled'] > 0
            || $report['failed'] > 0
            || count($report['anomalies']) > 0;

        if (! $needsAlert) {
            return;
        }

        foreach ($this->adminRecipients() as $admin) {
            try {
                $admin->notify(new OptGatewayReconciliationAdminNotification($report));
            } catch (\Throwable $e) {
                Log::error('OptGateway reconciliation admin notify failed', [
                    'admin_id' => $admin->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * @param  array{
     *     scanned: int,
     *     settled: int,
     *     failed: int,
     *     skipped: int,
     *     anomalies: list<array{code: string, message: string, meta?: array}>,
     *     actions: list<array{reference: string, action: string, detail: string}>
     * }  $report
     */
    private function reconcileStalePendingDeposits(
        array &$report,
        bool $apply,
        int $staleMinutes,
        int $lookbackHours,
    ): void {
        $cutoff = now()->subMinutes(max(1, $staleMinutes));
        $since = now()->subHours(max(1, $lookbackHours));

        $pending = Transaction::query()
            ->where('type', 'deposit')
            ->whereIn('status', ['pending', 'failed', 'cancelled'])
            ->where('provider', 'optgateway')
            ->where('created_at', '>=', $since)
            ->where(function ($q) use ($cutoff) {
                $q->where('status', '!=', 'pending')
                    ->orWhere('created_at', '<=', $cutoff);
            })
            ->orderBy('id')
            ->get();

        $report['scanned'] = $pending->count();

        if (! $this->optGateway->isConfigured()) {
            foreach ($pending as $tx) {
                $report['skipped']++;
                $report['actions'][] = [
                    'reference' => (string) $tx->reference,
                    'action' => 'skipped',
                    'detail' => 'OPTGateway non configuré',
                ];
            }

            return;
        }

        foreach ($pending as $tx) {
            $lookup = (string) ($tx->transaction_id ?: $tx->reference);
            $check = $this->optGateway->checkStatus($lookup);

            if (! ($check['success'] ?? false)) {
                $report['skipped']++;
                $report['actions'][] = [
                    'reference' => (string) $tx->reference,
                    'action' => 'skipped',
                    'detail' => (string) ($check['message'] ?? 'Statut OPT indisponible'),
                ];

                continue;
            }

            $paid = (bool) ($check['paid'] ?? false);
            $gatewayStatus = strtolower((string) ($check['status'] ?? 'unknown'));
            $localStatus = (string) $tx->status;

            if ($paid) {
                $gatewayAmount = data_get($check, 'raw.amount');
                $gatewayCurrency = data_get($check, 'raw.currency');
                if ($gatewayAmount === null || $gatewayCurrency === null) {
                    $report['skipped']++;
                    $report['anomalies'][] = [
                        'code' => 'gateway_amount_missing',
                        'message' => 'Paiement OPT sans montant/devise '.$tx->reference,
                        'meta' => ['transaction_id' => $tx->id],
                    ];
                    $report['actions'][] = [
                        'reference' => (string) $tx->reference,
                        'action' => 'skipped',
                        'detail' => 'Montant ou devise gateway absents',
                    ];

                    continue;
                }

                if (! $apply) {
                    $report['actions'][] = [
                        'reference' => (string) $tx->reference,
                        'action' => 'would_settle',
                        'detail' => 'Gateway paid — dry-run (local '.$localStatus.')',
                    ];
                    $report['settled']++;

                    continue;
                }

                $result = $this->optGateway->processWebhook([
                    'id' => 'recon_'.uniqid('', true),
                    'type' => 'payment.succeeded',
                    'data' => [
                        'reference' => $tx->reference,
                        'amount' => $gatewayAmount,
                        'currency' => $gatewayCurrency,
                        'status' => 'succeeded',
                        'id' => $tx->transaction_id,
                    ],
                ]);

                if (($result['success'] ?? false) && ($result['status'] ?? null) === 'completed') {
                    $report['settled']++;
                    $report['actions'][] = [
                        'reference' => (string) $tx->reference,
                        'action' => 'settled',
                        'detail' => ($result['already_processed'] ?? false)
                            ? 'Déjà completed'
                            : 'Crédité via réconciliation',
                    ];
                } else {
                    $report['anomalies'][] = [
                        'code' => 'settle_failed',
                        'message' => 'Échec crédit réconciliation '.$tx->reference,
                        'meta' => [
                            'transaction_id' => $tx->id,
                            'gateway' => $result,
                        ],
                    ];
                    $report['actions'][] = [
                        'reference' => (string) $tx->reference,
                        'action' => 'error',
                        'detail' => (string) ($result['message'] ?? 'settle failed'),
                    ];
                }

                continue;
            }

            if (in_array($gatewayStatus, ['failed', 'expired', 'cancelled', 'canceled'], true)) {
                if ($localStatus !== 'pending') {
                    $report['skipped']++;
                    $report['actions'][] = [
                        'reference' => (string) $tx->reference,
                        'action' => 'already_closed',
                        'detail' => 'Local '.$localStatus.' / gateway '.$gatewayStatus,
                    ];

                    continue;
                }

                if (! $apply) {
                    $report['failed']++;
                    $report['actions'][] = [
                        'reference' => (string) $tx->reference,
                        'action' => 'would_fail',
                        'detail' => 'Gateway '.$gatewayStatus.' — dry-run',
                    ];

                    continue;
                }

                $result = $this->optGateway->processWebhook([
                    'id' => 'recon_fail_'.uniqid('', true),
                    'type' => 'payment.failed',
                    'data' => [
                        'reference' => $tx->reference,
                        'status' => $gatewayStatus === 'canceled' ? 'cancelled' : $gatewayStatus,
                    ],
                ]);

                if ($result['success'] ?? false) {
                    $report['failed']++;
                    $report['actions'][] = [
                        'reference' => (string) $tx->reference,
                        'action' => 'marked_failed',
                        'detail' => 'Aligné sur gateway '.$gatewayStatus,
                    ];
                } else {
                    $report['skipped']++;
                    $report['actions'][] = [
                        'reference' => (string) $tx->reference,
                        'action' => 'error',
                        'detail' => (string) ($result['message'] ?? 'fail align error'),
                    ];
                }

                continue;
            }

            $report['skipped']++;
            $report['actions'][] = [
                'reference' => (string) $tx->reference,
                'action' => 'waiting',
                'detail' => 'Gateway encore ouvert ('.$gatewayStatus.')',
            ];
        }
    }

    /**
     * @param  array{anomalies: list<array{code: string, message: string, meta?: array}>}  $report
     */
    private function detectWalletAnomalies(array &$report): void
    {
        $negative = Wallet::query()
            ->where('balance', '<', 0)
            ->limit(50)
            ->get(['id', 'user_id', 'balance', 'pending_balance']);

        foreach ($negative as $wallet) {
            $report['anomalies'][] = [
                'code' => 'negative_balance',
                'message' => 'Solde négatif wallet #'.$wallet->id.' user #'.$wallet->user_id,
                'meta' => [
                    'wallet_id' => $wallet->id,
                    'user_id' => $wallet->user_id,
                    'balance' => (float) $wallet->balance,
                ],
            ];
        }

        $wallets = Wallet::query()
            ->where('pending_balance', '>', 0)
            ->orderByDesc('pending_balance')
            ->limit(200)
            ->get(['id', 'user_id', 'pending_balance']);

        foreach ($wallets as $wallet) {
            $expectedPending = (float) Withdrawal::query()
                ->where('user_id', $wallet->user_id)
                ->whereIn('status', Withdrawal::reservedStatuses())
                ->sum('amount');

            $actual = round((float) $wallet->pending_balance, 2);
            $expected = round($expectedPending, 2);

            if (abs($actual - $expected) > 0.01) {
                $report['anomalies'][] = [
                    'code' => 'pending_balance_mismatch',
                    'message' => sprintf(
                        'pending_balance wallet #%d user #%d = %s, retraits réservés = %s',
                        $wallet->id,
                        $wallet->user_id,
                        number_format($actual, 2, '.', ''),
                        number_format($expected, 2, '.', '')
                    ),
                    'meta' => [
                        'wallet_id' => $wallet->id,
                        'user_id' => $wallet->user_id,
                        'pending_balance' => $actual,
                        'withdrawals_pending_sum' => $expected,
                    ],
                ];
            }
        }
    }

    /**
     * @param  array{anomalies: list<array{code: string, message: string, meta?: array}>}  $report
     */
    private function detectDoubleRefunds(array &$report, int $lookbackHours): void
    {
        $since = now()->subHours(max(1, $lookbackHours));

        $rows = Transaction::query()
            ->where('type', 'refund')
            ->where('status', 'completed')
            ->where('created_at', '>=', $since)
            ->whereNotNull('metadata->withdrawal_id')
            ->get(['id', 'user_id', 'amount', 'metadata', 'description']);

        $grouped = $rows->groupBy(function (Transaction $tx) {
            return (string) data_get($tx->metadata, 'withdrawal_id');
        });

        foreach ($grouped as $withdrawalId => $group) {
            if ($withdrawalId === '' || $group->count() < 2) {
                continue;
            }

            // Ignorer les doublons déjà marqués reversed.
            $active = $group->filter(function (Transaction $tx) {
                return ! data_get($tx->metadata, 'double_credit_reversed');
            });

            if ($active->count() < 2) {
                continue;
            }

            $report['anomalies'][] = [
                'code' => 'double_refund',
                'message' => 'Plusieurs remboursements completed pour retrait #'.$withdrawalId,
                'meta' => [
                    'withdrawal_id' => (int) $withdrawalId,
                    'transaction_ids' => $active->pluck('id')->values()->all(),
                    'amounts' => $active->pluck('amount')->values()->all(),
                ],
            ];
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function adminRecipients(): Collection
    {
        return User::query()
            ->whereHas('roles', function ($query) {
                $query->whereIn('name', ['admin', 'it_manager']);
            })
            ->get();
    }
}
