@php
    $formId = $formId ?? 'depositForm';
    $isFintech = ($variant ?? 'classic') === 'fintech';
    $maxAmount = (int) config('payment.limits.max_deposit', 5000);
    $optChannels = \App\Support\OptGatewayChannels::all();
    $phoneRequiredProviders = collect($optChannels)
        ->filter(fn ($ch) => ! empty($ch['requires_phone']))
        ->keys()
        ->implode(',');
@endphp
<form
    id="{{ $formId }}"
    action="{{ route('wallet.deposit.store') }}"
    method="POST"
    class="member-withdraw-form member-deposit-form {{ $isFintech ? 'member-withdraw-form--fintech' : '' }}"
    data-withdraw-form
    data-require-dest="0"
    data-require-phone-for="mobile_money"
    data-require-phone-providers="{{ $phoneRequiredProviders }}"
    data-min="1"
    data-max="{{ $maxAmount }}"
    data-fee-rate="0"
>
    @csrf

    <div class="member-withdraw-form__section">
        <div class="member-withdraw-form__section-head">
            <span class="member-withdraw-form__step">1</span>
            <h3 class="member-withdraw-form__section-title">Méthode de dépôt</h3>
        </div>
        <div class="member-withdraw-methods" role="radiogroup" aria-label="Méthode de dépôt">
            <button type="button" class="member-withdraw-method is-selected" data-method="crypto" data-withdraw-method>
                <span class="member-withdraw-method__icon" aria-hidden="true">₿</span>
                <span class="member-withdraw-method__body">
                    <span class="member-withdraw-method__label">Binance Pay</span>
                    <span class="member-withdraw-method__hint">USDT (checkout Binance)</span>
                </span>
                <svg class="member-withdraw-method__chev" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </button>
            <button type="button" class="member-withdraw-method" data-method="mobile_money" data-withdraw-method>
                <span class="member-withdraw-method__icon member-withdraw-method__icon--mobile" aria-hidden="true">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                </span>
                <span class="member-withdraw-method__body">
                    <span class="member-withdraw-method__label">Opérateurs</span>
                    <span class="member-withdraw-method__hint">Mobile money · Illicocash · Carte · Pepele</span>
                </span>
                <svg class="member-withdraw-method__chev" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </button>
            <button type="button" class="member-withdraw-method" data-method="bank" data-withdraw-method disabled title="Bientôt" aria-disabled="true">
                <span class="member-withdraw-method__icon member-withdraw-method__icon--bank" aria-hidden="true">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                </span>
                <span class="member-withdraw-method__body">
                    <span class="member-withdraw-method__label">Virement bancaire</span>
                    <span class="member-withdraw-method__hint">Bientôt · IBAN · RIB · SWIFT</span>
                </span>
                <svg class="member-withdraw-method__chev" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </button>
        </div>
        <select name="payment_method" id="{{ $formId }}_method" class="hidden" required data-withdraw-method-select>
            <option value="crypto">crypto</option>
            <option value="mobile_money">mobile_money</option>
            <option value="bank">bank</option>
        </select>
    </div>

    <div class="member-withdraw-form__section">
        <div class="member-withdraw-form__section-head">
            <span class="member-withdraw-form__step">2</span>
            <h3 class="member-withdraw-form__section-title">Montant</h3>
        </div>
        <div class="member-withdraw-amount">
            <label class="sr-only" for="{{ $formId }}_amount">Montant en USD</label>
            <div class="member-withdraw-amount__row">
                <input
                    type="number"
                    name="amount"
                    id="{{ $formId }}_amount"
                    step="0.01"
                    min="1"
                    max="{{ $maxAmount }}"
                    class="member-withdraw-amount__input @error('amount') input-error @enderror"
                    placeholder="0.00"
                    inputmode="decimal"
                    required
                    data-withdraw-amount
                >
                <span class="member-withdraw-amount__unit">USD</span>
            </div>
            @error('amount')
                <p class="member-withdraw-form__error">{{ $message }}</p>
            @enderror
            <p class="member-withdraw-amount__avail">
                Min.&nbsp;1&nbsp;USD (carte&nbsp;:&nbsp;2&nbsp;USD) · Max.&nbsp;5&nbsp;000&nbsp;USD côté OPTGateway · Frais&nbsp;0&nbsp;%
            </p>
        </div>

        <div class="member-withdraw-summary" aria-live="polite">
            <div class="member-withdraw-summary__row">
                <span>Montant</span>
                <span data-withdraw-summary-gross>$0.00</span>
            </div>
            <div class="member-withdraw-summary__row">
                <span>Frais</span>
                <span data-withdraw-summary-fee>$0.00</span>
            </div>
            <div class="member-withdraw-summary__row member-withdraw-summary__row--total">
                <span>Crédité sur le solde</span>
                <span data-withdraw-summary-net>$0.00</span>
            </div>
        </div>
    </div>

    @php
        $infoForceOpen = $errors->has('provider')
            || $errors->has('phone_number')
            || $errors->has('bank_details')
            || old('payment_method') === 'mobile_money'
            || old('payment_method') === 'bank';
    @endphp
    <div
        class="member-withdraw-form__section member-withdraw-form__section--collapsible {{ $infoForceOpen ? 'is-open' : '' }}"
        data-withdraw-collapsible
        data-withdraw-collapsible-auto="mobile_money,bank"
    >
        <button
            type="button"
            class="member-withdraw-form__section-head member-withdraw-form__section-toggle"
            data-withdraw-collapsible-toggle
            aria-expanded="{{ $infoForceOpen ? 'true' : 'false' }}"
            aria-controls="{{ $formId }}_info_body"
        >
            <span class="member-withdraw-form__step">3</span>
            <h3 class="member-withdraw-form__section-title">Informations</h3>
            <span class="member-withdraw-form__section-hint" data-withdraw-info-hint>optionnel</span>
            <svg class="member-withdraw-form__chev" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
            </svg>
        </button>

        <div
            id="{{ $formId }}_info_body"
            class="member-withdraw-form__section-body"
            data-withdraw-collapsible-body
            @if (! $infoForceOpen) hidden @endif
        >
            <div class="member-withdraw-dest" data-withdraw-fields="crypto">
                <p class="member-withdraw-amount__avail">
                    Vous serez redirigé vers le checkout Binance Pay (USDT). Le solde est crédité après confirmation webhook.
                </p>
                <label class="member-withdraw-field__label" for="{{ $formId }}_crypto">Note (optionnel)</label>
                <input type="text" name="crypto_address" id="{{ $formId }}_crypto" class="member-withdraw-field__input" placeholder="Référence personnelle" autocomplete="off">
            </div>

            <div class="member-withdraw-dest hidden" data-withdraw-fields="mobile_money" hidden>
                <p class="member-withdraw-field__label">Moyen de paiement</p>
                @include('partials.optgateway-channel-picker', [
                    'formId' => $formId,
                    'optChannels' => $optChannels,
                    'channelKeys' => ['illicocash', 'mpesa', 'orange', 'airtel', 'afrimoney', 'card', 'pepele'],
                    'selected' => old('provider'),
                    'minFloor' => 1,
                ])
                @error('provider')
                    <p class="member-withdraw-form__error">{{ $message }}</p>
                @enderror

                <div data-optgateway-phone-wrap>
                    <label class="member-withdraw-field__label mt-3" for="{{ $formId }}_phone">Numéro Mobile Money</label>
                    <input
                        type="tel"
                        name="phone_number"
                        id="{{ $formId }}_phone"
                        class="member-withdraw-field__input @error('phone_number') input-error @enderror"
                        placeholder="2438XXXXXXXX"
                        autocomplete="tel"
                        inputmode="tel"
                        data-deposit-phone
                        value="{{ old('phone_number') }}"
                    >
                    @error('phone_number')
                        <p class="member-withdraw-form__error">{{ $message }}</p>
                    @enderror
                    <p class="member-withdraw-amount__avail mt-1" data-optgateway-phone-hint>
                        Format RDC : 243XXXXXXXXX (12 chiffres) — obligatoire pour Mobile money / Illicocash
                    </p>
                </div>

                <p class="member-withdraw-amount__avail mt-2" data-optgateway-card-hint hidden>
                    Pour la carte et Pepele, la saisie se fait sur le checkout sécurisé OPTGateway (pas de numéro requis ici).
                </p>
            </div>

            <div class="member-withdraw-dest hidden" data-withdraw-fields="bank" hidden>
                <label class="member-withdraw-field__label" for="{{ $formId }}_bank">Référence virement</label>
                <textarea name="bank_details" id="{{ $formId }}_bank" rows="3" class="member-withdraw-field__input member-withdraw-field__textarea" placeholder="Banque, référence de virement…"></textarea>
            </div>
        </div>
    </div>

    <div class="member-withdraw-form__submit-wrap">
        <button type="submit" class="member-withdraw-submit btn btn-primary" data-withdraw-submit disabled>
            Confirmer le dépôt
        </button>
        <p class="member-withdraw-form__legal">
            Votre paiement sera traité dès validation par l'opérateur. Conservez votre preuve de transaction.
        </p>
    </div>
</form>
