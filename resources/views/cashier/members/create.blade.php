@extends('cashier.layouts.app')

@section('title', 'Formulaire d\'adhésion')

@section('content')
@php
    $guest = $activityEntry ?? null;
    $client = $posClient ?? null;
    $prefillName = old('name', $guest?->displayName() ?? $client?->name);
    $prefillPhone = old('phone', $guest?->participant_phone ?? $client?->phone);
    $prefillEmail = old('email', $guest?->participant_email ?? $client?->email);
    $prefillBirth = old('birth_date', $guest?->participant_birth_date?->toDateString() ?? $client?->birth_date?->toDateString());
    $prefillGender = old('gender', $guest?->participant_gender ?? $client?->gender);
    $prefillAddress = old('address', $guest?->participant_address ?? $client?->address);
    $prefillProfession = old('profession', $guest?->participant_profession ?? $client?->profession);
    $prefillIdentity = old('identity_number', $guest?->participant_identity_number ?? $client?->identity_number);
    $prefillSponsorCode = old(
        'sponsor_code',
        $guest?->member_code
            ?? $guest?->member?->sponsor_id
            ?? $client?->parrain?->sponsor_id
    );
    $prefillSponsorName = $guest?->member?->name ?? $client?->parrain?->name;
    $prefillEntryId = old('activity_entry_id', $guest?->id);
    $prefillClientId = old('pos_client_id', $client?->id);
    $guestSearchOpen = (bool) $guest || filled($prefillEntryId);
    $clientSearchOpen = (bool) $client || filled($prefillClientId);
