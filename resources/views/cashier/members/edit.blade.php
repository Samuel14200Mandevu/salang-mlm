@extends('cashier.layouts.app')

@section('title', 'Modifier le membre')

@section('content')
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

    <form method="POST" action="{{ route('cashier.members.update', $member->id) }}"
          class="bg-[var(--bg-card)] border border-[var(--border-color)] rounded-[var(--radius-md)] p-4 sm:p-6 space-y-4">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2">
                <label class="form-label" for="name">Nom complet *</label>
                <input id="name" type="text" name="name" value="{{ old('name', $member->name) }}" class="form-control" required autocomplete="name">
            </div>

            <div>
                <label class="form-label" for="email">Email *</label>
                <input id="email" type="email" name="email" value="{{ old('email', $member->email) }}" class="form-control" required autocomplete="email">
            </div>

            <div>
                <label class="form-label" for="phone">Téléphone</label>
                <input id="phone" type="text" name="phone" value="{{ old('phone', $member->phone) }}" class="form-control" autocomplete="tel">
            </div>

            <div>
                <label class="form-label" for="country">Pays</label>
                <input id="country" type="text" name="country" value="{{ old('country', $member->country) }}" class="form-control" autocomplete="country-name">
            </div>

            <div>
                <label class="form-label" for="city">Ville</label>
                <input id="city" type="text" name="city" value="{{ old('city', $member->city) }}" class="form-control" autocomplete="address-level2">
            </div>

            <div class="sm:col-span-2">
                <label class="form-label" for="address">Adresse</label>
                <textarea id="address" name="address" rows="2" class="form-control" autocomplete="street-address">{{ old('address', $member->address) }}</textarea>
            </div>
        </div>

        <div class="border-t border-[var(--border-color)] pt-4 space-y-3">
            <p class="text-sm font-semibold text-[var(--text-primary)]">Mot de passe (optionnel)</p>
            <p class="text-xs text-[var(--text-secondary)]">Laissez vide pour ne pas changer le mot de passe.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="form-label" for="password">Nouveau mot de passe</label>
                    <input id="password" type="password" name="password" class="form-control" autocomplete="new-password">
                </div>
                <div>
                    <label class="form-label" for="password_confirmation">Confirmation</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password">
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="btn btn-primary">Enregistrer</button>
            <a href="{{ route('cashier.members.show', $member->id) }}" class="btn btn-outline">Annuler</a>
        </div>
    </form>

    <p class="text-xs text-[var(--text-tertiary)]">
        Code membre, grade, package et parrain ne sont pas modifiables ici — demandez à un administrateur si besoin.
    </p>
</div>
@endsection
