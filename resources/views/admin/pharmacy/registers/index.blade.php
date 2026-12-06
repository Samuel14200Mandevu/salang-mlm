@extends('admin.layouts.app')

@section('title', 'Pharmacie — Registres')

@push('styles')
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
.badge { display:inline-block; padding:0.2rem 0.55rem; border-radius:6px; font-size:0.625rem; font-weight:600; background:var(--bg-secondary); color:var(--text-secondary); }
.badge-success { background:#E6F4EC; color:#1F7B4D; }
</style>
@endpush

@section('content')
@php
    $searchOpen = filled(request('search'));
    $statusFilter = request('status');
    $filterActive = filled($statusFilter);
    $list = $tab === 'patients' ? $patients : $suppliers;
    $subtitle = ($tab === 'patients' ? $stats['patients'].' patient(s)' : $stats['suppliers'].' fournisseur(s)')
        .(request('search') ? ' · « '.e(request('search')).' »' : '');
    $filterQueryBase = array_filter([
        'search' => request('search'),
        'tab' => $tab,
        'status' => request('status'),
    ], fn ($v) => filled($v));
    $filterUrl = fn (array $o = []) => route('admin.pharmacy.registers.index', array_filter(
        array_merge($filterQueryBase, $o),
        fn ($v) => $v !== null && $v !== ''
    ));
@endphp

<div class="admin-page-header page-header md:hidden animate-fadeInUp">
    <div class="admin-mobile-page-head is-mobile-banner">
        <div class="admin-title-banner__text">
            <h1>Registres</h1>
            <p class="page-subtitle">{!! $subtitle !!}</p>
        </div>
        <div class="admin-title-banner__tools">
            <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
                <button type="button" @click="open = !open" class="admin-banner-icon-btn{{ ($tab !== 'suppliers' || $filterActive) ? ' is-active' : '' }}" :aria-expanded="open" aria-label="Filtrer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                </button>
                @include('admin.pharmacy.partials.registers-filter-menu')
            </div>
            <button type="button" class="admin-banner-icon-btn{{ $searchOpen ? ' is-active' : '' }}" data-admin-search-toggle="1" aria-controls="pharmacyRegistersSearchPanel" aria-expanded="{{ $searchOpen ? 'true' : 'false' }}" aria-label="Rechercher">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </button>
            <a href="{{ route('admin.pharmacy.registers.create', ['type' => $tab]) }}" class="btn btn-primary btn-sm btn-round-icon" title="Ajouter" aria-label="Ajouter">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
            </a>
            @include('admin.pharmacy.partials.nav', ['pharmacyBackClass' => 'admin-banner-icon-btn'])
        </div>
    </div>
    <div id="pharmacyRegistersSearchPanel" class="admin-search-panel{{ $searchOpen ? ' is-open' : '' }}" data-admin-search-panel="1" aria-hidden="{{ $searchOpen ? 'false' : 'true' }}">
        <div class="search-wrapper admin-shop-search">
            <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" id="searchInputMobile" class="search-input" placeholder="Rechercher…" value="{{ request('search') }}" autocomplete="off">
        </div>
    </div>
</div>

<div class="admin-page-header page-header flex flex-wrap items-center justify-between gap-3 hidden md:flex animate-fadeInUp">
    <div>
        <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">Registres</h1>
        <p class="text-sm text-[var(--text-secondary)] mt-0.5">{!! $subtitle !!}</p>
    </div>
    <div class="admin-page-header-actions flex items-center gap-2">
        <div class="pharmacy-header-tools">
            <div class="relative shrink-0" x-data="{ open: false }" @keydown.escape.window="open = false">
                <button type="button"
                        @click="open = !open"
                        class="btn btn-outline btn-sm btn-round-icon {{ ($tab !== 'suppliers' || $filterActive) ? 'border-[var(--primary)] text-[var(--primary)]' : '' }}"
                        title="Filtrer"
                        aria-label="Filtrer"
                        :aria-expanded="open">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                </button>
                @include('admin.pharmacy.partials.registers-filter-menu')
            </div>
            <div class="header-search pharmacy-header-search">
                <div class="search-wrapper">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" id="searchInput" class="search-input" placeholder="Rechercher…" value="{{ request('search') }}" autocomplete="off" aria-label="Rechercher">
                </div>
            </div>
        </div>
        <a href="{{ route('admin.pharmacy.registers.create', ['type' => $tab]) }}" class="btn btn-primary btn-sm btn-round-icon" title="Ajouter" aria-label="Ajouter">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        </a>
        @include('admin.pharmacy.partials.nav')
    </div>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
    <div class="stat-card"><p class="stat-label">Fournisseurs</p><p class="stat-value">{{ $stats['suppliers'] }}</p></div>
    <div class="stat-card"><p class="stat-label">Patients</p><p class="stat-value">{{ $stats['patients'] }}</p></div>
    <div class="stat-card"><p class="stat-label">Dettes fourn.</p><p class="stat-value text-[var(--ui-stat-warning)]">{{ number_format($stats['debts'], 2) }} $</p></div>
    <div class="stat-card"><p class="stat-label">CA patients</p><p class="stat-value">{{ number_format($stats['patient_sales'], 2) }} $</p></div>
</div>

<div class="admin-user-list md:hidden mb-4">
    @if($tab === 'suppliers')
        @forelse($suppliers as $supplier)
            <div class="admin-entity-card">
                <div class="admin-entity-card__top">
                    <div class="min-w-0">
                        <div class="admin-entity-card__name">{{ $supplier->name }}</div>
                        <div class="admin-entity-card__sub">{{ $supplier->phone ?: $supplier->contact ?: '—' }}</div>
                    </div>
                    <span class="font-bold text-sm shrink-0">{{ number_format($supplier->debt, 2) }} $</span>
                </div>
                <div class="admin-entity-card__meta">
                    <span class="badge {{ $supplier->is_active ? 'badge-success' : '' }}">{{ $supplier->is_active ? 'Actif' : 'Inactif' }}</span>
                </div>
            </div>
        @empty
            <div class="admin-empty-state"><p>Aucun fournisseur</p></div>
        @endforelse
    @else
        @forelse($patients as $patient)
            <div class="admin-entity-card">
                <div class="admin-entity-card__top">
                    <div class="min-w-0">
                        <div class="admin-entity-card__name">{{ $patient->name }}</div>
                        <div class="admin-entity-card__sub">{{ $patient->insurer?->name ?? 'Sans assurance' }}</div>
                    </div>
                    <span class="font-bold text-sm shrink-0">{{ number_format($patient->spent, 2) }} $</span>
                </div>
            </div>
        @empty
            <div class="admin-empty-state"><p>Aucun patient</p></div>
        @endforelse
    @endif
</div>

@if($list->hasPages())
    <x-salang-pagination :paginator="$list" class="md:hidden mb-4" />
@endif

<div class="card hidden md:block">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-semibold">{{ $tab === 'patients' ? 'Patients' : 'Fournisseurs' }}</h3>
        <span class="badge">{{ $list->total() }}</span>
    </div>
    <div class="table-wrap">
        @if($tab === 'suppliers')
            <table class="table">
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>Contact</th>
                        <th class="text-right">Dette</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($suppliers as $supplier)
                        <tr>
                            <td class="font-medium">{{ $supplier->name }}</td>
                            <td>{{ $supplier->phone ?: $supplier->contact ?: '—' }}</td>
                            <td class="text-right font-semibold">{{ number_format($supplier->debt, 2) }} $</td>
                            <td><span class="badge {{ $supplier->is_active ? 'badge-success' : '' }}">{{ $supplier->is_active ? 'Actif' : 'Inactif' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center py-8 text-[var(--text-secondary)]">Aucun fournisseur</td></tr>
                    @endforelse
                </tbody>
            </table>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>Téléphone</th>
                        <th>Assurance</th>
                        <th class="text-right">Achats</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($patients as $patient)
                        <tr>
                            <td class="font-medium">{{ $patient->name }}</td>
                            <td>{{ $patient->phone ?: '—' }}</td>
                            <td>{{ $patient->insurer?->name ?? '—' }}</td>
                            <td class="text-right font-semibold">{{ number_format($patient->spent, 2) }} $</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center py-8 text-[var(--text-secondary)]">Aucun patient</td></tr>
                    @endforelse
                </tbody>
            </table>
        @endif
    </div>
    <x-salang-pagination :paginator="$list" class="mt-3" />
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const inputs = [document.getElementById('searchInput'), document.getElementById('searchInputMobile')].filter(Boolean);
    let t;
    function go(q) {
        const url = new URL(window.location.href);
        if (q) url.searchParams.set('search', q); else url.searchParams.delete('search');
        url.searchParams.delete('suppliers_page');
        url.searchParams.delete('patients_page');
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
