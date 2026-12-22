<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\DB;

/**
 * Ledger retrait : réserver à la demande, solder uniquement après preuve de transfert.
 *
 * OPTGateway n’expose pas d’API d’envoi vers le téléphone d’un membre
 * (GET /v1/payouts = reversements marchand). Le Mobile Money membre est donc
 * un transfert manuel confirmé par référence.
 */
class WithdrawalPayoutService
{
    /**
     * @return array{ok: bool, message: string, withdrawal?: Withdrawal}
     */
    public function markProcessing(Withdrawal $withdrawal, int $actorId): array
    {
        return DB::transaction(function () use ($withdrawal, $actorId) {
            $locked = Withdrawal::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();

            if ($locked->method === 'guichet') {
                return ['ok' => false, 'message' => 'Retrait guichet : le caissier remet les espèces au comptoir.'];
            }

            if ($locked->status !== 'pending') {
                return ['ok' => false, 'message' => 'Seul un retrait en attente peut passer en traitement.'];
            }

            $meta = is_array($locked->metadata) ? $locked->metadata : [];
            $meta['processing_by'] = $actorId;
            $meta['processing_at'] = now()->toIso8601String();
            $locked->status = 'processing';
            $locked->processed_at = now();
            $locked->metadata = $meta;
            $locked->notes = trim(($locked->notes ? $locked->notes.' | ' : '').'Pris en traitement');
            $locked->save();

            return [
                'ok' => true,
                'message' => "Retrait #{$locked->id} en traitement. Validez puis confirmez le transfert.",
                'withdrawal' => $locked,
            ];
        });
    }

    /**
     * Autorise le transfert (fonds toujours réservés, pas encore « payé »).
     *
     * @return array{ok: bool, message: string, withdrawal?: Withdrawal}
     */
    public function authorizePayout(Withdrawal $withdrawal, int $actorId, bool $isSecondApproval, ?string $notes = null): array
    {
        return DB::transaction(function () use ($withdrawal, $actorId, $isSecondApproval, $notes) {
            $locked = Withdrawal::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();

            if ($locked->method === 'guichet') {
                return ['ok' => false, 'message' => 'Retrait guichet : le caissier remet les espèces au comptoir.'];
            }

            if ($locked->method !== 'mobile_money') {
                return ['ok' => false, 'message' => 'Cette méthode de retrait n’est pas payable ici.'];
            }

            if (! in_array($locked->status, ['pending', 'processing', 'approved'], true)) {
                return ['ok' => false, 'message' => 'Ce retrait ne peut pas être autorisé.'];
            }

            if ($locked->awaitsTransferConfirmation()) {
                return ['ok' => false, 'message' => 'Transfert déjà autorisé. Confirmez avec la référence d’envoi.'];
            }

            $wallet = Wallet::query()->whereKey($locked->wallet_id)->lockForUpdate()->first();
            if (! $wallet) {
                return ['ok' => false, 'message' => 'Portefeuille non trouvé.'];
            }

            if ((float) $wallet->pending_balance < (float) $locked->amount) {
                return ['ok' => false, 'message' => 'Montant en attente insuffisant pour ce retrait.'];
            }

            $meta = is_array($locked->metadata) ? $locked->metadata : [];
            if ($isSecondApproval) {
                $meta['second_approver_id'] = $actorId;
                $meta['second_approved_at'] = now()->toIso8601String();
            } else {
                $meta['authorized_by'] = $actorId;
                $meta['authorized_at'] = now()->toIso8601String();
            }
            $meta['payout_authorized'] = true;
            $meta['payout_mode'] = 'manual_mobile_money';

            $locked->status = 'processing';
            $locked->processed_at = now();
            $locked->metadata = $meta;
            $locked->notes = $notes
                ?? ($isSecondApproval
                    ? 'Transfert autorisé après 2ᵉ validation — confirmer la référence d’envoi'
                    : 'Transfert autorisé — confirmer la référence d’envoi Mobile Money');
            $locked->save();

            return [
                'ok' => true,
                'message' => "Retrait #{$locked->id} autorisé. Envoyez les fonds puis confirmez avec la référence du transfert.",
                'withdrawal' => $locked,
            ];
        });
    }

