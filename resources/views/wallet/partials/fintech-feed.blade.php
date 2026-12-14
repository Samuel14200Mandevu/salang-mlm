@php
    $typeIcons = [
        'commission' => ['bg' => '#16a34a', 'letter' => 'C'],
        'deposit' => ['bg' => '#2563eb', 'letter' => 'D'],
        'withdrawal' => ['bg' => '#f59e0b', 'letter' => 'R'],
        'purchase' => ['bg' => '#7c3aed', 'letter' => 'A'],
        'refund' => ['bg' => '#0891b2', 'letter' => '↩'],
    ];
@endphp
<section class="member-fintech-panel member-fintech-feed member-fintech-animate member-fintech-animate--d4">
    <div class="member-fintech-panel__head">
        <div>
            <h2 class="member-fintech-panel__title">Historique</h2>
            <p class="member-fintech-panel__sub">Dernières opérations</p>
        </div>
        <span class="member-fintech-panel__badge">{{ $transactions->total() }} total</span>
    </div>

    @if($transactions->count() > 0)
        <ul class="member-fintech-feed__list">
            @foreach($transactions as $transaction)
                @php
                    $meta = $typeIcons[$transaction->type] ?? ['bg' => 'var(--color-primary-600)', 'letter' => strtoupper(substr($transaction->type, 0, 1))];
                    $isCredit = (float) $transaction->amount > 0;
                    $isGuichetRefund = $transaction->isGuichetFundReturn();
                    $isWithdrawalFundReturn = $transaction->isWithdrawalFundReturn();
                    $isRefundLike = $transaction->isRefundLike();
                    if ($isRefundLike) {
                        $meta = ['bg' => '#0891b2', 'letter' => '↩'];
                    }
                    if ($transaction->type === 'commission') {
                        $commissionKind = (string) data_get($transaction->metadata, 'type', '');
                        $meta = match ($commissionKind) {
                            'sponsor' => ['bg' => '#4f46e5', 'letter' => 'S'],
                            'cash_pos' => ['bg' => '#0284c7', 'letter' => 'P'],
                            default => ['bg' => '#16a34a', 'letter' => 'C'],
                        };
                    }
                    $subtitle = $isGuichetRefund
                        ? 'Retrait annulé — remis au solde'
                        : ($isWithdrawalFundReturn
                            ? 'Retrait échoué — remis au solde'
                            : ($transaction->type === 'commission'
                                ? 'Crédit système · portefeuille'
                                : ($transaction->description ? \Illuminate\Support\Str::limit($transaction->description, 42) : null)));
                    $statusHint = match ($transaction->status) {
                        'failed' => 'Échec',
                        'cancelled' => 'Annulé',
                        'pending', 'processing' => 'En attente',
                        default => null,
                    };
                @endphp
                <li class="member-wallet-history-row flex items-center gap-1.5">
                    <a
                        href="{{ route('wallet.transactions.show', $transaction->id) }}"
                        class="member-fintech-tx min-w-0 flex-1"
                        data-wallet-tx-open="{{ base64_encode(json_encode($transaction->memberDetailPayload())) }}"
                    >
                        <span class="member-fintech-tx__icon" style="background: {{ $meta['bg'] }};">{{ $meta['letter'] }}</span>
                        <div class="member-fintech-tx__body">
                            <p class="member-fintech-tx__title">
                                {{ $transaction->type_label }}
                                @if($statusHint)
                                    <span class="member-fintech-tx__status">· {{ $statusHint }}</span>
                                @endif
                            </p>
                            <p class="member-fintech-tx__meta">
                                {{ $transaction->created_at->format('d/m/Y H:i') }}
                                @if($subtitle)
                                    · {{ $subtitle }}
                                @endif
                            </p>
                        </div>
                        <span class="member-fintech-tx__amount {{ $isCredit ? 'is-credit' : 'is-debit' }}">
                            {{ $isCredit ? '+' : '' }}${{ number_format($transaction->amount, 2) }}
                        </span>
                    </a>
                    @if($isRefundLike)
                        @include('wallet.partials.dismiss-refund-form', [
                            'transaction' => $transaction,
                            'iconOnly' => true,
                        ])
                    @elseif($transaction->type === 'deposit')
                        @include('wallet.partials.cancel-deposit-form', [
                            'deposit' => $transaction,
                            'iconOnly' => true,
                        ])
                    @elseif($transaction->type === 'withdrawal')
                        @php($relatedWithdrawal = $transaction->relatedWithdrawal())
                        @if($relatedWithdrawal && $relatedWithdrawal->canBeDismissedByMember())
                            @include('withdrawal.partials.cancel-withdrawal-form', [
                                'withdrawal' => $relatedWithdrawal,
                                'iconOnly' => true,
                            ])
                        @elseif($transaction->canBeDismissedByMember())
                            @include('wallet.partials.cancel-withdrawal-tx-form', [
                                'transaction' => $transaction,
                                'iconOnly' => true,
                            ])
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
    @else
        <p class="member-fintech-feed__empty">Aucune transaction pour le moment.</p>
    @endif

    @if($transactions->hasPages())
        <div class="member-wallet-feed-pagination">
            <x-salang-pagination :paginator="$transactions" />
        </div>
    @endif
</section>