@endphp
<div class="space-y-4 sm:space-y-6">

    {{-- EN-TÊTE : titre | Invité registre / Client POS · Retour --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">Formulaire d'adhésion</h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">Saisie des informations du distributeur</p>
        </div>
        <div class="guest-registre-header-actions flex flex-wrap items-center justify-end gap-2">
            <div class="guest-registre-toolbar">
                <button type="button"
                        id="guestSearchToggle"
                        class="btn btn-outline btn-sm guest-registre-toggle{{ $guestSearchOpen ? ' is-active' : '' }}"
                        aria-expanded="{{ $guestSearchOpen ? 'true' : 'false' }}"
                        aria-controls="guestSearchPanel"
                        title="Rechercher un invité du registre">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <span>Invité du registre</span>
                </button>

                <div id="guestSearchPanel"
                     class="guest-registre-search{{ $guestSearchOpen ? ' is-open' : '' }}"
                     aria-hidden="{{ $guestSearchOpen ? 'false' : 'true' }}">
                    <div class="sponsor-select-wrapper guest-registre-search__field">
                        <input type="text"
                               id="guest_search"
                               class="form-control"
                               autocomplete="off"
                               placeholder="Téléphone ou nom de l’invité…"
                               aria-label="Rechercher un invité du registre (téléphone ou nom)"
                               value="{{ $guest?->displayName() }}">
                        <div id="guestResults" class="sponsor-results"></div>
                    </div>
                </div>
            </div>

            <div class="guest-registre-toolbar">
                <button type="button"
                        id="clientSearchToggle"
                        class="btn btn-outline btn-sm guest-registre-toggle{{ $clientSearchOpen ? ' is-active' : '' }}"
                        aria-expanded="{{ $clientSearchOpen ? 'true' : 'false' }}"
                        aria-controls="clientSearchPanel"
                        title="Rechercher un client POS">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <span>Client POS</span>
                </button>

                <div id="clientSearchPanel"
                     class="guest-registre-search{{ $clientSearchOpen ? ' is-open' : '' }}"
                     aria-hidden="{{ $clientSearchOpen ? 'false' : 'true' }}">
                    <div class="sponsor-select-wrapper guest-registre-search__field">
                        <input type="text"
                               id="client_search"
                               class="form-control"
                               autocomplete="off"
                               placeholder="Téléphone, nom ou code client…"
                               aria-label="Rechercher un client POS (téléphone, nom ou code)"
                               value="{{ $client?->name }}">
                        <div id="clientResults" class="sponsor-results"></div>
                    </div>
                </div>
            </div>

            <a href="{{ route('cashier.members') }}" class="btn btn-secondary btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                Retour
            </a>
        </div>
    </div>

    {{-- FORMULAIRE --}}
    <form action="{{ route('cashier.members.store') }}" method="POST" id="memberForm">
        @csrf
        <input type="hidden" name="activity_entry_id" id="activity_entry_id" value="{{ $prefillEntryId }}">
        <input type="hidden" name="pos_client_id" id="pos_client_id" value="{{ $prefillClientId }}">

        <div id="guestSelected" class="sponsor-selected guest-registre-selected {{ $guest ? 'active' : '' }}">
            <div class="sponsor-avatar" id="selectedGuestAvatar">{{ $guest ? strtoupper(substr($guest->displayName(), 0, 1)) : 'I' }}</div>
            <div class="sponsor-info-text">
                <div class="sponsor-name-text" id="selectedGuestName">{{ $guest?->displayName() ?? '-' }}</div>
                <div class="sponsor-detail-text" id="selectedGuestDetail">
                    @if ($guest)
                        {{ $guest->participant_phone }}
                        @if ($guest->sheet?->activity_date)
                            · Registre {{ $guest->sheet->activity_date->format('d/m/Y') }}
                        @endif
                        · Parrain {{ $guest->member?->name }} ({{ $guest->member_code ?? $guest->member?->sponsor_id }})
                    @else
                        -
                    @endif
                </div>
            </div>
            <button type="button" class="btn-remove-sponsor" onclick="clearGuest()" title="Retirer">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <div id="clientSelected" class="sponsor-selected guest-registre-selected {{ $client ? 'active' : '' }}">
            <div class="sponsor-avatar" id="selectedClientAvatar">{{ $client ? strtoupper(substr($client->name, 0, 1)) : 'C' }}</div>
            <div class="sponsor-info-text">
                <div class="sponsor-name-text" id="selectedClientName">{{ $client?->name ?? '-' }}</div>
                <div class="sponsor-detail-text" id="selectedClientDetail">
                    @if ($client)
                        {{ $client->phone }}
                        · Client {{ $client->sponsor_id }}
                        @if ($client->parrain)
                            · Parrain {{ $client->parrain->name }} ({{ $client->parrain->sponsor_id }})
                        @endif
                    @else
                        -
                    @endif
                </div>
            </div>
            <button type="button" class="btn-remove-sponsor" onclick="clearClient()" title="Retirer">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <!-- Informations personnelles -->
        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                </svg>
                Informations personnelles
            </div>

            <div class="form-group">
                <label for="name">Nom complet <span class="required">*</span></label>
                <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ $prefillName }}">
                @error('name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="birth_date">Date de naissance</label>
                    <input type="date" id="birth_date" name="birth_date" class="form-control" value="{{ $prefillBirth }}">
                </div>
                <div class="form-group">
                    <label for="gender">Sexe</label>
                    <select id="gender" name="gender" class="form-control">
                        <option value="">Sélectionner</option>
                        <option value="male" {{ $prefillGender == 'male' ? 'selected' : '' }}>Masculin</option>
                        <option value="female" {{ $prefillGender == 'female' ? 'selected' : '' }}>Féminin</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="address">Adresse</label>
                <input type="text" id="address" name="address" class="form-control" value="{{ $prefillAddress }}">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="phone">Téléphone</label>
                    <input type="tel" id="phone" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ $prefillPhone }}">
                    @error('phone')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" class="form-control" value="{{ $prefillEmail }}">
                    <div class="help-text">Renseignez le Gmail du membre pour lui envoyer ses identifiants. Sinon : prenomnom@salanggroup.com (sans point entre prénom et nom).</div>
                </div>
            </div>

            <div class="form-group">
                <label for="profession">Profession</label>
                <input type="text" id="profession" name="profession" class="form-control" value="{{ $prefillProfession }}">
            </div>

            <div class="form-group">
                <label for="identity_number">Numéro d'identité</label>
                <input type="text" id="identity_number" name="identity_number" class="form-control" value="{{ $prefillIdentity }}">
            </div>
        </div>

        <!-- Coordonnées bancaires -->
        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                </svg>
                Coordonnées bancaires
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="bank_name">Nom de la banque</label>
                    <input type="text" id="bank_name" name="bank_name" class="form-control" value="{{ old('bank_name') }}">
                </div>
                <div class="form-group">
                    <label for="account_number">Numéro de compte</label>
                    <input type="text" id="account_number" name="account_number" class="form-control" value="{{ old('account_number') }}">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="account_holder">Nom du titulaire</label>
                    <input type="text" id="account_holder" name="account_holder" class="form-control" value="{{ old('account_holder') }}">
                </div>
                <div class="form-group">
                    <label for="mobile_money">Mobile Money</label>
                    <input type="text" id="mobile_money" name="mobile_money" class="form-control" value="{{ old('mobile_money') }}">
                </div>
            </div>
        </div>

        <!-- Package d'adhésion -->
        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                </svg>
                Package d'adhésion <span class="required">*</span>
            </div>

            <p class="text-sm text-[var(--text-secondary)] mb-3">Sélectionnez le package pour déterminer le grade et les PV initiaux.</p>

            <div class="form-group">
                <label for="package_id">Package <span class="required">*</span></label>
                <select id="package_id" name="package_id" class="form-control @error('package_id') is-invalid @enderror" required>
                    <option value="">-- Sélectionnez --</option>
                    @foreach($packages as $package)
                        @php
                            $rank = \App\Models\Rank::where('min_pv', '<=', ($package->pv_value ?? 0))
                                ->where('is_active', true)
                                ->orderBy('min_pv', 'desc')
                                ->first();
                            $rankName = $rank->name ?? 'Distributeur';
                            $rankLevel = $rank->level ?? 1;
                        @endphp
                        <option value="{{ $package->id }}" 
                                data-pv="{{ $package->pv_value ?? 0 }}"
                                data-rank="{{ $rankName }}"
                                data-rank-level="{{ $rankLevel }}"
                                data-price="{{ $package->price ?? 0 }}"
                                {{ (int) old('package_id', $selectedPackageId ?? 0) === (int) $package->id ? 'selected' : '' }}>
                            {{ $package->name }} 
                            @if($package->price) - ${{ number_format($package->price, 2) }} @endif
                            @if($package->pv_value) - {{ $package->pv_value }} PV @endif
                            @if($rankName) - {{ $rankName }} @endif
                        </option>
                    @endforeach
                </select>
                @error('package_id')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div id="packagePreview" class="package-preview" style="display: none;">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    <div>
                        <span class="text-xs text-[var(--text-secondary)]">Package</span>
                        <p class="font-semibold text-sm" id="previewName">-</p>
                    </div>
                    <div>
                        <span class="text-xs text-[var(--text-secondary)]">Prix</span>
                        <p class="font-semibold text-sm text-[var(--success)]" id="previewPrice">-</p>
                    </div>
                    <div>
                        <span class="text-xs text-[var(--text-secondary)]">PV</span>
                        <p class="font-semibold text-sm text-[var(--primary-navy)]" id="previewPV">-</p>
                    </div>
                    <div>
                        <span class="text-xs text-[var(--text-secondary)]">Grade</span>
                        <p class="font-semibold text-sm text-[var(--info)]" id="previewRank">-</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sélection du parrain -->
        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
                Parrain <span class="required">*</span>
            </div>

            <div class="form-group sponsor-select-wrapper">
                <label for="sponsor_search">Recherche par code parrain</label>
                <div>
                    <input type="text" id="sponsor_search" class="form-control" autocomplete="off" placeholder="Code parrain...">
                    <div id="sponsorResults" class="sponsor-results"></div>
                </div>
                <input type="hidden" id="sponsor_id" name="sponsor_code" value="{{ $prefillSponsorCode }}">
                @error('sponsor_code')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div id="sponsorSelected" class="sponsor-selected {{ $prefillSponsorCode ? 'active' : '' }}">
                <div class="sponsor-avatar" id="selectedAvatar">{{ $prefillSponsorName ? strtoupper(substr($prefillSponsorName, 0, 1)) : 'S' }}</div>
                <div class="sponsor-info-text">
                    <div class="sponsor-name-text" id="selectedName">{{ $prefillSponsorName ?? '-' }}</div>
                    <div class="sponsor-detail-text" id="selectedDetail">
                        @if ($prefillSponsorCode)
                            Code: {{ $prefillSponsorCode }}
                        @else
                            -
                        @endif
                    </div>
                </div>
                <button type="button" class="btn-remove-sponsor" onclick="clearSponsor()" title="Changer">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <fieldset class="mt-4">
                <legend class="text-sm font-semibold mb-2">Versement de la commission <span class="required">*</span></legend>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <label class="cursor-pointer">
                        <input type="radio" name="sponsor_commission_payout" value="cash" class="peer sr-only"
                               {{ old('sponsor_commission_payout', 'cash') === 'cash' ? 'checked' : '' }} required>
                        <div class="border-2 border-[var(--border-color)] rounded-md p-3 peer-checked:border-[var(--primary)] peer-checked:bg-blue-50 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[var(--primary)] transition-all">
                            <span class="text-sm font-semibold">Espèces au parrain</span>
                            <p class="text-xs text-[var(--text-tertiary)] mt-1">Le montant sort de la caisse du jour.</p>
                        </div>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="sponsor_commission_payout" value="wallet" class="peer sr-only"
                               {{ old('sponsor_commission_payout') === 'wallet' ? 'checked' : '' }}>
                        <div class="border-2 border-[var(--border-color)] rounded-md p-3 peer-checked:border-[var(--primary)] peer-checked:bg-blue-50 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[var(--primary)] transition-all">
                            <span class="text-sm font-semibold">Portefeuille du parrain</span>
                            <p class="text-xs text-[var(--text-tertiary)] mt-1">Crédit direct. L’espèce reste dans la caisse.</p>
                        </div>
                    </label>
                </div>
            </fieldset>
            @error('sponsor_commission_payout')
                <div class="invalid-feedback" style="display:block;">{{ $message }}</div>
            @enderror
        </div>

        <!-- Code membre -->
        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                </svg>
                Code membre <span class="required">*</span>
            </div>

            <div class="form-group">
                <label for="member_code">Code</label>
                <div class="form-row" style="gap: 0.5rem;">
                    <div style="flex: 1;">
                        <input type="text" id="member_code" name="member_code"
                               class="form-control @error('member_code') is-invalid @enderror"
                               value="{{ old('member_code') }}"
                               required
                               style="text-transform: uppercase; font-family: monospace; letter-spacing: 0.5px;">
                        @error('member_code')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <button type="button" class="btn btn-secondary" onclick="generateMemberCode()" style="white-space: nowrap; padding: 0.5rem 1rem;">
                        <svg class="w-4 h-4 inline-block" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        Générer
                    </button>
                </div>
                <div id="codeValidation" class="code-validation">
                    <span id="codeValidationMessage">Vérification...</span>
                </div>
                <div class="help-text">Le code doit être unique et contenir 6 chiffres.</div>
            </div>
        </div>

        <!-- Signature -->
        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>
                </svg>
                Signature <span class="required">*</span>
            </div>

            <div class="form-row-3">
                <div class="form-group">
                    <label for="signature_name">Nom du signataire <span class="required">*</span></label>
                    <input type="text" id="signature_name" name="signature_name" class="form-control @error('signature_name') is-invalid @enderror" value="{{ old('signature_name') }}" required>
                    @error('signature_name')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="form-group">
                    <label for="signature_date">Date <span class="required">*</span></label>
                    <input type="date" id="signature_date" name="signature_date" class="form-control @error('signature_date') is-invalid @enderror" value="{{ old('signature_date', date('Y-m-d')) }}" required>
                    @error('signature_date')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="form-group">
                    <label for="signature_location">Lieu</label>
                    <input type="text" id="signature_location" name="signature_location" class="form-control" value="{{ old('signature_location', '') }}">
                </div>
            </div>

            <div class="text-sm text-[var(--text-tertiary)]" style="padding: 0.5rem; background: var(--bg-secondary); border-radius: 4px;">
                <svg class="inline-block w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                Le membre a signé le document physique.
            </div>
        </div>

        <!-- Entreprise -->
        <div class="section-company">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
                Réservé à l'entreprise
                <span style="margin-left: auto; font-size: 0.7rem; font-weight: 400; color: var(--text-tertiary);">
                    Attribution par le caissier
                </span>
            </div>

            <div class="form-row-3">
                <div class="form-group">
                    <label>Date d'activation</label>
                    <input type="text" class="form-control" value="{{ date('d/m/Y') }}" disabled>
                </div>
                <div class="form-group">
                    <label>Validation</label>
                    <input type="text" class="form-control" value="Validé" disabled style="color: var(--success); font-weight: 600;">
                </div>
                <div class="form-group">
                    <label>Statut</label>
                    <input type="text" class="form-control" value="Actif" disabled style="color: var(--success); font-weight: 600;">
                </div>
            </div>

            <div class="form-group" style="margin-top: 0.5rem;">
                <label>Responsable</label>
                <div style="display: flex; align-items: center; gap: 0.75rem; padding: 0.5rem 0.75rem; background: rgba(30, 93, 173, 0.06); border-radius: 6px; border: 1px solid rgba(30, 93, 173, 0.10);">
                    <div style="width: 2.5rem; height: 2.5rem; border-radius: 4px; background: var(--primary-navy); display: flex; align-items: center; justify-content: center; color: white; font-weight: 700; font-size: 1rem; flex-shrink: 0;">
                        {{ strtoupper(substr(auth()->user()?->name, 0, 1)) }}
                    </div>
                    <div style="flex: 1;">
                        <div style="font-weight: 600; color: var(--text-primary);">
                            {{ auth()->user()?->name }}
                        </div>
                        <div style="font-size: 0.75rem; color: var(--text-secondary);">
                            {{ auth()->user()?->email }}
                            @if(auth()->user()?->phone)
                                · {{ auth()->user()?->phone }}
                            @endif
                        </div>
                    </div>
                    <span style="font-size: 0.65rem; font-weight: 600; color: var(--primary-navy); background: rgba(30, 93, 173, 0.08); padding: 0.125rem 0.5rem; border-radius: 4px;">
                        CAISSIER
                    </span>
                </div>
                <input type="hidden" name="cashier_id" value="{{ auth()->id() }}">
                <input type="hidden" name="cashier_name" value="{{ auth()->user()?->name }}">
                <input type="hidden" name="cashier_email" value="{{ auth()->user()?->email }}">
                <div class="help-text">Le caissier est automatiquement enregistré comme responsable.</div>
            </div>
        </div>

        <button type="submit" class="btn-submit" id="submitBtn">
            <svg class="inline-block w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            Enregistrer
        </button>
    </form>