    /**
     * Solde le ledger après confirmation du transfert Mobile Money.
     *
     * @return array{ok: bool, message: string, withdrawal?: Withdrawal}
     */
    public function confirmTransfer(Withdrawal $withdrawal, int $actorId, string $transferReference, ?string $notes = null): array
    {
        $transferReference = trim($transferReference);
        if ($transferReference === '') {
            return ['ok' => false, 'message' => 'La référence du transfert est obligatoire.'];
        }

        return DB::transaction(function () use ($withdrawal, $actorId, $transferReference, $notes) {
            $locked = Withdrawal::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'completed') {
                return ['ok' => true, 'message' => "Retrait #{$locked->id} déjà confirmé.", 'withdrawal' => $locked];
            }

            if (! $locked->awaitsTransferConfirmation()) {
                return ['ok' => false, 'message' => 'Ce retrait n’attend pas de confirmation de transfert.'];
            }

            $duplicate = Withdrawal::query()
                ->where('id', '!=', $locked->id)
                ->where('status', 'completed')
                ->where(function ($q) use ($transferReference) {
                    $q->where('receipt_number', $transferReference)
                        ->orWhere('metadata->transfer_reference', $transferReference);
                })
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                return ['ok' => false, 'message' => 'Cette référence de transfert a déjà été utilisée.'];
            }

            $wallet = Wallet::query()->whereKey($locked->wallet_id)->lockForUpdate()->first();
            if (! $wallet) {
                return ['ok' => false, 'message' => 'Portefeuille non trouvé.'];
            }

            if ((float) $wallet->pending_balance < (float) $locked->amount) {
                return ['ok' => false, 'message' => 'Montant en attente insuffisant pour ce retrait.'];
            }

            $balanceBefore = $wallet->balance;
            $wallet->pending_balance = max(0, (float) $wallet->pending_balance - (float) $locked->amount);
            $wallet->total_withdrawn = (float) $wallet->total_withdrawn + (float) $locked->amount;
            $wallet->save();

            $pendingTx = $this->findPendingWithdrawalLedger($locked);
            $metaTx = $pendingTx && is_array($pendingTx->metadata) ? $pendingTx->metadata : [];
            $metaTx['withdrawal_id'] = $locked->id;
            $metaTx['admin_id'] = $actorId;
            $metaTx['transfer_reference'] = $transferReference;

            if ($pendingTx) {
                $pendingTx->status = 'completed';
                $pendingTx->fee = $locked->fee;
                $pendingTx->net_amount = -1 * (float) $locked->net_amount;
                $pendingTx->balance_before = $balanceBefore;
                $pendingTx->balance_after = $wallet->balance;
                $pendingTx->reference = $pendingTx->reference ?: $transferReference;
                $pendingTx->description = 'Retrait Mobile Money confirmé #'.$locked->id;
                $pendingTx->metadata = $metaTx;
                $pendingTx->completed_at = now();
                $pendingTx->save();
            } else {
                Transaction::create([
                    'user_id' => $locked->user_id,
                    'wallet_id' => $wallet->id,
                    'type' => 'withdrawal',
                    'amount' => -$locked->amount,
                    'fee' => $locked->fee,
                    'net_amount' => -$locked->net_amount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $wallet->balance,
                    'status' => 'completed',
                    'reference' => $transferReference,
                    'provider' => 'optgateway',
                    'description' => 'Retrait Mobile Money confirmé #'.$locked->id,
                    'metadata' => $metaTx,
                    'completed_at' => now(),
                ]);
            }

            $wMeta = is_array($locked->metadata) ? $locked->metadata : [];
            $wMeta['transfer_reference'] = $transferReference;
            $wMeta['confirmed_by'] = $actorId;
            $wMeta['confirmed_at'] = now()->toIso8601String();

            $locked->status = 'completed';
            $locked->processed_at = $locked->processed_at ?? now();
            $locked->completed_at = now();
            $locked->receipt_number = $locked->receipt_number ?: $transferReference;
            $locked->metadata = $wMeta;
            $locked->notes = $notes
                ?? trim(($locked->notes ? $locked->notes.' | ' : '').'Transfert confirmé · réf. '.$transferReference);
            $locked->save();

            return [
                'ok' => true,
                'message' => "Retrait #{$locked->id} payé. Référence {$transferReference}.",
                'withdrawal' => $locked,
            ];
        });
    }

    public function findPendingWithdrawalLedger(Withdrawal $withdrawal): ?Transaction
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
