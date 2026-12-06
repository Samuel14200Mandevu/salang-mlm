@extends('admin.layouts.app')

@section('title', $type === 'patients' ? 'Nouveau patient' : 'Nouveau fournisseur')

@push('styles')
@include('admin.pharmacy.partials.form-styles')
@endpush

@section('content')
@php
    $isPatient = $type === 'patients';
    $backUrl = route('admin.pharmacy.registers.index', ['tab' => $type]);
@endphp

<div class="space-y-4 sm:space-y-6 pharmacy-form">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">
                {{ $isPatient ? 'Nouveau patient' : 'Nouveau fournisseur' }}
            </h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">
                {{ $isPatient ? 'Fiche patient pharmacie' : 'Fiche fournisseur pour les achats' }}
            </p>
        </div>
        @include('admin.pharmacy.partials.nav', [
            'pharmacyBackUrl' => $backUrl,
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

    @if(! $isPatient)
        <form method="POST" action="{{ route('admin.pharmacy.registers.suppliers.store') }}">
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
                           placeholder="Raison sociale ou nom du fournisseur"
                           required>
                    @error('name')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="contact">Personne de contact</label>
                        <input type="text"
                               id="contact"
                               name="contact"
                               value="{{ old('contact') }}"
                               class="form-control @error('contact') is-invalid @enderror"
                               placeholder="Nom du contact">
                        @error('contact')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group">
                        <label for="phone">Téléphone</label>
                        <input type="tel"
                               id="phone"
                               name="phone"
                               value="{{ old('phone') }}"
                               class="form-control @error('phone') is-invalid @enderror"
                               placeholder="+243 …">
                        @error('phone')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="form-section">
                <div class="form-section-title">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                    Coordonnées
                </div>

                <div class="form-group">
                    <label for="address">Adresse</label>
                    <input type="text"
                           id="address"
                           name="address"
                           value="{{ old('address') }}"
                           class="form-control @error('address') is-invalid @enderror"
                           placeholder="Ville, avenue, n°…">
                    @error('address')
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
                              placeholder="Conditions, délais, remarques…">{{ old('notes') }}</textarea>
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
    @else
        <form method="POST" action="{{ route('admin.pharmacy.registers.patients.store') }}">
            @csrf

            <div class="form-section">
                <div class="form-section-title">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                    </svg>
                    Identité
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="name">Nom <span class="required">*</span></label>
                        <input type="text"
                               id="name"
                               name="name"
                               value="{{ old('name') }}"
                               class="form-control @error('name') is-invalid @enderror"
                               placeholder="Nom et prénom"
                               required>
                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group">
                        <label for="phone">Téléphone</label>
                        <input type="tel"
                               id="phone"
                               name="phone"
                               value="{{ old('phone') }}"
                               class="form-control @error('phone') is-invalid @enderror"
                               placeholder="+243 …">
                        @error('phone')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="form-section">
                <div class="form-section-title">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                    Assurance
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="insurer_id">Mutuelle / assurance</label>
                        <select id="insurer_id" name="insurer_id" class="form-control @error('insurer_id') is-invalid @enderror">
                            <option value="">Sans assurance</option>
                            @foreach($insurers as $i)
                                <option value="{{ $i->id }}" @selected(old('insurer_id') == $i->id)>
                                    {{ $i->name }} ({{ number_format($i->coverage_rate * 100, 0) }}%)
                                </option>
                            @endforeach
                        </select>
                        @error('insurer_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group">
                        <label for="member_number">N° affilié</label>
                        <input type="text"
                               id="member_number"
                               name="member_number"
                               value="{{ old('member_number') }}"
                               class="form-control @error('member_number') is-invalid @enderror"
                               placeholder="Numéro d’affiliation">
                        @error('member_number')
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
                              placeholder="Antécédents, remarques…">{{ old('notes') }}</textarea>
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
    @endif
</div>
@endsection