</div>
@endsection

@push('scripts')
<script>
const guestSearchInput = document.getElementById('guest_search');
const guestResults = document.getElementById('guestResults');
const guestSelected = document.getElementById('guestSelected');
const activityEntryInput = document.getElementById('activity_entry_id');
const guestSearchToggle = document.getElementById('guestSearchToggle');
const guestSearchPanel = document.getElementById('guestSearchPanel');
const clientSearchInput = document.getElementById('client_search');
const clientResults = document.getElementById('clientResults');
const clientSelected = document.getElementById('clientSelected');
const posClientInput = document.getElementById('pos_client_id');
const clientSearchToggle = document.getElementById('clientSearchToggle');
const clientSearchPanel = document.getElementById('clientSearchPanel');
let guestSearchTimeout = null;
let clientSearchTimeout = null;
const guestLookup = {};
const clientLookup = {};

function escapeGuestHtml(value) {
    return String(value || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function closeGuestSearchUi() {
    if (!guestSearchToggle || !guestSearchPanel) return;
    guestSearchPanel.classList.remove('is-open');
    guestSearchToggle.classList.remove('is-active');
    guestSearchToggle.setAttribute('aria-expanded', 'false');
    guestSearchPanel.setAttribute('aria-hidden', 'true');
    if (guestResults) guestResults.classList.remove('show');
}

function closeClientSearchUi() {
    if (!clientSearchToggle || !clientSearchPanel) return;
    clientSearchPanel.classList.remove('is-open');
    clientSearchToggle.classList.remove('is-active');
    clientSearchToggle.setAttribute('aria-expanded', 'false');
    clientSearchPanel.setAttribute('aria-hidden', 'true');
    if (clientResults) clientResults.classList.remove('show');
}

function setGuestSearchOpen(open) {
    if (!guestSearchToggle || !guestSearchPanel) return;
    if (open) closeClientSearchUi();
    guestSearchPanel.classList.toggle('is-open', open);
    guestSearchToggle.classList.toggle('is-active', open);
    guestSearchToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    guestSearchPanel.setAttribute('aria-hidden', open ? 'false' : 'true');
    if (open && guestSearchInput) {
        requestAnimationFrame(() => guestSearchInput.focus());
    } else if (guestResults) {
        guestResults.classList.remove('show');
    }
}

function setClientSearchOpen(open) {
    if (!clientSearchToggle || !clientSearchPanel) return;
    if (open) closeGuestSearchUi();
    clientSearchPanel.classList.toggle('is-open', open);
    clientSearchToggle.classList.toggle('is-active', open);
    clientSearchToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    clientSearchPanel.setAttribute('aria-hidden', open ? 'false' : 'true');
    if (open && clientSearchInput) {
        requestAnimationFrame(() => clientSearchInput.focus());
    } else if (clientResults) {
        clientResults.classList.remove('show');
    }
}

function applyGuest(guest) {
    if (!guest) return;

    clearClient(false);
    activityEntryInput.value = guest.id || '';
    document.getElementById('name').value = guest.name || '';
    document.getElementById('phone').value = guest.phone || '';
    document.getElementById('email').value = guest.email || '';
    document.getElementById('birth_date').value = guest.birth_date || '';
    document.getElementById('gender').value = guest.gender || '';
    document.getElementById('address').value = guest.address || '';
    document.getElementById('profession').value = guest.profession || '';
    document.getElementById('identity_number').value = guest.identity_number || '';

    document.getElementById('selectedGuestAvatar').textContent = (guest.name || 'I').charAt(0).toUpperCase();
    document.getElementById('selectedGuestName').textContent = guest.name || '-';
    const guestDetails = [];
    if (guest.phone) guestDetails.push(guest.phone);
    if (guest.activity_date) guestDetails.push('Registre ' + guest.activity_date);
    if (guest.member_name) guestDetails.push('Parrain ' + guest.member_name + (guest.member_code ? ' (' + guest.member_code + ')' : ''));
    document.getElementById('selectedGuestDetail').textContent = guestDetails.join(' · ') || '-';
    guestSelected.classList.add('active');

    if (guest.member_code) {
        selectSponsor(
            guest.member_code,
            guest.member_name || guest.member_code,
            '',
            ''
        );
    }

    guestResults.classList.remove('show');
    if (guestSearchInput) guestSearchInput.value = guest.name || '';
    setGuestSearchOpen(false);
    if (typeof validateForm === 'function') validateForm();
}

function applyClient(client) {
    if (!client) return;

    clearGuest(false);
    posClientInput.value = client.id || '';
    document.getElementById('name').value = client.name || '';
    document.getElementById('phone').value = client.phone || '';
    document.getElementById('email').value = client.email || '';
    document.getElementById('birth_date').value = client.birth_date || '';
    document.getElementById('gender').value = client.gender || '';
    document.getElementById('address').value = client.address || '';
    document.getElementById('profession').value = client.profession || '';
    document.getElementById('identity_number').value = client.identity_number || '';

    document.getElementById('selectedClientAvatar').textContent = (client.name || 'C').charAt(0).toUpperCase();
    document.getElementById('selectedClientName').textContent = client.name || '-';
    const clientDetails = [];
    if (client.phone) clientDetails.push(client.phone);
    if (client.client_code) clientDetails.push('Client ' + client.client_code);
    if (client.member_name) clientDetails.push('Parrain ' + client.member_name + (client.member_code ? ' (' + client.member_code + ')' : ''));
    document.getElementById('selectedClientDetail').textContent = clientDetails.join(' · ') || '-';
    clientSelected.classList.add('active');

    if (client.member_code) {
        selectSponsor(
            client.member_code,
            client.member_name || client.member_code,
            '',
            ''
        );
    }

    clientResults.classList.remove('show');
    if (clientSearchInput) clientSearchInput.value = client.name || '';
    setClientSearchOpen(false);
    if (typeof validateForm === 'function') validateForm();
}

function clearGuest(resetSearch = true) {
    activityEntryInput.value = '';
    guestSelected.classList.remove('active');
    if (resetSearch && guestSearchInput) guestSearchInput.value = '';
    if (guestResults) guestResults.classList.remove('show');
}

function clearClient(resetSearch = true) {
    posClientInput.value = '';
    clientSelected.classList.remove('active');
    if (resetSearch && clientSearchInput) clientSearchInput.value = '';
    if (clientResults) clientResults.classList.remove('show');
}

if (guestSearchToggle && guestSearchPanel) {
    guestSearchToggle.addEventListener('click', function () {
        const open = !guestSearchPanel.classList.contains('is-open');
        setGuestSearchOpen(open);
    });
}

if (clientSearchToggle && clientSearchPanel) {
    clientSearchToggle.addEventListener('click', function () {
        const open = !clientSearchPanel.classList.contains('is-open');
        setClientSearchOpen(open);
    });
}

if (guestSearchInput) {
    guestSearchInput.addEventListener('input', function () {
        const query = this.value.trim();
        clearTimeout(guestSearchTimeout);
        if (query.length < 2) {
            guestResults.classList.remove('show');
            return;
        }
        guestSearchTimeout = setTimeout(() => {
            fetch('{{ route("cashier.members.activity-guests") }}?q=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json' }
            })
                .then(r => r.json())
                .then(data => {
                    if (!Array.isArray(data) || data.length === 0) {
                        guestResults.innerHTML = '<div class="result-item" style="justify-content:center; color: var(--text-tertiary);">Aucun invité trouvé</div>';
                        guestResults.classList.add('show');
                        return;
                    }
                    guestResults.innerHTML = data.map(guest => {
                        guestLookup[guest.id] = guest;
                        const details = [guest.phone, guest.activity_date ? ('Registre ' + guest.activity_date) : null, guest.member_name]
                            .filter(Boolean).join(' · ');
                        return `<div class="result-item" data-guest-id="${guest.id}">
                            <div class="avatar-sm">${escapeGuestHtml((guest.name || '?').charAt(0).toUpperCase())}</div>
                            <div class="result-info">
                                <div class="result-name">${escapeGuestHtml(guest.name || '')}</div>
                                <div class="result-detail">${escapeGuestHtml(details)}</div>
                            </div>
                            <span class="result-code">${escapeGuestHtml(guest.member_code || '')}</span>
                        </div>`;
                    }).join('');
                    guestResults.classList.add('show');
                    guestResults.querySelectorAll('.result-item[data-guest-id]').forEach(el => {
                        el.addEventListener('click', () => {
                            applyGuest(guestLookup[el.getAttribute('data-guest-id')]);
                        });
                    });
                })
                .catch(() => {
                    guestResults.innerHTML = '<div class="result-item" style="justify-content:center; color: var(--danger);">Erreur de recherche</div>';
                    guestResults.classList.add('show');
                });
        }, 300);
    });
}

