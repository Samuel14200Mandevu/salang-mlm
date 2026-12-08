@php
    /**
     * Sélecteur canaux OPTGateway (tuiles + logos public/images/payement).
     *
     * @var string $formId
     * @var array<string, array<string, mixed>> $optChannels
     * @var list<string> $channelKeys
     * @var string|null $selected
     * @var float $minFloor  plancher UI (ex. 2 pour retrait)
     */
    $optChannels = $optChannels ?? \App\Support\OptGatewayChannels::all();
    $channelKeys = $channelKeys ?? array_keys($optChannels);
    $selected = old('provider', $selected ?? null);
    $selected = is_string($selected) && $selected !== '' && in_array($selected, $channelKeys, true)
        ? $selected
        : null;
    $minFloor = (float) ($minFloor ?? 1);
    $groupOrder = ['illicocash', 'mobile_money', 'card', 'pepele'];
    $groupLabels = [
        'illicocash' => 'Illicocash',
        'mobile_money' => 'Mobile money',
        'card' => 'Carte bancaire',
        'pepele' => 'Pepele Mobile',
    ];
    $grouped = [];
    foreach ($channelKeys as $key) {
        $ch = $optChannels[$key] ?? null;
        if (! $ch) {
            continue;
        }
        $group = (string) ($ch['group'] ?? 'mobile_money');
        $grouped[$group][] = $key;
    }
    /** Logos dans public/images/payement (noms de fichiers exacts). */
    $logos = [
        'mpesa' => ['M-Pesa.png'],
        'orange' => ['OrangeMoney.png'],
        'airtel' => ['AirtelMoney.png'],
        'afrimoney' => ['Afrimoney.png'],
        'illicocash' => ['illicocash.png'],
        'card' => ['visa.png', 'MisterCard.png'],
        'pepele' => ['pplemobile.png'],
        'mobile_money' => ['tous-operateurs.png'],
    ];
    $marks = [
        'mpesa' => 'M',
        'orange' => 'O',
        'airtel' => 'A',
        'afrimoney' => 'Af',
        'illicocash' => 'Il',
        'card' => 'CB',
        'pepele' => 'P',
        'mobile_money' => 'MM',
    ];
@endphp

<div class="optgw-channels" data-optgateway-channel-picker>
    @foreach ($groupOrder as $groupKey)
        @php $keys = $grouped[$groupKey] ?? []; @endphp
        @continue(count($keys) === 0)
        <div class="optgw-channels__group">
            <p class="optgw-channels__group-label">{{ $groupLabels[$groupKey] ?? ucfirst($groupKey) }}</p>
            <div class="optgw-channels__grid" role="radiogroup" aria-label="{{ $groupLabels[$groupKey] ?? $groupKey }}">
                @foreach ($keys as $key)
                    @php
                        $ch = $optChannels[$key];
                        $requiresPhone = ! empty($ch['requires_phone']);
                        $minUsd = max($minFloor, (float) ($ch['min']['USD'] ?? 1));
                        $isSelected = $selected === $key;
                        $logoFiles = $logos[$key] ?? [];
                    @endphp
                    <button
                        type="button"
                        class="optgw-channel optgw-channel--{{ $key }} {{ count($keys) === 1 || in_array($key, ['card', 'mobile_money'], true) ? 'optgw-channel--wide' : '' }} {{ $isSelected ? 'is-selected' : '' }}"
                        data-optgateway-channel="{{ $key }}"
                        data-requires-phone="{{ $requiresPhone ? '1' : '0' }}"
                        data-min-usd="{{ $minUsd }}"
                        aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                    >
                        <span class="optgw-channel__mark optgw-channel__mark--{{ $key }} {{ count($logoFiles) ? 'optgw-channel__mark--logo' : '' }}" aria-hidden="true">
                            @if (count($logoFiles))
                                <span class="optgw-channel__logos {{ count($logoFiles) > 1 ? 'optgw-channel__logos--multi' : '' }}">
                                    @foreach ($logoFiles as $file)
                                        <img
                                            src="{{ asset('images/payement/'.$file) }}"
                                            alt=""
                                            class="optgw-channel__logo"
                                            loading="lazy"
                                            decoding="async"
                                        >
                                    @endforeach
                                </span>
                            @else
                                {{ $marks[$key] ?? strtoupper(substr($key, 0, 2)) }}
                            @endif
                        </span>
                        <span class="optgw-channel__body">
                            <span class="optgw-channel__label">{{ $ch['label'] ?? $key }}</span>
                            @if (! empty($ch['hint']))
                                <span class="optgw-channel__hint">{{ $ch['hint'] }}</span>
                            @endif
                        </span>
                    </button>
                @endforeach
            </div>
        </div>
    @endforeach

    {{-- Valeur soumise : select masqué (pas UI navigateur) --}}
    <select
        name="provider"
        id="{{ $formId }}_provider"
        class="sr-only"
        tabindex="-1"
        aria-hidden="true"
        data-optgateway-provider
        required
    >
        <option value="" disabled @selected($selected === null)>Choisir un opérateur</option>
        @foreach ($channelKeys as $key)
            @php $ch = $optChannels[$key] ?? null; @endphp
            @continue(! $ch)
            <option
                value="{{ $key }}"
                data-requires-phone="{{ ! empty($ch['requires_phone']) ? '1' : '0' }}"
                data-min-usd="{{ max($minFloor, (float) ($ch['min']['USD'] ?? 1)) }}"
                @selected($selected === $key)
            >{{ $ch['label'] ?? $key }}</option>
        @endforeach
    </select>
    <p class="member-withdraw-amount__avail mt-1" data-optgateway-choice-hint @if ($selected) hidden @endif>
        Choisissez un opérateur pour continuer.
    </p>
</div>
