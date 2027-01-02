@php
    $rankLevel = (int) ($dashboardLevelNumber ?? $user->rank_level ?? 0);
    $rankImageUrl = \App\Support\MlmRank::imageUrl($rankLevel);

    $bonusByType = $bonusByType ?? [];
    $bonusMonth = $bonusMonth ?? '';
    $bonusMonthLabel = $bonusMonthLabel ?? '';
    $bonusMonths = $bonusMonths ?? [];
    $walletRemaining = round((float) ($walletBalance ?? 0), 2);

    $bonusRows = [
        'sponsor' => $bonusByType['sponsor'] ?? ['label' => 'Commission de parrainage', 'short' => 'Parrainage', 'total' => 0],
        'direct' => $bonusByType['direct'] ?? ['label' => 'Direct', 'short' => 'Direct', 'total' => 0],
        'indirect' => $bonusByType['indirect'] ?? ['label' => 'Indirect', 'short' => 'Indirect', 'total' => 0],
        'leadership' => $bonusByType['leadership'] ?? ['label' => 'Leadership', 'short' => 'Leadership', 'total' => 0],
        'cash_pos' => $bonusByType['cash_pos'] ?? ['label' => 'Profit POS', 'short' => 'Détail profit', 'total' => 0],
    ];
    // Libellés courts pour le verso.
    foreach (['direct' => 'Direct', 'indirect' => 'Indirect', 'leadership' => 'Leadership', 'cash_pos' => 'Détail profit'] as $key => $short) {
        $bonusRows[$key]['short'] = $short;
    }
    $bonusRows['sponsor']['short'] = 'Parrainage';
    $bonusNetworkTotal = (float) (
        ($bonusRows['direct']['total'] ?? 0)
        + ($bonusRows['indirect']['total'] ?? 0)
        + ($bonusRows['leadership']['total'] ?? 0)
    );
    $bonusIcons = [
        'sponsor' => 'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8zm13 10v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75',
        'cash_pos' => 'M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4zM3 6h18M16 10a4 4 0 01-8 0',
        'direct' => 'M12 12a4 4 0 100-8 4 4 0 000 8zm-7 9a7 7 0 0114 0',
        'indirect' => 'M12 8a3 3 0 100-6 3 3 0 000 6zM5 22a3 3 0 100-6 3 3 0 000 6zm14 0a3 3 0 100-6 3 3 0 000 6zM12 8v4M5 16v-2a2 2 0 012-2h10a2 2 0 012 2v2',
        'leadership' => 'M3 7l4.5 4L12 4l4.5 7L21 7l-2 11H5L3 7zm2 14h14',
    ];
    // Verso en deux pages : bonus qui évoluent dans le mois, puis bonus fixes du mois.
    $bonusPages = [
        [
            'title' => 'Bonus évolutifs',
            'tab' => 'Évolutifs',
            'sub' => 'Achats et adhésions du mois',
            'keys' => ['sponsor', 'cash_pos'],
            'total' => (float) (($bonusRows['sponsor']['total'] ?? 0) + ($bonusRows['cash_pos']['total'] ?? 0)),
        ],
        [
            'title' => 'Bonus fixes',
            'tab' => 'Fixes',
            'sub' => 'Montants fixés pour le mois',
            'keys' => ['direct', 'indirect', 'leadership'],
            'total' => $bonusNetworkTotal,
        ],
    ];
    // Bonus du recto = somme des deux totaux du verso.
    $bonusTotal = (float) array_sum(array_column($bonusPages, 'total'));
@endphp

<section
    class="member-fintech-hero member-dashboard-hero member-fintech-animate member-fintech-animate--hero is-amounts-hidden{{ $rankImageUrl ? ' has-grade-stage' : '' }}"
    data-dashboard-hero-card
    data-bonus-privacy
