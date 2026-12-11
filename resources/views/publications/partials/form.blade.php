@php
    $publication = $publication ?? null;
    $selectedType = old('type', $publication?->type ?? 'event');
    $composerTitle = old('title', $publication?->title ?? '');
    $composerText = old('description', $publication?->description ?? '');
    $authorName = auth()->user()?->name ?? 'Vous';
    $authorInitial = mb_strtoupper(mb_substr(trim($authorName), 0, 1) ?: 'S');
@endphp

<div class="publication-social-card publication-fb-card">
    <input type="hidden" name="type" id="publication_type" value="{{ $selectedType }}">

    <div class="publication-fb-author">
        <div class="publication-fb-avatar" aria-hidden="true">{{ $authorInitial }}</div>
        <div class="publication-fb-author__meta">
            <p class="publication-fb-author__name">{{ $authorName }}</p>
            <div class="publication-composer__type" role="radiogroup" aria-label="Type de publication">
                <button type="button"
                        class="publication-composer__type-opt publication-type-input {{ $selectedType === 'event' ? 'is-selected' : '' }}"
                        data-type="event"
                        aria-pressed="{{ $selectedType === 'event' ? 'true' : 'false' }}">
                    <span>Événement</span>
                </button>
                <button type="button"
                        class="publication-composer__type-opt publication-type-input {{ $selectedType === 'promotion' ? 'is-selected' : '' }}"
                        data-type="promotion"
                        aria-pressed="{{ $selectedType === 'promotion' ? 'true' : 'false' }}">
                    <span>Promotion</span>
                </button>
            </div>
        </div>
    </div>
    @error('type')
        <p class="publication-form-error">{{ $message }}</p>
    @enderror

    <div class="publication-fb-compose">
        <label for="publication_title" class="sr-only">Titre</label>
        <input type="text"
               name="title"
               id="publication_title"
               value="{{ $composerTitle }}"
               maxlength="255"
               required
               class="publication-composer__title-input"
               placeholder="Titre de la publication"
               autocomplete="off">
        @error('title')
            <p class="publication-form-error">{{ $message }}</p>
        @enderror

        <label for="publication_description" class="sr-only">Votre publication</label>
        <textarea name="description"
                  id="publication_description"
                  rows="5"
                  class="publication-composer__body-input publication-fb-textarea"
                  placeholder="Décrivez votre publication…">{{ $composerText }}</textarea>
        @error('description')
            <p class="publication-form-error">{{ $message }}</p>
        @enderror
    </div>

    <div id="media-preview-wrap" class="publication-social-preview hidden">
        <div id="media-preview-meta" class="publication-media-preview-meta"></div>
        <div id="media-preview" class="publication-media-preview"></div>
    </div>

    <div class="publication-fb-footer">
        <p class="publication-fb-footer__label">Ajouter à votre publication</p>
        <div class="publication-social-toolbar" role="toolbar" aria-label="Joindre un fichier">
            <button type="button" class="publication-social-attach" data-attach="image" aria-label="Photo">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
                <span>Photo</span>
            </button>
            <button type="button" class="publication-social-attach" data-attach="video" aria-label="Vidéo">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                </svg>
                <span>Vidéo</span>
            </button>
            <button type="button" class="publication-social-attach" data-attach="pdf" aria-label="PDF">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                </svg>
                <span>PDF</span>
            </button>
            <input type="file"
                   name="medias[]"
                   id="medias"
                   class="sr-only"
                   accept="image/*,image/heic,image/heif,.heic,.heif,image/jpeg,image/png,image/webp,video/mp4,video/quicktime,application/pdf,.pdf"
                   multiple>
        </div>
    </div>
    @error('medias')
        <p class="publication-form-error px-1">{{ $message }}</p>
    @enderror
    @error('medias.*')
        <p class="publication-form-error px-1">{{ $message }}</p>
    @enderror

    <details class="publication-social-more">
        <summary>Options · dates &amp; visibilité</summary>
        <div class="publication-social-more__body">
            <div class="publication-composer__dates publication-dates">
                <div>
                    <label for="start_date" class="publication-composer-label">Début</label>
                    <input type="date"
                           name="start_date"
                           id="start_date"
                           value="{{ old('start_date', $publication?->start_date?->format('Y-m-d')) }}"
                           class="input w-full publication-form-input">
                </div>
                <div class="publication-end-date">
                    <label for="end_date" class="publication-composer-label">Fin</label>
                    <input type="date"
                           name="end_date"
                           id="end_date"
                           value="{{ old('end_date', $publication?->end_date?->format('Y-m-d')) }}"
                           class="input w-full publication-form-input">
                    <p class="publication-form-hint publication-end-date-hint">Optionnel</p>
                </div>
            </div>

            <label class="publication-composer__publish">
                <input type="hidden" name="is_published" value="0">
                <input type="checkbox"
                       name="is_published"
                       value="1"
                       id="is_published"
                       class="publication-publish-toggle__checkbox"
                       @checked(old('is_published', $publication?->is_published ?? true))>
                <span class="publication-publish-toggle__switch" aria-hidden="true"></span>
                <span class="publication-composer__publish-text">
                    <span class="publication-composer__publish-title">Visible aux membres</span>
                    <span class="publication-composer__publish-hint">Comme un post public du réseau</span>
                </span>
            </label>
        </div>
    </details>
