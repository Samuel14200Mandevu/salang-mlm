@extends('admin.layouts.app')

@section('title', 'Pharmacie — Assurances')

@push('styles')
@include('admin.pharmacy.partials.form-styles')
@include('admin.pharmacy.partials.filter-menu-styles')
<style>
[x-cloak] { display: none !important; }
.stat-card { background:var(--bg-card); border:1px solid var(--border-color); border-radius:8px; padding:1rem 1.25rem; }
.stat-label { font-size:0.65rem; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:var(--text-tertiary); }
.stat-value { font-size:1.35rem; font-weight:700; }
.card { background:var(--bg-card); border:1px solid var(--border-color); border-radius:10px; padding:1.25rem; }
.table-wrap { overflow-x:auto; }
.table { width:100%; border-collapse:collapse; font-size:0.875rem; }
.table thead th { padding:0.5rem 0.75rem; text-align:left; font-size:0.688rem; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:var(--text-secondary); background:var(--bg-secondary); border-bottom:2px solid var(--border-color); }
.table tbody td { padding:0.5rem 0.75rem; border-bottom:1px solid var(--border-light); }
.badge { display:inline-block; padding:0.2rem 0.55rem; border-radius:6px; font-size:0.625rem; font-weight:600; }
.badge-success { background:#E6F4EC; color:#1F7B4D; }
.badge-neutral { background:var(--bg-secondary); color:var(--text-secondary); }
</style>
@endpush

@section('content')
@php
    $statusFilter = request('status');
    $filterActive = filled($statusFilter);
    $searchOpen = filled(request('search'));
    $filterQueryBase = array_filter(['search' => request('search')], fn ($v) => filled($v));
    $filterUrl = fn (array $o = []) => route('admin.pharmacy.insurers.index', array_filter(array_merge($filterQueryBase, $o), fn ($v) => $v !== null && $v !== ''));
    $subtitle = ($insurers->total() ?? 0).' assurance(s)'
        .($statusFilter === 'active' ? ' · Actives' : ($statusFilter === 'inactive' ? ' · Inactives' : ''))
        .(request('search') ? ' · « '.e(request('search')).' »' : '');
@endphp

<div class="admin-page-header page-header md:hidden animate-fadeInUp">
    <div class="admin-mobile-page-head is-mobile-banner">
        <div class="admin-title-banner__text">
            <h1>Assurances</h1>
            <p class="page-subtitle">{!! $subtitle !!}</p>
        </div>
        <div class="admin-title-banner__tools">
            <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
                <button type="button" @click="open = !open" class="admin-banner-icon-btn{{ $filterActive ? ' is-active' : '' }}" :aria-expanded="open" aria-label="Filtrer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                </button>
                @include('admin.pharmacy.partials.insurers-filter-menu')
            </div>
            <button type="button" class="admin-banner-icon-btn{{ $searchOpen ? ' is-active' : '' }}" data-admin-search-toggle="1" aria-controls="pharmacyInsurersSearchPanel" aria-expanded="{{ $searchOpen ? 'true' : 'false' }}" aria-label="Rechercher">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </button>
            <a href="{{ route('admin.pharmacy.insurers.create') }}" class="btn btn-primary btn-sm btn-round-icon" title="Ajouter" aria-label="Ajouter">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
            </a>
            @include('admin.pharmacy.partials.nav', ['pharmacyBackClass' => 'admin-banner-icon-btn'])
        </div>
    </div>
    <div id="pharmacyInsurersSearchPanel" class="admin-search-panel{{ $searchOpen ? ' is-open' : '' }}" data-admin-search-panel="1" aria-hidden="{{ $searchOpen ? 'false' : 'true' }}">
        <div class="search-wrapper admin-shop-search">
            <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" id="searchInputMobile" class="search-input" placeholder="Rechercher une assurance" value="{{ request('search') }}" autocomplete="off">
        </div>
    </div>
</div>

<div class="admin-page-header page-header flex flex-wrap items-center justify-between gap-3 hidden md:flex animate-fadeInUp">
    <div>
        <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">Assurances / mutuelles</h1>
        <p class="text-sm text-[var(--text-secondary)] mt-0.5">{!! $subtitle !!}</p>
    </div>
    <div class="admin-page-header-actions flex items-center gap-2">
        <div class="pharmacy-header-tools">
            <div class="relative shrink-0" x-data="{ open: false }" @keydown.escape.window="open = false">
                <button type="button"
                        @click="open = !open"
                        class="btn btn-outline btn-sm btn-round-icon {{ $filterActive ? 'border-[var(--primary)] text-[var(--primary)]' : '' }}"
                        title="Filtrer"
                        aria-label="Filtrer"
                        :aria-expanded="open">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                </button>
                @include('admin.pharmacy.partials.insurers-filter-menu')
            </div>
            <div class="header-search pharmacy-header-search">
                <div class="search-wrapper">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" id="searchInput" class="search-input" placeholder="Rechercher…" value="{{ request('search') }}" autocomplete="off" aria-label="Rechercher une assurance">
                </div>
            </div>
        </div>
        <a href="{{ route('admin.pharmacy.insurers.create') }}" class="btn btn-primary btn-sm btn-round-icon" title="Ajouter" aria-label="Ajouter">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        </a>
        @include('admin.pharmacy.partials.nav')
    </div>
</div>

<div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3 mb-4">
    <div class="stat-card"><p class="stat-label">Total</p><p class="stat-value">{{ $stats['total'] }}</p></div>
    <div class="stat-card"><p class="stat-label">Actives</p><p class="stat-value text-[var(--ui-stat-success)]">{{ $stats['active'] }}</p></div>
    <div class="stat-card"><p class="stat-label">Patients liés</p><p class="stat-value">{{ $stats['patients'] }}</p></div>
    <div class="stat-card"><p class="stat-label">Facturé</p><p class="stat-value">{{ number_format($stats['billed'], 2) }} $</p></div>
    <div class="stat-card"><p class="stat-label">Payé reçu</p><p class="stat-value text-[var(--ui-stat-success)]">{{ number_format($stats['paid'] ?? 0, 2) }} $</p></div>
    <div class="stat-card"><p class="stat-label">Créance</p><p class="stat-value text-[var(--ui-stat-danger)]">{{ number_format($stats['receivable'] ?? 0, 2) }} $</p></div>
</div>

<div class="admin-user-list md:hidden mb-4">
    @forelse($insurers as $insurer)
        <div class="admin-entity-card" x-data="{ edit: false, pay: false }">
            <div class="admin-entity-card__top" x-show="!edit && !pay">
                <div class="min-w-0">
                    <div class="admin-entity-card__name">{{ $insurer->name }}</div>
                    <div class="admin-entity-card__sub">
                        {{ number_format($insurer->coverage_rate * 100, 0) }}% · {{ $insurer->patients_count }} patients
                        · Fact. {{ number_format($insurer->billed, 2) }}$
                        · Payé {{ number_format($insurer->paid, 2) }}$
                        · Créance {{ number_format($insurer->receivable, 2) }}$
                    </div>
                </div>
                <div class="flex gap-1.5 shrink-0">
                    <button type="button" class="btn btn-primary btn-sm" @click="pay = true">Encaisser</button>
                    <button type="button" class="btn btn-outline btn-sm" @click="edit = true">Modifier</button>
                </div>
            </div>
            <form method="POST" action="{{ route('admin.pharmacy.insurers.payments.store', $insurer) }}" class="pharmacy-form space-y-2" x-show="pay" x-cloak>
                @csrf
                <p class="text-xs text-[var(--text-secondary)]">Remboursement — créance actuelle {{ number_format($insurer->receivable, 2) }} $</p>
                <div class="form-group">
                    <label>Date <span class="required">*</span></label>
                    <input type="date" name="paid_at" value="{{ now()->toDateString() }}" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Montant ($) <span class="required">*</span></label>
                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Référence</label>
                    <input type="text" name="reference" class="form-control" placeholder="N° virement / chèque">
                </div>
                <div class="form-group">
                    <label>Note</label>
                    <input type="text" name="notes" class="form-control" placeholder="Optionnel">
                </div>
                <div class="flex gap-2">
                    <button class="btn btn-primary btn-sm" type="submit">Enregistrer</button>
                    <button type="button" class="btn btn-outline btn-sm" @click="pay = false">Annuler</button>
                </div>
            </form>
            <form method="POST" action="{{ route('admin.pharmacy.insurers.update', $insurer) }}" class="pharmacy-form space-y-2" x-show="edit" x-cloak>
                @csrf @method('PUT')
                <div class="form-group">
                    <label>Nom <span class="required">*</span></label>
                    <input type="text" name="name" value="{{ $insurer->name }}" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Taux (0–1) <span class="required">*</span></label>
                    <input type="number" step="0.01" min="0" max="1" name="coverage_rate" value="{{ $insurer->coverage_rate }}" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Contact</label>
                    <input type="text" name="contact" value="{{ $insurer->contact }}" class="form-control" placeholder="Contact">
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($insurer->is_active)> Actif</label>
                <div class="flex gap-2">
                    <button class="btn btn-primary btn-sm" type="submit">Enregistrer</button>
                    <button type="button" class="btn btn-outline btn-sm" @click="edit = false">Annuler</button>
                </div>
            </form>
        </div>
    @empty
        <div class="admin-empty-state"><p>Aucune assurance</p></div>
    @endforelse
</div>

<div class="card hidden md:block">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-semibold">Assurances</h3>
        <span class="badge badge-neutral">{{ $insurers->total() }}</span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Nom</th>
                    <th>Taux</th>
                    <th>Patients</th>
                    <th class="text-right">Facturé</th>
                    <th class="text-right">Payé</th>
                    <th class="text-right">Créance</th>
                    <th>Statut</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($insurers as $insurer)
                    <tr x-data="{ edit: false, pay: false }">
                        <td colspan="8">
                            <div class="flex flex-wrap items-center justify-between gap-2 py-1" x-show="!edit && !pay">
                                <div class="grid grid-cols-2 md:grid-cols-7 gap-2 flex-1 items-center text-sm">
                                    <span class="font-medium">{{ $insurer->name }}</span>
                                    <span>{{ number_format($insurer->coverage_rate * 100, 0) }}%</span>
                                    <span>{{ $insurer->patients_count }}</span>
                                    <span class="text-right">{{ number_format($insurer->billed, 2) }} $</span>
                                    <span class="text-right text-[var(--ui-stat-success)]">{{ number_format($insurer->paid, 2) }} $</span>
                                    <span class="text-right font-semibold {{ $insurer->receivable > 0 ? 'text-[var(--ui-stat-danger)]' : '' }}">{{ number_format($insurer->receivable, 2) }} $</span>
                                    <span class="badge {{ $insurer->is_active ? 'badge-success' : 'badge-neutral' }}">{{ $insurer->is_active ? 'Actif' : 'Inactif' }}</span>
                                </div>
                                <div class="flex gap-1.5">
                                    <button type="button" class="btn btn-primary btn-sm" @click="pay = true">Encaisser</button>
                                    <button type="button" class="btn btn-outline btn-sm" @click="edit = true">Modifier</button>
                                </div>
                            </div>
                            <form method="POST" action="{{ route('admin.pharmacy.insurers.payments.store', $insurer) }}" class="pharmacy-form grid md:grid-cols-5 gap-2 py-2 items-end" x-show="pay" x-cloak>
                                @csrf
                                <div class="form-group">
                                    <label>Date <span class="required">*</span></label>
                                    <input type="date" name="paid_at" value="{{ now()->toDateString() }}" class="form-control" required>
                                </div>
                                <div class="form-group">
                                    <label>Montant ($) <span class="required">*</span></label>
                                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control" placeholder="Max {{ number_format($insurer->receivable, 2) }}" required>
                                </div>
                                <div class="form-group">
                                    <label>Référence</label>
                                    <input type="text" name="reference" class="form-control" placeholder="N° virement">
                                </div>
                                <div class="form-group">
                                    <label>Note</label>
                                    <input type="text" name="notes" class="form-control" placeholder="Optionnel">
                                </div>
                                <div class="flex gap-2 pb-1">
                                    <button class="btn btn-primary btn-sm" type="submit">Enregistrer</button>
                                    <button type="button" class="btn btn-outline btn-sm" @click="pay = false">Annuler</button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('admin.pharmacy.insurers.update', $insurer) }}" class="pharmacy-form grid md:grid-cols-5 gap-2 py-2 items-end" x-show="edit" x-cloak>
                                @csrf @method('PUT')
                                <div class="form-group">
                                    <label>Nom <span class="required">*</span></label>
                                    <input type="text" name="name" value="{{ $insurer->name }}" class="form-control" required>
                                </div>
                                <div class="form-group">
                                    <label>Taux (0–1) <span class="required">*</span></label>
                                    <input type="number" step="0.01" min="0" max="1" name="coverage_rate" value="{{ $insurer->coverage_rate }}" class="form-control" required>
                                </div>
                                <div class="form-group">
                                    <label>Contact</label>
                                    <input type="text" name="contact" value="{{ $insurer->contact }}" class="form-control" placeholder="Contact">
                                </div>
                                <label class="flex items-center gap-2 text-sm pb-2"><input type="checkbox" name="is_active" value="1" @checked($insurer->is_active)> Actif</label>
                                <div class="flex gap-2 pb-1">
                                    <button class="btn btn-primary btn-sm" type="submit">Enregistrer</button>
                                    <button type="button" class="btn btn-outline btn-sm" @click="edit = false">Annuler</button>
                                </div>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center py-8 text-[var(--text-secondary)]">Aucune assurance</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-salang-pagination :paginator="$insurers" class="mt-3" />
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const inputs = [document.getElementById('searchInput'), document.getElementById('searchInputMobile')].filter(Boolean);
    let t;
    function go(q) {
        const url = new URL(window.location.href);
        if (q) url.searchParams.set('search', q); else url.searchParams.delete('search');
        url.searchParams.delete('page');
        window.location.href = url.toString();
    }
    inputs.forEach(el => el.addEventListener('input', function () {
        inputs.forEach(o => { if (o !== el) o.value = el.value; });
        clearTimeout(t); t = setTimeout(() => go(el.value.trim()), 300);
    }));
});
</script>
@endpush
@endsection
