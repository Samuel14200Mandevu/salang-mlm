@extends('cashier.layouts.app')

@section('title', 'Modifier le membre')

@section('content')
@php
    $birthDate = old('birth_date', optional($member->birth_date)->toDateString());
    $gender = old('gender', $member->gender);
@endphp
<div class="max-w-3xl mx-auto space-y-4">

    <div class="admin-page-header page-header md:hidden animate-fadeInUp">
        <div class="admin-mobile-page-head is-mobile-banner">
            <div class="admin-title-banner__text">
                <h1 class="page-title">Modifier</h1>
                <p class="page-subtitle">{{ $member->name }} · {{ $member->sponsor_id ?? ('#'.$member->id) }}</p>
            </div>
            <div class="admin-title-banner__tools admin-title-banner__tools--member-show">
                <a href="{{ route('cashier.members.show', $member->id) }}" class="btn btn-outline btn-sm btn-round-icon" title="Retour" aria-label="Retour">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                </a>
            </div>
        </div>
    </div>

    <div class="hidden md:flex items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">Modifier le membre</h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">
                {{ $member->name }} · {{ $member->sponsor_id ?? ('#'.$member->id) }}
            </p>
        </div>
        <a href="{{ route('cashier.members.show', $member->id) }}" class="btn btn-outline btn-sm">← Retour</a>
    </div>

    @if($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-md p-3 text-red-800 text-sm">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('cashier.members.update', $member->id) }}" class="space-y-4">
        @csrf
        @method('PUT')

        {{-- Informations personnelles (comme adhésion) --}}
        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                </svg>
                Informations personnelles
            </div>

            <div class="form-group">
                <label for="name">Nom complet <span class="required">*</span></label>
                <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $member->name) }}" required autocomplete="name">
                @error('name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="birth_date">Date de naissance</label>
                    <input type="date" id="birth_date" name="birth_date" class="form-control" value="{{ $birthDate }}">
                </div>
                <div class="form-group">
                    <label for="gender">Sexe</label>
                    <select id="gender" name="gender" class="form-control">
                        <option value="">Sélectionner</option>
                        <option value="male" {{ $gender === 'male' ? 'selected' : '' }}>Masculin</option>
                        <option value="female" {{ $gender === 'female' ? 'selected' : '' }}>Féminin</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="address">Adresse</label>
                <input type="text" id="address" name="address" class="form-control" value="{{ old('address', $member->address) }}" autocomplete="street-address">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="phone">Téléphone <span class="required">*</span></label>
                    <input type="tel" id="phone" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $member->phone) }}" required autocomplete="tel">
                    @error('phone')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="form-group">
                    <label for="email">Email <span class="required">*</span></label>
                    <input type="email" id="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $member->email) }}" required autocomplete="email">
                    @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="city">Ville</label>
                    <input type="text" id="city" name="city" class="form-control" value="{{ old('city', $member->city) }}" autocomplete="address-level2">
                </div>
                <div class="form-group">
                    <label for="country">Pays</label>
                    <input type="text" id="country" name="country" class="form-control" value="{{ old('country', $member->country) }}" autocomplete="country-name">
                </div>
            </div>

            <div class="form-group">
                <label for="profession">Profession</label>
                <input type="text" id="profession" name="profession" class="form-control" value="{{ old('profession', $member->profession) }}">
            </div>

            <div class="form-group">
                <label for="identity_number">Numéro d'identité</label>
                <input type="text" id="identity_number" name="identity_number" class="form-control" value="{{ old('identity_number', $member->identity_number) }}">
            </div>
        </div>

        {{-- Coordonnées bancaires (comme adhésion) --}}
        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                </svg>
                Coordonnées bancaires
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="bank_name">Nom de la banque</label>
                    <input type="text" id="bank_name" name="bank_name" class="form-control" value="{{ old('bank_name', $member->bank_name) }}">
                </div>
                <div class="form-group">
                    <label for="account_number">Numéro de compte</label>
                    <input type="text" id="account_number" name="account_number" class="form-control" value="{{ old('account_number', $member->account_number) }}">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="account_holder">Nom du titulaire</label>
                    <input type="text" id="account_holder" name="account_holder" class="form-control" value="{{ old('account_holder', $member->account_holder) }}">
                </div>
                <div class="form-group">
                    <label for="mobile_money">Mobile Money</label>
                    <input type="text" id="mobile_money" name="mobile_money" class="form-control" value="{{ old('mobile_money', $member->mobile_money) }}">
                </div>
            </div>
        </div>

        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                </svg>
                Mot de passe (optionnel)
            </div>
            <p class="text-xs text-[var(--text-secondary)] mb-3">Laissez vide pour ne pas changer le mot de passe.</p>
            <div class="form-row">
                <div class="form-group">
                    <label for="password">Nouveau mot de passe</label>
                    <input id="password" type="password" name="password" class="form-control" autocomplete="new-password">
                </div>
                <div class="form-group">
                    <label for="password_confirmation">Confirmation</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password">
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary">Enregistrer</button>
            <a href="{{ route('cashier.members.show', $member->id) }}" class="btn btn-outline">Annuler</a>
        </div>
    </form>

    <p class="text-xs text-[var(--text-tertiary)]">
        Code membre, grade, package et parrain ne sont pas modifiables ici — demandez à un administrateur si besoin.
    </p>
</div>
@endsection
