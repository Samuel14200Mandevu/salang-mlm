<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Admin - @yield('title', 'Salang MLM')</title>

    @if(class_exists('PwaKit'))
        {!! PwaKit::head() !!}
    @endif

    <meta name="theme-color" content="#F4F5F7" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0c1017" media="(prefers-color-scheme: dark)">
    <meta name="theme-color" content="#F4F5F7" id="salang-theme-color">
    <meta name="color-scheme" content="light dark">

    <script>
        (function () {
            var stored = localStorage.getItem('theme');
            var dark = stored === 'dark' || (stored !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (dark) document.documentElement.classList.add('dark');
        })();
    </script>
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="mobile-web-app-capable" content="yes">

    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">

    {{-- Shell layout + logo avant Alpine (évite contenu sous le menu) --}}
    <style>
    html.shell-is-desktop.shell-sidebar-expanded .admin-app .main-wrapper {
        margin-left: 16rem;
        width: calc(100% - 16rem);
    }
    html.shell-is-desktop.shell-sidebar-expanded .admin-app #sidebar {
        width: 16rem;
    }
    html.shell-is-desktop.shell-sidebar-rail .admin-app .main-wrapper {
        margin-left: 5rem;
        width: calc(100% - 5rem);
    }
    html.shell-is-desktop.shell-sidebar-rail .admin-app #sidebar {
        width: 5rem;
    }
    html.shell-is-mobile .admin-app .main-wrapper {
        margin-left: 0;
        width: 100%;
    }
    html.shell-is-mobile .admin-app #sidebar {
        width: 16rem;
    }
    @media (max-width: 767px) {
        .admin-app #sidebar:not(.translate-x-0) {
            transform: translateX(-100%);
        }
    }
    </style>
    @include('partials.shell.sidebar-rail-styles')
    @include('partials.shell.sidebar-state')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="admin-app public-body h-full bg-[var(--bg-page)] text-[var(--text-primary)] antialiased">

    <div class="app-container"
         :class="{ 'admin-drawer-active': isMobile && sidebarOpen }"
         x-data="{
            sidebarOpen: window.innerWidth < 768 ? false : window.salangReadSidebarOpen(),
            isMobile: window.innerWidth < 768,
            mobileMoreOpen: false,
            toggleSidebar() {
                if (this.isMobile && this.mobileMoreOpen) {
                    this.mobileMoreOpen = false;
                }
                this.sidebarOpen = !this.sidebarOpen;
                if (!this.isMobile) {
                    window.salangPersistSidebarOpen(this.sidebarOpen);
                }
            },
            openMobileDrawer() {
                this.mobileMoreOpen = false;
                this.sidebarOpen = true;
            },
            closeSidebar() {
                this.sidebarOpen = false;
                if (!this.isMobile) {
                    window.salangPersistSidebarOpen(false);
                }
            }
         }"
         x-init="
            isMobile = window.innerWidth < 768;
            sidebarOpen = isMobile ? false : window.salangReadSidebarOpen();
            window.salangSyncSidebarShell(sidebarOpen);
            window.addEventListener('resize', () => {
                const wasMobile = isMobile;
                isMobile = window.innerWidth < 768;
                if (isMobile) {
                    sidebarOpen = false;
                    mobileMoreOpen = false;
                } else if (wasMobile) {
                    sidebarOpen = window.salangReadSidebarOpen();
                }
                window.salangSyncSidebarShell(sidebarOpen);
            });
            const syncAdminScrollLock = () => {
                const lock = mobileMoreOpen || (isMobile && sidebarOpen);
                document.body.classList.toggle('admin-mobile-scroll-lock', !!lock);
            };
            $watch('mobileMoreOpen', syncAdminScrollLock);
            $watch('sidebarOpen', (open) => {
                syncAdminScrollLock();
                if (open && isMobile) {
                    mobileMoreOpen = false;
                    $nextTick(() => document.getElementById('adminDrawerCloseBtn')?.focus({ preventScroll: true }));
                }
            });
         "
         @sidebar-toggle.window="toggleSidebar()"
         @admin-close-drawer.window="if (isMobile) closeSidebar()"
         @keydown.escape.window="if (isMobile && sidebarOpen) closeSidebar()">

        <!-- Mobile overlay -->
        <div x-show="sidebarOpen && isMobile"
             x-cloak
             @click="closeSidebar()"
             class="admin-mobile-drawer-backdrop fixed inset-0 bg-black/45 z-40 lg:hidden"
             x-transition:enter="transition-opacity ease-linear duration-250"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition-opacity ease-linear duration-250"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             style="display: none;">
        </div>

        <!-- Sidebar -->
        <aside id="sidebar"
               class="fixed top-0 left-0 z-50 h-full transition-all duration-200 ease-in-out"
               aria-label="Navigation administration"
               :role="isMobile && sidebarOpen ? 'dialog' : 'complementary'"
               :aria-modal="isMobile && sidebarOpen ? 'true' : null"
               :aria-hidden="isMobile && !sidebarOpen ? 'true' : null"
               :class="{
                  'w-64': sidebarOpen && !isMobile,
                  'w-20 sidebar-is-rail': !sidebarOpen && !isMobile,
                  'admin-sidebar-drawer-open w-64 translate-x-0': sidebarOpen && isMobile,
                  'w-64 -translate-x-full pointer-events-none': !sidebarOpen && isMobile
               }">

            <div class="admin-sidebar-panel h-full bg-[var(--bg-navbar)] border-r border-[var(--border-color)] flex flex-col overflow-hidden sidebar-shell">
                <div class="cashier-sidebar-accent" aria-hidden="true"></div>

                @include('layouts.partials.sidebar-mobile-drawer-head', ['drawerVariant' => 'admin'])

            <!-- Logo (desktop) -->
            <div class="sidebar-logo-bar hidden md:flex items-center justify-between h-16 border-b border-[var(--border-color)] flex-shrink-0"
                 :class="sidebarOpen ? 'px-4' : 'px-2'">
                <a href="{{ route('admin.dashboard') }}"
                   class="sidebar-brand-link flex items-center justify-center flex-1 min-w-0"
                   @click="if (isMobile) closeSidebar()">
                    <img src="{{ asset('images/salang_logo.png') }}"
                         alt="Salang"
                         width="160"
                         height="56"
                         decoding="async"
                         class="sidebar-logo-img sidebar-logo-full logo-themeable">
                </a>
            </div>

            <!-- Menu -->
            <nav class="admin-sidebar-nav sidebar-mobile-drawer-nav flex-1 overflow-y-auto py-4 px-2 custom-scrollbar"
                 @click="if (isMobile && $event.target.closest('a.sidebar-link, button.sidebar-link')) closeSidebar()">
                <ul class="space-y-0.5">

                    <!-- Dashboard + bascule <> desktop -->
                    <li class="admin-sidebar-home-item">
                        <div class="admin-sidebar-home-row">
                            <a href="{{ route('admin.dashboard') }}"
                               class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"
                               data-title="Accueil">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
                                </svg>
                                <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Accueil</span>
                            </a>
                            <button type="button"
                                    class="admin-rail-chevron"
                                    x-show="!isMobile"
                                    x-cloak
                                    @click.stop="toggleSidebar()"
                                    :aria-label="sidebarOpen ? 'Réduire le menu' : 'Agrandir le menu'"
                                    :title="sidebarOpen ? 'Réduire le menu' : 'Agrandir le menu'">
                                <span class="admin-rail-chevron__icon" aria-hidden="true" x-text="sidebarOpen ? '‹' : '›'"></span>
                            </button>
                        </div>
                    </li>

                    <!-- Section Gestion -->
                    <li>
                        <div class="sidebar-section" :class="!sidebarOpen ? 'hidden' : ''">Gestion</div>
                    </li>

                    <li>
                        <a href="{{ route('admin.cashiers.index') }}"
                           class="sidebar-link {{ request()->routeIs('admin.cashiers*') ? 'active' : '' }}"
                           data-title="Employés">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Employés</span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('admin.packages') }}"
                           class="sidebar-link {{ request()->routeIs('admin.packages*') ? 'active' : '' }}"
                           data-title="Packages">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Packages</span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('admin.pharmacy.dashboard') }}"
                           class="sidebar-link {{ request()->routeIs('admin.pharmacy*', 'admin.products*') ? 'active' : '' }}"
                           data-title="Pharmacie">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Pharmacie</span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('admin.orders.index') }}"
                           class="sidebar-link {{ request()->routeIs('admin.orders*') ? 'active' : '' }}"
                           data-title="Commandes">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Commandes</span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('admin.consultations.index') }}"
                           class="sidebar-link {{ request()->routeIs('admin.consultations*') ? 'active' : '' }}"
                           data-title="Consultations">
                            <div class="relative">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <span id="adminConsultationDot" class="notification-dot workflow-notify-accent" style="display:none;"></span>
                            </div>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">
                                Consultations
                                <span id="adminConsultationBadge" class="badge-count workflow-notify-accent" style="display:none;">0</span>
                            </span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('cashier.reports.index', ['status' => 'submitted']) }}"
                           class="sidebar-link {{ request()->routeIs('cashier.reports*') && request('status') === 'submitted' ? 'active' : '' }}"
                           data-title="Rapports à valider">
                            <div class="relative">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <span id="adminReportDot" class="notification-dot workflow-notify-accent" style="display:none;"></span>
                            </div>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">
                                Rapports caisse
                                <span id="adminReportBadge" class="badge-count workflow-notify-accent" style="display:none;">0</span>
                            </span>
                        </a>
                    </li>

                    <!-- Section Finances -->
                    <li>
                        <div class="sidebar-section" :class="!sidebarOpen ? 'hidden' : ''">Finances</div>
                    </li>

                    <li>
                        <a href="{{ route('admin.commissions') }}"
                           class="sidebar-link {{ request()->routeIs('admin.commissions*') ? 'active' : '' }}"
                           data-title="Commissions">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Commissions</span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('admin.wallets') }}"
                           class="sidebar-link {{ request()->routeIs('admin.wallets*') ? 'active' : '' }}"
                           data-title="Portefeuilles">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Portefeuilles</span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('admin.withdrawals') }}"
                           class="sidebar-link {{ request()->routeIs('admin.withdrawals*') ? 'active' : '' }}"
                           data-title="Retraits">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Retraits</span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('admin.member-trash.index') }}"
                           class="sidebar-link {{ request()->routeIs('admin.member-trash*') ? 'active' : '' }}"
                           data-title="Poubelle">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 6V4.5A1.5 1.5 0 019.5 3h5A1.5 1.5 0 0116 4.5V6"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 6l-1 14.5A2 2 0 0116 22.5H8a2 2 0 01-2-2L5 6"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 11v6M14 11v6"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Poubelle</span>
                        </a>
                    </li>

                    <!-- Section Rangs -->
                    <li>
                        <div class="sidebar-section" :class="!sidebarOpen ? 'hidden' : ''">Rangs</div>
                    </li>

                    <li>
                        <a href="{{ route('admin.ranks') }}"
                           class="sidebar-link {{ request()->routeIs('admin.ranks*') ? 'active' : '' }}"
                           data-title="Gestion des Rangs">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Gestion des Rangs</span>
                        </a>
                    </li>

                    <!-- Section Rapports -->
                    <li>
                        <div class="sidebar-section" :class="!sidebarOpen ? 'hidden' : ''">Rapports</div>
                    </li>

                    <li>
                        <a href="{{ route('admin.reports') }}"
                           class="sidebar-link {{ request()->routeIs('admin.reports*') ? 'active' : '' }}"
                           data-title="Rapports">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Rapports</span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('admin.pos-reports.index') }}"
                           class="sidebar-link {{ request()->routeIs('admin.pos-reports.*') ? 'active' : '' }}"
                           data-title="Rapports POS">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Rapports POS</span>
                        </a>
                    </li>

                    <!-- Section Administration -->
                    <li>
                        <div class="sidebar-section" :class="!sidebarOpen ? 'hidden' : ''">Administration</div>
                    </li>

                    <li>
                        <a href="{{ route('site-management.contacts.index') }}"
                           class="sidebar-link {{ request()->routeIs('site-management.contacts.*') ? 'active' : '' }}"
                           data-title="Messages site">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Messages site</span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('admin.settings') }}"
                           class="sidebar-link {{ request()->routeIs('admin.settings*', 'admin.kyc*') ? 'active' : '' }}"
                           data-title="Paramètres">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Paramètres</span>
                        </a>
                    </li>

                    <!-- Séparateur -->
                    <li class="pt-3 mt-3 border-t border-[var(--border-color)]">
                        <a href="{{ route('view-as-member') }}" class="sidebar-link" data-title="Compte membre">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                            </svg>
                            <span class="label" :class="!sidebarOpen ? 'hidden' : ''">Compte membre</span>
                        </a>
                    </li>

                    <li class="admin-sidebar-logout-item pt-4 mt-4 border-t border-[var(--border-color)] md:hidden">
                        <form method="POST" action="{{ route('logout') }}" class="admin-sidebar-logout logout-form sidebar-logout-form">
                            @csrf
                            <button type="button"
                                    onclick="confirmLogout(event)"
                                    class="sidebar-link sidebar-link--button sidebar-link--logout danger w-full"
                                    data-title="Déconnexion"
                                    aria-label="Déconnexion">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                </svg>
                                <span class="label">Déconnexion</span>
                            </button>
                        </form>
                    </li>
                </ul>
            </nav>

            <!-- Bas de sidebar : déconnexion (desktop Quixotic) -->
            <div class="admin-sidebar-profile p-3 border-t border-[var(--border-color)] flex-shrink-0 max-md:hidden">
                <form method="POST" action="{{ route('logout') }}" class="admin-sidebar-logout logout-form">
                    @csrf
                    <button type="button"
                            onclick="confirmLogout(event)"
                            class="sidebar-link danger w-full justify-center"
                            data-title="Déconnexion"
                            aria-label="Déconnexion">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                        <span class="label">Déconnexion</span>
                    </button>
                </form>
            </div>

            <p class="sidebar-mobile-drawer-version md:hidden" aria-hidden="true">Version 1.0.0</p>
            </div>
        </aside>

        <!-- Contenu principal -->
        <div class="main-wrapper"
             :style="{
                'margin-left': (!isMobile && sidebarOpen) ? '16rem' : (!isMobile && !sidebarOpen) ? '5rem' : '0',
                'width': (!isMobile && sidebarOpen) ? 'calc(100% - 16rem)' : (!isMobile && !sidebarOpen) ? 'calc(100% - 5rem)' : '100%'
             }">

            @php
                $adminTopTabs = [
                    ['label' => 'Accueil', 'route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'params' => []],
                    ['label' => 'Membres', 'route' => 'admin.users', 'match' => 'admin.users*', 'params' => []],
                    ['label' => 'Commandes', 'route' => 'admin.orders.index', 'match' => 'admin.orders*', 'params' => []],
                    ['label' => 'Consultations', 'route' => 'admin.consultations.index', 'match' => 'admin.consultations*', 'params' => []],
                    ['label' => 'Rapports caisse', 'route' => 'cashier.reports.index', 'match' => 'cashier.reports*', 'params' => ['status' => 'submitted']],
                ];
            @endphp

            <!-- Top Navigation -->
            <nav class="cashier-topbar bg-[var(--bg-navbar)] border-b border-[var(--border-color)] sticky top-0 z-40 flex-shrink-0">
                <div class="px-3 sm:px-4 lg:px-6">
                    <div class="flex justify-between items-center h-14 sm:h-16 gap-2">

                        <a href="{{ route('admin.dashboard') }}"
                           class="admin-topbar-brand items-center gap-2.5 shrink-0 no-underline"
                           aria-label="Salang Group — Health Care International">
                            <img src="{{ asset('images/salang_logo.png') }}"
                                 alt="Salang"
                                 width="120"
                                 height="40"
                                 decoding="async"
                                 class="admin-topbar-brand__logo logo-themeable">
                            <span class="admin-topbar-brand__text">
                                <span class="admin-topbar-brand__title">Salang Group</span>
                                <span class="admin-topbar-brand__subtitle">Health Care International</span>
                            </span>
                        </a>

                        <div class="flex items-center gap-2 sm:gap-3 min-w-0 md:hidden">
                            <button type="button"
                                    @click="toggleSidebar()"
                                    class="p-1.5 sm:p-2 rounded-md hover:bg-[var(--bg-secondary)] transition-colors flex-shrink-0"
                                    aria-label="Menu">
                                <svg class="w-5 h-5 text-[var(--text-primary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                                </svg>
                            </button>

                            <div class="min-w-0 flex-1">
                                <h1 id="pageTitle" class="text-base sm:text-lg font-semibold text-[var(--text-primary)] truncate">Administration</h1>
                            </div>
                        </div>

                        {{-- Onglets Quixotic (≥1024px via CSS) --}}
                        <div class="admin-quixotic-tabs-host flex flex-1 items-center justify-center min-w-0 px-2">
                            <div class="admin-quixotic-tabs flex items-center gap-1">
                                @foreach($adminTopTabs as $tab)
                                    @php
                                        $tabActive = request()->routeIs($tab['match']) && (
                                            empty($tab['params']['status']) || request('status') === $tab['params']['status']
                                        );
                                        try {
                                            $tabHref = route($tab['route'], $tab['params']);
                                        } catch (\Throwable $e) {
                                            $tabHref = '#';
                                        }
                                    @endphp
                                    <a href="{{ $tabHref }}"
                                       @class([
                                           'admin-quixotic-tab px-3 py-1.5 text-sm font-medium rounded-xl transition-colors whitespace-nowrap',
                                           'is-active' => $tabActive,
                                       ])>
                                        {{ $tab['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>

                        <div class="flex items-center gap-1 sm:gap-2 lg:gap-3 flex-shrink-0">

                            @include('partials.shell.workflow-bell-dropdown', [
                                'workflowBell' => [
                                    'idPrefix' => 'adminWorkflow',
                                    'panelTitle' => 'Notifications admin',
                                    'indexUrl' => route('admin.notifications.index'),
                                    'consultationsUrl' => route('admin.consultations.index'),
                                    'reportsUrl' => route('cashier.reports.index', ['status' => 'submitted']),
                                    'consultationsLabel' => 'Consultations',
                                    'reportsLabel' => 'Rapports caisse',
                                    'consultationsHint' => 'Fiches envoyées par les caissiers',
                                    'reportsHint' => 'Rapports journaliers soumis',
                                    'emptyText' => 'Aucune validation en attente.',
                                    'urgentLabel' => 'Traiter en priorité',
                                ],
                            ])

                            <!-- Theme Toggle -->
                            <button type="button" id="theme-toggle"
                                    class="p-1.5 sm:p-2 rounded-md hover:bg-[var(--bg-secondary)] transition-colors"
                                    aria-label="Changer le thème">
                                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-[var(--text-primary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" id="theme-icon"/>
                                </svg>
                            </button>

                            <!-- Profil dropdown -->
                            @auth
                                <div class="relative" x-data="{ open: false }">
                                    <button @click="open = !open"
                                            class="flex items-center gap-1 sm:gap-2 p-1.5 sm:p-2 rounded-md hover:bg-[var(--bg-secondary)] transition-colors">
                                        <span class="hidden sm:inline text-xs sm:text-sm text-[var(--text-primary)] truncate max-w-[60px] md:max-w-[100px]">
                                            {{ Auth::user()?->name }}
                                        </span>
                                        <div class="w-8 h-8 rounded-full bg-[var(--primary)] flex items-center justify-center text-[var(--text-inverse)] font-medium text-sm flex-shrink-0">
                                            @if(Auth::user()?->avatar && file_exists(public_path('storage/avatars/' . Auth::user()?->avatar)))
                                                <img src="{{ asset('storage/avatars/' . Auth::user()?->avatar) }}"
                                                     alt="Avatar" class="w-8 h-8 rounded-full object-cover">
                                            @else
                                                {{ strtoupper(substr(Auth::user()?->name, 0, 1)) }}
                                            @endif
                                        </div>
                                    </button>

                                    <div x-show="open" @click.away="open = false"
                                         class="absolute right-0 mt-2 w-48 sm:w-56 bg-[var(--bg-card)] rounded-lg shadow-sm py-1 border border-[var(--border-color)] z-50"
                                         x-transition:enter="transition ease-out duration-150"
                                         x-transition:enter-start="opacity-0 scale-95"
                                         x-transition:enter-end="opacity-100 scale-100"
                                         style="display: none;">

                                        <div class="px-4 py-2 border-b border-[var(--border-color)] sm:hidden">
                                            <p class="text-sm font-medium text-[var(--text-primary)]">{{ Auth::user()?->name }}</p>
                                            <p class="text-xs text-[var(--text-secondary)] truncate">{{ Auth::user()?->email }}</p>
                                        </div>

                                        <a href="{{ route('admin.dashboard') }}" class="block px-4 py-2.5 hover:bg-[var(--bg-hover)] text-sm text-[var(--text-primary)] transition-colors">
                                            <span class="flex items-center gap-2">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
                                                </svg>
                                                Accueil Admin
                                            </span>
                                        </a>
                                        <a href="{{ url('/?site=1') }}" class="block px-4 py-2.5 hover:bg-[var(--bg-hover)] text-sm text-[var(--text-primary)] transition-colors">
                                            <span class="flex items-center gap-2">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                                                </svg>
                                                Voir le site
                                            </span>
                                        </a>
                                        <a href="{{ route('profile.index') }}" class="block px-4 py-2.5 hover:bg-[var(--bg-hover)] text-sm text-[var(--text-primary)] transition-colors">
                                            <span class="flex items-center gap-2">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                                </svg>
                                                Mon Profil
                                            </span>
                                        </a>
                                        <hr class="border-[var(--border-color)]">

                                        <form method="POST" action="{{ route('logout') }}" id="logout-form" class="logout-form">
                                            @csrf
                                            <button type="button"
                                                    onclick="confirmLogout(event)"
                                                    class="block w-full text-left px-4 py-2.5 hover:bg-[var(--bg-hover)] text-sm text-[var(--ui-stat-danger)] transition-colors">
                                                <span class="flex items-center gap-2">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                                    </svg>
                                                    Déconnexion
                                                </span>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            @endauth
                        </div>
                    </div>
                </div>
            </nav>

            <!-- Contenu -->
            <main class="main-content" id="main-content">
                <div class="admin-mobile-page space-y-3 sm:space-y-6 @stack('admin_mobile_page_extra_classes')">
                    @stack('admin_mobile_greeting')
                    @yield('content')
                </div>
            </main>

        </div>

        @include('admin.layouts.partials.bottom-nav')
    </div>

    <!-- ===== CONFIRMATION DIALOG ===== -->
    <div id="confirmDialog" class="confirm-overlay">
        <div class="confirm-dialog">
            <div class="icon danger">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"/>
                    <line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </div>
            <h3>Confirmation de déconnexion</h3>
            <p>Êtes-vous sûr de vouloir vous déconnecter ? Vous devrez vous reconnecter pour accéder à votre compte.</p>
            <div class="actions">
                <button type="button" class="btn btn-cancel" onclick="closeConfirmDialog()">Annuler</button>
                <button type="button" class="btn btn-confirm" id="confirmLogoutBtn">Se déconnecter</button>
            </div>
        </div>
    </div>

    @if(class_exists('PwaKit'))
        {!! PwaKit::scripts() !!}
    @endif

    @stack('scripts')

    <script>
    // ============================================================
    // CONFIRMATION LOGOUT
    // ============================================================
    let confirmCallback = null;
    let confirmForm = null;

    function showConfirmDialog(options) {
        const dialog = document.getElementById('confirmDialog');
        const icon = dialog.querySelector('.icon');
        const title = dialog.querySelector('h3');
        const message = dialog.querySelector('p');
        const confirmBtn = document.getElementById('confirmLogoutBtn');

        icon.className = 'icon';
        icon.classList.add(options.type || 'danger');

        if (options.type === 'success') {
            icon.innerHTML = `
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="20 6 9 17 4 12"/>
                </svg>
            `;
        } else if (options.type === 'warning') {
            icon.innerHTML = `
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 9v4"/>
                    <path d="M12 17h.01"/>
                    <path d="M12 3a9 9 0 100 18 9 9 0 000-18z"/>
                </svg>
            `;
        } else {
            icon.innerHTML = `
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"/>
                    <line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            `;
        }

        title.textContent = options.title || 'Confirmation';
        message.textContent = options.message || 'Êtes-vous sûr de vouloir continuer ?';
        confirmBtn.textContent = options.confirmText || 'Confirmer';
        confirmBtn.className = 'btn btn-confirm';

        if (options.type === 'success') {
            confirmBtn.classList.add('success');
        }

        confirmCallback = options.onConfirm || null;
        confirmForm = options.form || null;

        dialog.classList.add('active');
    }

    function closeConfirmDialog() {
        document.getElementById('confirmDialog').classList.remove('active');
        confirmCallback = null;
        confirmForm = null;
    }

    window.showConfirmDialog = showConfirmDialog;
    window.closeConfirmDialog = closeConfirmDialog;

    function confirmLogout(event) {
        event.preventDefault();
        const form = event.target.closest('form');

        showConfirmDialog({
            type: 'danger',
            title: 'Confirmation de déconnexion',
            message: 'Êtes-vous sûr de vouloir vous déconnecter ?',
            confirmText: 'Se déconnecter',
            onConfirm: function() {
                if (form) form.submit();
                closeConfirmDialog();
            },
            form: form
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        const confirmBtn = document.getElementById('confirmLogoutBtn');
        if (confirmBtn) {
            confirmBtn.addEventListener('click', function() {
                if (typeof confirmCallback === 'function') {
                    confirmCallback();
                } else if (confirmForm) {
                    confirmForm.submit();
                }
                closeConfirmDialog();
            });
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeConfirmDialog();
        });

        document.getElementById('confirmDialog').addEventListener('click', function(e) {
            if (e.target === this) closeConfirmDialog();
        });

        // ============================================================
        // MISE À JOUR DU TITRE DYNAMIQUE (basé sur le menu actif)
        // ============================================================
        function updatePageTitle() {
            const pageTitle = document.getElementById('pageTitle');
            if (!pageTitle) return;

            // Récupérer le lien actif dans la sidebar
            const activeLink = document.querySelector('.sidebar-link.active');
            
            if (activeLink) {
                // Utiliser l'attribut data-title
                const title = activeLink.getAttribute('data-title');
                if (title) {
                    pageTitle.textContent = title;
                    return;
                }
                
                // Sinon, utiliser le texte du label
                const label = activeLink.querySelector('.label');
                if (label) {
                    pageTitle.textContent = label.textContent.trim();
                    return;
                }
            }

            // Fallback : utiliser le titre de la page
            const titleElement = document.querySelector('title');
            if (titleElement) {
                const fullTitle = titleElement.textContent;
                const cleanTitle = fullTitle.replace(/\s*[-|]\s*Salang\s*MLM\s*$/, '').trim();
                if (cleanTitle && cleanTitle !== 'Admin') {
                    pageTitle.textContent = cleanTitle;
                    return;
                }
            }

            // Fallback final
            pageTitle.textContent = 'Administration';
        }

        // Exécuter au chargement
        updatePageTitle();

        // Observer les changements dans le DOM
        const observer = new MutationObserver(function() {
            updatePageTitle();
        });

        const content = document.querySelector('.main-content');
        if (content) {
            observer.observe(content, {
                childList: true,
                subtree: true,
                characterData: true
            });
        }

        // Écouter les événements Livewire
        document.addEventListener('livewire:update', function() {
            setTimeout(updatePageTitle, 100);
        });

        document.addEventListener('livewire:load', function() {
            setTimeout(updatePageTitle, 100);
        });

        // Observer les changements de classe active dans la sidebar
        const sidebarObserver = new MutationObserver(function() {
            updatePageTitle();
        });

        document.querySelectorAll('.sidebar-link').forEach(function(link) {
            sidebarObserver.observe(link, {
                attributes: true,
                attributeFilter: ['class']
            });
        });
    });
    </script>

    @php
        $workflowPollConfig = [
            'url' => route('admin.workflow-pending-counts'),
            'links' => [
                'consultations' => route('admin.consultations.index'),
                'reports' => route('cashier.reports.index', ['status' => 'submitted']),
            ],
            'consultations' => ['badge' => 'adminConsultationBadge', 'dot' => 'adminConsultationDot'],
            'reports' => ['badge' => 'adminReportBadge', 'dot' => 'adminReportDot'],
            'header' => ['badge' => 'adminWorkflowHeaderBadge', 'dot' => 'adminWorkflowHeaderDot'],
            'mobileNav' => ['badge' => 'adminMobileNavBadge'],
        ];
    @endphp
    @include('partials.shell.workflow-notification-poll')

    <script>
    // ============================================================
    // THEME TOGGLE
    // ============================================================
    (function() {
        'use strict';

        if (localStorage.getItem('theme') === 'dark') {
            document.documentElement.classList.add('dark');
        }

        function initTheme() {
            var toggle = document.getElementById('theme-toggle');
            if (!toggle) return;

            var newToggle = toggle.cloneNode(true);
            toggle.parentNode.replaceChild(newToggle, toggle);

            function resolveIcon() {
                return newToggle.querySelector('#theme-icon')
                    || newToggle.querySelector('path')
                    || document.getElementById('theme-icon');
            }

            function setTheme(theme) {
                if (typeof window.salangApplyTheme === 'function') {
                    window.salangApplyTheme(theme);
                    return;
                }
                if (theme === 'dark') {
                    document.documentElement.classList.add('dark');
                    localStorage.setItem('theme', 'dark');
                } else {
                    document.documentElement.classList.remove('dark');
                    localStorage.setItem('theme', 'light');
                }
                updateIcon();
            }

            function updateIcon() {
                var icon = resolveIcon();
                if (!icon) return;
                if (document.documentElement.classList.contains('dark')) {
                    icon.setAttribute('d', 'M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z');
                } else {
                    icon.setAttribute('d', 'M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z');
                }
            }

            newToggle.addEventListener('click', function(e) {
                e.preventDefault();
                if (document.documentElement.classList.contains('dark')) {
                    setTheme('light');
                } else {
                    setTheme('dark');
                }
            });

            var stored = localStorage.getItem('theme');
            if (stored === 'dark' || stored === 'light') {
                setTheme(stored);
            } else if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
                setTheme('dark');
            } else {
                setTheme('light');
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initTheme);
        } else {
            initTheme();
        }
    })();
    </script>
</body>
</html>
</html>