>
    <div
        class="member-dashboard-hero__scene"
        data-dashboard-hero-toggle
        role="button"
        tabindex="0"
        aria-pressed="false"
        aria-label="Retourner la carte bonus"
    >
        <div class="member-dashboard-hero__inner" data-dashboard-hero-inner>
            {{-- RECTO --}}
            <div class="member-dashboard-hero__face member-dashboard-hero__face--front">
                <div class="member-fintech-hero__mesh" aria-hidden="true"></div>
                <div class="member-dashboard-hero__back-decor" aria-hidden="true"></div>
                @if($rankImageUrl)
                    <div class="member-dashboard-hero__bloom" aria-hidden="true"></div>
                @endif

                <div class="member-fintech-hero__top">
                    <div class="member-fintech-hero__user">
                        @if(!empty($currentRankName))
                            <p class="member-fintech-hero__grade"><span class="member-dashboard-hero__grade-prefix">Grade</span> {{ $currentRankName }}</p>
                        @endif
                    </div>
                    <div class="member-fintech-hero__tools">
                        <a href="{{ route('commissions.index', ['nav' => 'home']) }}" class="member-fintech-hero__tool" aria-label="Commissions">
                            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                            </svg>
                        </a>
                        <a href="{{ route('my-pv.index') }}" class="member-fintech-hero__tool" aria-label="Historique PV">
                            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                            </svg>
                        </a>
                    </div>
                </div>

                <div class="member-fintech-hero__balance-row member-dashboard-hero__balance-row{{ $rankImageUrl ? ' has-grade-badge' : '' }}">
                    @if($rankImageUrl)
                        <div class="member-dashboard-hero__stage">
                            <span class="member-dashboard-hero__aurora member-dashboard-hero__aurora--a" aria-hidden="true"></span>
                            <span class="member-dashboard-hero__aurora member-dashboard-hero__aurora--b" aria-hidden="true"></span>
                            <span class="member-dashboard-hero__aurora member-dashboard-hero__aurora--c" aria-hidden="true"></span>
                            <svg class="member-dashboard-hero__orbit" viewBox="0 0 200 200" fill="none" aria-hidden="true">
                                <defs>
                                    <linearGradient id="gradeOrbitStroke" x1="0%" y1="0%" x2="100%" y2="100%">
                                        <stop offset="0%" stop-color="var(--dashboard-accent)" stop-opacity="0"/>
                                        <stop offset="35%" stop-color="var(--dashboard-warm-soft)" stop-opacity="0.95"/>
                                        <stop offset="65%" stop-color="var(--color-accent-300, #f0d878)" stop-opacity="0.85"/>
                                        <stop offset="100%" stop-color="var(--dashboard-accent)" stop-opacity="0"/>
                                    </linearGradient>
                                </defs>
                                <circle class="member-dashboard-hero__orbit-track" cx="100" cy="100" r="78" stroke="currentColor" stroke-opacity="0.12" stroke-width="1"/>
                                <circle class="member-dashboard-hero__orbit-arc" cx="100" cy="100" r="78" stroke="url(#gradeOrbitStroke)" stroke-width="2.25" stroke-linecap="round"/>
                                <circle class="member-dashboard-hero__orbit-arc member-dashboard-hero__orbit-arc--inner" cx="100" cy="100" r="58" stroke="url(#gradeOrbitStroke)" stroke-width="1.25" stroke-linecap="round"/>
                            </svg>
                            <span class="member-dashboard-hero__glow" aria-hidden="true"></span>
                            <span class="member-dashboard-hero__sparkles" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>
                            <span class="member-dashboard-hero__ghost member-dashboard-hero__ghost--a" aria-hidden="true"></span>
                            <span class="member-dashboard-hero__ghost member-dashboard-hero__ghost--b" aria-hidden="true"></span>
                            <span class="member-dashboard-hero__ghost member-dashboard-hero__ghost--c" aria-hidden="true"></span>
                            <span class="member-dashboard-hero__pedestal" aria-hidden="true">
                                <span class="member-dashboard-hero__pedestal-plate member-dashboard-hero__pedestal-plate--outer"></span>
                                <span class="member-dashboard-hero__pedestal-plate member-dashboard-hero__pedestal-plate--mid"></span>
                                <span class="member-dashboard-hero__pedestal-plate member-dashboard-hero__pedestal-plate--inner"></span>
                                <span class="member-dashboard-hero__pedestal-shine"></span>
                            </span>
                            <span class="member-dashboard-hero__badge-wrap member-dashboard-hero__badge-flip">
                                <img
                                    src="{{ $rankImageUrl }}"
                                    alt=""
                                    class="member-dashboard-hero__badge-img"
                                    width="168"
                                    height="210"
                                    loading="eager"
                                    decoding="async"
                                    draggable="false"
                                >
                                <span class="member-dashboard-hero__badge-sheen" aria-hidden="true"></span>
                            </span>
                        </div>
                    @endif
                </div>

                <div class="member-fintech-hero__bonus-block">
                    <div class="member-fintech-hero__bonus-block-head">
                        <div class="member-fintech-hero__bonus-total">
                            <p class="member-fintech-hero__label">En portefeuille</p>
                            <p class="member-fintech-hero__balance member-fintech-hero__balance--compact" data-bonus-amount>
                                <span class="member-fintech-hero__currency">$</span><span
                                    data-count-up="{{ $walletRemaining }}"
                                    data-count-decimals="2"
                                >{{ number_format($walletRemaining, 2) }}</span>
                            </p>
                            <p class="member-fintech-hero__bonus-month-bar-label">
                                Bonus
                                <span data-bonus-amount>${{ number_format($bonusTotal, 2) }}</span>
                            </p>
                        </div>
                        <div class="member-fintech-hero__bonus-aside">
                            <button
                                type="button"
                                class="member-fintech-hero__privacy-toggle is-privacy-on"
                                data-bonus-privacy-toggle
                                aria-pressed="true"
                                aria-label="Afficher les montants"
                                title="Masquer / afficher"
                            >
                                <svg class="member-fintech-hero__privacy-icon member-fintech-hero__privacy-icon--open" width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                                <svg class="member-fintech-hero__privacy-icon member-fintech-hero__privacy-icon--closed" width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                                </svg>
                            </button>
                            @if($bonusMonthLabel)
                                @if(!empty($bonusMonths))
                                    <div class="member-fintech-hero__month-picker" data-bonus-month-picker>
                                        <button
                                            type="button"
                                            class="member-fintech-hero__bonus-month member-fintech-hero__month-trigger"
                                            data-bonus-month-trigger
                                            aria-expanded="false"
                                            aria-haspopup="dialog"
                                            aria-controls="bonus-month-sheet"
                                            id="bonus-month-trigger"
                                        >
                                            <span>{{ $bonusMonthLabel }}</span>
                                            <svg class="member-fintech-hero__month-chevron" width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                            </svg>
                                        </button>
                                    </div>
                                @else
                                    <p class="member-fintech-hero__bonus-month">{{ $bonusMonthLabel }}</p>
                                @endif
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- VERSO --}}
            <div class="member-dashboard-hero__face member-dashboard-hero__face--back">
                <div class="member-dashboard-hero__back-decor" aria-hidden="true"></div>
                <div class="member-dashboard-hero__back-pages" data-bonus-pages aria-label="Répartition des bonus">
                    @foreach($bonusPages as $pageIndex => $page)
                        <div
                            class="member-dashboard-hero__back-page member-dashboard-hero__back-page--{{ count($page['keys']) }}{{ $pageIndex === 0 ? ' is-active' : '' }}"
                            data-bonus-page="{{ $pageIndex }}"
                            role="group"
                            aria-label="{{ $page['title'] }}"
                            aria-hidden="{{ $pageIndex === 0 ? 'false' : 'true' }}"
                        >
                            <div class="member-dashboard-hero__back-head-main">
                                <div class="member-dashboard-hero__back-head-row">
                                    <p class="member-dashboard-hero__back-title">Total {{ mb_strtolower($page['title']) }}</p>
                                    @if(!empty($bonusMonthLabel))
                                        <span class="member-dashboard-hero__back-month">{{ $bonusMonthLabel }}</span>
                                    @endif
                                </div>
                                <div class="member-dashboard-hero__back-head-row member-dashboard-hero__back-head-row--amount">
                                    <p class="member-dashboard-hero__back-total{{ $page['total'] >= 10000 ? ' member-dashboard-hero__back-total--long' : '' }}" data-bonus-amount>
                                        <span class="member-dashboard-hero__back-currency">$</span><span
                                            data-count-up="{{ $page['total'] }}"
                                            data-count-decimals="2"
                                        >{{ number_format($page['total'], 2) }}</span>
                                    </p>
                                    <p class="member-dashboard-hero__back-sub">{{ $page['sub'] }}</p>
                                </div>
                            </div>
                            <div class="member-dashboard-hero__back-grid">
                                @foreach($page['keys'] as $key)
                                    @php
                                        $row = $bonusRows[$key];
                                        $rowTotal = (float) ($row['total'] ?? 0);
                                        $rowShare = $page['total'] > 0 ? max(0, min(100, round($rowTotal / $page['total'] * 100))) : 0;
                                    @endphp
                                    <a
                                        href="{{ route('commissions.index', array_filter(['type' => $key, 'period' => ($bonusMonth ?? null) ?: null, 'nav' => 'home'])) }}"
                                        class="member-dashboard-hero__back-stat member-dashboard-hero__back-stat--{{ $key }}"
                                        draggable="false"
                                        @if($pageIndex > 0) tabindex="-1" @endif
                                    >
                                        <span class="member-dashboard-hero__back-icon" aria-hidden="true">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $bonusIcons[$key] }}"/></svg>
                                        </span>
                                        <span class="member-dashboard-hero__back-stat-body">
                                            <span class="member-dashboard-hero__back-stat-line">
                                                <span class="member-dashboard-hero__back-stat-label">{{ $row['short'] ?? $row['label'] }}</span>
                                                <span class="member-dashboard-hero__back-stat-value" data-bonus-amount>
                                                    $<span
                                                        data-count-up="{{ $rowTotal }}"
                                                        data-count-decimals="2"
                                                    >{{ number_format($rowTotal, 2) }}</span>
                                                </span>
                                            </span>
                                            <span class="member-dashboard-hero__back-bar" aria-hidden="true"><i style="width: {{ $rowShare }}%"></i></span>
                                        </span>
                                        <svg class="member-dashboard-hero__back-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="member-dashboard-hero__back-pager">
                    @foreach($bonusPages as $pageIndex => $page)
                        <button
                            type="button"
                            class="member-dashboard-hero__back-tab{{ $pageIndex === 0 ? ' is-active' : '' }}"
                            data-bonus-tab="{{ $pageIndex }}"
                            aria-pressed="{{ $pageIndex === 0 ? 'true' : 'false' }}"
                            aria-label="{{ $page['title'] }}"
                        >{{ $page['tab'] }}</button>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>

