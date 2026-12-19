(function () {
    'use strict';
    if (window.SchoolUploadProgress || !window.FormData || !window.XMLHttpRequest) { return; }
    var source = document.currentScript;
    var endpoint = source ? new URL('../upload-progress.php', source.src).href : '';
    var originalOpen = XMLHttpRequest.prototype.open;
    var originalSend = XMLHttpRequest.prototype.send;
    var originalSubmit = HTMLFormElement.prototype.submit;
    var active = new Map();
    var submitting = new WeakSet();
    var panel;

    function createPanel() {
        if (panel && document.documentElement.contains(panel)) { return; }
        panel = document.createElement('div');
        panel.className = 'school-upload-panel';
        panel.setAttribute('aria-live', 'polite');
        panel.setAttribute('aria-label', 'File uploads');
        document.body.appendChild(panel);
    }
    function row() {
        createPanel();
        var element = document.createElement('div');
        element.className = 'school-upload-item';
        var label = document.createElement('div');
        label.textContent = 'Uploading 0%';
        var track = document.createElement('progress');
        track.max = 100;
        track.value = 0;
        track.setAttribute('aria-label', 'Upload progress');
        element.appendChild(label);
        element.appendChild(track);
        panel.appendChild(element);
        return { element: element, label: label, track: track };
    }
    function hasFiles(body) {
        if (!(body instanceof FormData) || !body.forEach) { return false; }
        var found = false;
        body.forEach(function (value) {
            if (value instanceof Blob && value.size > 0) { found = true; }
        });
        return found;
    }
    function id() {
        if (!window.crypto || !window.crypto.getRandomValues) { return ''; }
        var bytes = new Uint8Array(16);
        crypto.getRandomValues(bytes);
        return Array.prototype.map.call(bytes, function (value) { return ('0' + value.toString(16)).slice(-2); }).join('');
    }
    function poll(state) {
        if (!endpoint || !state.token || state.finished) { return; }
        var request = new XMLHttpRequest();
        state.pollRequest = request;
        request.open('GET', endpoint + '?id=' + state.token, true);
        request.timeout = 4000;
        request.onload = function () {
            if (state.finished) { return; }
            try {
                var stage = JSON.parse(request.responseText).stage;
                var labels = { converting: 'Converting to WebP…', shrinking: 'Shrinking image dimensions…',
                    compressing: 'Compressing…', saving: 'Saving files…', processing: 'Processing uploaded files…' };
                state.view.label.textContent = labels[stage] || labels.processing;
            } catch (ignore) { /* Keep the last truthful state during temporary polling failures. */ }
        };
        request.onloadend = function () {
            if (!state.finished) { state.timer = setTimeout(function () { poll(state); }, 900); }
        };
        request.send();
    }
    function finish(state, message, error) {
        if (state.finished) { return; }
        state.finished = true;
        clearTimeout(state.timer);
        if (state.pollRequest) { state.pollRequest.abort(); }
        active.delete(state);
        state.view.label.textContent = message;
        state.view.element.classList.toggle('school-upload-error', !!error);
        state.view.track.value = 100;
        var close = document.createElement('button');
        close.type = 'button';
        close.textContent = 'Dismiss';
        close.onclick = function () { state.view.element.remove(); };
        state.view.element.appendChild(close);
        if (!error) { setTimeout(function () { state.view.element.remove(); }, 4000); }
    }
    XMLHttpRequest.prototype.open = function (method, url) {
        this.schoolUploadUrl = url;
        this.schoolUploadAsync = arguments.length < 3 || arguments[2] !== false;
        return originalOpen.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function (body) {
        var xhr = this;
        var target;
        try { target = new URL(xhr.schoolUploadUrl, location.href); } catch (ignore) { return originalSend.apply(xhr, arguments); }
        if (!hasFiles(body) || target.origin !== location.origin || !xhr.schoolUploadAsync) {
            return originalSend.apply(xhr, arguments);
        }
        var state = { view: row(), token: id(), finished: false };
        active.set(state, xhr);
        if (state.token) { xhr.setRequestHeader('X-School-Upload-Id', state.token); }
        xhr.upload.addEventListener('progress', function (event) {
            if (state.finished) { return; }
            if (event.lengthComputable) {
                var percent = Math.min(100, Math.floor(event.loaded * 100 / event.total));
                state.view.track.value = percent;
                state.view.label.textContent = 'Uploading ' + percent + '%';
            } else {
                state.view.track.removeAttribute('value');
                state.view.label.textContent = 'Uploading…';
            }
        });
        xhr.upload.addEventListener('load', function () {
            if (state.finished) { return; }
            state.view.track.removeAttribute('value');
            state.view.label.textContent = 'Processing uploaded files…';
            poll(state);
        });
        xhr.addEventListener('error', function () { finish(state, 'Upload failed. Check your connection and try again.', true); });
        xhr.addEventListener('abort', function () { finish(state, 'Upload cancelled.', true); });
        xhr.addEventListener('timeout', function () { finish(state, 'Upload timed out. Check whether the file saved before retrying.', true); });
        function complete() {
            if (xhr.status < 200 || xhr.status >= 400) { finish(state, 'Upload failed (HTTP ' + xhr.status + ').', true); return; }
            var failed = false;
            if (!xhr.responseType || xhr.responseType === 'text' || xhr.responseType === 'json') {
                try {
                    var data = xhr.responseType === 'json' ? xhr.response : JSON.parse(xhr.responseText);
                    failed = data.status === 'fail' || data.status === 'error' || data.status === false || data.status === 0 || data.status === '0';
                } catch (ignore) { /* HTML responses retain the application's own validation messages. */ }
            }
            finish(state, failed ? 'Please correct the upload form errors.' : 'Upload request finished. Check the saved result.', failed);
        }
        // Clear active state before application success handlers navigate away.
        xhr.addEventListener('readystatechange', function () {
            if (xhr.readyState === 4 && xhr.status > 0) { complete(); }
        }, true);
        xhr.addEventListener('load', complete);
        try { return originalSend.apply(xhr, arguments); }
        catch (error) { finish(state, 'Unable to start upload. Please try again.', true); throw error; }
    };

    // Bubble at window AFTER page and jQuery document submit handlers. Existing AJAX forms keep their contracts.
    function handleSubmit(event) {
        var form = event.target;
        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post'
            || (form.target && form.target !== '_self') || form.hasAttribute('data-upload-progress-native')) { return; }
        var button = event.submitter;
        if (button && (button.formTarget && button.formTarget !== '_self')) { return; }
        var action = button && button.formAction && button.hasAttribute('formaction') ? button.formAction : form.action;
        var url = new URL(action || location.href, location.href);
        if (url.origin !== location.origin || (button && button.formMethod && button.hasAttribute('formmethod') && button.formMethod.toLowerCase() !== 'post')) { return; }
        var data = new FormData(form);
        if (!hasFiles(data)) { return; }
        event.preventDefault();
        if (submitting.has(form)) { return; }
        submitting.add(form);
        if (button && button.name) { data.append(button.name, button.value); }
        var request = new XMLHttpRequest();
        request.open('POST', url.href, true);
        request.responseType = 'blob';
        request.onload = function () {
            submitting.delete(form);
            var disposition = request.getResponseHeader('Content-Disposition') || '';
            var contentType = request.getResponseHeader('Content-Type') || '';
            if (/attachment/i.test(disposition) || (contentType && !/(?:text\/html|application\/json|text\/plain)/i.test(contentType))) {
                var anchor = document.createElement('a');
                var objectUrl = URL.createObjectURL(request.response);
                anchor.href = objectUrl;
                var filename = /filename="?([^";]+)/i.exec(disposition);
                anchor.download = filename ? filename[1] : 'download';
                anchor.click();
                setTimeout(function () { URL.revokeObjectURL(objectUrl); }, 60000);
                return;
            }
            var reader = new FileReader();
            reader.onload = function () {
                if (contentType.indexOf('text/html') < 0) {
                    var message = document.createElement('pre');
                    message.setAttribute('role', 'status');
                    message.textContent = reader.result;
                    form.insertAdjacentElement('afterend', message);
                    return;
                }
                // The POST has already completed; render its response without submitting it twice.
                var destination = new URL(request.responseURL || url.href, location.href);
                if (destination.origin !== location.origin) { return; }
                var responseHtml = reader.result;
                // document.open retains built-in prototypes. Date.js replaces Date.toString
                // and aliases the previous implementation; executing it twice creates recursion.
                // Retain the existing extension while reinitializing the rest of the new page.
                if (typeof Date.prototype._toString === 'function') {
                    var parsed = new DOMParser().parseFromString(responseHtml, 'text/html');
                    Array.prototype.forEach.call(parsed.querySelectorAll('script[src]'), function (script) {
                        var scriptUrl = new URL(script.getAttribute('src'), destination.href);
                        if (scriptUrl.origin === location.origin && /\/backend\/datepicker\/date\.js$/.test(scriptUrl.pathname)) {
                            script.remove();
                        }
                    });
                    responseHtml = '<!doctype html>\n' + parsed.documentElement.outerHTML;
                }
                history.replaceState(null, '', destination.href);
                // document.open clears window listeners but keeps globals and prototypes.
                // Let the response layout install one fresh tracker for the new document.
                XMLHttpRequest.prototype.open = originalOpen;
                XMLHttpRequest.prototype.send = originalSend;
                HTMLFormElement.prototype.submit = originalSubmit;
                delete window.SchoolUploadProgress;
                document.open();
                document.write(responseHtml);
                document.close();
            };
            reader.readAsText(request.response);
        };
        request.addEventListener('loadend', function () { submitting.delete(form); });
        try { request.send(data); }
        catch (error) { submitting.delete(form); }
    }
    window.addEventListener('submit', handleSubmit);
    // Legacy jQuery .submit() and form.submit() bypass native submit events.
    HTMLFormElement.prototype.submit = function () {
        var event = { target: this, defaultPrevented: false, preventDefault: function () { this.defaultPrevented = true; } };
        handleSubmit(event);
        if (!event.defaultPrevented) { return originalSubmit.apply(this, arguments); }
    };
    window.addEventListener('beforeunload', function (event) {
        if (active.size) { event.preventDefault(); event.returnValue = ''; }
    });
    window.SchoolUploadProgress = { active: active };
}());
