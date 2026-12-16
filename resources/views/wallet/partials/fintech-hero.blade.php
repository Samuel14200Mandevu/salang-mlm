@php
    $holderName = strtoupper((string) (Auth::user()?->name ?? 'Membre'));
    $memberCode = strtoupper((string) (Auth::user()?->sponsor_id ?: Auth::user()?->id ?: '000000'));
    $digits = preg_replace('/\D+/', '', $memberCode) ?: '000000';
    $digits = str_pad(substr($digits, -12), 12, '0', STR_PAD_LEFT);
    $cardNumber = '5100 '.implode(' ', str_split($digits, 4));
    $balanceFmt = '$'.number_format((float) ($balance ?? 0), 2);
    $pendingFmt = '$'.number_format((float) ($pendingBalance ?? 0), 2);
    $depositFmt = '$'.number_format((float) ($totalDeposited ?? 0), 2);
    $withdrawnFmt = '$'.number_format((float) ($totalWithdrawn ?? 0), 2);
    $slMark = asset('images/wallet/sl-monogram-white.png');
    $emvChip = asset('images/wallet/emv-chip.png');
@endphp

<section class="member-wallet-bankcard member-fintech-animate member-fintech-animate--hero" data-wallet-bankcard>
    <button
        type="button"
        class="member-wallet-bankcard__scene"
        data-wallet-bankcard-toggle
        aria-pressed="false"
        aria-label="Retourner la carte portefeuille"
    >
        <span class="member-wallet-bankcard__inner" data-wallet-bankcard-inner>
            {{-- RECTO --}}
            <span class="member-wallet-bankcard__face member-wallet-bankcard__face--front">
                <span class="member-wallet-bankcard__guilloche" aria-hidden="true"></span>
                <span class="member-wallet-bankcard__shine" aria-hidden="true"></span>

                <span class="member-wallet-bankcard__row member-wallet-bankcard__row--top">
                    <span class="member-wallet-bankcard__brand">
                        <span class="member-wallet-bankcard__brand-lockup">
                            <img
                                class="member-wallet-bankcard__brand-mark"
                                src="{{ $slMark }}"
                                alt=""
                                width="72"
                                height="40"
                                decoding="async"
                                aria-hidden="true"
                            >
                            <span class="member-wallet-bankcard__brand-wordmark">
                                <span class="member-wallet-bankcard__brand-name">Salang</span>
                                <span class="member-wallet-bankcard__brand-text">Group Network</span>
                            </span>
                        </span>
                    </span>
                    <svg class="member-wallet-bankcard__contactless" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                        <path stroke-linecap="round" d="M8.5 8.5c2.5-2.5 6.5-2.5 9 0M7 12c3.5-3.5 9.5-3.5 13 0M5.5 15.5c4.5-4.5 12.5-4.5 17 0"/>
                    </svg>
                </span>

                <span class="member-wallet-bankcard__mid">
                    <span class="member-wallet-bankcard__chip" aria-hidden="true">
                        <img
                            class="member-wallet-bankcard__chip-img"
                            src="{{ $emvChip }}"
                            alt=""
                            width="86"
                            height="64"
                            decoding="async"
                            draggable="false"
                        >
                    </span>
                    <span class="member-wallet-bankcard__number">{{ $cardNumber }}</span>
                </span>

                <span class="member-wallet-bankcard__footer">
                    <span class="member-wallet-bankcard__holder">
                        <span class="member-wallet-bankcard__holder-name">{{ $holderName }}</span>
                        <span class="member-wallet-bankcard__member-code">{{ $memberCode }}</span>
                    </span>
                    <span class="member-wallet-bankcard__network">
                        <img
                            class="member-wallet-bankcard__network-logo"
                            src="{{ $slMark }}"
                            alt="Salang"
                            width="110"
                            height="70"
                            decoding="async"
                        >
                    </span>
                </span>
            </span>

            {{-- VERSO --}}
            <span class="member-wallet-bankcard__face member-wallet-bankcard__face--back">
                <span class="member-wallet-bankcard__guilloche" aria-hidden="true"></span>
                <span class="member-wallet-bankcard__magstripe" aria-hidden="true"></span>
                <span class="member-wallet-bankcard__back-title">Portefeuille USD</span>
                <span class="member-wallet-bankcard__stats">
                    <span class="member-wallet-bankcard__stat">
                        <span class="member-wallet-bankcard__stat-label">Solde dispo</span>
                        <span class="member-wallet-bankcard__stat-value">{{ $balanceFmt }}</span>
                    </span>
                    <span class="member-wallet-bankcard__stat">
                        <span class="member-wallet-bankcard__stat-label">En attente</span>
                        <span class="member-wallet-bankcard__stat-value">{{ $pendingFmt }}</span>
                    </span>
                    <span class="member-wallet-bankcard__stat">
                        <span class="member-wallet-bankcard__stat-label">Dépôt</span>
                        <span class="member-wallet-bankcard__stat-value is-up">{{ $depositFmt }}</span>
                    </span>
                    <span class="member-wallet-bankcard__stat">
                        <span class="member-wallet-bankcard__stat-label">Retrait</span>
                        <span class="member-wallet-bankcard__stat-value">{{ $withdrawnFmt }}</span>
                    </span>
                </span>
            </span>
        </span>
    </button>
</section>