if (clientSearchInput) {
    clientSearchInput.addEventListener('input', function () {
        const query = this.value.trim();
        clearTimeout(clientSearchTimeout);
        if (query.length < 2) {
            clientResults.classList.remove('show');
            return;
        }
        clientSearchTimeout = setTimeout(() => {
            fetch('{{ route("cashier.members.pos-clients") }}?q=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json' }
            })
                .then(r => r.json())
                .then(data => {
                    if (!Array.isArray(data) || data.length === 0) {
                        clientResults.innerHTML = '<div class="result-item" style="justify-content:center; color: var(--text-tertiary);">Aucun client trouvé</div>';
                        clientResults.classList.add('show');
                        return;
                    }
                    clientResults.innerHTML = data.map(client => {
                        clientLookup[client.id] = client;
                        const details = [client.phone, client.client_code ? ('Client ' + client.client_code) : null, client.member_name]
                            .filter(Boolean).join(' · ');
                        return `<div class="result-item" data-client-id="${client.id}">
                            <div class="avatar-sm">${escapeGuestHtml((client.name || '?').charAt(0).toUpperCase())}</div>
                            <div class="result-info">
                                <div class="result-name">${escapeGuestHtml(client.name || '')}</div>
                                <div class="result-detail">${escapeGuestHtml(details)}</div>
                            </div>
                            <span class="result-code">${escapeGuestHtml(client.client_code || '')}</span>
                        </div>`;
                    }).join('');
                    clientResults.classList.add('show');
                    clientResults.querySelectorAll('.result-item[data-client-id]').forEach(el => {
                        el.addEventListener('click', () => {
                            applyClient(clientLookup[el.getAttribute('data-client-id')]);
                        });
                    });
                })
                .catch(() => {
                    clientResults.innerHTML = '<div class="result-item" style="justify-content:center; color: var(--danger);">Erreur de recherche</div>';
                    clientResults.classList.add('show');
                });
        }, 300);
    });
}

