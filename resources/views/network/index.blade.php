@extends('layouts.app')

@section('title', 'Mon réseau')

@section('content')
@php
    $rankInfo = $controller->getUserRankInfo($user);
    $referralUrl = url('/register?ref=' . $user->sponsor_id);
@endphp
<div class="space-y-4 sm:space-y-6 network-page">

    <div class="member-page-intro network-page-intro-desktop animate-fadeInUp">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">Mon réseau</h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">Votre généalogie, vos filleuls et votre lien de parrainage</p>
        </div>
        <div class="header-search network-desktop-search">
            <div class="search-wrapper relative">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input type="search"
                       id="networkSearchInputDesktop"
                       class="search-input"
                       placeholder="Rechercher un filleul…"
                       autocomplete="off"
                       aria-label="Rechercher un filleul"
                       aria-controls="networkSearchResultsDesktop">
                <div id="networkSearchResultsDesktop" class="network-search-results" hidden></div>
            </div>
        </div>
    </div>

    <div class="network-mobile-banner animate-fadeInUp">
        <div class="shop-catalog-banner network-catalog-banner">
            <div class="shop-catalog-banner__text">
                <p class="shop-catalog-banner__eyebrow">Mon équipe</p>
                <p class="shop-catalog-banner__title">Mon réseau</p>
                <p class="shop-catalog-banner__sub">Généalogie · filleuls · parrainage</p>
            </div>
            <div class="shop-catalog-banner__tools">
                <button type="button"
                        class="shop-banner-icon-btn"
                        id="networkSearchToggle"
                        aria-expanded="false"
                        aria-controls="networkSearchPanel"
                        aria-label="Rechercher un filleul">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </button>
                <button type="button" class="shop-banner-icon-btn" onclick="copyReferralLink()" aria-label="Copier le lien de parrainage">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                    </svg>
                </button>
            </div>
        </div>
        <div id="networkSearchPanel"
             class="shop-catalog-search-panel network-search-panel"
             aria-hidden="true">
            <div class="member-shop-search search-wrapper relative">
                <span class="member-shop-search__icon">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </span>
                <input type="search"
                       id="networkSearchInput"
                       class="input search-input text-sm"
                       placeholder="Rechercher un filleul…"
                       autocomplete="off"
                       aria-label="Rechercher un filleul"
                       aria-controls="networkSearchResults">
                <div id="networkSearchResults" class="network-search-results" hidden></div>
            </div>
        </div>
    </div>

    <div class="network-stats stats-grid grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 sm:gap-3 animate-fadeInUp delay-1">
        <div class="card-stats p-3 border-l-4 border-primary-500">
            <p class="text-[10px] sm:text-xs text-[var(--text-secondary)]">Total équipe</p>
            <p class="text-lg sm:text-xl font-bold text-primary-500">{{ $stats['total'] ?? 0 }}</p>
        </div>
        <div class="card-stats p-3 border-l-4 border-blue-500">
            <p class="text-[10px] sm:text-xs text-[var(--text-secondary)]">Niveau 1</p>
            <p class="text-lg sm:text-xl font-bold text-blue-500">{{ $stats['level_1'] ?? 0 }}</p>
        </div>
        <div class="card-stats p-3 border-l-4 border-purple-500">
            <p class="text-[10px] sm:text-xs text-[var(--text-secondary)]">Niveau 2</p>
            <p class="text-lg sm:text-xl font-bold text-purple-500">{{ $stats['level_2'] ?? 0 }}</p>
        </div>
        <div class="card-stats p-3 border-l-4 border-green-500">
            <p class="text-[10px] sm:text-xs text-[var(--text-secondary)]">Niveau 3</p>
            <p class="text-lg sm:text-xl font-bold text-green-500">{{ $stats['level_3'] ?? 0 }}</p>
        </div>
        <div class="card-stats p-3 border-l-4 border-yellow-500">
            <p class="text-[10px] sm:text-xs text-[var(--text-secondary)]">Actifs (N1)</p>
            <p class="text-lg sm:text-xl font-bold text-yellow-600">{{ $stats['active'] ?? 0 }}</p>
        </div>
        <div class="card-stats p-3 border-l-4 border-slate-500">
            <p class="text-[10px] sm:text-xs text-[var(--text-secondary)]">PV équipe</p>
            <p class="text-lg sm:text-xl font-bold text-[var(--text-primary)]">{{ number_format($stats['total_pv'] ?? 0) }}</p>
        </div>
    </div>

    @if($parrain)
        <div class="card p-3 sm:p-4 animate-fadeInUp delay-2 network-parrain-card">
            <p class="text-xs text-[var(--text-secondary)]">Mon parrain</p>
            <p class="text-sm font-medium text-[var(--text-primary)]">{{ $parrain->name }}</p>
            <p class="text-xs font-mono text-[var(--text-tertiary)]">Code {{ $parrain->sponsor_id }}</p>
        </div>
    @endif

    <div id="treeView" class="card network-genealogy-card">
        <div class="network-tree-panel-head">
            <div>
                <h2>Généalogie de parrainage</h2>
                <p class="network-tree-panel-desc">Cliquez sur une carte pour ouvrir le profil. Utilisez « Afficher filleuls » pour développer une branche.</p>
            </div>
            <div class="network-tree-toolbar">
                <span class="network-tree-legend">
                    <span class="network-tree-legend-dot" aria-hidden="true"></span> Actif
                    <span class="network-tree-legend-dot is-off" aria-hidden="true"></span> Inactif
                </span>
                <button type="button" class="network-tree-toolbar-btn" onclick="centerNetworkTree()">Centrer l’arbre</button>
            </div>
        </div>
        <div class="network-genealogy-scroll" id="genealogyScroll">
            <div class="network-org-chart-wrap" id="networkTreeMount">
                <svg class="network-tree-svg" id="networkTreeSvg" aria-hidden="true"></svg>
                <ul class="network-tree-chart">
                    @if(!empty($tree))
                        {!! $controller->renderGenealogyTree($tree, $controller) !!}
                    @endif
                </ul>
            </div>
            @if(($stats['total'] ?? 0) === 0)
                <p class="network-tree-empty-hint">Aucun filleul pour le moment. Partagez votre lien de parrainage pour agrandir l’organigramme.</p>
            @endif
        </div>
    </div>

    <div class="card network-referral-card animate-fadeInUp delay-2">
        <p class="network-referral-label">Lien de parrainage</p>
        <p class="network-referral-code" id="sponsorCode">{{ $user->sponsor_id }}</p>
        <div class="network-referral-link-row">
            <p class="network-referral-link" id="sponsorLink">{{ $referralUrl }}</p>
            <button type="button" class="network-referral-icon-btn" onclick="copyReferralLink()" aria-label="Copier le lien">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                </svg>
            </button>
        </div>
        <div class="network-referral-actions">
            <button type="button" class="btn btn-primary network-referral-action" onclick="copyReferralLink()">Copier le lien</button>
            <button type="button" class="btn btn-outline network-referral-action network-referral-share-btn" onclick="shareReferralLink()">Partager</button>
        </div>
    </div>

