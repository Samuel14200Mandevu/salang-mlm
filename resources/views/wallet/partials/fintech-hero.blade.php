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
    $salangLogo = asset('images/salang_logo.webp');
    $emvUid = 'emv-'.uniqid();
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
                        <img
                            class="member-wallet-bankcard__brand-logo"
                            src="{{ $salangLogo }}"
                            alt="Salang"
                            width="120"
                            height="48"
                            decoding="async"
                        >
                    </span>
                    <svg class="member-wallet-bankcard__contactless" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                        <path stroke-linecap="round" d="M8.5 8.5c2.5-2.5 6.5-2.5 9 0M7 12c3.5-3.5 9.5-3.5 13 0M5.5 15.5c4.5-4.5 12.5-4.5 17 0"/>
                    </svg>
                </span>

                <span class="member-wallet-bankcard__chip" aria-hidden="true">
                    <svg class="member-wallet-bankcard__chip-svg" viewBox="0 0 52 38" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <linearGradient id="{{ $emvUid }}-gold" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#f7e7b0"/>
                                <stop offset="35%" stop-color="#e2bc55"/>
                                <stop offset="68%" stop-color="#c49228"/>
                                <stop offset="100%" stop-color="#9a6f14"/>
                            </linearGradient>
                            <linearGradient id="{{ $emvUid }}-hi" x1="0%" y1="0%" x2="0%" y2="100%">
                                <stop offset="0%" stop-color="#fff4c8" stop-opacity="0.55"/>
                                <stop offset="45%" stop-color="#e0b84c" stop-opacity="0"/>
                                <stop offset="100%" stop-color="#6b4a08" stop-opacity="0.35"/>
                            </linearGradient>
                        </defs>
                        <rect x="0.6" y="0.6" width="50.8" height="36.8" rx="6.2" ry="6.2" fill="#9aa3ad"/>
                        <rect x="1.5" y="1.5" width="49" height="35" rx="5.4" ry="5.4" fill="#c5ccd3"/>
                        <rect x="2.4" y="2.4" width="47.2" height="33.2" rx="4.8" ry="4.8" fill="url(#{{ $emvUid }}-gold)"/>
                        <rect x="2.4" y="2.4" width="47.2" height="33.2" rx="4.8" ry="4.8" fill="url(#{{ $emvUid }}-hi)"/>
                        <g fill="url(#{{ $emvUid }}-gold)" stroke="#8a6410" stroke-width="0.85">
                            <rect x="5.2" y="5" width="17.2" height="8.2" rx="1.1"/>
                            <path d="M5.2 15.6 h17.2 v9.4 c0 0.7-0.4 1.2-1.1 1.2 H12.4 c-1.4 0-2.4-0.7-3.1-1.7 L5.2 19.8 Z"/>
                            <rect x="5.2" y="27.4" width="17.2" height="5.6" rx="1.1"/>
                            <rect x="25.8" y="5" width="21" height="8.2" rx="1.1"/>
                            <rect x="25.8" y="15.6" width="21" height="8.4" rx="1.1"/>
                            <rect x="25.8" y="26.4" width="21" height="6.6" rx="1.1"/>
                        </g>
                        <g fill="none" stroke="#6f5010" stroke-opacity="0.55" stroke-width="1.05" stroke-linecap="round">
                            <path d="M23.6 5.2 V32.8"/>
                            <path d="M5.8 14.4 H22.2"/>
                            <path d="M5.8 26.2 H22.2"/>
                            <path d="M26.4 14.4 H46.2"/>
                            <path d="M26.4 25.2 H46.2"/>
                        </g>
                        <path d="M4 6.5 C10 3.5 22 3 30 7.5" fill="none" stroke="#fff8dc" stroke-opacity="0.45" stroke-width="1.1" stroke-linecap="round"/>
                    </svg>
                </span>

                <span class="member-wallet-bankcard__number">{{ $cardNumber }}</span>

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
