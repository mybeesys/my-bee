@if($qrPayload ?? null)
    <script src="{{ asset('js/qrcode-generator.min.js') }}"></script>
    <script>
        window.__documentQrPayloads = window.__documentQrPayloads || {};
        window.__documentQrPayloads[@json($qrImageId ?? 'document-qr-image')] = @json($qrPayload);

        window.renderDocumentQrFallback = function (imageId) {
            const image = document.getElementById(imageId || 'document-qr-image');
            const payload = window.__documentQrPayloads[imageId || 'document-qr-image'];

            if (!image || !payload || image.dataset.qrFallbackApplied === '1') {
                return;
            }

            if (typeof qrcode !== 'function') {
                return;
            }

            try {
                const qr = qrcode(0, 'M');
                qr.addData(payload);
                qr.make();
                image.dataset.qrFallbackApplied = '1';
                image.src = qr.createDataURL(4, 4);
            } catch (error) {
                image.dataset.qrFallbackApplied = '1';
            }
        };

        document.addEventListener('DOMContentLoaded', function () {
            const imageId = @json($qrImageId ?? 'document-qr-image');
            const image = document.getElementById(imageId);

            if (!image) {
                return;
            }

            image.addEventListener('error', function () {
                window.renderDocumentQrFallback(imageId);
            });

            if (!image.getAttribute('src') || (image.complete && image.naturalWidth === 0)) {
                window.renderDocumentQrFallback(imageId);
            }
        });
    </script>
@endif
