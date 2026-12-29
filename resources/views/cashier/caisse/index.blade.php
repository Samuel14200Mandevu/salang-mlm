@extends('cashier.layouts.app')

@section('title', 'Caisse du jour')

@push('styles')
<style>
    .stat-card {
        background: var(--bg-card);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md, 8px);
        padding: 1rem 1.25rem;
    }
    .stat-card .stat-label {
        font-size: 0.65rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--text-tertiary);
    }
    .stat-card .stat-value {
        font-size: 1.45rem;
        font-weight: 700;
        line-height: 1.2;
        font-variant-numeric: tabular-nums;
    }
    .section-box {
        background: var(--bg-secondary);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md, 8px);
        padding: 1rem 1.25rem;
    }
    .section-box h2 {
        font-size: 0.813rem;
        font-weight: 700;
        color: var(--primary);
        margin-bottom: 0.75rem;
        padding-bottom: 0.5rem;
        border-bottom: 1px solid var(--border-color);
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }
    .auto-value {
        display: flex;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 0.4rem 0;
        font-size: 0.813rem;
        border-bottom: 1px dashed var(--border-color);
        font-variant-numeric: tabular-nums;
    }
    .auto-value:last-child { border-bottom: none; }
    .auto-value .label { color: var(--text-tertiary); }
    .auto-value .value { font-weight: 700; color: var(--text-primary); text-align: right; }
    .auto-value.in .value { color: #16a34a; }
    .auto-value.out .value { color: #b32a2a; }
    .table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .table { width: 100%; border-collapse: collapse; font-size: 0.813rem; }
    .table thead th {
        padding: 0.6rem 0.75rem;
        text-align: left;
        font-size: 0.65rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--text-tertiary);
        border-bottom: 1px solid var(--border-color);
        white-space: nowrap;
    }
    .table tbody td {
        padding: 0.65rem 0.75rem;
        color: var(--text-secondary);
        vertical-align: middle;
        border-bottom: 1px solid var(--border-color);
        font-variant-numeric: tabular-nums;
    }
    .badge-in, .badge-out {
        display: inline-block;
        padding: 0.125rem 0.5rem;
        border-radius: 4px;
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }
    .badge-in { background: rgba(34, 197, 94, 0.12); color: #16a34a; }
    .badge-out { background: rgba(179, 42, 42, 0.12); color: #b32a2a; }
    .btn {
        display: inline-flex; align-items: center; justify-content: center;
        gap: 0.375rem; padding: 0.5rem 1.25rem;
        border-radius: var(--radius-md, 6px); font-weight: 600;
        font-size: 0.875rem; cursor: pointer; border: none; text-decoration: none;
    }
    .btn-primary { background: var(--primary); color: #FFF; }
    .btn-primary:hover { background: var(--primary-hover, #134178); }
    .btn-outline {
        background: transparent; color: var(--text-primary);
        border: 1.5px solid var(--border-color);
    }
    .form-control {
        width: 100%;
        padding: 0.5rem 0.75rem;
        border-radius: var(--radius-md, 6px);
        border: 1px solid var(--border-color);
        background: var(--bg-card);
        color: var(--text-primary);
        font-size: 0.875rem;
    }
</style>
@endpush

@section('content')
@php
    $money = fn ($amount, $currency = 'USD') => $currency === 'CDF'
        ? 'FC '.number_format((float) $amount, 0, ',', ' ')
        : '$'.number_format((float) $amount, 2);
@endphp

<div class="max-w-6xl mx-auto space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl md:text-3xl font-bold text-[var(--text-primary)]">Caisse du jour</h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">
                Entrées et sorties espèces du {{ $date->format('d/m/Y') }}.
                Les commissions vente produit sortent au retrait guichet.
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('cashier.reports.index') }}" class="btn btn-outline">Rapports</a>
            @if($ledger['report_locked'] && $ledger['report'])
                <a href="{{ route('cashier.reports.show', $ledger['report']->id) }}" class="btn btn-primary">Voir le rapport</a>
            @else
                <a href="{{ route('cashier.reports.create', ['date' => $date->toDateString()]) }}" class="btn btn-primary">Clôturer dans Rapports</a>
            @endif
        </div>
    </div>

    <form method="GET" action="{{ route('cashier.caisse.index') }}" class="section-box flex flex-wrap items-end gap-3">
        <div>
            <label for="caisse-date" class="block text-xs font-semibold text-[var(--text-secondary)] mb-1">Date</label>
            <input id="caisse-date" type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" class="form-control">
        </div>
        <button type="submit" class="btn btn-primary">Afficher</button>
    </form>

    @if($ledger['report'])
        <div class="section-box text-sm text-[var(--text-secondary)]">
            Rapport {{ $ledger['report']->report_number }} :
            <strong>{{ $ledger['report']->status_label }}</strong>.
            Les chiffres officiels de clôture sont dans Rapports.
        </div>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="stat-card">
            <p class="stat-label">Entrées espèces</p>
            <p class="stat-value" style="color:#16a34a;">{{ $money($ledger['cash_in']) }}</p>
        </div>
        <div class="stat-card">
            <p class="stat-label">Sorties espèces</p>
            <p class="stat-value" style="color:#b32a2a;">{{ $money($ledger['cash_out']) }}</p>
        </div>
        <div class="stat-card">
            <p class="stat-label">Variation du jour</p>
            <p class="stat-value" style="color: var(--primary);">{{ $money($ledger['net_day']) }}</p>
        </div>
        <div class="stat-card">
            <p class="stat-label">Sorties CDF</p>
            <p class="stat-value" style="color:#8b0000;">{{ $money($ledger['cash_out_cdf'], 'CDF') }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="section-box">
            <h2>Entrées espèces</h2>
            <div class="auto-value in"><span class="label">Ventes produits</span><span class="value">+ {{ $money($ledger['product_cash_in']) }}</span></div>
            <div class="auto-value in"><span class="label">Adhésions</span><span class="value">+ {{ $money($ledger['membership_cash_in']) }}</span></div>
            <div class="auto-value"><span class="label">Total entrées</span><span class="value">{{ $money($ledger['cash_in']) }}</span></div>
        </div>
        <div class="section-box">
            <h2>Sorties espèces</h2>
            <div class="auto-value out"><span class="label">Dépenses espèces</span><span class="value">− {{ $money($ledger['cash_expenses']) }}</span></div>
            <div class="auto-value out"><span class="label">Retraits guichet</span><span class="value">− {{ $money($ledger['guichet_out']) }}</span></div>
            <div class="auto-value out"><span class="label">Commissions cash adhésion</span><span class="value">− {{ $money($ledger['adhesion_commissions_out']) }}</span></div>
            <div class="auto-value"><span class="label">Total sorties</span><span class="value">{{ $money($ledger['cash_out']) }}</span></div>
        </div>
    </div>

    <div class="section-box">
        <h2>Hors tiroir espèces</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div class="auto-value"><span class="label">Mobile Money</span><span class="value">{{ $money($ledger['mobile_money_amount']) }}</span></div>
            <div class="auto-value"><span class="label">Banque</span><span class="value">{{ $money($ledger['bank_amount']) }}</span></div>
            <div class="auto-value"><span class="label">Commissions vente produit (portefeuille)</span><span class="value">{{ $money($ledger['cash_pos_wallet']) }}</span></div>
        </div>
        <p class="text-xs text-[var(--text-tertiary)] mt-3">
            Les commissions cash des ventes produits sont créditées au portefeuille.
            L’espèce sort uniquement lors du retrait guichet.
        </p>
    </div>

    <div class="section-box">
        <h2>Journal des mouvements espèces</h2>
        @if(count($ledger['movements']) === 0)
            <p class="text-sm text-[var(--text-secondary)]">Aucun mouvement espèces pour cette date.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Heure</th>
                            <th>Sens</th>
                            <th>Type</th>
                            <th>Libellé</th>
                            <th>Référence</th>
                            <th class="text-right">Montant</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($ledger['movements'] as $movement)
                            <tr>
                                <td>{{ $movement['at']?->format('H:i') }}</td>
                                <td>
                                    <span class="{{ $movement['direction'] === 'in' ? 'badge-in' : 'badge-out' }}">
                                        {{ $movement['direction'] === 'in' ? 'Entrée' : 'Sortie' }}
                                    </span>
                                </td>
                                <td>{{ $movement['type_label'] }}</td>
                                <td>
                                    @if(!empty($movement['url']))
                                        <a href="{{ $movement['url'] }}" class="text-[var(--primary)] hover:underline">{{ $movement['label'] }}</a>
                                    @else
                                        {{ $movement['label'] }}
                                    @endif
                                    @if(!empty($movement['party']))
                                        <div class="text-xs text-[var(--text-tertiary)]">{{ $movement['party'] }}</div>
                                    @endif
                                </td>
                                <td>{{ $movement['reference'] ?: '—' }}</td>
                                <td class="text-right font-semibold" style="color: {{ $movement['direction'] === 'in' ? '#16a34a' : '#b32a2a' }};">
                                    {{ $movement['direction'] === 'in' ? '+' : '−' }}
                                    {{ $money($movement['amount'], $movement['currency']) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if(count($ledger['hors_tiroir']) > 0)
        <div class="section-box">
            <h2>Mouvements hors tiroir</h2>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Heure</th>
                            <th>Type</th>
                            <th>Libellé</th>
                            <th>Mode</th>
                            <th class="text-right">Montant</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($ledger['hors_tiroir'] as $movement)
                            <tr>
                                <td>{{ $movement['at']?->format('H:i') }}</td>
                                <td>{{ $movement['type_label'] }}</td>
                                <td>{{ $movement['label'] }}</td>
                                <td>{{ $movement['method'] }}</td>
                                <td class="text-right">{{ $money($movement['amount'], $movement['currency']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
