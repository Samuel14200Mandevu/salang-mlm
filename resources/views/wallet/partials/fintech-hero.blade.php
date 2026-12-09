@php
    $holderName = strtoupper((string) (Auth::user()?->name ?? 'Membre'));
    $memberCode = (string) (Auth::user()?->sponsor_id ?: Auth::user()?->id ?: '000000');
    $digits = preg_replace('/\D+/', '', $memberCode) ?: '000000';
    $digits = str_pad(substr($digits, -12), 12, '0', STR_PAD_LEFT);
    $cardNumber = '5100 '.implode(' ', str_split($digits, 4));
    $expiry = now()->addYears(3)->format('m/y');
    $balanceFmt = '$'.number_format((float) ($balance ?? 0), 2);
    $pendingFmt = '$'.number_format((float) ($pendingBalance ?? 0), 2);
    $depositFmt = '$'.number_format((float) ($totalDeposited ?? 0), 2);
    $withdrawnFmt = '$'.number_format((float) ($totalWithdrawn ?? 0), 2);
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
                <span class="member-wallet-bankcard__waves" aria-hidden="true"></span>
                <span class="member-wallet-bankcard__shine" aria-hidden="true"></span>

                <span class="member-wallet-bankcard__row member-wallet-bankcard__row--top">
                    <span class="member-wallet-bankcard__brand">
                        <img
                            class="member-wallet-bankcard__brand-logo"
                            src="{{ asset('images/salang_logo.webp') }}"
                            alt=""
                            width="72"
                            height="24"
                            decoding="async"
                        >
                        <span class="member-wallet-bankcard__brand-text">Salang Group</span>
                    </span>
                    <span class="member-wallet-bankcard__chip-wrap" aria-hidden="true">
                        <span class="member-wallet-bankcard__chip"></span>
                        <svg class="member-wallet-bankcard__contactless" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" d="M8.5 8.5c2.5-2.5 6.5-2.5 9 0M7 12c3.5-3.5 9.5-3.5 13 0M5.5 15.5c4.5-4.5 12.5-4.5 17 0"/>
                        </svg>
                    </span>
                </span>

                <span class="member-wallet-bankcard__number">{{ $cardNumber }}</span>

                <span class="member-wallet-bankcard__footer">
                    <span class="member-wallet-bankcard__row member-wallet-bankcard__row--bottom">
                        <span class="member-wallet-bankcard__meta">
                            <span class="member-wallet-bankcard__meta-label">Titulaire</span>
                            <span class="member-wallet-bankcard__meta-value">{{ $holderName }}</span>
                        </span>
                        <span class="member-wallet-bankcard__meta-col">
                            <span class="member-wallet-bankcard__meta member-wallet-bankcard__meta--exp">
                                <span class="member-wallet-bankcard__meta-label">Expire</span>
                                <span class="member-wallet-bankcard__meta-value">{{ $expiry }}</span>
                            </span>
                            <span class="member-wallet-bankcard__network">
                                <img
                                    class="member-wallet-bankcard__network-logo"
                                    src="{{ asset('images/salang_logo.webp') }}"
                                    alt="Salang"
                                    width="96"
                                    height="36"
                                    decoding="async"
                                >
                            </span>
                        </span>
                    </span>
                    <span class="member-wallet-bankcard__member-code">{{ strtoupper($memberCode) }}</span>
                </span>
            </span>

            {{-- VERSO --}}
            <span class="member-wallet-bankcard__face member-wallet-bankcard__face--back">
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
