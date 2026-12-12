<script src="https://cdn.jsdelivr.net/npm/heic2any@0.0.4/dist/heic2any.min.js"></script>
<script>
(function () {
    var pendingFile = null;
    var converting = false;
    var MAX_SIDE = 1280;
    var MAX_BYTES = 1.5 * 1024 * 1024; // sous upload_max typique 2M / post_max 8M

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

    function isImageLike(file) {
        if (!file) return false;
        var type = String(file.type || '').toLowerCase();
        if (type.indexOf('image/') === 0) return true;
        if (isHeicLike(file)) return true;
        return /\.(jpe?g|png|webp|gif|heic|heif)$/i.test(String(file.name || ''));
    }

    function jpegFileFromBlob(blob, originalName) {
        var base = String(originalName || 'photo').replace(/\.(heic|heif|jpeg|jpg|png|webp|gif)$/i, '');
        if (!base) base = 'photo';
        return new File([blob], base + '.jpg', {
            type: 'image/jpeg',
            lastModified: Date.now(),
        });
    }

    function canvasToJpegBlob(canvas, quality) {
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
                resolve(blob);
            }, 'image/jpeg', quality);
        });
    }

    async function canvasToSizedJpegFile(canvas, originalName) {
        var quality = 0.82;
        var blob = await canvasToJpegBlob(canvas, quality);
        while (blob.size > MAX_BYTES && quality > 0.45) {
            quality -= 0.12;
            blob = await canvasToJpegBlob(canvas, quality);
        }
        // Dernier recours : réduire encore le côté
        if (blob.size > MAX_BYTES) {
            var smaller = document.createElement('canvas');
            var scale = Math.sqrt(MAX_BYTES / blob.size) * 0.92;
            smaller.width = Math.max(320, Math.round(canvas.width * scale));
            smaller.height = Math.max(320, Math.round(canvas.height * scale));
            var ctx = smaller.getContext('2d');
            if (!ctx) throw new Error('Canvas indisponible');
            ctx.drawImage(canvas, 0, 0, smaller.width, smaller.height);
            blob = await canvasToJpegBlob(smaller, 0.72);
        }
        if (blob.size > MAX_BYTES) {
            throw new Error('Photo trop lourde même après compression');
        }
        return jpegFileFromBlob(blob, originalName);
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
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    function loadImageFromBlob(blob) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(blob);
            var img = new Image();
            img.onload = function () {
                URL.revokeObjectURL(url);
                resolve(img);
            };
            img.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error('Décodage image impossible'));
            };
            img.src = url;
        });
    }

    function transcodeViaHeic2Any(file) {
        if (typeof heic2any !== 'function') {
            return Promise.reject(new Error('heic2any indisponible'));
        }
        return heic2any({
            blob: file,
            toType: 'image/jpeg',
            quality: 0.85,
        }).then(function (result) {
            var blob = Array.isArray(result) ? result[0] : result;
            if (!blob) throw new Error('HEIC vide');
            return loadImageFromBlob(blob).then(function (img) {
                var canvas = scaleCanvasFromSource(img, MAX_SIDE);
                return canvasToSizedJpegFile(canvas, file.name);
            });
        });
    }

    function transcodeViaBitmap(file) {
        if (typeof createImageBitmap !== 'function') {
            return Promise.reject(new Error('createImageBitmap indisponible'));
        }
        return createImageBitmap(file).then(function (bitmap) {
            try {
                var canvas = scaleCanvasFromSource(bitmap, MAX_SIDE);
                bitmap.close();
                return canvasToSizedJpegFile(canvas, file.name);
            } catch (err) {
                try { bitmap.close(); } catch (e) {}
                return Promise.reject(err);
            }
        });
    }

    function transcodeViaImg(file) {
        return loadImageFromBlob(file).then(function (img) {
            var canvas = scaleCanvasFromSource(img, MAX_SIDE);
            return canvasToSizedJpegFile(canvas, file.name);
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
        if (isHeicLike(file)) {
            await waitForHeic2Any(2500);
            try {
                return await transcodeViaHeic2Any(file);
            } catch (e0) { /* fallbacks */ }
        }
        try {
            return await transcodeViaBitmap(file);
        } catch (e1) {
            return await transcodeViaImg(file);
        }
    }

    async function normalizeImageFile(file) {
        if (!file) return file;
        if (!isImageLike(file)) {
            throw new Error('Fichier non image');
        }

        try {
            var out = await transcodeImageToJpeg(file);
            if (out.size > MAX_BYTES) {
                throw new Error('Photo trop lourde');
            }
            return out;
        } catch (err) {
            window.alert('Impossible de préparer cette photo (taille / format). Choisissez un JPG ou PNG plus léger, ou sur iPhone : Réglages → Appareil photo → Formats → « Le plus compatible ».');
            throw err;
        }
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

    function formatMb(bytes) {
        return (bytes / (1024 * 1024)).toFixed(2) + ' Mo';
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
        if (file && file.size > MAX_BYTES) {
            window.alert('Photo trop lourde (' + formatMb(file.size) + '). Rechoisissez une image plus légère.');
            return Promise.resolve();
        }

        var fd = new FormData(form);
        if (file) {
            fd.set('image', file, file.name || 'photo.jpg');
        }

        // Sécurité : le formulaire doit contenir le nom (sinon PHP a vidé le body)
        if (!fd.get('name') && !form.querySelector('[name="name"]')) {
            window.alert('Formulaire incomplet. Rechargez la page et réessayez.');
            return Promise.resolve();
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

            if (pendingFile) {
                e.preventDefault();
                submitViaFetch(form, pendingFile);
                return;
            }

            var hasInputFile = input.files && input.files.length > 0;
            if (hasInputFile) {
                e.preventDefault();
                // Normaliser au submit si l’utilisateur a enregistré trop vite
                converting = true;
                setStatus('Compression de la photo…');
                normalizeImageFile(input.files[0]).then(function (normalized) {
                    pendingFile = normalized;
                    assignFileToInput(input, normalized);
                    converting = false;
                    return submitViaFetch(form, pendingFile);
                }).catch(function () {
                    converting = false;
                    pendingFile = null;
                    setStatus('');
                });
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var input = document.getElementById('imageInput');
        if (!input) return;

        input.setAttribute('accept', 'image/*');

        var form = input.closest('form')
            || document.getElementById('adminProductUpdateForm')
            || document.getElementById('adminProductCreateForm');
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
                setStatus('Photo prête (' + formatMb(normalized.size) + ') — touchez Enregistrer.');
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