@if(!empty($bonusMonths))
    <div
        id="bonus-month-sheet"
        class="member-fintech-hero__month-sheet"
        data-bonus-month-sheet
        hidden
    >
        <button
            type="button"
            class="member-fintech-hero__month-sheet-backdrop"
            data-bonus-month-backdrop
            aria-label="Fermer"
        ></button>
        <div
            class="member-fintech-hero__month-sheet-panel"
            role="dialog"
            aria-modal="true"
            aria-labelledby="bonus-month-sheet-title"
        >
            <div class="member-fintech-hero__month-sheet-handle" aria-hidden="true"></div>
            <p id="bonus-month-sheet-title" class="member-fintech-hero__month-sheet-title">Choisir le mois</p>
            <ul class="member-fintech-hero__month-sheet-list" role="listbox" aria-labelledby="bonus-month-sheet-title">
                @foreach(array_reverse($bonusMonths, true) as $value => $label)
                    <li role="option" aria-selected="{{ $bonusMonth === $value ? 'true' : 'false' }}">
                        <a
                            href="{{ route('dashboard', ['bonus_month' => $value]) }}"
                            class="member-fintech-hero__month-option{{ $bonusMonth === $value ? ' is-selected' : '' }}"
                        >
                            <span>{{ $label }}</span>
                            @if($bonusMonth === $value)
                                <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                </svg>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@endif

