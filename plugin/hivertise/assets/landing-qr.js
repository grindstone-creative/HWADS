(() => {
    'use strict';
    for (const artwork of document.querySelectorAll('[data-hivertise-landing-qr]')) {
        const qr = JSON.parse(artwork.dataset.hivertiseLandingQr);
        HWADSOverlays.render(artwork, qr);
    }
})();