function generateMemberCode() {
    let code = '';
    for (let i = 0; i < 6; i++) {
        code += Math.floor(Math.random() * 10);
    }
    document.getElementById('member_code').value = code;
    document.getElementById('member_code').focus();
    document.getElementById('member_code').select();
    checkMemberCode(code);
}

document.addEventListener('DOMContentLoaded', function() {
    const packageSelect = document.getElementById('package_id');
    const preview = document.getElementById('packagePreview');
    const previewName = document.getElementById('previewName');
    const previewPrice = document.getElementById('previewPrice');
    const previewPV = document.getElementById('previewPV');
    const previewRank = document.getElementById('previewRank');

    if (packageSelect) {
        function refreshPackagePreview() {
            const selectedOption = packageSelect.options[packageSelect.selectedIndex];
            if (packageSelect.value) {
                preview.style.display = 'block';
                previewName.textContent = selectedOption.text.split(' - ')[0] || '-';
                previewPrice.textContent = '$' + parseFloat(selectedOption.dataset.price || 0).toFixed(2);
                previewPV.textContent = selectedOption.dataset.pv || '0';
                previewRank.textContent = selectedOption.dataset.rank || 'Distributeur';
            } else {
                preview.style.display = 'none';
            }
        }
        packageSelect.addEventListener('change', refreshPackagePreview);
        // Prérempli depuis le POS (?package_id=)
        refreshPackagePreview();
    }
});