<script>
(function () {
    var root = document.querySelector('[data-bonus-privacy]');
    if (!root) return;
    var btn = root.querySelector('[data-bonus-privacy-toggle]');
    if (!btn) return;
    var key = 'salang_member_bonus_privacy_hidden';
    var section = document.querySelector('.member-fintech-hero.member-dashboard-hero') || root;

    function apply(hidden) {
        root.classList.toggle('is-amounts-hidden', hidden);
        section.classList.toggle('is-amounts-hidden', hidden);
        btn.classList.toggle('is-privacy-on', hidden);
        btn.setAttribute('aria-pressed', hidden ? 'true' : 'false');
        btn.setAttribute('aria-label', hidden ? 'Afficher les montants' : 'Masquer les montants');
        try { localStorage.setItem(key, hidden ? '1' : '0'); } catch (e) {}
    }

    var initial = true;
    try {
        var stored = localStorage.getItem(key);
        if (stored === '0') initial = false;
        else if (stored === '1') initial = true;
    } catch (e) {}
    apply(initial);

    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        apply(!root.classList.contains('is-amounts-hidden'));
    });
})();

(function () {
    var picker = document.querySelector('[data-bonus-month-picker]');
    var sheet = document.querySelector('[data-bonus-month-sheet]');
    if (!picker || !sheet) return;
    var trigger = picker.querySelector('[data-bonus-month-trigger]');
    var backdrop = sheet.querySelector('[data-bonus-month-backdrop]');
    if (!trigger) return;
    var closing = false;

    if (sheet.parentElement !== document.body) {
        document.body.appendChild(sheet);
    }

    function setOpen(open) {
        if (open) {
            closing = false;
            sheet.hidden = false;
            picker.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            document.body.classList.add('member-bonus-month-sheet-open');
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    sheet.classList.add('is-open');
                });
            });
            return;
        }

        if (sheet.hidden || closing) return;
        closing = true;
        picker.classList.remove('is-open');
        sheet.classList.remove('is-open');
        trigger.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('member-bonus-month-sheet-open');

        var done = false;
        function finish() {
            if (done) return;
            done = true;
            closing = false;
            sheet.hidden = true;
        }

        sheet.addEventListener('transitionend', function onEnd(e) {
            if (e.target !== sheet.querySelector('.member-fintech-hero__month-sheet-panel')) return;
            sheet.removeEventListener('transitionend', onEnd);
            finish();
        });
        setTimeout(finish, 320);
    }

    trigger.addEventListener('click', function (e) {
        e.stopPropagation();
        setOpen(true);
    });

    if (backdrop) {
        backdrop.addEventListener('click', function () {
            setOpen(false);
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') setOpen(false);
    });
})();
</script>
