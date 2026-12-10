@php
    $publication = $publication ?? null;
    $selectedType = old('type', $publication?->type ?? 'event');
    $composerText = old(
        'description',
        $publication?->description
            ?: ($publication?->title && $publication->title !== 'Publication' && $publication->title !== 'Publication média'
                ? $publication->title
                : '')
    );
    $authorName = auth()->user()?->name ?? 'Vous';
    $authorInitial = mb_strtoupper(mb_substr(trim($authorName), 0, 1) ?: 'S');
@endphp

<div class="publication-social-card publication-fb-card">
    <div id="publication-submit-progress" class="publication-submit-progress" hidden>
        <div class="publication-submit-progress__track" aria-hidden="true">
            <div id="publication-submit-progress-bar" class="publication-submit-progress__bar"></div>
        </div>
        <p class="publication-submit-progress__label">
            <span id="publication-submit-progress-pct">1</span>&nbsp;%
        </p>
        <p class="publication-submit-progress__hint">Publication en cours… ne cliquez pas une seconde fois.</p>
    </div>

    {{-- Titre dérivé côté serveur ; jamais saisi à part. --}}
    <input type="hidden" name="title" id="publication_title" value="">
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
        <label for="publication_description" class="sr-only">Votre publication</label>
        <textarea name="description"
                  id="publication_description"
                  rows="5"
                  class="publication-composer__body-input publication-fb-textarea"
                  placeholder="À quoi pensez-vous ?">{{ $composerText }}</textarea>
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
                   accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,application/pdf,.pdf"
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

    function addFiles(fileList, acceptKind) {
        const incoming = Array.from(fileList || []);
        incoming.forEach(function (file) {
            if (dataTransfer.files.length >= 10) return;
            if (acceptKind === 'image' && !file.type.startsWith('image/')) return;
            if (acceptKind === 'video' && !file.type.startsWith('video/')) return;
            if (acceptKind === 'pdf' && file.type !== 'application/pdf' && !/\.pdf$/i.test(file.name)) return;
            dataTransfer.items.add(file);
        });
        syncInputFiles();
        renderPreview();
    }

    attachBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!input) return;
            const kind = btn.getAttribute('data-attach');
            if (kind === 'image') {
                input.accept = 'image/jpeg,image/png,image/webp';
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
        input.accept = 'image/jpeg,image/png,image/webp,video/mp4,video/quicktime,application/pdf,.pdf';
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
    const progressWrap = document.getElementById('publication-submit-progress');
    const progressBar = document.getElementById('publication-submit-progress-bar');
    const progressPct = document.getElementById('publication-submit-progress-pct');
    let submitting = false;
    let fakeTimer = null;

    function submitButtons() {
        return Array.from(document.querySelectorAll(
            '#publicationComposerForm [type="submit"], button[type="submit"][form="publicationComposerForm"]'
        ));
    }

    function setProgress(pct) {
        pct = Math.max(1, Math.min(100, Math.round(pct)));
        if (progressBar) progressBar.style.width = pct + '%';
        if (progressPct) progressPct.textContent = String(pct);
        if (progressWrap) {
            progressWrap.hidden = false;
            progressWrap.setAttribute('aria-valuenow', String(pct));
        }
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
            p += Math.max(1, Math.round((90 - p) / 10));
            setProgress(Math.min(90, p));
        }, 220);
    }

    form?.addEventListener('submit', function (e) {
        if (submitting) {
            e.preventDefault();
            return;
        }

        syncInputFiles();
        if (typeHidden) {
            typeHidden.value = selectedType();
        }

        const text = descriptionInput ? String(descriptionInput.value || '').trim() : '';
        const hasMedia = dataTransfer.files.length > 0;
        const hasExistingMedia = !!document.querySelector('.publication-social-existing .publication-form-existing-media__item');
        if (!text && !hasMedia && !hasExistingMedia) {
            e.preventDefault();
            window.alert('Écrivez un texte ou ajoutez une photo, une vidéo ou un PDF.');
            if (descriptionInput) descriptionInput.focus();
            return;
        }

        submitting = true;
        setProgress(1);
        startFakeProgress();
        window.setTimeout(function () {
            lockUi(true);
        }, 0);
    });
})();
</script>
@endpush
