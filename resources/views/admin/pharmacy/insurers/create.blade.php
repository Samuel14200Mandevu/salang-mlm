@extends('admin.layouts.app')

@section('title', 'Nouvelle assurance')

@push('styles')
@include('admin.pharmacy.partials.form-styles')
@endpush

@section('content')
<div class="space-y-4 sm:space-y-6 pharmacy-form">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">Nouvelle assurance</h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">Saisie d’une mutuelle / assurance partenaire</p>
        </div>
        @include('admin.pharmacy.partials.nav', [
            'pharmacyBackUrl' => route('admin.pharmacy.insurers.index'),
            'pharmacyBackLabel' => 'Retour',
        ])
    </div>

    @if($errors->any())
        <div class="p-3 salang-flash-error border rounded-lg text-sm">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.pharmacy.insurers.store') }}" id="pharmacyInsurerForm">
        @csrf

        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
                Identité
            </div>

            <div class="form-group">
                <label for="name">Nom <span class="required">*</span></label>
                <input type="text"
                       id="name"
                       name="name"
                       value="{{ old('name') }}"
                       class="form-control @error('name') is-invalid @enderror"
                       placeholder="Ex: INSS, MASP, etc."
                       required>
                @error('name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="form-group">
                <label for="contact">Contact</label>
                <input type="text"
                       id="contact"
                       name="contact"
                       value="{{ old('contact') }}"
                       class="form-control @error('contact') is-invalid @enderror"
                       placeholder="Téléphone ou personne de contact">
                @error('contact')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                </svg>
                Couverture
            </div>

            <div class="form-group">
                <label for="coverage_rate">Taux de couverture (0–1) <span class="required">*</span></label>
                <input type="number"
                       step="0.01"
                       min="0"
                       max="1"
                       id="coverage_rate"
                       name="coverage_rate"
                       value="{{ old('coverage_rate', '0.80') }}"
                       class="form-control @error('coverage_rate') is-invalid @enderror"
                       required>
                <div class="help-text">Ex. 0.80 = 80 % pris en charge par l’assurance.</div>
                @error('coverage_rate')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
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
                          placeholder="Conditions particulières, plafonds…">{{ old('notes') }}</textarea>
                @error('notes')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <button type="submit" class="btn-submit">
            <svg class="inline-block w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            Enregistrer
        </button>
    </form>
</div>
@endsection
