{{-- resources/views/admin/wallets/show.blade.php — détail type Binance --}}
@extends('admin.layouts.app')

@section('content')
@php
    $owner = $wallet->user;
    $ownerName = $owner?->name ?? 'Utilisateur';
    $memberCode = $owner?->sponsor_id;
    $isActive = (bool) $wallet->is_active;
    $typeIcons = [
        'commission' => ['bg' => '#16a34a', 'letter' => 'C'],
        'deposit' => ['bg' => '#2563eb', 'letter' => 'D'],
        'withdrawal' => ['bg' => '#f59e0b', 'letter' => 'R'],
        'purchase' => ['bg' => '#7c3aed', 'letter' => 'A'],
        'refund' => ['bg' => '#0891b2', 'letter' => '↩'],
        'adjustment' => ['bg' => '#64748b', 'letter' => '±'],
    ];
@endphp

<div class="admin-wallet-detail space-y-4 sm:space-y-5" x-data="{ adjustOpen: false }">

    <div class="admin-wallet-detail__top animate-fadeInUp">
        <div class="admin-wallet-detail__identity">
            <a href="{{ route('admin.wallets') }}" class="admin-wallet-detail__back" title="Retour" aria-label="Retour">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                </svg>
            </a>
            <div class="min-w-0">
                <h1 class="admin-wallet-detail__title">{{ $ownerName }}</h1>
                <p class="admin-wallet-detail__sub">
                    @if($memberCode)
                        <span class="admin-wallet-detail__code">{{ $memberCode }}</span>
                    @endif
                    <span>{{ $owner?->email }}</span>
                </p>
            </div>
        </div>
        <span class="admin-wallet-detail__status {{ $isActive ? 'is-active' : 'is-blocked' }}">
            {{ $isActive ? 'Actif' : 'Bloqué' }}
        </span>
    </div>

    @if(session('success'))
        <div class="p-3 salang-flash-success border rounded-lg text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="p-3 salang-flash-error border rounded-lg text-sm">{{ session('error') }}</div>
    @endif

    {{-- Hero solde --}}
    <section class="admin-wallet-hero animate-fadeInUp">
        <p class="admin-wallet-hero__label">Solde disponible</p>
        <p class="admin-wallet-hero__balance tabular-nums">${{ number_format((float) $wallet->balance, 2) }}</p>
        <div class="admin-wallet-hero__row">
            <div>
                <span class="admin-wallet-hero__meta-label">En attente</span>
                <span class="admin-wallet-hero__meta-value is-pending tabular-nums">${{ number_format((float) $wallet->pending_balance, 2) }}</span>
            </div>
            <div>
                <span class="admin-wallet-hero__meta-label">Devise</span>
                <span class="admin-wallet-hero__meta-value">{{ $wallet->currency ?? 'USD' }}</span>
            </div>
        </div>
    </section>

    {{-- Actions rapides --}}
    <nav class="admin-wallet-actions animate-fadeInUp" aria-label="Actions portefeuille">
        <button type="button" class="admin-wallet-actions__item" @click="adjustOpen = true">
            <span class="admin-wallet-actions__icon" style="background:#2563eb;">±</span>
            <span>Ajuster</span>
        </button>
        <a href="{{ route('admin.wallets.toggle-status', $wallet->id) }}"
           class="admin-wallet-actions__item"
           onclick="return confirm('{{ $isActive ? 'Bloquer ce portefeuille ?' : 'Débloquer ce portefeuille ?' }}')">
            <span class="admin-wallet-actions__icon" style="background:{{ $isActive ? '#b91c1c' : '#1c7e4a' }};">
                {{ $isActive ? '✕' : '✓' }}
            </span>
            <span>{{ $isActive ? 'Bloquer' : 'Débloquer' }}</span>
        </a>
        @if($owner)
            <a href="{{ route('admin.users.show', $owner->id) }}" class="admin-wallet-actions__item">
                <span class="admin-wallet-actions__icon" style="background:#0f766e;">U</span>
                <span>Profil</span>
            </a>
        @endif
    </nav>

    {{-- Métriques --}}
    <div class="admin-wallet-metrics animate-fadeInUp">
        <div class="admin-wallet-metric">
            <span class="admin-wallet-metric__label">Déposé</span>
            <span class="admin-wallet-metric__value is-up tabular-nums">${{ number_format((float) ($stats['total_deposited'] ?? 0), 2) }}</span>
        </div>
        <div class="admin-wallet-metric">
            <span class="admin-wallet-metric__label">Retiré</span>
            <span class="admin-wallet-metric__value tabular-nums">${{ number_format((float) ($stats['total_withdrawn'] ?? 0), 2) }}</span>
        </div>
        <div class="admin-wallet-metric">
            <span class="admin-wallet-metric__label">Commissions</span>
            <span class="admin-wallet-metric__value is-up tabular-nums">${{ number_format((float) ($stats['total_commission'] ?? 0), 2) }}</span>
        </div>
        <div class="admin-wallet-metric">
            <span class="admin-wallet-metric__label">Ajustements</span>
            <span class="admin-wallet-metric__value tabular-nums">${{ number_format((float) ($stats['total_adjustment'] ?? 0), 2) }}</span>
        </div>
    </div>

    {{-- Historique feed --}}
    <section class="admin-wallet-feed animate-fadeInUp">
        <div class="admin-wallet-feed__head">
            <div>
                <h2 class="admin-wallet-feed__title">Historique</h2>
                <p class="admin-wallet-feed__sub">Opérations du portefeuille</p>
            </div>
            <span class="admin-wallet-feed__badge">{{ $stats['transaction_count'] ?? $transactions->total() }}</span>
        </div>

        @if($transactions->count() > 0)
            <ul class="admin-wallet-feed__list">
                @foreach($transactions as $transaction)
                    @php
                        $meta = $typeIcons[$transaction->type] ?? ['bg' => 'var(--primary-navy)', 'letter' => strtoupper(substr((string) $transaction->type, 0, 1))];
                        $amount = (float) $transaction->amount;
                        $isCredit = $amount > 0;
                        $statusHint = match ($transaction->status) {
                            'failed' => 'Échec',
                            'cancelled' => 'Annulé',
                            'pending', 'processing' => 'En attente',
                            default => null,
                        };
                    @endphp
                    <li class="admin-wallet-tx">
                        <span class="admin-wallet-tx__icon" style="background: {{ $meta['bg'] }};">{{ $meta['letter'] }}</span>
                        <div class="admin-wallet-tx__body">
                            <p class="admin-wallet-tx__title">
                                {{ $transaction->type_label }}
                                @if($statusHint)
                                    <span class="admin-wallet-tx__status">· {{ $statusHint }}</span>
                                @endif
                            </p>
                            <p class="admin-wallet-tx__meta">
                                {{ $transaction->created_at->format('d/m/Y H:i') }}
                                @if($transaction->description)
                                    · {{ \Illuminate\Support\Str::limit($transaction->description, 40) }}
                                @endif
                            </p>
                        </div>
                        <span class="admin-wallet-tx__amount {{ $isCredit ? 'is-credit' : 'is-debit' }} tabular-nums">
                            {{ $isCredit ? '+' : '' }}${{ number_format($amount, 2) }}
                        </span>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="admin-wallet-feed__empty">Aucune transaction pour le moment.</p>
        @endif

        @if($transactions instanceof \Illuminate\Pagination\LengthAwarePaginator && $transactions->hasPages())
            <div class="mt-3">
                <x-salang-pagination :paginator="$transactions" />
            </div>
        @endif
    </section>

    {{-- Modal ajustement --}}
    <div
        x-show="adjustOpen"
        x-cloak
        class="admin-wallet-modal"
        @keydown.escape.window="adjustOpen = false"
    >
        <div class="admin-wallet-modal__backdrop" @click="adjustOpen = false"></div>
        <div class="admin-wallet-modal__panel" role="dialog" aria-modal="true" aria-labelledby="walletAdjustTitle">
            <div class="admin-wallet-modal__head">
                <h3 id="walletAdjustTitle">Ajuster le solde</h3>
                <button type="button" class="admin-wallet-modal__close" @click="adjustOpen = false" aria-label="Fermer">×</button>
            </div>
            <form method="POST" action="{{ route('admin.wallets.adjust', $wallet->id) }}" class="admin-wallet-modal__form">
                @csrf
                <label class="admin-wallet-field">
                    <span>Type</span>
                    <select name="type" required class="input">
                        <option value="credit">Crédit (+)</option>
                        <option value="debit">Débit (−)</option>
                    </select>
                </label>
                <label class="admin-wallet-field">
                    <span>Montant (USD)</span>
                    <input type="number" name="amount" step="0.01" min="0.01" required class="input" placeholder="0.00">
                </label>
                <label class="admin-wallet-field">
                    <span>Motif</span>
                    <textarea name="reason" rows="3" required minlength="5" maxlength="500" class="input" placeholder="Raison de l’ajustement…"></textarea>
                </label>
                <div class="admin-wallet-modal__actions">
                    <button type="button" class="btn btn-outline btn-sm" @click="adjustOpen = false">Annuler</button>
                    <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
