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
    .caisse-page {
        width: 100%;
        max-width: none;
    }
    .caisse-date-form { display: inline-block; margin: 0; position: relative; }
    .caisse-date-trigger {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        min-height: 2.4rem;
        padding: 0.35rem 0.75rem 0.35rem 0.45rem;
        border: 1.5px solid var(--border-color);
        border-radius: var(--radius-md, 6px);
        background: var(--bg-card);
        color: var(--text-primary);
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        list-style: none;
    }
    .caisse-date-trigger::-webkit-details-marker { display: none; }
    .caisse-date-trigger:hover,
    .caisse-date-form[open] .caisse-date-trigger {
        border-color: var(--primary);
        color: var(--primary);
    }
    .caisse-date-trigger svg { width: 1.15rem; height: 1.15rem; flex-shrink: 0; }
    .caisse-cal {
        position: absolute;
        top: calc(100% + 0.4rem);
        left: 0;
        z-index: 80;
        width: 17.5rem;
        padding: 0.75rem;
        border: 1px solid var(--border-color);
        border-radius: 10px;
        background: var(--bg-card);
        box-shadow: var(--shadow-md, 0 10px 24px rgba(15, 23, 42, 0.12));
    }
    .caisse-cal-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-bottom: 0.6rem;
    }
    .caisse-cal-head strong {
        font-size: 0.875rem;
        color: var(--text-primary);
        text-transform: capitalize;
    }
    .caisse-cal-nav {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2rem;
        height: 2rem;
        border: 1px solid var(--border-color);
        border-radius: 6px;
        background: var(--bg-secondary);
        color: var(--text-primary);
        cursor: pointer;
        text-decoration: none;
        font-size: 1.1rem;
        line-height: 1;
    }
    .caisse-cal-nav[aria-disabled="true"] {
        opacity: 0.45;
        cursor: default;
        pointer-events: none;
    }
    .caisse-cal-grid {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 0.2rem;
    }
    .caisse-cal-dow {
        text-align: center;
        font-size: 0.65rem;
        font-weight: 700;
        color: var(--text-tertiary);
        padding: 0.2rem 0;
    }
    .caisse-cal-day {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        height: 2rem;
        border: 0;
        border-radius: 6px;
        background: transparent;
        color: var(--text-primary);
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
    }
    .caisse-cal-day:hover:not([aria-disabled="true"]) { background: var(--bg-secondary); }
    .caisse-cal-day.is-selected {
        background: var(--primary);
        color: #fff;
    }
    .caisse-cal-day[aria-disabled="true"] {
        color: var(--text-tertiary);
        cursor: default;
        opacity: 0.45;
        pointer-events: none;
    }
</style>
@endpush

@section('content')
@php
    $money = fn ($amount, $currency = 'USD') => $currency === 'CDF'
        ? 'FC '.number_format((float) $amount, 0, ',', ' ')
        : '$'.number_format((float) $amount, 2);
@endphp

<div class="caisse-page space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl md:text-3xl font-bold text-[var(--text-primary)]">Caisse du jour</h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">
                Entrées et sorties espèces du {{ $date->format('d/m/Y') }}.
                Les commissions vente produit sortent au retrait guichet.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @php
                $calMonth = ($calendarMonth ?? $date)->copy()->startOfMonth();
                $calMonths = ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
                $calDows = ['L','M','M','J','V','S','D'];
                $calPad = ($calMonth->dayOfWeek + 6) % 7;
                $calDays = $calMonth->daysInMonth;
                $calPrev = $calMonth->copy()->subMonth();
                $calNext = $calMonth->copy()->addMonth();
                $calCanNext = $calMonth->lt(today()->copy()->startOfMonth());
            @endphp
            <details class="caisse-date-form" id="caisse-date" @if(!empty($calendarOpen)) open @endif>
                <summary class="caisse-date-trigger"
                         aria-label="Choisir la date de caisse"
                         title="Choisir la date">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                    <span>{{ $date->format('d/m/Y') }}</span>
                </summary>
                <div class="caisse-cal" id="caisse-cal">
                    <div class="caisse-cal-head">
                        <a class="caisse-cal-nav"
                           href="{{ route('cashier.caisse.index', ['date' => $date->toDateString(), 'cal' => $calPrev->format('Y-m')]) }}"
                           aria-label="Mois précédent">‹</a>
                        <strong>{{ $calMonths[$calMonth->month - 1] }} {{ $calMonth->year }}</strong>
                        @if($calCanNext)
                            <a class="caisse-cal-nav"
                               href="{{ route('cashier.caisse.index', ['date' => $date->toDateString(), 'cal' => $calNext->format('Y-m')]) }}"
                               aria-label="Mois suivant">›</a>
                        @else
                            <span class="caisse-cal-nav" aria-label="Mois suivant" aria-disabled="true">›</span>
                        @endif
                    </div>
                    <div class="caisse-cal-grid" id="caisse-cal-grid">
                        @foreach($calDows as $dow)
                            <div class="caisse-cal-dow">{{ $dow }}</div>
                        @endforeach
                        @for($i = 0; $i < $calPad; $i++)
                            <div></div>
                        @endfor
                        @for($day = 1; $day <= $calDays; $day++)
                            @php
                                $calDay = $calMonth->copy()->day($day);
                                $calValue = $calDay->toDateString();
                            @endphp
                            @if($calDay->gt(today()))
                                <span class="caisse-cal-day" aria-disabled="true">{{ $day }}</span>
                            @else
                                <a href="{{ route('cashier.caisse.index', ['date' => $calValue]) }}"
                                   class="caisse-cal-day{{ $calValue === $date->toDateString() ? ' is-selected' : '' }}"
                                   @if($calValue === $date->toDateString()) aria-current="date" @endif>{{ $day }}</a>
                            @endif
                        @endfor
                    </div>
                </div>
            </details>
            <a href="{{ route('cashier.reports.index') }}" class="btn btn-outline">Rapports</a>
            @if($ledger['report_locked'] && $ledger['report'])
                <a href="{{ route('cashier.reports.show', $ledger['report']->id) }}" class="btn btn-primary">Voir le rapport</a>
            @else
                <a href="{{ route('cashier.reports.create', ['date' => $date->toDateString()]) }}" class="btn btn-primary">Clôturer dans Rapports</a>
            @endif
        </div>
    </div>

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
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="auto-value"><span class="label">Mobile Money</span><span class="value">{{ $money($ledger['mobile_money_amount']) }}</span></div>
            <div class="auto-value"><span class="label">Banque</span><span class="value">{{ $money($ledger['bank_amount']) }}</span></div>
            <div class="auto-value"><span class="label">Commissions vente produit (portefeuille)</span><span class="value">{{ $money($ledger['cash_pos_wallet']) }}</span></div>
            <div class="auto-value"><span class="label">Commissions adhésion (portefeuille)</span><span class="value">{{ $money($ledger['adhesion_wallet'] ?? 0) }}</span></div>
        </div>
        <p class="text-xs text-[var(--text-tertiary)] mt-3">
            Les commissions créditées au portefeuille ne sortent pas du tiroir.
            L’espèce sort uniquement lors du retrait guichet, ou tout de suite si la commission d’adhésion a été versée en espèces.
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
                                <td>{{ match($movement['method'] ?? '') {
                                    'wallet' => 'Portefeuille',
                                    'mobile_money' => 'Mobile Money',
                                    'bank' => 'Banque',
                                    default => $movement['method'] ?? '—',
                                } }}</td>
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
