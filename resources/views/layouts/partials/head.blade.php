<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Salang MLM')</title>
    
    <!-- ============================================ -->
    <!-- PWA HEAD - GÉRÉ PAR LE PACKAGE              -->
    <!-- ============================================ -->
    @if(class_exists('PwaKit'))
        {!! PwaKit::head() !!}
    @endif
    
    <!-- ============================================ -->
    <!-- MÉTADONNÉES PWA MANUELLES (SÉCURITÉ)        -->
    <!-- ============================================ -->
    @php
        // Barre navigateur mobile : couleur de grade membre (si présent).
        $memberRankThemeColor = $memberRankAccent
            ?? ((auth()->check() && ! (auth()->user()?->usesItManagerShell() ?? false))
                ? \App\Support\MlmRank::dashboardAccent(auth()->user()?->rank_level)
                : null);
        $themeColorLight = $memberRankThemeColor ?: '#F4F5F7';
        $themeColorDark = $memberRankThemeColor ?: '#0c1017';
        $themeColorDefault = $memberRankThemeColor ?: '#F4F5F7';
    @endphp
    <meta name="theme-color" content="{{ $themeColorLight }}" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="{{ $themeColorDark }}" media="(prefers-color-scheme: dark)">
    <meta name="theme-color" content="{{ $themeColorDefault }}" id="salang-theme-color"@if($memberRankThemeColor) data-rank-locked="1"@endif>
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-touch-fullscreen" content="yes">
    <meta name="color-scheme" content="light dark">
    
    <!-- ============================================ -->
    <!-- FAVICONS ET ICÔNES (COMPATIBILITÉ)          -->
    <!-- ============================================ -->
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    
    <!-- ============================================ -->
    <!-- FONTS ET STYLES                              -->
    <!-- ============================================ -->
    <script>
        (function () {
            var stored = localStorage.getItem('theme');
            var dark = stored === 'dark' || (stored !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (dark) document.documentElement.classList.add('dark');
        })();
    </script>

    <style>
    html.shell-is-desktop.shell-sidebar-expanded .member-app .main-wrapper {
        margin-left: 16rem;
        width: calc(100% - 16rem);
    }
    html.shell-is-desktop.shell-sidebar-expanded .member-app #sidebar {
        width: 16rem;
    }
    html.shell-is-desktop.shell-sidebar-rail .member-app .main-wrapper {
        margin-left: 5rem;
        width: calc(100% - 5rem);
    }
    html.shell-is-desktop.shell-sidebar-rail .member-app #sidebar {
        width: 5rem;
    }
    html.shell-is-mobile .member-app .main-wrapper {
        margin-left: 0;
        width: 100%;
    }
    html.shell-is-mobile .member-app #sidebar {
        width: 16rem;
    }
    @media (max-width: 767px) {
        .member-app #sidebar:not(.translate-x-0) {
            transform: translateX(-100%);
        }
    }
    </style>
    @include('partials.shell.sidebar-rail-styles')
    @include('partials.shell.sidebar-state')

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @stack('styles')

    <style>
        [x-cloak] {
            display: none !important;
        }

        /* ===== SCROLLBAR ===== */
        .custom-scrollbar::-webkit-scrollbar {
            width: 4px;
        }
        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: var(--border-color);
            border-radius: 4px;
        }

        /* ===== TOAST CUSTOM ===== */
        .custom-toast {
            animation: slideUp 0.3s ease forwards;
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        html.confirm-dialog-open,
        html.confirm-dialog-open body {
            overflow: hidden;
            touch-action: none;
        }

        /* ===== CONFIRMATION DIALOG ===== */
        .confirm-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.25s ease, visibility 0.25s ease;
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
            padding: 1rem;
        }
        .confirm-overlay.active {
            opacity: 1;
            visibility: visible;
        }
        .confirm-overlay[hidden] {
            display: none !important;
        }
        .confirm-overlay.active[hidden] {
            display: flex !important;
        }
        .confirm-dialog {
            background: var(--bg-card);
            border-radius: var(--radius-lg);
            padding: 2rem;
            max-width: 420px;
            width: 100%;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            transform: scale(0.94) translateY(16px);
            transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
            border: 1px solid var(--border-color);
        }
        .confirm-overlay.active .confirm-dialog {
            transform: scale(1) translateY(0);
        }
        .confirm-dialog__handle {
            display: none;
        }
        .confirm-dialog .icon {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            font-size: 1.75rem;
        }
        .confirm-dialog .icon.warning {
            background: rgba(245, 158, 11, 0.15);
            color: #f59e0b;
        }
        .confirm-dialog .icon.danger {
            background: rgba(239, 68, 68, 0.15);
            color: #ef4444;
        }
        .confirm-dialog .icon.success {
            background: rgba(34, 197, 94, 0.15);
            color: #22c55e;
        }
        .confirm-dialog h3 {
            font-size: 1.125rem;
            font-weight: 700;
            color: var(--text-primary);
            text-align: center;
            margin-bottom: 0.5rem;
        }
        .confirm-dialog p {
            font-size: 0.875rem;
            color: var(--text-secondary);
            text-align: center;
            margin-bottom: 1.5rem;
            line-height: 1.5;
        }
        .confirm-dialog .actions {
            display: flex;
            gap: 0.75rem;
            justify-content: center;
        }
        .confirm-dialog .actions .btn {
            padding: 0.65rem 1.25rem;
            border-radius: var(--radius-md);
            font-weight: 600;
            font-size: 0.875rem;
            cursor: pointer;
            transition: all 0.2s ease;
            border: none;
            min-width: 110px;
            flex: 1;
        }
        .confirm-dialog .actions .btn-cancel {
            background: var(--bg-secondary);
            color: var(--text-secondary);
            border: 1px solid var(--border-color);
        }
        .confirm-dialog .actions .btn-cancel:hover {
            background: var(--bg-hover);
        }
        .confirm-dialog .actions .btn-confirm {
            background: #ef4444;
            color: white;
        }
        .confirm-dialog .actions .btn-confirm:hover {
            background: #dc2626;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
        }
        .confirm-dialog .actions .btn-confirm.success {
            background: #22c55e;
        }
        .confirm-dialog .actions .btn-confirm.success:hover {
            background: #16a34a;
            box-shadow: 0 4px 12px rgba(34, 197, 94, 0.3);
        }
        .confirm-dialog .actions .btn-confirm.warning {
            background: #f59e0b;
        }
        .confirm-dialog .actions .btn-confirm.warning:hover {
            background: #d97706;
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
        }

        @media (max-width: 767px) {
            .confirm-overlay {
                align-items: flex-end;
                padding: 0;
            }
            .confirm-dialog {
                padding: 0.75rem 1.25rem calc(1.25rem + env(safe-area-inset-bottom, 0px));
                max-width: none;
                width: 100%;
                border-radius: 1.25rem 1.25rem 0 0;
                border-left: none;
                border-right: none;
                border-bottom: none;
                transform: translateY(100%);
            }
            .confirm-overlay.active .confirm-dialog {
                transform: translateY(0);
            }
            .confirm-dialog__handle {
                display: block;
                width: 2.5rem;
                height: 0.28rem;
                border-radius: 999px;
                background: color-mix(in srgb, var(--text-secondary) 35%, transparent);
                margin: 0.15rem auto 1rem;
            }
            .confirm-dialog .icon {
                width: 48px;
                height: 48px;
                font-size: 1.5rem;
            }
            .confirm-dialog h3 {
                font-size: 1.05rem;
            }
            .confirm-dialog p {
                font-size: 0.875rem;
                margin-bottom: 1.25rem;
            }
            .confirm-dialog .actions {
                flex-direction: column-reverse;
                gap: 0.6rem;
            }
            .confirm-dialog .actions .btn {
                padding: 0.85rem 1rem;
                font-size: 0.938rem;
                min-width: 0;
                width: 100%;
                border-radius: 0.85rem;
            }
        }
    </style>
</head>
