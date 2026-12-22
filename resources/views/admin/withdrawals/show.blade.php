{{-- resources/views/admin/withdrawals/show.blade.php — détail type Binance --}}
@extends('admin.layouts.app')

@section('content')
@php
    $owner = $withdrawal->user;
    $ownerName = $owner?->name ?? 'Utilisateur';
    $memberCode = $owner?->sponsor_id;
    $statusKey = (string) $withdrawal->status;
    $statusLabels = [
        'pending' => 'En attente',
        'processing' => $withdrawal->awaitsTransferConfirmation() ? 'Transfert à confirmer' : 'En traitement',
        'approved' => '2ᵉ validation',
        'completed' => 'Terminé',
        'failed' => 'Échoué',
        'rejected' => 'Refusé',
        'cancelled' => 'Annulé',
    ];
    $statusLabel = $statusLabels[$statusKey] ?? ucfirst($statusKey);
    $statusClass = match ($statusKey) {
        'completed' => 'is-active',
        'pending', 'processing', 'approved' => 'is-pending',
        default => 'is-blocked',
    };
    $canAct = in_array($statusKey, ['pending', 'processing', 'approved'], true);
    $methodLabel = ucfirst((string) ($withdrawal->method ?? 'N/A'));
    $methodLabels = [
        'guichet' => 'Guichet',
        'crypto' => 'Crypto',
        'mobile_money' => 'Mobile Money',
        'bank' => 'Banque',
    ];
    if (isset($methodLabels[$withdrawal->method])) {
        $methodLabel = $methodLabels[$withdrawal->method];
    }
@endphp

