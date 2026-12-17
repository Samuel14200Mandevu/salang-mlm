@extends('layouts.app')

@section('title', 'Notifications')

@section('content')
@php
    use App\Support\NotificationPresenter;
    $filtersActive = ($status ?? 'all') !== 'all' || ($category ?? 'all') !== 'all';
    $filterButtonLabel = match (true) {
        ($status ?? 'all') === 'unread' => 'Non lues',
        ($status ?? 'all') === 'read' => 'Lues',
        ($category ?? 'all') !== 'all' => ($categories[$category] ?? 'Filtrer'),
        default => 'Filtrer',
    };
@endphp
<div class="notifications-page space-y-4 sm:space-y-6">

    @include('notifications.partials.catalog-head', [
        'notifications' => $notifications,
        'unreadCount' => $unreadCount,
        'totalCount' => $totalCount ?? $notifications->total(),
        'q' => $q ?? '',
        'status' => $status ?? 'all',
        'category' => $category ?? 'all',
        'categories' => $categories ?? NotificationPresenter::CATEGORIES,
    ])

    {{-- Desktop — titre + recherche + Filtrer (comme admin membres) --}}
    <div class="notifications-page-header-desktop animate-fadeInUp">
        <div class="member-page-intro">
            <h1 class="text-xl sm:text-2xl md:text-3xl font-bold text-[var(--text-primary)]">Centre de notifications</h1>
            <p class="text-sm sm:text-base text-[var(--text-secondary)] mt-0.5 sm:mt-1">
                {{ $unreadCount ?? 0 }} non lue(s) · {{ $totalCount ?? $notifications->count() }} au total
                @if(filled($q ?? null))
                    <span class="text-xs text-[var(--text-tertiary)]">· « {{ $q }} »</span>
                @endif
            </p>
        </div>
        <div class="supervision-header-actions notifications-header-actions">
            <form method="GET" action="{{ route('notifications.index') }}" class="header-search notifications-desktop-search">
                @if(($status ?? 'all') !== 'all')
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                @if(($category ?? 'all') !== 'all')
                    <input type="hidden" name="category" value="{{ $category }}">
                @endif
                <div class="search-wrapper">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="search"
                           name="q"
                           class="search-input"
                           placeholder="Rechercher une notification"
                           autocomplete="off"
                           value="{{ $q ?? '' }}"
                           aria-label="Rechercher une notification">
                </div>
            </form>

            <div class="supervision-filter-wrap" x-data="{ open: false }" @keydown.escape.window="open = false">
                <button type="button"
                        @click="open = !open"
                        class="btn btn-outline btn-sm {{ $filtersActive ? 'border-[var(--primary)] text-[var(--primary)]' : '' }}"
                        :aria-expanded="open"
                        aria-haspopup="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                    </svg>
                    <span>{{ $filterButtonLabel }}</span>
                </button>
                <div x-show="open"
                     x-cloak
                     x-transition
                     @click.outside="open = false"
                     class="users-filter-menu users-filter-panel">
                    <form method="GET" action="{{ route('notifications.index') }}" class="space-y-2">
                        @if(filled($q ?? null))
                            <input type="hidden" name="q" value="{{ $q }}">
                        @endif
                        <div>
                            <label for="notif-status-desktop">État</label>
                            <select id="notif-status-desktop" name="status" class="form-control">
                                <option value="all" @selected(($status ?? 'all') === 'all')>Toutes</option>
                                <option value="unread" @selected(($status ?? '') === 'unread')>Non lues</option>
                                <option value="read" @selected(($status ?? '') === 'read')>Lues</option>
                            </select>
                        </div>
                        <div>
                            <label for="notif-category-desktop">Catégorie</label>
                            <select id="notif-category-desktop" name="category" class="form-control">
                                @foreach(($categories ?? NotificationPresenter::CATEGORIES) as $key => $label)
                                    <option value="{{ $key }}" @selected(($category ?? 'all') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex gap-2 pt-1">
                            <button type="submit" class="btn btn-primary btn-sm flex-1">Appliquer</button>
                            <a href="{{ route('notifications.index') }}" class="btn btn-outline btn-sm">Effacer</a>
                        </div>
                    </form>
                </div>
            </div>

            @if(($unreadCount ?? 0) > 0)
                <form action="{{ route('notifications.mark-all-read') }}" method="POST" class="inline-flex">
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm" title="Tout marquer comme lu" aria-label="Tout marquer comme lu">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                        </svg>
                        <span>Tout marquer comme lu</span>
                    </button>
                </form>
            @endif

            @if(($totalCount ?? 0) > 0)
                <button type="button"
                        class="btn btn-outline btn-sm btn-round-icon"
                        id="notificationsSelectModeBtnDesktop"
                        title="Sélectionner"
                        aria-label="Sélectionner pour supprimer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                    </svg>
                </button>

                <form action="{{ route('notifications.destroy-all') }}"
                      method="POST"
                      class="inline-flex shrink-0"
                      id="notificationsDestroyAllForm">
                    @csrf
                    @method('DELETE')
                    <button type="button"
                            id="notificationsDestroyAllBtn"
                            class="btn btn-outline btn-sm btn-round-icon"
                            title="Tout supprimer"
                            aria-label="Tout supprimer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                    </button>
                </form>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="notifications-page-flash p-3 sm:p-4 bg-green-500/10 border border-green-500/20 rounded-lg text-green-500 text-sm animate-fadeIn">
            {{ session('success') }}
        </div>
    @endif

    <div class="animate-fadeInUp delay-1">
        @include('notifications.partials.feed-list', [
            'notifications' => $notifications,
            'showRouteName' => 'notifications.show',
            'isFiltered' => filled($q ?? null) || $filtersActive,
            'selectable' => true,
            'onlyAnnouncementLinks' => true,
            'financeSheetInline' => true,
            'accountSheetInline' => true,
        ])
    </div>

    @include('wallet.partials.transaction-detail-sheet')
    @include('notifications.partials.account-detail-sheet')

    {{-- Barre de sélection (longue pression / bouton Sélectionner) --}}
    <div class="notifications-select-bar" id="notificationsSelectBar" hidden aria-live="polite">
        <button type="button" class="notifications-select-bar__cancel" id="notificationsSelectCancel">
            Annuler
        </button>
        <button type="button" class="notifications-select-bar__all" id="notificationsSelectAll">
            Tout
        </button>
        <span class="notifications-select-bar__count" id="notificationsSelectCount">0 sélectionnée(s)</span>
        <form action="{{ route('notifications.destroy-selected') }}"
              method="POST"
              id="notificationsDestroySelectedForm"
              class="notifications-select-bar__form">
            @csrf
            @method('DELETE')
            <div id="notificationsSelectedIds"></div>
            <button type="button"
                    class="notifications-select-bar__delete"
                    id="notificationsSelectDelete"
                    disabled>
                Supprimer
            </button>
        </form>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var head = document.getElementById('notificationsCatalogHead');
    var searchToggle = document.getElementById('notificationsSearchToggle');
    var searchPanel = document.getElementById('notificationsSearchPanel');
    var filterToggle = document.getElementById('notificationsFilterToggle');
    var filterPanel = document.getElementById('notificationsFiltersPanel');

    function setPanel(panel, toggle, open) {
        if (!panel || !toggle) return;
        panel.classList.toggle('is-open', open);
        toggle.classList.toggle('is-active', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        panel.setAttribute('aria-hidden', open ? 'false' : 'true');
    }

    if (searchToggle && searchPanel) {
        searchToggle.addEventListener('click', function () {
            var open = !searchPanel.classList.contains('is-open');
            setPanel(searchPanel, searchToggle, open);
            if (open) {
                setPanel(filterPanel, filterToggle, false);
                var input = searchPanel.querySelector('input[type="search"]');
                if (input) input.focus();
            }
            if (head) head.classList.toggle('is-filters-open', open || (filterPanel && filterPanel.classList.contains('is-open')));
        });
    }

    if (filterToggle && filterPanel) {
        filterToggle.addEventListener('click', function () {
            var open = !filterPanel.classList.contains('is-open');
            setPanel(filterPanel, filterToggle, open);
            if (open) setPanel(searchPanel, searchToggle, false);
            if (head) head.classList.toggle('is-filters-open', open || (searchPanel && searchPanel.classList.contains('is-open')));
        });
    }

    var destroyAllForm = document.getElementById('notificationsDestroyAllForm');
    var destroyAllBtn = document.getElementById('notificationsDestroyAllBtn');

    function openDestroyAllDialog() {
        if (!destroyAllForm) return;

        if (typeof window.showConfirmDialog !== 'function') {
            console.error('showConfirmDialog indisponible');
            return;
        }

        window.showConfirmDialog({
            type: 'danger',
            title: 'Supprimer toutes les notifications',
            message: 'Cette action est définitive. Toutes vos notifications seront effacées.',
            confirmText: 'Tout supprimer',
            onConfirm: function () {
                if (typeof window.closeConfirmDialog === 'function') {
                    window.closeConfirmDialog();
                }
                destroyAllForm.submit();
            },
            form: destroyAllForm
        });
    }

    if (destroyAllBtn) {
        destroyAllBtn.addEventListener('click', function (e) {
            e.preventDefault();
            openDestroyAllDialog();
        });
    }

    if (destroyAllForm) {
        destroyAllForm.addEventListener('submit', function (e) {
            e.preventDefault();
            openDestroyAllDialog();
        });
    }

    /* —— Sélection longue pression / supprimer —— */
    var feed = document.getElementById('notificationsFeedSelectable');
    var selectBar = document.getElementById('notificationsSelectBar');
    var selectCount = document.getElementById('notificationsSelectCount');
    var selectCancel = document.getElementById('notificationsSelectCancel');
    var selectAllBtn = document.getElementById('notificationsSelectAll');
    var selectDelete = document.getElementById('notificationsSelectDelete');
    var selectedIdsMount = document.getElementById('notificationsSelectedIds');
    var destroySelectedForm = document.getElementById('notificationsDestroySelectedForm');
    var pageRoot = document.querySelector('.notifications-page');
    var selectModeBtn = document.getElementById('notificationsSelectModeBtn');
    var selectModeBtnDesktop = document.getElementById('notificationsSelectModeBtnDesktop');

    if (!feed || !selectBar) return;

    var selected = new Set();
    var selecting = false;
    var longPressTimer = null;
    var longPressTriggered = false;
    var LONG_MS = 480;

    function cards() {
        return Array.prototype.slice.call(feed.querySelectorAll('[data-notif-selectable]'));
    }

    function syncUi() {
        cards().forEach(function (card) {
            var id = card.getAttribute('data-notif-id');
            card.classList.toggle('is-selected', selected.has(id));
        });
        var n = selected.size;
        if (selectCount) {
            selectCount.textContent = n <= 1
                ? n + ' sélectionnée'
                : n + ' sélectionnées';
        }
        if (selectDelete) selectDelete.disabled = n === 0;
        if (selectedIdsMount) {
            selectedIdsMount.innerHTML = '';
            selected.forEach(function (id) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'ids[]';
                input.value = id;
                selectedIdsMount.appendChild(input);
            });
        }
    }

    function enterSelect(seedId) {
        if (selecting) return;
        selecting = true;
        if (pageRoot) pageRoot.classList.add('is-selecting');
        feed.classList.add('is-selecting');
        selectBar.hidden = false;
        selected.clear();
        if (seedId) selected.add(seedId);
        syncUi();
        if (navigator.vibrate) {
            try { navigator.vibrate(12); } catch (e) {}
        }
    }

    function exitSelect() {
        selecting = false;
        selected.clear();
        if (pageRoot) pageRoot.classList.remove('is-selecting');
        feed.classList.remove('is-selecting');
        selectBar.hidden = true;
        syncUi();
    }

    function toggleCard(card) {
        var id = card.getAttribute('data-notif-id');
        if (!id) return;
        if (selected.has(id)) selected.delete(id);
        else selected.add(id);
        syncUi();
        if (selected.size === 0) exitSelect();
    }

    function clearLongPress() {
        if (longPressTimer) {
            clearTimeout(longPressTimer);
            longPressTimer = null;
        }
    }

    feed.addEventListener('click', function (e) {
        var card = e.target.closest('[data-notif-selectable]');
        if (!card || !feed.contains(card)) return;

        if (selecting) {
            e.preventDefault();
            e.stopPropagation();
            toggleCard(card);
            return;
        }

        if (longPressTriggered) {
            e.preventDefault();
            e.stopPropagation();
            longPressTriggered = false;
        }
    }, true);

    cards().forEach(function (card) {
        card.addEventListener('touchstart', function (e) {
            if (selecting) return;
            longPressTriggered = false;
            clearLongPress();
            longPressTimer = setTimeout(function () {
                longPressTriggered = true;
                enterSelect(card.getAttribute('data-notif-id'));
            }, LONG_MS);
        }, { passive: true });

        card.addEventListener('touchend', clearLongPress, { passive: true });
        card.addEventListener('touchmove', clearLongPress, { passive: true });
        card.addEventListener('touchcancel', clearLongPress, { passive: true });

        card.addEventListener('contextmenu', function (e) {
            e.preventDefault();
            if (!selecting) enterSelect(card.getAttribute('data-notif-id'));
        });
    });

    function startSelectMode() {
        enterSelect(null);
    }

    if (selectModeBtn) selectModeBtn.addEventListener('click', startSelectMode);
    if (selectModeBtnDesktop) selectModeBtnDesktop.addEventListener('click', startSelectMode);
    if (selectCancel) selectCancel.addEventListener('click', exitSelect);

    if (selectAllBtn) {
        selectAllBtn.addEventListener('click', function () {
            if (!selecting) enterSelect(null);
            cards().forEach(function (card) {
                selected.add(card.getAttribute('data-notif-id'));
            });
            syncUi();
        });
    }

    if (selectDelete && destroySelectedForm) {
        selectDelete.addEventListener('click', function () {
            if (selected.size === 0) return;
            var n = selected.size;
            if (typeof window.showConfirmDialog !== 'function') {
                destroySelectedForm.submit();
                return;
            }
            window.showConfirmDialog({
                type: 'danger',
                title: n <= 1 ? 'Supprimer la notification' : 'Supprimer ' + n + ' notifications',
                message: 'Cette action est définitive.',
                confirmText: 'Supprimer',
                onConfirm: function () {
                    if (typeof window.closeConfirmDialog === 'function') {
                        window.closeConfirmDialog();
                    }
                    destroySelectedForm.submit();
                },
                form: destroySelectedForm
            });
        });
    }

    /* Marquer comme lue à l’ouverture du détail finance (sheet) */
    document.addEventListener('click', function (e) {
        var el = e.target.closest('[data-notif-mark-read]');
        if (!el || !document.contains(el)) return;
        if (pageRoot && pageRoot.classList.contains('is-selecting')) return;

        var url = el.getAttribute('data-notif-mark-read');
        if (!url) return;

        var token = document.querySelector('meta[name="csrf-token"]');
        fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token ? token.getAttribute('content') : ''
            },
            credentials: 'same-origin'
        }).then(function () {
            el.classList.remove('is-unread');
            var dot = el.querySelector('.notifications-feed__card-unread');
            if (dot) dot.remove();
        }).catch(function () {});
    });
});
</script>
@endpush
@endsection
