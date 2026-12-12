<?php

namespace App\Services;

use App\Models\MemberTrashItem;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Database\Eloquent\Model;

class MemberTrashService
{
    /**
     * Enregistre une suppression / masquage effectué par un membre (visible admin uniquement).
     *
     * @param  array{
     *     action: string,
     *     status_before?: string|null,
     *     status_after?: string|null,
     *     summary?: string|null,
     *     metadata?: array<string, mixed>
     * }  $context
     */
    public function recordDepositDismiss(User $member, Transaction $transaction, array $context): MemberTrashItem
    {
        $meta = is_array($transaction->metadata) ? $transaction->metadata : [];

        return $this->store(
            member: $member,
            source: $transaction,
            itemType: 'deposit',
            action: (string) $context['action'],
            amount: abs((float) $transaction->amount),
            reference: $transaction->reference,
            method: $transaction->provider ?: data_get($meta, 'payment_method'),
            provider: data_get($meta, 'channel') ?: data_get($meta, 'provider') ?: $transaction->provider,
            statusBefore: $context['status_before'] ?? null,
            statusAfter: $context['status_after'] ?? $transaction->status,
            title: 'Dépôt '.$transaction->reference,
            summary: $context['summary'] ?? $transaction->description,
            snapshot: $transaction->toArray(),
            metadata: array_merge($meta, $context['metadata'] ?? []),
        );
    }

    /**
     * @param  array{
     *     action: string,
     *     status_before?: string|null,
     *     status_after?: string|null,
     *     summary?: string|null,
     *     metadata?: array<string, mixed>
     * }  $context
     */
    public function recordWithdrawalDismiss(User $member, Withdrawal $withdrawal, array $context): MemberTrashItem
    {
        $meta = is_array($withdrawal->metadata) ? $withdrawal->metadata : [];

        return $this->store(
            member: $member,
            source: $withdrawal,
            itemType: 'withdrawal',
            action: (string) $context['action'],
            amount: abs((float) $withdrawal->amount),
            reference: $withdrawal->receipt_number
                ?: ('#WD-'.str_pad((string) $withdrawal->id, 6, '0', STR_PAD_LEFT)),
            method: $withdrawal->method,
            provider: data_get($meta, 'provider') ?: $withdrawal->payment_address,
            statusBefore: $context['status_before'] ?? null,
            statusAfter: $context['status_after'] ?? $withdrawal->status,
            title: 'Retrait #'.$withdrawal->id,
            summary: $context['summary'] ?? $withdrawal->notes,
            snapshot: $withdrawal->toArray(),
            metadata: array_merge($meta, $context['metadata'] ?? []),
        );
    }

    /**
     * Retrait ledger portefeuille sans ligne Withdrawal liée (orphelin).
     *
     * @param  array{
     *     action: string,
     *     status_before?: string|null,
     *     status_after?: string|null,
     *     summary?: string|null,
     *     metadata?: array<string, mixed>
     * }  $context
     */
    public function recordWithdrawalLedgerDismiss(User $member, Transaction $transaction, array $context): MemberTrashItem
    {
        $meta = is_array($transaction->metadata) ? $transaction->metadata : [];

        return $this->store(
            member: $member,
            source: $transaction,
            itemType: 'withdrawal',
            action: (string) $context['action'],
            amount: abs((float) $transaction->amount),
            reference: $transaction->reference
                ?: ('#TX-'.str_pad((string) $transaction->id, 6, '0', STR_PAD_LEFT)),
            method: $transaction->provider ?: data_get($meta, 'provider'),
            provider: data_get($meta, 'provider') ?: $transaction->provider,
            statusBefore: $context['status_before'] ?? null,
            statusAfter: $context['status_after'] ?? $transaction->status,
            title: 'Retrait ledger #'.$transaction->id,
            summary: $context['summary'] ?? $transaction->description,
            snapshot: $transaction->toArray(),
            metadata: array_merge($meta, $context['metadata'] ?? []),
        );
    }

    /**
     * @param  array{
     *     action: string,
     *     status_before?: string|null,
     *     status_after?: string|null,
     *     summary?: string|null,
     *     metadata?: array<string, mixed>
     * }  $context
     */
    public function recordRefundDismiss(User $member, Transaction $transaction, array $context): MemberTrashItem
    {
        $meta = is_array($transaction->metadata) ? $transaction->metadata : [];
        $label = $transaction->type_label;

        return $this->store(
            member: $member,
            source: $transaction,
            itemType: 'refund',
            action: (string) $context['action'],
            amount: abs((float) $transaction->amount),
            reference: $transaction->reference
                ?: ('#TX-'.str_pad((string) $transaction->id, 6, '0', STR_PAD_LEFT)),
            method: $transaction->provider ?: data_get($meta, 'provider'),
            provider: data_get($meta, 'provider') ?: $transaction->provider,
            statusBefore: $context['status_before'] ?? null,
            statusAfter: $context['status_after'] ?? $transaction->status,
            title: $label.' #'.$transaction->id,
            summary: $context['summary'] ?? $transaction->description,
            snapshot: $transaction->toArray(),
            metadata: array_merge($meta, $context['metadata'] ?? []),
        );
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $metadata
     */
    private function store(
        User $member,
        Model $source,
        string $itemType,
        string $action,
        float $amount,
        ?string $reference,
        ?string $method,
        ?string $provider,
        ?string $statusBefore,
        ?string $statusAfter,
        ?string $title,
        ?string $summary,
        array $snapshot,
        array $metadata,
    ): MemberTrashItem {
        return MemberTrashItem::create([
            'user_id' => $member->id,
            'item_type' => $itemType,
            'action' => $action,
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            'amount' => $amount,
            'currency' => 'USD',
            'reference' => $reference,
            'method' => $method,
            'provider' => $provider,
            'status_before' => $statusBefore,
            'status_after' => $statusAfter,
            'title' => $title,
            'summary' => $summary,
            'snapshot' => $snapshot,
            'metadata' => $metadata,
            'trashed_at' => now(),
        ]);
    }
}