const memberCodeInput = document.getElementById('member_code');
const codeValidation = document.getElementById('codeValidation');
const codeValidationMessage = document.getElementById('codeValidationMessage');
let codeCheckTimeout = null;
let isCodeValid = false;

memberCodeInput.addEventListener('input', function() {
    const code = this.value.trim();
    this.value = code;
    clearTimeout(codeCheckTimeout);

    if (code.length === 0) {
        codeValidation.classList.remove('show', 'valid', 'invalid');
        this.classList.remove('is-valid', 'is-invalid');
        isCodeValid = false;
        validateForm();
        return;
    }

    if (!/^\d{6}$/.test(code)) {
        codeValidation.className = 'code-validation show invalid';
        codeValidationMessage.innerHTML = ' Le code doit contenir 6 chiffres';
        memberCodeInput.classList.remove('is-valid');
        memberCodeInput.classList.add('is-invalid');
        isCodeValid = false;
        validateForm();
        return;
    }

    codeValidation.className = 'code-validation show';
    codeValidationMessage.innerHTML = '<span class="spinner"></span> Vérification...';
    this.classList.remove('is-valid', 'is-invalid');
    isCodeValid = false;

    codeCheckTimeout = setTimeout(() => {
        checkMemberCode(code);
    }, 500);
});