<div class="admin-wd-detail admin-mobile-no-auto-greeting space-y-4 sm:space-y-5">

    <header class="admin-wallet-show-banner animate-fadeInUp">
        <a href="{{ route('admin.withdrawals') }}" class="admin-wallet-show-banner__back" title="Retour" aria-label="Retour">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
            </svg>
        </a>
        <div class="admin-wallet-show-banner__text">
            <p class="admin-wallet-show-banner__name">{{ $ownerName }}</p>
            <p class="admin-wallet-show-banner__sub">
                @if($memberCode)
                    <span class="admin-wallet-banner-code">{{ $memberCode }}</span>
                @endif
                @if($owner?->email)
                    {{ $memberCode ? '· ' : '' }}{{ $owner->email }}
                @endif
            </p>
        </div>
        <span class="admin-wallet-banner-status {{ $statusClass }}">
            {{ $statusLabel }}
        </span>
    </header>

    @if(session('success'))
        <div class="p-3 salang-flash-success border rounded-lg text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="p-3 salang-flash-error border rounded-lg text-sm">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="p-3 salang-flash-error border rounded-lg text-sm">{{ $errors->first() }}</div>
    @endif

    <section class="admin-wallet-hero animate-fadeInUp">
        <div class="admin-wallet-hero__head">
            <p class="admin-wallet-hero__label">Montant demandé</p>
            @if($canAct)
                <div class="admin-wallet-detail__tools">
                    @if($statusKey === 'pending' && $withdrawal->method === 'mobile_money')
                        <form action="{{ route('admin.withdrawals.process', $withdrawal->id) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit" class="admin-wallet-detail__tool" title="Mettre en traitement" aria-label="Mettre en traitement">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </button>
                        </form>
                    @endif
                    @if($withdrawal->method === 'mobile_money' && ! $withdrawal->awaitsTransferConfirmation())
                    <form action="{{ route('admin.withdrawals.approve', $withdrawal->id) }}" method="POST" class="inline">
                        @csrf
                        <button type="submit"
                                class="admin-wallet-detail__tool is-success"
                                title="{{ $withdrawal->awaitsSecondApproval() ? 'Autoriser le transfert' : ($withdrawal->requiresDualApproval() ? '1ʳᵉ validation' : 'Autoriser le transfert') }}"
                                aria-label="{{ $withdrawal->awaitsSecondApproval() ? 'Autoriser le transfert' : ($withdrawal->requiresDualApproval() ? '1ʳᵉ validation' : 'Autoriser le transfert') }}"
                                onclick="return confirm('{{ $withdrawal->awaitsSecondApproval() ? 'Autoriser le transfert (2ᵉ validation) ? Les fonds restent réservés jusqu’à confirmation d’envoi.' : ($withdrawal->requiresDualApproval() ? 'Enregistrer la 1ʳᵉ validation ?' : 'Autoriser le transfert Mobile Money ? Les fonds restent réservés jusqu’à confirmation d’envoi.') }}')">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                            </svg>
                        </button>
                    </form>
                    @endif
                    @if(! $withdrawal->awaitsTransferConfirmation())
                    <button type="button"
                            class="admin-wallet-detail__tool is-danger"
                            title="Rejeter"
                            aria-label="Rejeter"
                            onclick="showRejectModal({{ Js::from((string) $withdrawal->id) }})">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                    @endif
                    @if($owner)
                        <a href="{{ route('admin.users.show', $owner->id) }}" class="admin-wallet-detail__tool" title="Profil" aria-label="Profil">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                            </svg>
                        </a>
                    @endif
                </div>
            @elseif($owner)
                <div class="admin-wallet-detail__tools">
                    <a href="{{ route('admin.users.show', $owner->id) }}" class="admin-wallet-detail__tool" title="Profil" aria-label="Profil">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                        </svg>
                    </a>
                </div>
            @endif
        </div>
        <p class="admin-wallet-hero__balance tabular-nums">${{ number_format((float) $withdrawal->amount, 2) }}</p>
        <div class="admin-wallet-hero__row">
            <div>
                <span class="admin-wallet-hero__meta-label">Net</span>
                <span class="admin-wallet-hero__meta-value tabular-nums">${{ number_format((float) $withdrawal->net_amount, 2) }}</span>
            </div>
            <div>
                <span class="admin-wallet-hero__meta-label">Frais</span>
                <span class="admin-wallet-hero__meta-value is-pending tabular-nums">${{ number_format((float) $withdrawal->fee, 2) }}</span>
            </div>
            <div>
                <span class="admin-wallet-hero__meta-label">Méthode</span>
                <span class="admin-wallet-hero__meta-value">{{ $methodLabel }}</span>
            </div>
        </div>
    </section>

    @if($withdrawal->method === 'guichet' && $canAct)
        <div class="admin-wd-notice animate-fadeInUp">
            Retrait guichet : la remise d’espèces se fait au comptoir caissier. Ne marquez pas ce retrait comme payé ici.
        </div>
    @endif

    @if($canAct && ($withdrawal->awaitsSecondApproval() || $withdrawal->requiresDualApproval()))
        <div class="admin-wd-notice animate-fadeInUp">
            @if($withdrawal->awaitsSecondApproval())
                1ʳᵉ validation faite
                @if($withdrawal->firstApproverId())
                    (admin #{{ $withdrawal->firstApproverId() }})
                @endif
                — un <strong>autre</strong> admin doit autoriser le transfert
                (≥ ${{ number_format(\App\Models\Withdrawal::dualApprovalThreshold(), 0) }}).
            @else
                Montant ≥ seuil double validation (${{ number_format(\App\Models\Withdrawal::dualApprovalThreshold(), 0) }}) :
                la 1ʳᵉ action enregistre une validation, le transfert attend un 2ᵉ admin.
            @endif
        </div>
    @endif

    @if($withdrawal->awaitsTransferConfirmation())
        <div class="admin-wd-notice animate-fadeInUp">
            Transfert autorisé. Envoyez
            <strong>${{ number_format((float) $withdrawal->net_amount, 2) }}</strong>
            vers {{ $withdrawal->phone_number ?: 'le numéro indiqué' }}
            ({{ \App\Support\OptGatewayChannels::label((string) ($withdrawal->payment_address ?? 'mobile_money')) }}),
            puis confirmez avec la référence d’envoi. OPTGateway n’envoie pas les fonds au membre automatiquement.
        </div>
        <form action="{{ route('admin.withdrawals.confirm', $withdrawal->id) }}" method="POST" class="admin-wallet-feed animate-fadeInUp p-4 space-y-3" onsubmit="const btn=this.querySelector('button[type=submit]'); if(btn){btn.disabled=true;}">
            @csrf
            <label class="admin-wallet-field">
                <span>Référence du transfert Mobile Money *</span>
                <input type="text" name="transfer_reference" value="{{ old('transfer_reference') }}" required minlength="3" maxlength="80" class="input" placeholder="Réf. opérateur / SMS / reçu">
            </label>
            <label class="admin-wallet-field">
                <span>Note (optionnel)</span>
                <input type="text" name="notes" value="{{ old('notes') }}" maxlength="500" class="input">
            </label>
            <button type="submit" class="btn btn-primary btn-sm" onclick="return confirm('Confirmer que les fonds ont bien été envoyés ?')">
                Confirmer le transfert
            </button>
        </form>
    @endif

    <div class="admin-wallet-metrics animate-fadeInUp">
        <div class="admin-wallet-metric">
            <span class="admin-wallet-metric__label">Créé</span>
            <span class="admin-wallet-metric__value">{{ $withdrawal->created_at->format('d/m/Y H:i') }}</span>
        </div>
        <div class="admin-wallet-metric">
            <span class="admin-wallet-metric__label">Traité</span>
            <span class="admin-wallet-metric__value">
                {{ $withdrawal->processed_at?->format('d/m/Y H:i') ?? '—' }}
            </span>
        </div>
        <div class="admin-wallet-metric">
            <span class="admin-wallet-metric__label">Terminé</span>
            <span class="admin-wallet-metric__value">
                {{ $withdrawal->completed_at?->format('d/m/Y H:i') ?? '—' }}
            </span>
        </div>
        <div class="admin-wallet-metric">
            <span class="admin-wallet-metric__label">Reçu</span>
            <span class="admin-wallet-metric__value">
                {{ $withdrawal->receipt_number ?: '—' }}
            </span>
        </div>
    </div>

    @php
        $paymentFacts = $withdrawal->adminPaymentFacts();
        $hasPaymentCoords = filled($withdrawal->payment_address)
            || filled($withdrawal->phone_number)
            || filled($withdrawal->bank_details);
    @endphp
    <section class="admin-wallet-feed animate-fadeInUp">
        <div class="admin-wallet-feed__head">
            <div>
                <h2 class="admin-wallet-feed__title">Paiement</h2>
                <p class="admin-wallet-feed__sub">Coordonnées et historique</p>
            </div>
        </div>
        <dl class="admin-wd-details">
            <div class="admin-wd-details__row">
                <dt>Méthode</dt>
                <dd>{{ $methodLabel }}</dd>
            </div>
            @if($withdrawal->payment_address)
                <div class="admin-wd-details__row">
                    <dt>{{ $withdrawal->method === 'mobile_money' ? 'Opérateur' : 'Adresse' }}</dt>
                    <dd class="{{ $withdrawal->method === 'mobile_money' ? '' : 'font-mono text-xs break-all' }}">
                        {{ $withdrawal->method === 'mobile_money'
                            ? \App\Support\OptGatewayChannels::label((string) $withdrawal->payment_address)
                            : $withdrawal->payment_address }}
                    </dd>
                </div>
            @endif
            @if($withdrawal->phone_number)
                <div class="admin-wd-details__row">
                    <dt>Téléphone</dt>
                    <dd>{{ $withdrawal->phone_number }}</dd>
                </div>
            @endif
            @if($withdrawal->bank_details)
                <div class="admin-wd-details__row">
                    <dt>Banque</dt>
                    <dd class="whitespace-pre-line">{{ $withdrawal->bank_details }}</dd>
                </div>
            @endif
            @foreach($paymentFacts as $fact)
                <div class="admin-wd-details__row {{ $fact['label'] === 'Événement' ? 'is-event' : '' }}">
                    <dt>{{ $fact['label'] }}</dt>
                    <dd>{{ $fact['value'] }}</dd>
                </div>
            @endforeach
            @if(! $hasPaymentCoords && $paymentFacts === [])
                <p class="admin-wallet-feed__empty">Aucun détail de paiement renseigné.</p>
            @endif
        </dl>
    </section>

    @if(isset($userWithdrawals) && $userWithdrawals->isNotEmpty())
        <section class="admin-wallet-feed animate-fadeInUp">
            <div class="admin-wallet-feed__head">
                <div>
                    <h2 class="admin-wallet-feed__title">Autres retraits</h2>
                    <p class="admin-wallet-feed__sub">Même membre</p>
                </div>
                <span class="admin-wallet-feed__badge">{{ $userWithdrawals->count() }}</span>
            </div>
            <ul class="admin-wallet-feed__list">
                @foreach($userWithdrawals as $other)
                    @php
                        $otherPayload = $other->memberDetailPayload();
                        $otherMethod = $other->method_label;
                        $otherStatus = $statusLabels[$other->status] ?? ucfirst((string) $other->status);
                        $otherPayload['title'] = 'Retrait '.$otherMethod;
                        $otherPayload['subtitle'] = $otherStatus.' · '.$other->created_at->format('d/m/Y H:i');
                        $otherPayload['detailsTitle'] = 'Détails du retrait';
                        $otherPayload['typeLabel'] = 'Méthode';
                        $otherPayload['actionHref'] = route('admin.withdrawals.show', $other->id);
                        $otherPayload['actionLabel'] = 'Gérer ce retrait';
                    @endphp
                    <li>
                        <button
                            type="button"
                            class="admin-wallet-tx"
                            data-wallet-tx-open="{{ base64_encode(json_encode($otherPayload, JSON_UNESCAPED_UNICODE)) }}"
                        >
                            <span class="admin-wallet-tx__icon" style="background: #f59e0b;">R</span>
                            <div class="admin-wallet-tx__body">
                                <p class="admin-wallet-tx__title">
                                    {{ $otherMethod }}
                                    <span class="admin-wallet-tx__status">· {{ $otherStatus }}</span>
                                </p>
                                <p class="admin-wallet-tx__meta">
                                    {{ $other->created_at->format('d/m/Y H:i') }}
                                </p>
                            </div>
                            <span class="admin-wallet-tx__amount is-debit tabular-nums">
                                ${{ number_format((float) $other->amount, 2) }}
                            </span>
                        </button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @include('wallet.partials.transaction-detail-sheet')
</div>

<div id="rejectModal" class="admin-wallet-modal" hidden aria-hidden="true">
    <div class="admin-wallet-modal__backdrop" data-wd-reject-close></div>
    <div class="admin-wallet-modal__panel" role="dialog" aria-modal="true" aria-labelledby="wdRejectTitle">
        <div class="admin-wallet-modal__head">
            <h3 id="wdRejectTitle">Rejeter le retrait</h3>
            <button type="button" class="admin-wallet-modal__close" data-wd-reject-close aria-label="Fermer">×</button>
        </div>
        <form id="rejectForm" method="POST" class="admin-wallet-modal__form">
            @csrf
            <label class="admin-wallet-field">
                <span>Motif du rejet *</span>
                <textarea name="reason" rows="3" required class="input" placeholder="Raison du rejet…"></textarea>
            </label>
            <div class="admin-wallet-modal__actions">
                <button type="button" class="btn btn-outline btn-sm" data-wd-reject-close>Annuler</button>
                <button type="submit" class="btn btn-danger btn-sm">Rejeter</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const modal = document.getElementById('rejectModal');
    const form = document.getElementById('rejectForm');
    if (!modal || !form) return;

    function openRejectModal(withdrawalId) {
        form.action = '{{ route("admin.withdrawals.reject", ["id" => ":id"]) }}'.replace(':id', withdrawalId);
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }

    function closeRejectModal() {
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    window.showRejectModal = openRejectModal;
    window.closeRejectModal = closeRejectModal;

    modal.querySelectorAll('[data-wd-reject-close]').forEach(function (el) {
        el.addEventListener('click', closeRejectModal);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) closeRejectModal();
    });
})();
</script>
@endpush
@endsection