</div>

@push('scripts')
<script>
(function () {
    const networkShowUrl = @json(url('/network/show'));
    const childrenUrl = @json(url('/network/children'));
    window.networkShowUrlFor = function (id) {
        return networkShowUrl + '/' + id;
    };

    window.expandNode = function (userId, nodeEl) {
        const branch = nodeEl.closest('.network-branch');
        const level = parseInt(branch?.dataset.level || '0', 10);
        if (level === 0) {
            return;
        }
        window.location.href = networkShowUrlFor(userId);
    };

    function networkExpandLabel(count) {
        const n = parseInt(count, 10) || 0;
        return 'Développer · ' + n + ' filleul' + (n > 1 ? 's' : '');
    }

    window.toggleNetworkBranch = function (markEl, event) {
        if (event) {
            event.stopPropagation();
            event.preventDefault();
        }
        const branch = markEl && markEl.closest ? markEl.closest('.network-branch') : null;
        if (!branch) {
            return;
        }

        const userId = branch.dataset.userId;
        const row = branch.querySelector(':scope > .network-children-row');
        const expandSlot = branch.querySelector(':scope > .network-tree-expand');

        if (row) {
            const count = row.querySelectorAll(':scope > .network-branch').length;
            branch.dataset.childrenCount = String(count);
            row.remove();

            const slot = document.createElement('div');
            slot.className = 'network-tree-expand';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'network-tree-expand-btn';
            btn.textContent = networkExpandLabel(count);
            btn.setAttribute('onclick', 'event.stopPropagation(); loadChildren(' + userId + ', this)');
            slot.appendChild(btn);
            branch.appendChild(slot);
            requestAnimationFrame(drawNetworkTreeLines);
            return;
        }

        if (expandSlot) {
            const btn = expandSlot.querySelector('.network-tree-expand-btn');
            if (btn) {
                loadChildren(userId, btn);
            }
        }
    };

    function drawNetworkTreeLines() {
        const scroll = document.getElementById('genealogyScroll');
        const mount = document.getElementById('networkTreeMount');
        const svg = document.getElementById('networkTreeSvg');
        if (!scroll || !mount || !svg) {
            return;
        }

        const w = mount.offsetWidth;
        const h = mount.offsetHeight;
        svg.setAttribute('width', String(w));
        svg.setAttribute('height', String(h));
        svg.setAttribute('viewBox', '0 0 ' + w + ' ' + h);
        svg.innerHTML = '';

        const mountRect = mount.getBoundingClientRect();
        const stem = 22;
        const elbow = 14;

        mount.querySelectorAll('.network-children-row').forEach(function (row) {
            const parentBranch = row.closest('.network-branch');
            if (!parentBranch) {
                return;
            }
            const parentCard = parentBranch.querySelector(':scope > .network-node-card');
            if (!parentCard) {
                return;
            }
            const parentR = parentCard.getBoundingClientRect();
            const px = parentR.left + parentR.width / 2 - mountRect.left;
            const py = parentR.bottom - mountRect.top;

            const childCards = row.querySelectorAll(':scope > .network-branch > .network-node-card');
            if (!childCards.length) {
                return;
            }

            const points = [];
            childCards.forEach(function (card) {
                const r = card.getBoundingClientRect();
                points.push({
                    x: r.left + r.width / 2 - mountRect.left,
                    y: r.top - mountRect.top,
                });
            });

            points.sort(function (a, b) {
                return a.x - b.x;
            });

            const railY = py + stem;
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            let d = 'M ' + px + ' ' + py + ' V ' + railY;

            if (points.length === 1) {
                d += ' V ' + points[0].y;
            } else {
                d += ' M ' + points[0].x + ' ' + railY + ' H ' + points[points.length - 1].x;
                points.forEach(function (p) {
                    d += ' M ' + p.x + ' ' + railY + ' V ' + (p.y - elbow) + ' V ' + p.y;
                });
            }

            path.setAttribute('d', d);
            path.setAttribute('fill', 'none');
            path.setAttribute('stroke', 'currentColor');
            path.setAttribute('stroke-width', '2');
            path.setAttribute('stroke-linecap', 'round');
            path.setAttribute('stroke-linejoin', 'round');
            path.setAttribute('class', 'network-tree-path');
            svg.appendChild(path);
        });
    }

    window.loadChildren = async function (userId, btn) {
        if (btn.dataset.loading === '1') {
            return;
        }
        btn.dataset.loading = '1';
        btn.setAttribute('aria-busy', 'true');

        try {
            const res = await fetch(childrenUrl + '/' + userId, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await res.json();
            if (!payload.success || !payload.children?.length) {
                btn.textContent = 'Aucun filleul';
                return;
            }

            const slot = btn.closest('.network-tree-expand');
            const ul = document.createElement('ul');
            ul.className = 'network-children-row';
            payload.children.forEach(function (child) {
                ul.appendChild(buildOrgLi(child));
            });
            const parentBranch = slot.closest('.network-branch');
            slot.replaceWith(ul);
            requestAnimationFrame(function () {
                drawNetworkTreeLines();
                keepBranchInView(parentBranch);
            });
        } catch (e) {
            btn.textContent = 'Erreur — réessayer';
            btn.dataset.loading = '0';
        }
    };

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function buildOrgLi(child) {
        const level = child.level || 1;
        const li = document.createElement('li');
        li.className = 'network-branch';
        li.dataset.userId = child.id;
        li.dataset.level = level;
        li.dataset.childrenCount = String(child.children_count || 0);

        const statusClass = child.is_active ? 'is-active' : 'is-inactive';
        const rankName = escapeHtml((child.rank && child.rank.name) ? child.rank.name : 'Distributeur');
        const safeName = escapeHtml(child.name || '');
        const mark = child.rank_image
            ? '<img class="network-node-insignia" src="' + escapeHtml(child.rank_image) + '" alt="' + rankName + '" width="48" height="56" loading="lazy" decoding="async">'
            : '';

        let inner =
            '<div class="network-node-card" role="button" tabindex="0" onclick="expandNode(' +
            child.id +
            ', this)">' +
            '<div class="network-node-mark" role="button" tabindex="0" onclick="event.stopPropagation(); toggleNetworkBranch(this, event)" onkeydown="if(event.key===\'Enter\'||event.key===\' \'){event.preventDefault();event.stopPropagation();toggleNetworkBranch(this,event);}">' +
            mark +
            '<span class="network-node-status ' +
            statusClass +
            '"></span></div>' +
            '<div class="network-node-body">' +
            '<p class="network-node-name" title="' +
            safeName +
            '">' +
            safeName +
            '</p>' +
            '<p class="network-node-sub">Niveau ' +
            level +
            ' · ' +
            rankName +
            '</p></div></div>';

        if (child.has_children) {
            inner +=
                '<div class="network-tree-expand"><button type="button" class="network-tree-expand-btn" onclick="event.stopPropagation(); loadChildren(' +
                child.id +
                ', this)">' +
                networkExpandLabel(child.children_count || 0) +
                '</button></div>';
        }

        li.innerHTML = inner;
        return li;
    }

    // Mobile : garder la branche développée au centre de l’écran.
    function keepBranchInView(branch) {
        const el = document.getElementById('genealogyScroll');
        const card = branch && branch.querySelector(':scope > .network-node-card');
        if (!el || !card || !window.matchMedia('(max-width: 768px)').matches) return;
        const box = el.getBoundingClientRect();
        const r = card.getBoundingClientRect();
        el.scrollTo({
            left: el.scrollLeft + r.left + r.width / 2 - box.left - el.clientWidth / 2,
            top: Math.max(0, el.scrollTop + r.top - box.top - 16),
            behavior: 'smooth',
        });
    }

    window.centerNetworkTree = function (instant) {
        const el = document.getElementById('genealogyScroll');
        if (!el) return;
        const root = el.querySelector('.network-node-card.is-root');
        if (root && window.matchMedia('(max-width: 768px)').matches) {
            // Mobile : ne déplacer que l’arbre, pas toute la page.
            const box = el.getBoundingClientRect();
            const r = root.getBoundingClientRect();
            el.scrollTo({
                left: el.scrollLeft + r.left + r.width / 2 - box.left - el.clientWidth / 2,
                top: 0,
                behavior: instant === true ? 'auto' : 'smooth',
            });
        } else if (root) {
            root.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
        } else {
            el.scrollTo({ left: (el.scrollWidth - el.clientWidth) / 2, top: 0, behavior: 'smooth' });
        }
    };

    window.copyReferralLink = function () {
        const link = document.getElementById('sponsorLink')?.textContent?.trim() || '';
        if (!link) return;
        const done = function () {
            if (typeof window.showToast === 'function') {
                window.showToast('Lien copié');
            }
        };
        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(link).then(done).catch(function () {
                fallbackCopy(link, done);
            });
        } else {
            fallbackCopy(link, done);
        }
    };

    window.shareReferralLink = function () {
        const link = document.getElementById('sponsorLink')?.textContent?.trim() || '';
        const code = document.getElementById('sponsorCode')?.textContent?.trim() || '';
        if (!link) return;
        if (navigator.share) {
            navigator.share({
                title: 'Rejoins Salang',
                text: code ? ('Inscris-toi avec mon code ' + code) : 'Inscris-toi sur Salang',
                url: link,
            }).catch(function () {});
            return;
        }
        window.copyReferralLink();
    };

    function fallbackCopy(text, cb) {
        const input = document.createElement('input');
        input.value = text;
        document.body.appendChild(input);
        input.select();
        document.execCommand('copy');
        document.body.removeChild(input);
        cb();
    }

    document.addEventListener('DOMContentLoaded', function () {
        const mount = document.getElementById('networkTreeMount');
        if (mount && typeof ResizeObserver !== 'undefined') {
            var ro = new ResizeObserver(function () {
                drawNetworkTreeLines();
            });
            ro.observe(mount);
        }
        window.addEventListener('resize', function () {
            drawNetworkTreeLines();
        });

        requestAnimationFrame(function () {
            drawNetworkTreeLines();
            centerNetworkTree(true);
        });

        initNetworkSearch();
    });

    function initNetworkSearch() {
        var searchUrl = @json(route('network.search'));
        var toggle = document.getElementById('networkSearchToggle');
        var panel = document.getElementById('networkSearchPanel');
        var inputMobile = document.getElementById('networkSearchInput');
        var inputDesktop = document.getElementById('networkSearchInputDesktop');
        var resultsMobile = document.getElementById('networkSearchResults');
        var resultsDesktop = document.getElementById('networkSearchResultsDesktop');
        var searchTimeout;
        var inputs = [inputMobile, inputDesktop].filter(Boolean);

        if (toggle && panel) {
            toggle.addEventListener('click', function () {
                var open = panel.classList.toggle('is-open');
                toggle.classList.toggle('is-active', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                panel.setAttribute('aria-hidden', open ? 'false' : 'true');
                if (open && inputMobile) {
                    inputMobile.focus();
                }
            });
        }

        function syncInputs(value, except) {
            inputs.forEach(function (el) {
                if (el !== except) el.value = value;
            });
        }

        function renderResults(box, items) {
            if (!box) return;
            if (!items.length) {
                box.innerHTML = '<p class="network-search-empty">Aucun filleul trouvé</p>';
                box.hidden = false;
                return;
            }
            box.innerHTML = items.map(function (item) {
                var code = escapeHtml(item.sponsor_id || '—');
                var name = escapeHtml(item.name || '');
                var meta = 'Niv. ' + (item.level || '—') + ' · ' + escapeHtml(item.rank || '') + ' · ' + code;
                var status = item.is_active ? 'Actif' : 'Inactif';
                return '<a class="network-search-result" href="' + escapeHtml(item.url) + '">' +
                    '<span class="network-search-result__name">' + name + '</span>' +
                    '<span class="network-search-result__meta">' + meta + ' · ' + status + '</span>' +
                    '</a>';
            }).join('');
            box.hidden = false;
        }

        function clearResults() {
            [resultsMobile, resultsDesktop].forEach(function (box) {
                if (!box) return;
                box.innerHTML = '';
                box.hidden = true;
            });
        }

        function fetchResults(query) {
            if (query.length < 2) {
                clearResults();
                return;
            }
            fetch(searchUrl + '?q=' + encodeURIComponent(query), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                credentials: 'same-origin',
            })
                .then(function (r) { return r.json(); })
                .then(function (items) {
                    var list = Array.isArray(items) ? items : [];
                    renderResults(resultsMobile, list);
                    renderResults(resultsDesktop, list);
                })
                .catch(function () {
                    clearResults();
                });
        }

        inputs.forEach(function (input) {
            input.addEventListener('input', function () {
                clearTimeout(searchTimeout);
                var q = this.value.trim();
                syncInputs(this.value, this);
                searchTimeout = setTimeout(function () { fetchResults(q); }, 280);
            });
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    this.value = '';
                    syncInputs('', this);
                    clearResults();
                    this.blur();
                }
            });
        });

        document.addEventListener('click', function (e) {
            if (e.target.closest('.network-search-results') || e.target.closest('.search-wrapper') || e.target.closest('#networkSearchToggle')) {
                return;
            }
            clearResults();
        });
    }
})();
</script>
@endpush
@endsection
