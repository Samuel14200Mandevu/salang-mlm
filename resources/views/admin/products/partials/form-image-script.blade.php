<script src="https://cdn.jsdelivr.net/npm/heic2any@0.0.4/dist/heic2any.min.js"></script>
<script>
(function () {
    var pendingFile = null;
    var converting = false;

    function isHeicLike(file) {
        if (!file) return false;
        var type = String(file.type || '').toLowerCase();
        var name = String(file.name || '').toLowerCase();
        return type === 'image/heic'
            || type === 'image/heif'
            || type === 'image/heic-sequence'
            || type === 'image/heif-sequence'
            || /\.heic$/i.test(name)
            || /\.heif$/i.test(name);
    }

    function needsJpegTranscode(file) {
        if (!file) return false;
        if (isHeicLike(file)) return true;
        var type = String(file.type || '').toLowerCase();
        // iOS envoie parfois type vide / octet-stream pour HEIC
        if (!type || type === 'application/octet-stream') {
            return isHeicLike(file) || !/\.(jpe?g|png|webp|gif)$/i.test(String(file.name || ''));
        }
        return false;
    }

    function jpegFileFromBlob(blob, originalName) {
        var base = String(originalName || 'photo').replace(/\.(heic|heif|jpeg|jpg|png|webp|gif)$/i, '');
        if (!base) base = 'photo';
        return new File([blob], base + '.jpg', {
            type: 'image/jpeg',
            lastModified: Date.now(),
        });
    }

    function canvasToJpegFile(canvas, originalName) {
        return new Promise(function (resolve, reject) {
            if (!canvas.toBlob) {
                reject(new Error('toBlob indisponible'));
                return;
            }
            canvas.toBlob(function (blob) {
                if (!blob) {
                    reject(new Error('Conversion image impossible'));
                    return;
                }
                resolve(jpegFileFromBlob(blob, originalName));
            }, 'image/jpeg', 0.86);
        });
    }

    function scaleCanvasFromSource(source, maxSide) {
        var w = source.width || source.videoWidth || 0;
        var h = source.height || source.videoHeight || 0;
        if (!w || !h) throw new Error('Dimensions image invalides');
        var scale = Math.min(1, maxSide / Math.max(w, h));
        var canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(w * scale));
        canvas.height = Math.max(1, Math.round(h * scale));
        var ctx = canvas.getContext('2d');
        if (!ctx) throw new Error('Canvas indisponible');
        ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    function transcodeViaHeic2Any(file) {
        if (typeof heic2any !== 'function') {
            return Promise.reject(new Error('heic2any indisponible'));
        }
        return heic2any({
            blob: file,
            toType: 'image/jpeg',
            quality: 0.86,
        }).then(function (result) {
            var blob = Array.isArray(result) ? result[0] : result;
            if (!blob) throw new Error('HEIC vide');
            return jpegFileFromBlob(blob, file.name);
        });
    }

    function transcodeViaBitmap(file) {
        if (typeof createImageBitmap !== 'function') {
            return Promise.reject(new Error('createImageBitmap indisponible'));
        }
        return createImageBitmap(file).then(function (bitmap) {
            try {
                var canvas = scaleCanvasFromSource(bitmap, 1600);
                bitmap.close();
                return canvasToJpegFile(canvas, file.name);
            } catch (err) {
                try { bitmap.close(); } catch (e) {}
                return Promise.reject(err);
            }
        });
    }

    function transcodeViaImg(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () {
                try {
                    var canvas = scaleCanvasFromSource(img, 1600);
                    URL.revokeObjectURL(url);
                    canvasToJpegFile(canvas, file.name).then(resolve, reject);
                } catch (err) {
                    URL.revokeObjectURL(url);
                    reject(err);
                }
            };
            img.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error('Décodage image impossible'));
            };
            img.src = url;
        });
    }

    async function waitForHeic2Any(maxMs) {
        if (typeof heic2any === 'function') return true;
        var start = Date.now();
        while (Date.now() - start < (maxMs || 2500)) {
            await new Promise(function (r) { setTimeout(r, 100); });
            if (typeof heic2any === 'function') return true;
        }
        return typeof heic2any === 'function';
    }

    async function transcodeImageToJpeg(file) {
        if (isHeicLike(file) || needsJpegTranscode(file)) {
            await waitForHeic2Any(2500);
            try {
                return await transcodeViaHeic2Any(file);
            } catch (e0) { /* fallbacks below */ }
        }
        try {
            return await transcodeViaBitmap(file);
        } catch (e1) {
            return await transcodeViaImg(file);
        }
    }

    async function normalizeImageFile(file) {
        if (!file) return file;

        if (needsJpegTranscode(file) || isHeicLike(file)) {
            try {
                return await transcodeImageToJpeg(file);
            } catch (err) {
                window.alert('Cette photo n’a pas pu être convertie (souvent HEIC iPhone). Choisissez JPG/PNG, ou dans Réglages → Appareil photo → Formats → « Le plus compatible ».');
                throw err;
            }
        }

        // Compresser les grosses photos téléphone (> 2.5 Mo)
        if (file.size > 2.5 * 1024 * 1024 && String(file.type || '').startsWith('image/')) {
            try {
                return await transcodeImageToJpeg(file);
            } catch (e) {
                return file;
            }
        }

        return file;
    }

    function showPreview(file) {
        var zone = document.getElementById('imagePreview');
        if (!zone || !file) return;
        var reader = new FileReader();
        reader.onload = function (e) {
            var img = zone.querySelector('#imagePreviewImg');
            var empty = zone.querySelector('#imagePreviewEmpty');
            if (img) {
                img.src = e.target.result;
                img.alt = 'Aperçu';
            } else {
                if (empty) empty.remove();
                var created = document.createElement('img');
                created.id = 'imagePreviewImg';
                created.alt = 'Aperçu';
                created.src = e.target.result;
                zone.insertBefore(created, zone.firstChild);
            }
            if (empty) empty.style.display = 'none';
        };
        reader.readAsDataURL(file);
    }

    function setStatus(text) {
        var el = document.getElementById('imagePickStatus');
        if (!el) return;
        el.textContent = text || '';
        el.hidden = !text;
    }

    function assignFileToInput(input, file) {
        try {
            var dt = new DataTransfer();
            dt.items.add(file);
            input.files = dt.files;
            return !!(input.files && input.files.length > 0);
        } catch (e) {
            return false;
        }
    }

    function csrfToken(form) {
        var el = form.querySelector('input[name="_token"]');
        return el ? el.value : '';
    }

    function submitViaFetch(form, file) {
        var fd = new FormData(form);
        if (file) {
            fd.set('image', file, file.name || 'photo.jpg');
        }

        var submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Envoi…';
        }

        return fetch(form.action, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken(form),
                'Accept': 'text/html,application/xhtml+xml',
            },
            redirect: 'follow',
        }).then(function (res) {
            if (res.redirected && res.url) {
                window.location.href = res.url;
                return;
            }
            if (res.url && res.url !== window.location.href && res.status >= 200 && res.status < 400) {
                window.location.href = res.url;
                return;
            }
            return res.text().then(function (html) {
                document.open();
                document.write(html);
                document.close();
            });
        }).catch(function () {
            window.alert('Échec de l’envoi de la photo. Vérifiez la connexion et réessayez.');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = submitBtn.getAttribute('data-label') || 'Enregistrer';
            }
        });
    }

    function ensurePendingOnSubmit(form, input) {
        if (!form || form.dataset.imageSubmitBound === '1') return;
        form.dataset.imageSubmitBound = '1';

        form.addEventListener('submit', function (e) {
            if (converting) {
                e.preventDefault();
                window.alert('Conversion de la photo en cours… réessayez dans une seconde.');
                return;
            }

            // Toujours passer par FormData si une photo normalisée est prête
            // (DataTransfer est fragile sur iOS/Android WebView)
            if (pendingFile) {
                e.preventDefault();
                submitViaFetch(form, pendingFile);
                return;
            }

            var hasInputFile = input.files && input.files.length > 0;
            if (hasInputFile) {
                e.preventDefault();
                submitViaFetch(form, input.files[0]);
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var input = document.getElementById('imageInput');
        if (!input) return;

        // Galerie + pellicule : image/* seul est le plus compatible Android
        input.setAttribute('accept', 'image/*');

        var form = input.closest('form') || document.getElementById('adminProductUpdateForm');
        var submitBtn = form && form.querySelector('button[type="submit"]');
        if (submitBtn && !submitBtn.getAttribute('data-label')) {
            submitBtn.setAttribute('data-label', submitBtn.textContent.trim());
        }

        ensurePendingOnSubmit(form, input);

        input.addEventListener('change', async function () {
            var file = input.files && input.files[0];
            if (!file) return;

            converting = true;
            setStatus('Préparation de la photo…');
            try {
                var normalized = await normalizeImageFile(file);
                pendingFile = normalized;
                assignFileToInput(input, normalized);
                showPreview(normalized);
                setStatus('Photo prête — touchez Enregistrer pour publier.');
            } catch (e) {
                pendingFile = null;
                input.value = '';
                setStatus('');
            } finally {
                converting = false;
            }
        });
    });
})();

function previewProductImage(input) {
    if (!input || !input.files || !input.files[0]) return;
    var zone = document.getElementById('imagePreview');
    if (!zone) return;
    var reader = new FileReader();
    reader.onload = function (e) {
        var img = zone.querySelector('#imagePreviewImg');
        if (img) {
            img.src = e.target.result;
        } else {
            zone.insertAdjacentHTML('afterbegin', '<img src="' + e.target.result + '" alt="Aperçu" id="imagePreviewImg">');
        }
    };
    reader.readAsDataURL(input.files[0]);
}
</script>
