<script>
(function () {
    function isHeicLike(file) {
        var type = String(file.type || '').toLowerCase();
        var name = String(file.name || '').toLowerCase();
        return type === 'image/heic'
            || type === 'image/heif'
            || /\.heic$/i.test(name)
            || /\.heif$/i.test(name);
    }

    function needsJpegTranscode(file) {
        if (!file) return false;
        if (!String(file.type || '').startsWith('image/')) {
            return isHeicLike(file);
        }
        return isHeicLike(file);
    }

    function transcodeImageToJpeg(file) {
        return createImageBitmap(file).then(function (bitmap) {
            var maxSide = 1600;
            var w = bitmap.width;
            var h = bitmap.height;
            var scale = Math.min(1, maxSide / Math.max(w, h));
            var canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(w * scale));
            canvas.height = Math.max(1, Math.round(h * scale));
            var ctx = canvas.getContext('2d');
            if (!ctx) {
                bitmap.close();
                return Promise.reject(new Error('Canvas indisponible'));
            }
            ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            bitmap.close();
            return new Promise(function (resolve, reject) {
                canvas.toBlob(function (blob) {
                    if (!blob) {
                        reject(new Error('Conversion image impossible'));
                        return;
                    }
                    var base = String(file.name || 'photo').replace(/\.(heic|heif|jpeg|jpg|png|webp|gif)$/i, '');
                    resolve(new File([blob], base + '.jpg', {
                        type: 'image/jpeg',
                        lastModified: Date.now(),
                    }));
                }, 'image/jpeg', 0.86);
            });
        });
    }

    async function normalizeImageFile(file) {
        if (!needsJpegTranscode(file)) {
            // Compresser aussi les grosses photos téléphone (> 2.5 Mo)
            if (file && file.size > 2.5 * 1024 * 1024 && String(file.type || '').startsWith('image/')) {
                try {
                    return await transcodeImageToJpeg(file);
                } catch (e) {
                    return file;
                }
            }
            return file;
        }
        try {
            return await transcodeImageToJpeg(file);
        } catch (err) {
            window.alert('Cette photo (HEIC) n’a pas pu être convertie. Choisissez JPG/PNG, ou désactivez « Formats haute efficacité » dans Réglages → Appareil photo.');
            throw err;
        }
    }

    function showPreview(file) {
        var zone = document.getElementById('imagePreview');
        if (!zone || !file) return;
        var reader = new FileReader();
        reader.onload = function (e) {
            zone.innerHTML = '<img src="' + e.target.result + '" alt="Aperçu" id="imagePreviewImg">';
        };
        reader.readAsDataURL(file);
    }

    function assignFileToInput(input, file) {
        var dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
    }

    document.addEventListener('DOMContentLoaded', function () {
        var input = document.getElementById('imageInput');
        var pickBtn = document.getElementById('imagePickBtn');
        if (!input) return;

        if (pickBtn) {
            pickBtn.addEventListener('click', function (e) {
                e.preventDefault();
                input.click();
            });
        }

        input.addEventListener('change', async function () {
            var file = input.files && input.files[0];
            if (!file) return;
            try {
                var normalized = await normalizeImageFile(file);
                if (normalized !== file) {
                    assignFileToInput(input, normalized);
                    file = normalized;
                }
                showPreview(file);
            } catch (e) {
                input.value = '';
            }
        });
    });
})();

// Compat anciens appels inline
function previewProductImage(input) {
    if (!input || !input.files || !input.files[0]) return;
    var zone = document.getElementById('imagePreview');
    if (!zone) return;
    var reader = new FileReader();
    reader.onload = function (e) {
        zone.innerHTML = '<img src="' + e.target.result + '" alt="Aperçu" id="imagePreviewImg">';
    };
    reader.readAsDataURL(input.files[0]);
}
</script>