function checkMemberCode(code) {
    fetch('{{ route("cashier.check-member-code") }}?code=' + encodeURIComponent(code))
        .then(response => response.json())
        .then(data => {
            if (data.available) {
                codeValidation.className = 'code-validation show valid';
                codeValidationMessage.innerHTML = ' ' + data.message;
                memberCodeInput.classList.remove('is-invalid');
                memberCodeInput.classList.add('is-valid');
                isCodeValid = true;
            } else {
                codeValidation.className = 'code-validation show invalid';
                codeValidationMessage.innerHTML = ' ' + data.message;
                memberCodeInput.classList.remove('is-valid');
                memberCodeInput.classList.add('is-invalid');
                isCodeValid = false;
            }
            validateForm();
        })
        .catch(() => {
            codeValidation.className = 'code-validation show invalid';
            codeValidationMessage.innerHTML = ' Erreur de vérification';
            memberCodeInput.classList.remove('is-valid');
            memberCodeInput.classList.add('is-invalid');
            isCodeValid = false;
            validateForm();
        });
}

const searchInput = document.getElementById('sponsor_search');
const resultsContainer = document.getElementById('sponsorResults');
const selectedContainer = document.getElementById('sponsorSelected');
const selectedAvatar = document.getElementById('selectedAvatar');
const selectedName = document.getElementById('selectedName');
const selectedDetail = document.getElementById('selectedDetail');
const sponsorIdInput = document.getElementById('sponsor_id');
let searchTimeout = null;

