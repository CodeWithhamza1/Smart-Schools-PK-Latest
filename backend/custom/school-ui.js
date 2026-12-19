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
        if (event.target instanceof HTMLImageElement) {
            replaceMissingBrand(event.target);
            replaceMissingAvatar(event.target);
        }
    }, true);
    function replaceMissingAvatar(image) {
        if (image.dataset.schoolAvatarFallback || image.dataset.schoolBrandFallback || !image.matches('.topuser-image, .user-image, .profile-user-img, .staffleft-box img, img[alt="User Image"]')) { return; }
        image.dataset.schoolAvatarFallback = '1';
        var size = Math.min(96, Math.max(24, image.getBoundingClientRect().width || 32));
        var fallback = document.createElement('span');
        fallback.className = 'school-avatar-fallback';
        fallback.setAttribute('role', 'img');
        fallback.setAttribute('aria-label', image.alt || 'Photo unavailable');
        fallback.style.width = fallback.style.height = size + 'px';
        var icon = document.createElement('i');
        icon.className = 'fa fa-user-o';
        icon.setAttribute('aria-hidden', 'true');
        fallback.appendChild(icon);
        image.style.display = 'none';
        image.insertAdjacentElement('afterend', fallback);
    }
    var previewRecords = new Map(), previewSequence = 0;
    function updateFilePreview(input) {
        // The existing Dropify plugin already provides selection, removal and saved-file previews.
        if (input.closest('.dropify-wrapper, .bootstrap-filestyle')) { return; }
        var record = previewRecords.get(input);
        if (!record) {
            var preview = document.createElement('div');
            preview.className = 'school-file-preview';
            preview.id = 'school-file-preview-' + (++previewSequence);
            preview.setAttribute('role', 'status');
            preview.setAttribute('aria-live', 'polite');
            input.insertAdjacentElement('afterend', preview);
            input.setAttribute('aria-describedby', ((input.getAttribute('aria-describedby') || '') + ' ' + preview.id).trim());
            record = { preview: preview, urls: [] };
            previewRecords.set(input, record);
        }
        record.urls.forEach(function (url) { URL.revokeObjectURL(url); });
        record.urls = [];
        record.preview.textContent = '';
        var files = Array.prototype.slice.call(input.files || []);
        record.preview.hidden = files.length === 0;
        files.slice(0, 4).forEach(function (file) {
            var item = document.createElement('div');
            item.className = 'school-file-item';
            if (/^image\/(png|jpeg|webp|gif|avif|bmp)$/.test(file.type) && file.size <= 10 * 1024 * 1024) {
                var image = document.createElement('img'), url = URL.createObjectURL(file);
                record.urls.push(url);
                image.src = url;
                image.alt = '';
                image.addEventListener('load', function () { URL.revokeObjectURL(url); });
                image.addEventListener('error', function () { image.hidden = true; URL.revokeObjectURL(url); });
                item.appendChild(image);
            }
            var caption = document.createElement('span');
            caption.className = 'school-file-caption';
            var size = file.size >= 1048576 ? (file.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.ceil(file.size / 1024)) + ' KB';
            caption.textContent = file.name + ' (' + size + ')';
            item.appendChild(caption);
            record.preview.appendChild(item);
        });
        if (files.length > 4) {
            var remaining = document.createElement('span');
            remaining.className = 'school-file-caption';
            remaining.textContent = '+' + (files.length - 4) + ' files';
            record.preview.appendChild(remaining);
        }
    }
    document.addEventListener('change', function (event) {
        if (event.target.matches('input[type="file"]')) { updateFilePreview(event.target); }
    });
    document.addEventListener('reset', function (event) {
        var form = event.target;
        setTimeout(function () { form.querySelectorAll('input[type="file"]').forEach(updateFilePreview); }, 0);
    });
    function enhanceControls() {
        document.querySelectorAll('.dropify-message .file-icon').forEach(function (icon) { icon.classList.add('fa', 'fa-upload'); });
        document.querySelectorAll('a.btn, button.btn').forEach(function (button) {
            button.classList.toggle('school-icon-only', !button.textContent.trim() && !!button.querySelector('i, svg'));
            var label = button.getAttribute('title') || button.getAttribute('data-original-title');
            if (label && !button.getAttribute('aria-label') && button.classList.contains('school-icon-only')) { button.setAttribute('aria-label', label); }
        });
        document.querySelectorAll('.content-wrapper td .btn').forEach(function (button) { button.closest('td').classList.add('school-table-actions'); });
        document.querySelectorAll('.form-group, .input-wrap').forEach(function (group) {
            var invalid = Array.prototype.some.call(group.querySelectorAll('.text-danger'), function (error) {
                return !error.closest('label') && error.closest('.form-group, .input-wrap') === group && error.textContent.trim() !== '';
            });
            group.classList.toggle('school-has-error', invalid);
            group.querySelectorAll('.form-control').forEach(function (control) {
                if (control.closest('.form-group, .input-wrap') !== group) { return; }
                if (invalid && !control.hasAttribute('aria-invalid')) { control.setAttribute('aria-invalid', 'true'); control.dataset.schoolInvalid = '1'; }
                else if (!invalid && control.dataset.schoolInvalid) { control.removeAttribute('aria-invalid'); delete control.dataset.schoolInvalid; }
            });
        });
        document.querySelectorAll('.dataTables_processing').forEach(function (status) { status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite'); });
        document.querySelectorAll('.topuser-image, .user-image, .profile-user-img, .staffleft-box img, img[alt="User Image"]').forEach(function (image) {
            if (image.complete && !image.naturalWidth) { replaceMissingAvatar(image); }
        });
        previewRecords.forEach(function (record, input) {
            if (!input.isConnected) { record.urls.forEach(function (url) { URL.revokeObjectURL(url); }); record.preview.remove(); previewRecords.delete(input); }
        });
    }
    function checkBrand() {
        document.querySelectorAll('.main-header .logo img, .brand-logo img, .logowidth img').forEach(function (image) {
            if (image.complete && !image.naturalWidth) { replaceMissingBrand(image); }
        });
        enhanceControls();
        var pending = false;
        new MutationObserver(function () {
            if (pending) { return; }
            pending = true;
            requestAnimationFrame(function () { pending = false; enhanceControls(); });
        }).observe(document.body, { childList: true, characterData: true, subtree: true });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', checkBrand, { once: true }); }
    else { checkBrand(); }
}());
