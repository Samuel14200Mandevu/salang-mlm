    <!-- ============================================ -->
    <!-- PWA SCRIPTS - À GARDER À LA FIN              -->
    <!-- ============================================ -->
    @if(class_exists('PwaKit'))
        {!! PwaKit::scripts() !!}
    @endif
    
    <!-- Consentement aux cookies -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        if (!localStorage.getItem('cookie_consent')) {
            const banner = document.createElement('div');
            banner.id = 'cookie-consent-banner';
            banner.style.cssText = `
                position: fixed;
                bottom: 60px;
                left: 0;
                right: 0;
                background: var(--bg-card);
                border-top: 1px solid var(--border-color);
                padding: 0.75rem 1rem;
                z-index: 9999;
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: center;
                gap: 0.75rem;
                box-shadow: 0 -4px 24px rgba(0,0,0,0.1);
            `;
            
            banner.innerHTML = `
                <div style="flex: 1; min-width: 150px; text-align: center; font-size: 0.75rem; color: var(--text-secondary);">
                    Nous utilisons des cookies.
                    <a href="{{ route('cookie-policy') }}" style="color: var(--primary-500); text-decoration: underline; white-space: nowrap;">
                        En savoir plus
                    </a>
                </div>
                <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; justify-content: center;">
                    <button onclick="acceptCookies()" style="
                        padding: 0.375rem 1.25rem;
                        border-radius: var(--radius-md);
                        background: var(--gradient-primary);
                        color: white;
                        border: none;
                        font-weight: 600;
                        font-size: 0.75rem;
                        cursor: pointer;
                        transition: all 0.3s ease;
                        white-space: nowrap;
                    ">
                        Accepter
                    </button>
                    <button onclick="rejectCookies()" style="
                        padding: 0.375rem 1.25rem;
                        border-radius: var(--radius-md);
                        background: transparent;
                        color: var(--text-secondary);
                        border: 1px solid var(--border-color);
                        font-weight: 600;
                        font-size: 0.75rem;
                        cursor: pointer;
                        transition: all 0.3s ease;
                        white-space: nowrap;
                    ">
                        Refuser
                    </button>
                </div>
            `;
            document.body.appendChild(banner);
        }
    });

    function acceptCookies() {
        localStorage.setItem('cookie_consent', 'accepted');
        document.getElementById('cookie-consent-banner').remove();
    }

    function rejectCookies() {
        localStorage.setItem('cookie_consent', 'rejected');
        document.getElementById('cookie-consent-banner').remove();
    }
    </script>

    <!-- ===== CONFIRMATION LOGOUT SCRIPT ===== -->
    <script>
    // Variables globales pour le dialogue
    let confirmCallback = null;
    let confirmForm = null;

    /**
     * Afficher le dialogue de confirmation
     */
    function showConfirmDialog(options) {
        const dialog = document.getElementById('confirmDialog');
        if (!dialog) {
            console.error('confirmDialog introuvable');
            return;
        }

        const icon = dialog.querySelector('.icon');
        const title = dialog.querySelector('h3');
        const message = dialog.querySelector('p');
        const confirmBtn = document.getElementById('confirmLogoutBtn');
        const cancelBtn = document.getElementById('confirmDialogCancelBtn');
        const type = options.type || 'danger';
        const iconKind = options.icon || type;

        icon.className = 'icon';
        icon.classList.add(type === 'success' || type === 'warning' ? type : 'danger');

        if (iconKind === 'trash' || options.icon === 'trash') {
            icon.innerHTML = `
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 6h18"/>
                    <path d="M8 6V4.5A1.5 1.5 0 019.5 3h5A1.5 1.5 0 0116 4.5V6"/>
                    <path d="M19 6l-1 14.5A2 2 0 0116 22.5H8a2 2 0 01-2-2L5 6"/>
                    <path d="M10 11v6M14 11v6"/>
                </svg>
            `;
        } else if (type === 'success') {
            icon.innerHTML = `
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="20 6 9 17 4 12"/>
                </svg>
            `;
        } else if (type === 'warning') {
            icon.innerHTML = `
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 9v4"/>
                    <path d="M12 17h.01"/>
                    <path d="M12 3a9 9 0 100 18 9 9 0 000-18z"/>
                </svg>
            `;
        } else {
            icon.innerHTML = `
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"/>
                    <line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            `;
        }

        title.textContent = options.title || 'Confirmation';
        message.textContent = options.message || 'Êtes-vous sûr de vouloir continuer ?';
        confirmBtn.textContent = options.confirmText || 'Confirmer';
        confirmBtn.className = 'btn btn-confirm';
        if (cancelBtn) {
            cancelBtn.textContent = options.cancelText || 'Annuler';
        }

        if (type === 'success') {
            confirmBtn.classList.add('success');
        } else if (type === 'warning') {
            confirmBtn.classList.add('warning');
        }

        confirmCallback = options.onConfirm || null;
        confirmForm = options.form || null;

        dialog.hidden = false;
        document.documentElement.classList.add('confirm-dialog-open');
        requestAnimationFrame(function () {
            dialog.classList.add('active');
            try { confirmBtn.focus(); } catch (e) {}
        });
    }

    /**
     * Fermer le dialogue de confirmation
     */
    function closeConfirmDialog() {
        const dialog = document.getElementById('confirmDialog');
        if (dialog) {
            dialog.classList.remove('active');
            window.setTimeout(function () {
                if (!dialog.classList.contains('active')) {
                    dialog.hidden = true;
                    document.documentElement.classList.remove('confirm-dialog-open');
                }
            }, 250);
        } else {
            document.documentElement.classList.remove('confirm-dialog-open');
        }
        confirmCallback = null;
        confirmForm = null;
    }

    window.showConfirmDialog = showConfirmDialog;
    window.closeConfirmDialog = closeConfirmDialog;

    /**
     * Confirmer la déconnexion
     */
    function confirmLogout(event) {
        event.preventDefault();
        
        const form = event.target.closest('form');
        
        showConfirmDialog({
            type: 'danger',
            title: 'Confirmation de déconnexion',
            message: 'Êtes-vous sûr de vouloir vous déconnecter ? Vous devrez vous reconnecter pour accéder à votre compte.',
            confirmText: 'Se déconnecter',
            onConfirm: function() {
                if (form) {
                    form.submit();
                }
                closeConfirmDialog();
            },
            form: form
        });
    }

    // Gestionnaire pour le bouton de confirmation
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

        // Fermer le dialogue avec la touche Escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeConfirmDialog();
            }
        });

        // Fermer le dialogue en cliquant sur l'overlay
        const confirmDialogEl = document.getElementById('confirmDialog');
        if (confirmDialogEl) {
            confirmDialogEl.addEventListener('click', function(e) {
                if (e.target === this) {
                    closeConfirmDialog();
                }
            });
        }

        // Déconnexion mobile / sidebar : confirmation avant envoi du formulaire
        document.querySelectorAll('form.logout-form').forEach(function(form) {
            form.addEventListener('submit', function(e) {
                const submitter = e.submitter;
                if (submitter && submitter.type === 'button') {
                    return;
                }
                e.preventDefault();
                confirmLogout(e);
            });
        });

        // Poubelle dépôt / retrait : dialogue Salang (pas le confirm() navigateur)
        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!form || !form.classList || !form.classList.contains('js-member-trash-confirm')) {
                return;
            }
            if (form.dataset.trashConfirmed === '1') {
                return;
            }
            e.preventDefault();
            e.stopPropagation();

            const type = form.getAttribute('data-confirm-type') || 'danger';
            showConfirmDialog({
                type: type,
                icon: 'trash',
                title: form.getAttribute('data-confirm-title') || 'Supprimer ?',
                message: form.getAttribute('data-confirm-message') || 'Cette action est irréversible dans votre historique.',
                confirmText: form.getAttribute('data-confirm-action') || 'Supprimer',
                cancelText: 'Garder',
                form: form,
                onConfirm: function () {
                    form.dataset.trashConfirmed = '1';
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                    closeConfirmDialog();
                }
            });
        }, true);
    });
    </script>

    <!-- ===== CHANGEMENT DE THÈME ===== -->
    <script>
    (function() {
        'use strict';
        
        // Appliquer le thème sauvegardé
        if (localStorage.getItem('theme') === 'dark') {
            document.documentElement.classList.add('dark');
        }
        
        function initTheme() {
            var toggle = document.getElementById('theme-toggle');
            if (!toggle) return;

            // Remplacer le bouton par une copie pour éviter les doublons d'écouteurs
            var newToggle = toggle.cloneNode(true);
            toggle.parentNode.replaceChild(newToggle, toggle);
            // Reprendre le path du bouton visible (clone), pas l’ancien détaché
            var iconPath = newToggle.querySelector('#theme-icon-path')
                || document.getElementById('theme-icon-path');

            function setTheme(theme) {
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
                if (!iconPath) {
                    iconPath = document.getElementById('theme-icon-path');
                }
                if (!iconPath) return;
                var isDark = document.documentElement.classList.contains('dark');
                if (isDark) {
                    // Mode sombre : soleil (pour revenir en clair)
                    iconPath.setAttribute('d', 'M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z');
                } else {
                    // Mode clair : lune (pour passer en sombre)
                    iconPath.setAttribute('d', 'M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z');
                }
                newToggle.setAttribute('aria-pressed', isDark ? 'true' : 'false');
                newToggle.setAttribute('aria-label', isDark ? 'Activer le thème clair' : 'Activer le thème sombre');
            }

            newToggle.addEventListener('click', function(e) {
                e.preventDefault();
                if (document.documentElement.classList.contains('dark')) {
                    setTheme('light');
                } else {
                    setTheme('dark');
                }
            });

            // Appliquer le thème initial (aligné sur le script inline du <head>)
            var storedTheme = localStorage.getItem('theme');
            if (storedTheme !== 'dark' && storedTheme !== 'light') {
                storedTheme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            }
            setTheme(storedTheme);
        }
        
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initTheme);
        } else {
            initTheme();
        }
    })();
    </script>
    @stack('scripts')
