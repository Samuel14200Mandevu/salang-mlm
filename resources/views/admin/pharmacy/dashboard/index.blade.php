@extends('admin.layouts.app')

@section('title', 'Pharmacie')

@push('styles')
<style>
[x-cloak] { display: none !important; }

.users-filter-menu {
    position: absolute;
    right: 0;
    top: calc(100% + 0.35rem);
    min-width: 14rem;
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 0.65rem;
    box-shadow: 0 10px 28px rgba(0, 0, 0, 0.12);
    padding: 0.65rem;
    z-index: 40;
}
.users-filter-menu label {
    display: block;
    font-size: 0.7rem;
    font-weight: 600;
    color: var(--text-tertiary);
    margin-bottom: 0.2rem;
}
.users-filter-menu .form-input { width: 100%; margin-bottom: 0.5rem; }

.stat-card {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    padding: 1rem 1.25rem;
}
.stat-card .stat-icon {
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.stat-icon-purchases { background: rgba(30, 93, 173, 0.10); color: var(--primary); }
.stat-icon-sales { background: rgba(34, 197, 94, 0.10); color: #22c55e; }
.stat-icon-margin { background: rgba(245, 158, 11, 0.12); color: #d97706; }
.stat-icon-stock { background: rgba(139, 92, 246, 0.10); color: #7c3aed; }
.stat-icon-cash { background: rgba(14, 165, 233, 0.12); color: #0284c7; }
.stat-icon-debt { background: rgba(179, 42, 42, 0.10); color: #b32a2a; }
.stat-value { font-size: 1.35rem; font-weight: 700; line-height: 1.2; }
.stat-label { font-size: 0.65rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: var(--text-tertiary); }
.stat-detail {
    font-size: 0.625rem;
    color: var(--text-tertiary);
    margin-top: 0.5rem;
    padding-top: 0.5rem;
    border-top: 1px solid var(--border-color);
}

.quick-action {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    padding: 0.875rem 1rem;
    text-align: center;
    transition: background 0.15s ease, border-color 0.15s ease;
    text-decoration: none !important;
    display: block;
}
.quick-action:hover { background: var(--bg-secondary); border-color: var(--primary); }
.quick-action .quick-icon {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 0.375rem;
    background: color-mix(in srgb, var(--primary) 10%, transparent);
    color: var(--primary);
}
.quick-action .quick-label {
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--text-primary);
}

.card {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    padding: 1.25rem;
}
.table-wrap { overflow-x: auto; }
.table { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
.table thead th {
    padding: 0.5rem 0.75rem;
    text-align: left;
    font-size: 0.688rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-secondary);
    background: var(--bg-secondary);
    border-bottom: 2px solid var(--border-color);
}
.table tbody td {
    padding: 0.5rem 0.75rem;
    border-bottom: 1px solid var(--border-light);
    color: var(--text-primary);
}
.order-status {
    display: inline-flex;
    padding: 0.2rem 0.55rem;
    border-radius: 6px;
    font-size: 0.625rem;
    font-weight: 600;
    border: 1px solid transparent;
}
.order-status-pending { background: #FEF1E6; color: #A65A0E; border-color: #FADCB8; }
.order-status-processing { background: #E8F0F8; color: #065F9C; border-color: #C8DCE8; }
.order-status-completed { background: #E6F4EC; color: #1F7B4D; border-color: #B8DFCC; }
.badge-danger { background: #FDE8E8; color: #B32A2A; }
.badge-warning { background: #FEF1E6; color: #A65A0E; }
.badge-success { background: #E6F4EC; color: #1F7B4D; }
.badge-danger, .badge-warning, .badge-success {
    display: inline-flex;
    padding: 0.2rem 0.55rem;
    border-radius: 6px;
    font-size: 0.625rem;
    font-weight: 600;
}

.alert-banner {
    border: 1px solid rgba(245, 158, 11, 0.25);
    background: rgba(245, 158, 11, 0.06);
    border-radius: 8px;
    padding: 0.75rem 1rem;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
}

.pharmacy-period {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    flex-wrap: wrap;
    padding: 0.3rem;
    border: 1px solid var(--border-color);
    border-radius: 0.65rem;
    background: var(--bg-card);
}
.pharmacy-period__field {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.2rem 0.45rem;
    border-radius: 0.45rem;
    background: var(--bg-secondary);
}
.pharmacy-period__field span {
    font-size: 0.65rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-tertiary);
}
.pharmacy-period__field input[type="date"] {
    border: 0;
    background: transparent;
    color: var(--text-primary);
    font-size: 0.8125rem;
    font-weight: 500;
    padding: 0.15rem 0;
    min-width: 8.5rem;
    outline: none;
}
.pharmacy-period__sep {
    color: var(--text-tertiary);
    font-size: 0.75rem;
    padding: 0 0.1rem;
}
.pharmacy-period__submit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: 0.45rem;
    border: 0;
    background: var(--primary);
    color: #fff;
    cursor: pointer;
}
.pharmacy-period__submit:hover { opacity: 0.92; }
</style>
@endpush

@section('content')
@php
    $periodLabel = \Carbon\Carbon::parse($from)->format('d/m/Y').' → '.\Carbon\Carbon::parse($to)->format('d/m/Y');
    $statusClass = fn (string $status) => match ($status) {
        'paid' => 'completed',
        'partial' => 'processing',
        default => 'pending',
    };
@endphp

{{-- Mobile --}}
<div class="admin-page-header page-header md:hidden animate-fadeInUp mb-3">
    <div class="admin-mobile-page-head is-mobile-banner">
        <div class="admin-title-banner__text">
            <h1 class="page-title">Pharmacie</h1>
            <p class="page-subtitle">{{ $periodLabel }}</p>
        </div>
    </div>
    @include('admin.pharmacy.partials.period-form', [
        'from' => $from,
        'to' => $to,
        'periodFormClass' => 'mt-3 w-full justify-between',
    ])
</div>

{{-- Desktop : même taille de titre que l’accueil admin + période à droite --}}
<div class="hidden md:flex items-center justify-between gap-3 animate-fadeInUp mb-4">
    <div class="admin-mobile-page-head">
        <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">Pharmacie</h1>
    </div>
    @include('admin.pharmacy.partials.period-form', [
        'from' => $from,
        'to' => $to,
    ])
</div>

@if($stockAlert > 0 || $unpaidPurchases > 0)
    <div class="alert-banner mb-4 animate-fadeInUp">
        <svg class="w-5 h-5 text-amber-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
        </svg>
        <div class="flex-1 text-sm text-[var(--text-primary)]">
            @if($stockAlert > 0)
                <a href="{{ route('admin.products.stock-overview') }}" class="font-semibold text-[var(--primary)] hover:underline">{{ $stockAlert }} alerte(s) stock</a>
                <span class="text-[var(--text-secondary)]">({{ $outOfStock }} rupture · {{ $belowMin }} sous min. · {{ $expired ?? 0 }} périmé(s) · {{ $expiring }} &lt;90j)</span>
            @endif
            @if($stockAlert > 0 && $unpaidPurchases > 0) <span class="mx-1">·</span> @endif
            @if($unpaidPurchases > 0)
                <a href="{{ route('admin.pharmacy.purchases.index', ['status' => 'unpaid']) }}" class="font-semibold text-[var(--primary)] hover:underline">{{ $unpaidPurchases }} achat(s) à régler</a>
                <span class="text-[var(--text-secondary)]">({{ number_format($debtTotal, 2) }} $)</span>
            @endif
        </div>
    </div>
@endif

{{-- KPIs --}}
<div class="grid grid-cols-2 lg:grid-cols-3 gap-3 mb-4 animate-fadeInUp">
    <div class="stat-card">
        <div class="flex items-start justify-between gap-2">
            <div>
                <p class="stat-label">Achats période</p>
                <p class="stat-value text-[var(--primary-navy)]">{{ number_format($purchasesTotal, 2) }} $</p>
            </div>
            <div class="stat-icon stat-icon-purchases">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.3 2.7A1 1 0 005.4 17H19"/></svg>
            </div>
        </div>
        <div class="stat-detail">{{ $purchasesCount }} facture(s) · payé {{ number_format($purchasesPaid, 2) }} $</div>
    </div>

    <div class="stat-card">
        <div class="flex items-start justify-between gap-2">
            <div>
                <p class="stat-label">Chiffre d’affaires</p>
                <p class="stat-value text-[var(--ui-stat-success)]">{{ number_format($salesTotal, 2) }} $</p>
            </div>
            <div class="stat-icon stat-icon-sales">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8"/></svg>
            </div>
        </div>
        <div class="stat-detail">{{ $salesCount }} vente(s) · encaissé {{ number_format($patientCollected ?? 0, 2) }} $</div>
    </div>

    <div class="stat-card">
        <div class="flex items-start justify-between gap-2">
            <div>
                <p class="stat-label">Bénéfice brut</p>
                <p class="stat-value text-[var(--ui-stat-warning)]">{{ number_format($profit, 2) }} $</p>
            </div>
            <div class="stat-icon stat-icon-margin">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
            </div>
        </div>
        <div class="stat-detail">Marge {{ number_format($marginRate ?? 0, 1) }} % · CMV {{ number_format($cogs, 2) }} $</div>
    </div>

    <div class="stat-card">
        <div class="flex items-start justify-between gap-2">
            <div>
                <p class="stat-label">Facturé assurances</p>
                <p class="stat-value">{{ number_format($insuranceBilledPeriod ?? 0, 2) }} $</p>
            </div>
            <div class="stat-icon stat-icon-sales">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
            </div>
        </div>
        <div class="stat-detail">Période · créance globale {{ number_format($insuranceReceivable ?? 0, 2) }} $</div>
    </div>

    <div class="stat-card">
        <div class="flex items-start justify-between gap-2">
            <div>
                <p class="stat-label">Valeur stock</p>
                <p class="stat-value">{{ number_format($stockValue, 2) }} $</p>
            </div>
            <div class="stat-icon stat-icon-stock">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10"/></svg>
            </div>
        </div>
        <div class="stat-detail">{{ $counts['products'] }} actifs · {{ $stockAlert }} alerte(s)</div>
    </div>

    <div class="stat-card">
        <div class="flex items-start justify-between gap-2">
            <div>
                <p class="stat-label">Solde caisse</p>
                <p class="stat-value text-[var(--primary)]">{{ number_format($cashBalance, 2) }} $</p>
            </div>
            <div class="stat-icon stat-icon-cash">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            </div>
        </div>
        <div class="stat-detail">Instantané · période +{{ number_format($cashIn, 2) }} / −{{ number_format($cashOut, 2) }} $</div>
    </div>

    <div class="stat-card">
        <div class="flex items-start justify-between gap-2">
            <div>
                <p class="stat-label">Dettes fournisseurs</p>
                <p class="stat-value text-[var(--ui-stat-danger)]">{{ number_format($debtTotal, 2) }} $</p>
            </div>
            <div class="stat-icon stat-icon-debt">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>
        <div class="stat-detail">{{ $unpaidPurchases }} impayé(s) / partiel(s)</div>
    </div>

    <div class="stat-card">
        <div class="flex items-start justify-between gap-2">
            <div>
                <p class="stat-label">Créances assurances</p>
                <p class="stat-value text-[var(--ui-stat-danger)]">{{ number_format($insuranceReceivable ?? 0, 2) }} $</p>
            </div>
            <div class="stat-icon stat-icon-debt">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
            </div>
        </div>
        <div class="stat-detail">Facturé {{ number_format($insuranceBilled ?? 0, 2) }} $ · reçu {{ number_format($insurancePaid ?? 0, 2) }} $</div>
    </div>
</div>

{{-- Quick actions --}}
<div class="grid grid-cols-3 sm:grid-cols-6 gap-2 sm:gap-3 mb-4 animate-fadeInUp">
    @foreach([
        ['admin.products', 'Produits', 'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z'],
        ['admin.products.stock-overview', 'Stock', 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10'],
        ['admin.pharmacy.purchases.index', 'Achats', 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.3 2.7A1 1 0 005.4 17H19'],
        ['admin.pharmacy.cash.index', 'Caisse', 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z'],
        ['admin.pharmacy.insurers.index', 'Assurances', 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
        ['admin.pharmacy.registers.index', 'Registres', 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
    ] as [$route, $label, $path])
        <a href="{{ route($route) }}" class="quick-action">
            <div class="quick-icon">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $path }}"/></svg>
            </div>
            <div class="quick-label">{{ $label }}</div>
        </a>
    @endforeach
</div>

{{-- Two columns: recent purchases + stock alerts --}}
<div class="grid lg:grid-cols-2 gap-4 animate-fadeInUp">
    <div class="card">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold text-[var(--text-primary)]">Derniers achats</h2>
            <a href="{{ route('admin.pharmacy.purchases.index') }}" class="text-sm text-[var(--primary)]">Voir tout</a>
        </div>

        <div class="admin-user-list md:hidden space-y-2">
            @forelse($recentPurchases as $purchase)
                <a href="{{ route('admin.pharmacy.purchases.show', $purchase) }}" class="admin-entity-card">
                    <div class="admin-entity-card__top">
                        <div class="min-w-0">
                            <div class="admin-entity-card__name">{{ $purchase->invoice_number ?: '#'.$purchase->id }}</div>
                            <div class="admin-entity-card__sub">{{ $purchase->supplier?->name }} · {{ $purchase->purchased_at->format('d/m/Y') }}</div>
                        </div>
                        <span class="font-bold text-sm shrink-0">{{ number_format($purchase->total_amount, 2) }} $</span>
                    </div>
                </a>
            @empty
                <div class="admin-empty-state"><p>Aucun achat</p></div>
            @endforelse
        </div>

        <div class="table-wrap hidden md:block">
            <table class="table">
                <thead>
                    <tr>
                        <th>Facture</th>
                        <th>Fournisseur</th>
                        <th class="text-right">Total</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentPurchases as $purchase)
                        <tr class="cursor-pointer hover:bg-[var(--bg-hover)]"
                            onclick="window.location='{{ route('admin.pharmacy.purchases.show', $purchase) }}'">
                            <td class="font-mono text-xs font-semibold">{{ $purchase->invoice_number ?: '#'.$purchase->id }}</td>
                            <td class="text-sm">{{ $purchase->supplier?->name ?? '—' }}</td>
                            <td class="text-right font-semibold text-sm">{{ number_format($purchase->total_amount, 2) }} $</td>
                            <td><span class="order-status order-status-{{ $statusClass($purchase->status) }}">{{ $purchase->statusLabel() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center py-8 text-[var(--text-secondary)]">Aucun achat pour l’instant.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold text-[var(--text-primary)]">Alertes stock</h2>
            <a href="{{ route('admin.products.stock-overview') }}" class="text-sm text-[var(--primary)]">Stock</a>
        </div>

        <div class="admin-user-list md:hidden space-y-2">
            @forelse($alertProducts as $product)
                <a href="{{ route('admin.products.show', $product->id) }}" class="admin-entity-card">
                    <div class="admin-entity-card__top">
                        <div class="min-w-0">
                            <div class="admin-entity-card__name">{{ $product->name }}</div>
                            <div class="admin-entity-card__sub">
                            {{ $product->pharmacyStatusLabel() }}
                            @if($product->expires_at) · pér. {{ $product->expires_at->format('d/m/Y') }}@endif
                        </div>
                        </div>
                        <span class="font-bold text-sm shrink-0" title="Stock restant">{{ $product->stock }}</span>
                    </div>
                </a>
            @empty
                <div class="admin-empty-state"><p>Aucune alerte</p></div>
            @endforelse
        </div>

        <div class="table-wrap hidden md:block">
            <table class="table">
                <thead>
                    <tr>
                        <th>Produit</th>
                        <th class="text-right">Stock</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($alertProducts as $product)
                        <tr class="cursor-pointer hover:bg-[var(--bg-hover)]"
                            onclick="window.location='{{ route('admin.products.show', $product->id) }}'">
                            <td class="font-medium text-sm">
                                {{ $product->name }}
                                @if($product->expires_at)
                                    <div class="text-[10px] text-[var(--text-tertiary)]">Péremption {{ $product->expires_at->format('d/m/Y') }}</div>
                                @endif
                            </td>
                            <td class="text-right font-semibold text-sm" title="Stock restant">{{ $product->stock }}</td>
                            <td>
                                <span class="{{ $product->pharmacyStatusBadgeClass() }}">
                                    {{ $product->pharmacyStatusLabel() }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center py-8 text-[var(--text-secondary)]">Stock OK — aucune alerte.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