</div>

{{-- Overlay progression (même logique visuelle que le détail historique portefeuille) --}}
<div
    id="publicationProgressSheet"
    class="member-pay-result-overlay publication-progress-sheet"
    hidden
    role="dialog"
    aria-modal="true"
    aria-labelledby="publicationProgressTitle"
    data-publication-progress-sheet
>
    <div class="member-pay-result member-pay-result--processing" data-pub-progress-card>
        <div class="member-pay-result__icon" aria-hidden="true" data-pub-progress-icon>
            <svg data-icon="clock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <svg data-icon="check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" hidden>
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
            </svg>
            <svg data-icon="x" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" hidden>
                <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
            </svg>
        </div>

        <h2 id="publicationProgressTitle" class="member-pay-result__title" data-pub-progress-title>
            Publication en cours
        </h2>
        <p class="member-pay-result__sub" data-pub-progress-sub>Envoi de votre publication…</p>

        <div class="publication-progress-sheet__meter" data-pub-progress-meter>
            <div class="publication-progress-sheet__track" aria-hidden="true">
                <div class="publication-progress-sheet__bar" data-pub-progress-bar></div>
            </div>
            <p class="publication-progress-sheet__pct">
                <span data-pub-progress-pct>1</span>&nbsp;%
            </p>
        </div>

        <button type="button" class="member-pay-result__btn" data-pub-progress-close hidden>
            Fermer
        </button>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const typeInputs = document.querySelectorAll('.publication-type-input');
    const typeHidden = document.getElementById('publication_type');
    const endHint = document.querySelector('.publication-end-date-hint');
    const descriptionInput = document.getElementById('publication_description');
    const input = document.getElementById('medias');
    const preview = document.getElementById('media-preview');
    const previewMeta = document.getElementById('media-preview-meta');
    const previewWrap = document.getElementById('media-preview-wrap');
    const attachBtns = document.querySelectorAll('.publication-social-attach');
    let dataTransfer = new DataTransfer();

    function selectedType() {
        const value = typeHidden ? String(typeHidden.value || '').trim() : '';
        return value === 'promotion' ? 'promotion' : 'event';
    }

    function syncTypePickerVisual() {
        const value = selectedType();
        if (typeHidden) typeHidden.value = value;
        typeInputs.forEach(function (btn) {
            const isSelected = btn.getAttribute('data-type') === value;
            btn.classList.toggle('is-selected', isSelected);
            btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
        });
        if (endHint) {
            endHint.textContent = value === 'promotion'
                ? 'Fin de validité recommandée'
                : 'Optionnel';
        }
    }

    typeInputs.forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (typeHidden) typeHidden.value = btn.getAttribute('data-type') || 'event';
            syncTypePickerVisual();
        });
    });
    syncTypePickerVisual();

    function syncInputFiles() {
        if (!input) return;
        input.files = dataTransfer.files;
    }

    function renderPreview() {
        if (!preview || !previewWrap) return;
        preview.innerHTML = '';
        const files = Array.from(dataTransfer.files);
        if (files.length === 0) {
            previewWrap.classList.add('hidden');
            if (previewMeta) previewMeta.textContent = '';
            return;
        }
        previewWrap.classList.remove('hidden');
        if (previewMeta) {
            previewMeta.textContent = files.length + ' fichier(s)';
        }
        files.forEach(function (file, index) {
            const box = document.createElement('div');
            box.className = 'publication-preview-item';
            if (file.type.startsWith('image/')) {
                const img = document.createElement('img');
                img.className = 'publication-preview-item__media';
                img.alt = '';
                img.src = URL.createObjectURL(file);
                box.appendChild(img);
            } else if (file.type.startsWith('video/')) {
                box.innerHTML = '<div class="publication-preview-item__video"><span aria-hidden="true">▶</span><span class="publication-preview-item__name">' + file.name + '</span></div>';
            } else {
                box.innerHTML = '<div class="publication-preview-item__doc"><span class="publication-preview-item__doc-badge">PDF</span><span class="publication-preview-item__name">' + file.name + '</span></div>';
            }
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'publication-preview-item__remove';
            remove.setAttribute('aria-label', 'Retirer');
            remove.innerHTML = '&times;';
            remove.addEventListener('click', function () {
                const next = new DataTransfer();
                Array.from(dataTransfer.files).forEach(function (f, i) {
                    if (i !== index) next.items.add(f);
                });
                dataTransfer = next;
                syncInputFiles();
                renderPreview();
            });
            box.appendChild(remove);
            preview.appendChild(box);
        });
    }

    function isHeicLike(file) {
        const type = String(file.type || '').toLowerCase();
        const name = String(file.name || '').toLowerCase();
        return type === 'image/heic'
            || type === 'image/heif'
            || /\.heic$/i.test(name)
            || /\.heif$/i.test(name);
    }

    function needsJpegTranscode(file) {
        if (!file || !String(file.type || '').startsWith('image/')) {
            // iOS envoie parfois un type vide pour HEIC
            return isHeicLike(file) || /\.heic$/i.test(String(file.name || '')) || /\.heif$/i.test(String(file.name || ''));
        }
        return isHeicLike(file);
    }

    function transcodeImageToJpeg(file) {
        return createImageBitmap(file).then(function (bitmap) {
            const canvas = document.createElement('canvas');
            canvas.width = bitmap.width;
            canvas.height = bitmap.height;
            const ctx = canvas.getContext('2d');
            if (!ctx) {
                bitmap.close();
                return Promise.reject(new Error('Canvas indisponible'));
            }
            ctx.drawImage(bitmap, 0, 0);
            bitmap.close();
            return new Promise(function (resolve, reject) {
                canvas.toBlob(function (blob) {
                    if (!blob) {
                        reject(new Error('Conversion image impossible'));
                        return;
                    }
                    const base = String(file.name || 'photo').replace(/\.(heic|heif|jpeg|jpg|png|webp)$/i, '');
                    resolve(new File([blob], base + '.jpg', {
                        type: 'image/jpeg',
                        lastModified: Date.now(),
                    }));
                }, 'image/jpeg', 0.88);
            });
        });
    }

    async function normalizeImageFile(file) {
        if (!needsJpegTranscode(file)) {
            return file;
        }
        try {
            return await transcodeImageToJpeg(file);
        } catch (err) {
            window.alert('Cette photo (HEIC) n’a pas pu être convertie. Choisissez JPG/PNG, ou désactivez « Formats haute efficacité » dans Réglages → Appareil photo.');
            throw err;
        }
    }

    async function addFiles(fileList, acceptKind) {
        const incoming = Array.from(fileList || []);
        for (let i = 0; i < incoming.length; i++) {
            if (dataTransfer.files.length >= 10) break;
            let file = incoming[i];
            if (acceptKind === 'image' && !(String(file.type || '').startsWith('image/') || isHeicLike(file))) continue;
            if (acceptKind === 'video' && !String(file.type || '').startsWith('video/')) continue;
            if (acceptKind === 'pdf' && file.type !== 'application/pdf' && !/\.pdf$/i.test(file.name)) continue;

            if (acceptKind === 'image' || acceptKind === 'all' || String(file.type || '').startsWith('image/') || isHeicLike(file)) {
                try {
                    file = await normalizeImageFile(file);
                } catch (e) {
                    continue;
                }
            }
            dataTransfer.items.add(file);
        }
        syncInputFiles();
        renderPreview();
    }

    attachBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!input) return;
            const kind = btn.getAttribute('data-attach');
            if (kind === 'image') {
                // image/* + HEIC : nécessaire pour la pellicule iPhone
                input.accept = 'image/*,image/heic,image/heif,.heic,.heif,image/jpeg,image/png,image/webp';
            } else if (kind === 'video') {
                input.accept = 'video/mp4,video/quicktime';
            } else {
                input.accept = 'application/pdf,.pdf';
            }
            input.dataset.attachKind = kind;
            input.value = '';
            input.click();
        });
    });

    input?.addEventListener('change', function () {
        addFiles(input.files, input.dataset.attachKind || 'all');
        input.accept = 'image/*,image/heic,image/heif,.heic,.heif,image/jpeg,image/png,image/webp,video/mp4,video/quicktime,application/pdf,.pdf';
        syncInputFiles();
    });

    if (descriptionInput) {
        const autosize = function () {
            descriptionInput.style.height = 'auto';
            descriptionInput.style.height = Math.min(320, Math.max(120, descriptionInput.scrollHeight)) + 'px';
        };
        descriptionInput.addEventListener('input', autosize);
        autosize();
    }

    const form = document.getElementById('publicationComposerForm');
    const sheet = document.querySelector('[data-publication-progress-sheet]');
    const card = sheet ? sheet.querySelector('[data-pub-progress-card]') : null;
    const titleEl = sheet ? sheet.querySelector('[data-pub-progress-title]') : null;
    const subEl = sheet ? sheet.querySelector('[data-pub-progress-sub]') : null;
    const barEl = sheet ? sheet.querySelector('[data-pub-progress-bar]') : null;
    const pctEl = sheet ? sheet.querySelector('[data-pub-progress-pct]') : null;
    const meterEl = sheet ? sheet.querySelector('[data-pub-progress-meter]') : null;
    const closeBtn = sheet ? sheet.querySelector('[data-pub-progress-close]') : null;
    const iconRoot = sheet ? sheet.querySelector('[data-pub-progress-icon]') : null;
    let submitting = false;
    let fakeTimer = null;

    if (sheet && sheet.parentElement !== document.body) {
        document.body.appendChild(sheet);
    }

    function submitButtons() {
        return Array.from(document.querySelectorAll(
            '#publicationComposerForm [type="submit"], button[type="submit"][form="publicationComposerForm"]'
        ));
    }

    function lockUi(locked) {
        submitButtons().forEach(function (btn) {
            btn.disabled = !!locked;
            btn.setAttribute('aria-busy', locked ? 'true' : 'false');
            if (locked) {
                btn.dataset.originalLabel = btn.dataset.originalLabel || btn.textContent.trim();
                btn.textContent = 'Publication…';
            } else if (btn.dataset.originalLabel) {
                btn.textContent = btn.dataset.originalLabel;
            }
        });
        attachBtns.forEach(function (btn) {
            btn.disabled = !!locked;
        });
        typeInputs.forEach(function (btn) {
            btn.disabled = !!locked;
        });
    }

    function setIcon(name) {
        if (!iconRoot) return;
        iconRoot.querySelectorAll('[data-icon]').forEach(function (svg) {
            svg.hidden = svg.getAttribute('data-icon') !== name;
        });
    }

    function setProgress(pct) {
        pct = Math.max(1, Math.min(100, Math.round(pct)));
        if (barEl) barEl.style.width = pct + '%';
        if (pctEl) pctEl.textContent = String(pct);
    }

    function stopFakeProgress() {
        if (fakeTimer) {
            clearInterval(fakeTimer);
            fakeTimer = null;
        }
    }

    function startFakeProgress() {
        stopFakeProgress();
        let p = 1;
        setProgress(1);
        fakeTimer = setInterval(function () {
            if (p >= 90) return;
            p += Math.max(1, Math.round((90 - p) / 12));
            setProgress(Math.min(90, p));
        }, 240);
    }

    function openProgressSheet() {
        if (!sheet || !card) return;
        card.classList.remove('member-pay-result--failed', 'member-pay-result--success');
        card.classList.add('member-pay-result--processing');
        setIcon('clock');
        if (titleEl) titleEl.textContent = 'Publication en cours';
        if (subEl) subEl.textContent = 'Envoi de votre publication…';
        if (meterEl) meterEl.hidden = false;
        if (closeBtn) closeBtn.hidden = true;
        setProgress(1);
        sheet.hidden = false;
        sheet.classList.add('is-open');
        document.body.classList.add('overflow-hidden', 'publication-progress-sheet-open');
        startFakeProgress();
    }

    function showProgressError(message) {
        stopFakeProgress();
        if (!sheet || !card) {
            window.alert(message || 'Échec de la publication.');
            return;
        }
        card.classList.remove('member-pay-result--processing', 'member-pay-result--success');
        card.classList.add('member-pay-result--failed');
        setIcon('x');
        if (titleEl) titleEl.textContent = 'Publication impossible';
        if (subEl) subEl.textContent = message || 'Une erreur est survenue. Réessayez.';
        if (meterEl) meterEl.hidden = true;
        if (closeBtn) closeBtn.hidden = false;
    }

    function closeProgressSheet() {
        stopFakeProgress();
        if (!sheet) return;
        sheet.hidden = true;
        sheet.classList.remove('is-open');
        document.body.classList.remove('overflow-hidden', 'publication-progress-sheet-open');
    }

    closeBtn?.addEventListener('click', function () {
        closeProgressSheet();
        submitting = false;
        lockUi(false);
    });

    function isEditMode() {
        return form && form.getAttribute('data-publication-mode') === 'edit';
    }

    function buildBody() {
        const body = new FormData();
        const csrf = form.querySelector('input[name="_token"]');
        if (csrf) body.append('_token', csrf.value);
        // Pas de spoof PUT : l’édition passe par POST /publications/{id}/update.
        const titleInput = form.querySelector('#publication_title');
        body.append('title', titleInput ? String(titleInput.value || '').trim() : '');
        body.append('type', selectedType());
        body.append('description', descriptionInput ? descriptionInput.value : '');
        const startInput = form.querySelector('#start_date');
        const endInput = form.querySelector('#end_date');
        if (startInput && startInput.value) body.append('start_date', startInput.value);
        if (endInput && endInput.value) body.append('end_date', endInput.value);
        const publishToggle = form.querySelector('#is_published');
        body.append('is_published', publishToggle && publishToggle.checked ? '1' : '0');
        Array.from(dataTransfer.files).forEach(function (file) {
            body.append('medias[]', file);
        });
        return body;
    }

    form?.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (submitting) return;

        syncInputFiles();
        if (typeHidden) typeHidden.value = selectedType();

        const titleInputEl = form.querySelector('#publication_title');
        const title = titleInputEl ? String(titleInputEl.value || '').trim() : '';
        if (!title) {
            window.alert('Ajoutez un titre.');
            if (titleInputEl) titleInputEl.focus();
            return;
        }

        const text = descriptionInput ? String(descriptionInput.value || '').trim() : '';
        const hasMedia = dataTransfer.files.length > 0;
        const hasExistingMedia = !!document.querySelector('.publication-social-existing .publication-form-existing-media__item');
        if (!text && !hasMedia && !hasExistingMedia) {
            window.alert('Écrivez un texte ou ajoutez une photo, une vidéo ou un PDF.');
            if (descriptionInput) descriptionInput.focus();
            return;
        }

        submitting = true;
        lockUi(true);
        openProgressSheet();
        if (subEl) subEl.textContent = 'Préparation des médias…';

        try {
            const next = new DataTransfer();
            const files = Array.from(dataTransfer.files);
            for (let i = 0; i < files.length; i++) {
                next.items.add(await normalizeImageFile(files[i]));
            }
            dataTransfer = next;
            syncInputFiles();
            renderPreview();
        } catch (err) {
            submitting = false;
            lockUi(false);
            showProgressError('Conversion photo impossible (HEIC). Réessayez en JPG.');
            return;
        }

        const action = form.action || form.getAttribute('action') || window.location.href;
        const body = buildBody();
        const xhr = new XMLHttpRequest();
        xhr.open('POST', action, true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('Accept', 'application/json');

        xhr.upload.onprogress = function (ev) {
            if (!ev.lengthComputable || ev.total <= 0) return;
            stopFakeProgress();
            setProgress(Math.max(1, Math.min(99, Math.round((ev.loaded / ev.total) * 100))));
            if (subEl) subEl.textContent = 'Envoi des fichiers…';
        };

        xhr.onload = function () {
            stopFakeProgress();
            let payload = null;
            try {
                payload = JSON.parse((xhr.responseText || '').trim() || '{}');
            } catch (err) {
                payload = null;
            }

            if (xhr.status >= 200 && xhr.status < 300 && payload && payload.redirect) {
                setProgress(100);
                if (card) {
                    card.classList.remove('member-pay-result--processing', 'member-pay-result--failed');
                    card.classList.add('member-pay-result--success');
                }
                setIcon('check');
                if (titleEl) titleEl.textContent = isEditMode() ? 'Enregistré' : 'Publié';
                if (subEl) subEl.textContent = payload.message || 'Redirection…';
                window.setTimeout(function () {
                    window.location.href = payload.redirect;
                }, 350);
                return;
            }

            submitting = false;
            lockUi(false);

            if (payload && payload.errors) {
                const messages = Object.values(payload.errors)
                    .map(function (item) { return Array.isArray(item) ? item[0] : item; })
                    .filter(Boolean);
                showProgressError(messages[0] || payload.message || 'Données invalides.');
                return;
            }

            if (payload && payload.message) {
                showProgressError(payload.message);
                return;
            }

            showProgressError('Échec de la publication (code ' + xhr.status + '). Réessayez.');
        };

        xhr.onerror = function () {
            stopFakeProgress();
            submitting = false;
            lockUi(false);
            showProgressError('Erreur réseau pendant la publication. Réessayez.');
        };

        xhr.send(body);
    });
})();
</script>
@endpush
