/* Presentation-only fallback for missing school brand images. */
(function () {
    'use strict';
    function replaceMissingBrand(image) {
        if (!document.body || image.dataset.schoolBrandFallback) { return; }
        var portalBrand = document.body.classList.contains('school-portal-ui') && image.closest('.main-header .logo');
        var authBrand = document.body.classList.contains('school-auth') && image.closest('.brand-logo, .logowidth');
        if (!portalBrand && !authBrand) { return; }
        image.dataset.schoolBrandFallback = '1';
        var label = authBrand ? document.title.replace(/^Login\s*:\s*/i, '') : (image.alt || document.title || 'School');
        var fallback = document.createElement('span');
        fallback.className = 'logo-fallback';
        fallback.textContent = image.closest('.logo-mini') ? label.split(/\s+/).slice(0, 2).map(function (word) { return word.charAt(0); }).join('') : label;
        fallback.title = label;
        image.hidden = true;
        image.insertAdjacentElement('afterend', fallback);
    }
    document.addEventListener('error', function (event) {
        if (event.target instanceof HTMLImageElement) { replaceMissingBrand(event.target); }
    }, true);
    function checkBrand() {
        document.querySelectorAll('.main-header .logo img, .brand-logo img, .logowidth img').forEach(function (image) {
            if (image.complete && !image.naturalWidth) { replaceMissingBrand(image); }
        });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', checkBrand, { once: true }); }
    else { checkBrand(); }
}());
