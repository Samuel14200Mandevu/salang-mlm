@extends('admin.layouts.app')

@section('title', 'Nouveau mouvement de caisse')

@push('styles')
@include('admin.pharmacy.partials.form-styles')
@endpush

@section('content')
<div class="space-y-4 sm:space-y-6 pharmacy-form">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">Nouveau mouvement</h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">Entrée ou sortie de caisse pharmacie</p>
        </div>
        @include('admin.pharmacy.partials.nav', [
            'pharmacyBackUrl' => route('admin.pharmacy.cash.index'),
            'pharmacyBackLabel' => 'Retour',
        ])
    </div>

    @if($errors->any() || session('error'))
        <div class="p-3 salang-flash-error border rounded-lg text-sm">
            {{ session('error') }}
            <ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.pharmacy.cash.store') }}" id="pharmacyCashForm">
        @csrf

        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
                Informations du mouvement
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="entry_date">Date <span class="required">*</span></label>
                    <input type="date"
                           id="entry_date"
                           name="entry_date"
                           value="{{ old('entry_date', now()->toDateString()) }}"
                           class="form-control @error('entry_date') is-invalid @enderror"
                           required>
                    @error('entry_date')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="form-group">
                    <label for="category">Catégorie <span class="required">*</span></label>
                    <select id="category"
                            name="category"
                            class="form-control @error('category') is-invalid @enderror"
                            required>
                        @foreach($categories as $k => $label)
                            <option value="{{ $k }}" @selected(old('category') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <div class="form-group">
                <label for="label">Libellé <span class="required">*</span></label>
                <input type="text"
                       id="label"
                       name="label"
                       value="{{ old('label') }}"
                       class="form-control @error('label') is-invalid @enderror"
                       placeholder="Ex: Versement banque"
                       required>
                @error('label')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                Montants
            </div>

            <p class="text-sm text-[var(--text-secondary)] mb-3">Indiquez une entrée, une sortie, ou les deux si besoin.</p>

            <div class="form-row">
                <div class="form-group">
                    <label for="amount_in">Entrée ($)</label>
                    <input type="number"
                           step="0.01"
                           min="0"
                           id="amount_in"
                           name="amount_in"
                           value="{{ old('amount_in') }}"
                           class="form-control @error('amount_in') is-invalid @enderror"
                           placeholder="0.00">
                    @error('amount_in')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="form-group">
                    <label for="amount_out">Sortie ($)</label>
                    <input type="number"
                           step="0.01"
                           min="0"
                           id="amount_out"
                           name="amount_out"
                           value="{{ old('amount_out') }}"
                           class="form-control @error('amount_out') is-invalid @enderror"
                           placeholder="0.00">
                    @error('amount_out')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                Notes
            </div>

            <div class="form-group">
                <label for="notes">Commentaire</label>
                <textarea id="notes"
                          name="notes"
                          rows="3"
                          class="form-control @error('notes') is-invalid @enderror"
                          maxlength="2000"
                          placeholder="Détails supplémentaires…">{{ old('notes') }}</textarea>
                @error('notes')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <button type="submit" class="btn-submit" id="cashSubmitBtn">
            <svg class="inline-block w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            Enregistrer
        </button>
    </form>

    <form method="POST" action="{{ route('admin.pharmacy.cash.float') }}">
        @csrf
        @method('PUT')

        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
                Fond de caisse
            </div>

            <p class="text-sm text-[var(--text-secondary)] mb-3">Montant d’ouverture, comme le rapport caisse caissier.</p>

            <div class="form-group">
                <label for="cash_float">Montant ($) <span class="required">*</span></label>
                <input type="number"
                       step="0.01"
                       min="0"
                       id="cash_float"
                       name="cash_float"
                       value="{{ old('cash_float', $cashFloat) }}"
                       class="form-control @error('cash_float') is-invalid @enderror"
                       required>
                @error('cash_float')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <button type="submit" class="btn-submit btn-submit-secondary">
            Mettre à jour le fond
        </button>
    </form>
</div>
@endsection