function searchSponsors(query) {
    if (query.length < 2) {
        resultsContainer.classList.remove('show');
        return;
    }

    fetch('{{ route("cashier.search-sponsors") }}?q=' + encodeURIComponent(query))
        .then(response => response.json())
        .then(data => {
            if (data.length === 0) {
                resultsContainer.innerHTML = `
                    <div class="result-item" style="justify-content:center; color: var(--text-tertiary);">
                        Aucun parrain trouvé
                    </div>
                `;
                resultsContainer.classList.add('show');
                return;
            }

            let html = '';
            data.forEach(sponsor => {
                const initial = sponsor.name.charAt(0).toUpperCase();
                const details = [];
                if (sponsor.email) details.push(sponsor.email);
                if (sponsor.phone) details.push(sponsor.phone);

                html += `
                    <div class="result-item" onclick="selectSponsor('${sponsor.sponsor_id}', '${sponsor.name.replace(/'/g, "\\'")}', '${sponsor.email || ''}', '${sponsor.phone || ''}')">
                        <div class="avatar-sm">${initial}</div>
                        <div class="result-info">
                            <div class="result-name">${sponsor.name}</div>
                            <div class="result-detail">${details.join(' | ')}</div>
                        </div>
                        <span class="result-code">${sponsor.sponsor_id || 'N/A'}</span>
                    </div>
                `;
            });
            resultsContainer.innerHTML = html;
            resultsContainer.classList.add('show');
        })
        .catch(() => {
            resultsContainer.innerHTML = `
                <div class="result-item" style="justify-content:center; color: var(--danger);">
                    Erreur lors de la recherche
                </div>
            `;
            resultsContainer.classList.add('show');
        });
}

function selectSponsor(sponsorCode, name, email, phone) {
    document.getElementById('sponsor_id').value = sponsorCode;
    selectedAvatar.textContent = name.charAt(0).toUpperCase();
    selectedName.textContent = name;
    const details = [];
    if (sponsorCode) details.push('Code: ' + sponsorCode);
    if (email) details.push(email);
    if (phone) details.push(phone);
    selectedDetail.textContent = details.join(' | ');
    selectedContainer.classList.add('active');
    resultsContainer.classList.remove('show');
    searchInput.value = name;
    searchInput.classList.add('is-valid');
    searchInput.classList.remove('is-invalid');
    validateForm();
}

function clearSponsor() {
    sponsorIdInput.value = '';
    selectedContainer.classList.remove('active');
    searchInput.value = '';
    searchInput.classList.remove('is-valid');
    searchInput.classList.remove('is-invalid');
    resultsContainer.classList.remove('show');
    validateForm();
}

searchInput.addEventListener('input', function() {
    clearTimeout(searchTimeout);
    const query = this.value.trim();
    if (query.length === 0) {
        resultsContainer.classList.remove('show');
        if (!sponsorIdInput.value) {
            searchInput.classList.remove('is-valid');
        }
        return;
    }
    if (sponsorIdInput.value && selectedName.textContent.toLowerCase() === query.toLowerCase()) {
        return;
    }
    searchTimeout = setTimeout(() => {
        searchSponsors(query);
    }, 300);
});

document.addEventListener('click', function(e) {
    if (!e.target.closest('.sponsor-select-wrapper')) {
        resultsContainer.classList.remove('show');
    }
});

function validateForm() {
    const sponsorCode = document.getElementById('sponsor_id').value;
    const memberCode = document.getElementById('member_code').value.trim();
    const packageId = document.getElementById('package_id').value;
    const submitBtn = document.getElementById('submitBtn');
    const isValid = sponsorCode && memberCode && isCodeValid && packageId;
    submitBtn.disabled = !isValid;
}

document.addEventListener('DOMContentLoaded', function() {
    validateForm();
    const oldCode = document.getElementById('member_code').value;
    if (oldCode) {
        checkMemberCode(oldCode);
    }
});

document.getElementById('memberForm').addEventListener('submit', function(e) {
    const sponsorCode = document.getElementById('sponsor_id').value;
    const memberCode = document.getElementById('member_code').value.trim();
    const packageId = document.getElementById('package_id').value;

    if (!sponsorCode) {
        e.preventDefault();
        alert('Veuillez sélectionner un parrain.');
        return false;
    }

    if (!memberCode) {
        e.preventDefault();
        alert('Veuillez saisir un code membre.');
        return false;
    }

    if (!packageId) {
        e.preventDefault();
        alert('Veuillez sélectionner un package.');
        return false;
    }

    if (!isCodeValid) {
        e.preventDefault();
        alert('Le code membre est invalide ou déjà utilisé.');
        return false;
    }

    const submitBtn = document.getElementById('submitBtn');
    submitBtn.disabled = true;
    submitBtn.innerHTML = `
        <svg class="inline-block w-5 h-5 mr-2 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        Enregistrement...
    `;
});
</script>
@endpush