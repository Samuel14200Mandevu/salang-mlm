    <!-- ===== DIALOGUE DE CONFIRMATION ===== -->
    <div id="confirmDialog" class="confirm-overlay" role="dialog" aria-modal="true" aria-labelledby="confirmDialogTitle" aria-describedby="confirmDialogMessage" hidden>
        <div class="confirm-dialog" role="document">
            <div class="confirm-dialog__handle" aria-hidden="true"></div>
            <div class="icon danger">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 9v4"/>
                    <path d="M12 17h.01"/>
                    <path d="M12 3a9 9 0 100 18 9 9 0 000-18z"/>
                </svg>
            </div>
            <h3 id="confirmDialogTitle">Confirmation</h3>
            <p id="confirmDialogMessage">Êtes-vous sûr de vouloir continuer ?</p>
            <div class="actions">
                <button type="button" class="btn btn-cancel" id="confirmDialogCancelBtn" onclick="closeConfirmDialog()">Annuler</button>
                <button type="button" class="btn btn-confirm" id="confirmLogoutBtn">Confirmer</button>
            </div>
        </div>
    </div>
