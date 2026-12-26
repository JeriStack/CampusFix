(function () {
    'use strict';

    /**
     * Progressive enhancement: accessible styled confirmation <dialog> for destructive
     * or sensitive submissions (`<form data-confirm="...">` or submitter `[data-confirm]`).
     * Falls back to window.confirm() if HTMLDialogElement.showModal is unavailable.
     */
    function initConfirmDialog() {
        var dialog = document.getElementById('cfConfirmDialog');
        var hasNativeDialog = dialog instanceof HTMLDialogElement && typeof dialog.showModal === 'function';

        var titleEl = hasNativeDialog ? document.getElementById('cfConfirmTitle') : null;
        var messageEl = hasNativeDialog ? document.getElementById('cfConfirmMessage') : null;
        var cancelBtn = hasNativeDialog ? dialog.querySelector('[data-confirm-cancel]') : null;
        var acceptBtn = hasNativeDialog ? dialog.querySelector('[data-confirm-accept]') : null;

        var pending = null;
        var lastTrigger = null;
        var pointerDownOnBackdrop = false;

        function closeDialog() {
            if (hasNativeDialog && dialog.open) {
                dialog.close();
            }
        }

        function openConfirm(options) {
            if (!hasNativeDialog) {
                if (window.confirm(options.message)) {
                    options.onConfirm();
                }
                return;
            }

            pending = options;
            lastTrigger = options.trigger instanceof HTMLElement ? options.trigger : document.activeElement;

            if (titleEl) {
                titleEl.textContent = options.title || 'Confirm Action';
            }
            if (messageEl) {
                messageEl.textContent = options.message;
            }
            if (acceptBtn instanceof HTMLButtonElement) {
                acceptBtn.textContent = options.confirmLabel || 'Confirm';
            }

            if (!dialog.open) {
                dialog.showModal();
            }

            if (cancelBtn instanceof HTMLButtonElement) {
                window.requestAnimationFrame(function () {
                    cancelBtn.focus();
                });
            }
        }

        if (hasNativeDialog) {
            if (cancelBtn instanceof HTMLButtonElement) {
                cancelBtn.addEventListener('click', function () {
                    pending = null;
                    closeDialog();
                });
            }

            if (acceptBtn instanceof HTMLButtonElement) {
                acceptBtn.addEventListener('click', function () {
                    var action = pending;
                    pending = null;
                    closeDialog();
                    if (action && typeof action.onConfirm === 'function') {
                        action.onConfirm();
                    }
                });
            }

            // Backdrop light-dismiss fallback for browsers without native closedby="any"
            dialog.addEventListener('pointerdown', function (event) {
                pointerDownOnBackdrop = event.target === dialog;
            });

            dialog.addEventListener('click', function (event) {
                if (pointerDownOnBackdrop && event.target === dialog) {
                    pending = null;
                    closeDialog();
                }
                pointerDownOnBackdrop = false;
            });

            dialog.addEventListener('close', function () {
                pointerDownOnBackdrop = false;
                var wasCancelled = pending !== null;
                pending = null;
                if (wasCancelled && lastTrigger instanceof HTMLElement && document.contains(lastTrigger)) {
                    lastTrigger.focus();
                }
                lastTrigger = null;
            });
        }

        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!(form instanceof HTMLFormElement)) {
                return;
            }

            if (form.dataset.cfConfirmed === 'true') {
                delete form.dataset.cfConfirmed;
                return;
            }

            var submitter = event.submitter instanceof HTMLElement ? event.submitter : null;
            var message = (submitter && submitter.getAttribute('data-confirm')) || form.getAttribute('data-confirm');
            if (!message) {
                return;
            }

            event.preventDefault();

            var title = (submitter && submitter.getAttribute('data-confirm-title'))
                || form.getAttribute('data-confirm-title')
                || 'Confirm Action';
            var confirmLabel = (submitter && submitter.getAttribute('data-confirm-label'))
                || form.getAttribute('data-confirm-label')
                || 'Confirm';

            openConfirm({
                title: title,
                message: message,
                confirmLabel: confirmLabel,
                trigger: submitter || form,
                onConfirm: function () {
                    form.dataset.cfConfirmed = 'true';
                    if (typeof form.requestSubmit === 'function') {
                        if (submitter && form.contains(submitter)) {
                            form.requestSubmit(submitter);
                        } else {
                            form.requestSubmit();
                        }
                    } else {
                        HTMLFormElement.prototype.submit.call(form);
                    }
                }
            });
        });

        document.addEventListener('click', function (event) {
            var target = event.target;
            if (!(target instanceof Element)) {
                return;
            }

            var link = target.closest('a[data-confirm]');
            if (!(link instanceof HTMLAnchorElement)) {
                return;
            }

            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
                return;
            }

            var message = link.getAttribute('data-confirm');
            if (!message) {
                return;
            }

            event.preventDefault();
            openConfirm({
                title: link.getAttribute('data-confirm-title') || 'Confirm Action',
                message: message,
                confirmLabel: link.getAttribute('data-confirm-label') || 'Confirm',
                trigger: link,
                onConfirm: function () {
                    window.location.assign(link.href);
                }
            });
        });
    }

    /**
     * Progressive enhancement: prevent duplicate POST submissions on slow clicks/networks.
     * Skips GET forms, AJAX login modal, cancelled/invalid submits, and forms marked [data-no-double-submit].
     */
    function initDoubleSubmitPrevention() {
        document.addEventListener('submit', function (event) {
            if (event.defaultPrevented) {
                return;
            }

            var form = event.target;
            if (!(form instanceof HTMLFormElement)) {
                return;
            }

            var method = (form.getAttribute('method') || 'get').toLowerCase();
            if (method !== 'post') {
                return;
            }

            if (form.id === 'loginModalForm' || form.id === 'registerModalForm' || form.hasAttribute('data-no-double-submit')) {
                return;
            }

            if (!form.noValidate && typeof form.checkValidity === 'function' && !form.checkValidity()) {
                return;
            }

            if (form.dataset.cfSubmitting === 'true') {
                event.preventDefault();
                return;
            }

            form.dataset.cfSubmitting = 'true';

            var submitter = event.submitter instanceof HTMLElement
                ? event.submitter
                : form.querySelector('button[type="submit"], button:not([type]), input[type="submit"]');

            // Preserve submitter name/value before disabling the control
            if (
                (submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement)
                && submitter.name
            ) {
                var mirror = document.createElement('input');
                mirror.type = 'hidden';
                mirror.name = submitter.name;
                mirror.value = submitter.value;
                mirror.setAttribute('data-cf-submitter-mirror', 'true');
                form.appendChild(mirror);
            }

            var submitControls = form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]');
            submitControls.forEach(function (control) {
                if (control instanceof HTMLButtonElement || control instanceof HTMLInputElement) {
                    if (control.disabled) {
                        control.dataset.cfWasDisabled = 'true';
                    }
                    control.disabled = true;
                }
            });

            if (submitter instanceof HTMLButtonElement) {
                submitter.dataset.cfOriginalHtml = submitter.innerHTML;
                submitter.setAttribute('aria-busy', 'true');

                var customLoading = (submitter.getAttribute('data-loading-text') || '').trim();
                var existingText = (submitter.textContent || '').trim();

                if (existingText === '' && customLoading === '') {
                    submitter.innerHTML =
                        '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>'
                        + '<span class="visually-hidden">Working...</span>';
                } else {
                    var label = customLoading !== '' ? customLoading : 'Submitting...';
                    submitter.innerHTML = '';
                    var spinner = document.createElement('span');
                    spinner.className = 'spinner-border spinner-border-sm me-2';
                    spinner.setAttribute('role', 'status');
                    spinner.setAttribute('aria-hidden', 'true');
                    var textSpan = document.createElement('span');
                    textSpan.textContent = label;
                    submitter.appendChild(spinner);
                    submitter.appendChild(textSpan);
                }
            } else if (submitter instanceof HTMLInputElement) {
                submitter.dataset.cfOriginalValue = submitter.value;
                submitter.setAttribute('aria-busy', 'true');
                submitter.value = (submitter.getAttribute('data-loading-text') || '').trim() || 'Submitting...';
            }
        });

        // Restore submit controls if the user navigates back via bfcache
        window.addEventListener('pageshow', function () {
            var forms = document.querySelectorAll('form[data-cf-submitting="true"]');
            forms.forEach(function (form) {
                delete form.dataset.cfSubmitting;

                var mirrors = form.querySelectorAll('input[data-cf-submitter-mirror="true"]');
                mirrors.forEach(function (mirror) {
                    mirror.remove();
                });

                var controls = form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]');
                controls.forEach(function (control) {
                    if (control instanceof HTMLButtonElement || control instanceof HTMLInputElement) {
                        if (control.dataset.cfWasDisabled !== 'true') {
                            control.disabled = false;
                        }
                        delete control.dataset.cfWasDisabled;
                        control.removeAttribute('aria-busy');

                        if (control instanceof HTMLButtonElement && typeof control.dataset.cfOriginalHtml === 'string') {
                            control.innerHTML = control.dataset.cfOriginalHtml;
                            delete control.dataset.cfOriginalHtml;
                        } else if (control instanceof HTMLInputElement && typeof control.dataset.cfOriginalValue === 'string') {
                            control.value = control.dataset.cfOriginalValue;
                            delete control.dataset.cfOriginalValue;
                        }
                    }
                });
            });
        });
    }

    /**
     * Progressive enhancement: copy-to-clipboard button for `[data-copy-text]` triggers
     * (e.g., ticket reference numbers MR-YYYY-NNNNN).
     */
    function initCopyButtons() {
        var timers = new WeakMap();

        function fallbackCopy(text) {
            return new Promise(function (resolve, reject) {
                try {
                    var textarea = document.createElement('textarea');
                    textarea.value = text;
                    textarea.setAttribute('readonly', '');
                    textarea.style.position = 'fixed';
                    textarea.style.opacity = '0';
                    textarea.style.pointerEvents = 'none';
                    document.body.appendChild(textarea);
                    textarea.focus();
                    textarea.select();
                    var ok = document.execCommand('copy');
                    document.body.removeChild(textarea);
                    if (ok) {
                        resolve();
                    } else {
                        reject(new Error('Copy command rejected'));
                    }
                } catch (err) {
                    reject(err);
                }
            });
        }

        function copyText(text) {
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                return navigator.clipboard.writeText(text).catch(function () {
                    return fallbackCopy(text);
                });
            }
            return fallbackCopy(text);
        }

        document.addEventListener('click', function (event) {
            var target = event.target;
            if (!(target instanceof Element)) {
                return;
            }

            var button = target.closest('[data-copy-text]');
            if (!(button instanceof HTMLButtonElement)) {
                return;
            }

            var text = (button.getAttribute('data-copy-text') || '').trim();
            if (!text) {
                return;
            }

            copyText(text).then(function () {
                var labelEl = button.querySelector('[data-copy-label]');
                var iconEl = button.querySelector('i');

                if (labelEl && !button.dataset.cfCopyOriginalLabel) {
                    button.dataset.cfCopyOriginalLabel = labelEl.textContent || 'Copy';
                }
                if (typeof button.dataset.cfCopyOriginalTitle !== 'string') {
                    button.dataset.cfCopyOriginalTitle = button.getAttribute('title') || '';
                }

                button.classList.add('cf-copy-copied');
                button.setAttribute('title', 'Copied!');
                if (labelEl) {
                    if (!labelEl.hasAttribute('aria-live')) {
                        labelEl.setAttribute('aria-live', 'polite');
                    }
                    labelEl.textContent = 'Copied!';
                }
                if (iconEl) {
                    iconEl.classList.remove('fa-regular', 'fa-copy');
                    iconEl.classList.add('fa-solid', 'fa-check');
                }

                var existingTimer = timers.get(button);
                if (existingTimer) {
                    window.clearTimeout(existingTimer);
                }

                var timerId = window.setTimeout(function () {
                    button.classList.remove('cf-copy-copied');
                    if (button.dataset.cfCopyOriginalTitle) {
                        button.setAttribute('title', button.dataset.cfCopyOriginalTitle);
                    } else {
                        button.removeAttribute('title');
                    }
                    if (labelEl) {
                        labelEl.textContent = button.dataset.cfCopyOriginalLabel || 'Copy';
                    }
                    if (iconEl) {
                        iconEl.classList.remove('fa-solid', 'fa-check');
                        iconEl.classList.add('fa-regular', 'fa-copy');
                    }
                    timers.delete(button);
                }, 2000);

                timers.set(button, timerId);
            }).catch(function () {
                // Silent fail if clipboard permissions are blocked
            });
        });
    }

    /**
     * Progressive enhancement: accessible show/hide password eye toggles using
     * `data-toggle-password-target="#inputId"`.
     */
    function initPasswordToggles() {
        document.addEventListener('click', function (event) {
            var target = event.target;
            if (!(target instanceof Element)) {
                return;
            }

            var toggleBtn = target.closest('[data-toggle-password-target]');
            if (!(toggleBtn instanceof HTMLButtonElement)) {
                return;
            }

            var selector = (toggleBtn.getAttribute('data-toggle-password-target') || '').trim();
            if (!selector) {
                return;
            }

            var input = document.querySelector(selector);
            if (!(input instanceof HTMLInputElement)) {
                return;
            }

            var isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            toggleBtn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');

            var currentLabel = toggleBtn.getAttribute('aria-label') || 'Show password';
            if (isHidden) {
                toggleBtn.setAttribute('aria-label', currentLabel.replace(/^Show\b/i, 'Hide'));
            } else {
                toggleBtn.setAttribute('aria-label', currentLabel.replace(/^Hide\b/i, 'Show'));
            }

            var icon = toggleBtn.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-eye', !isHidden);
                icon.classList.toggle('fa-eye-slash', isHidden);
            }

            input.focus();
        });
    }

    /**
     * Progressive enhancement: live image preview for file inputs with [data-image-preview].
     * - If attribute value is a selector (e.g., data-image-preview="#previewImg"), updates that element
     *   (or creates/updates an <img> inside a container element).
     * - If attribute is empty (boolean data-image-preview), renders a preview container directly after the input.
     */
    function initImagePreviews() {
        var inputs = document.querySelectorAll('input[type="file"][data-image-preview]');
        if (!inputs.length) {
            return;
        }

        inputs.forEach(function (input) {
            var objectUrl = null;

            input.addEventListener('change', function () {
                var selector = (input.getAttribute('data-image-preview') || '').trim();
                var target = selector ? document.querySelector(selector) : null;
                var file = input.files && input.files[0] ? input.files[0] : null;

                if (objectUrl) {
                    URL.revokeObjectURL(objectUrl);
                    objectUrl = null;
                }

                if (!file || !file.type || file.type.indexOf('image/') !== 0) {
                    clearPreview(input, target);
                    return;
                }

                objectUrl = URL.createObjectURL(file);
                renderPreview(input, target, objectUrl, file.name);
            });
        });
    }

    function clearPreview(input, target) {
        if (target) {
            if (target instanceof HTMLImageElement) {
                target.removeAttribute('src');
                target.classList.add('d-none');
            } else {
                target.innerHTML = '';
                target.classList.add('d-none');
            }
            return;
        }

        var sibling = input.nextElementSibling;
        if (sibling && sibling.classList.contains('cf-image-preview-wrap')) {
            sibling.remove();
        }
    }

    function renderPreview(input, target, src, fileName) {
        if (target) {
            if (target instanceof HTMLImageElement) {
                target.src = src;
                target.alt = fileName || 'Selected image preview';
                target.classList.add('cf-image-preview');
                target.classList.remove('d-none');
            } else {
                target.innerHTML = '';
                var targetImg = document.createElement('img');
                targetImg.src = src;
                targetImg.alt = fileName || 'Selected image preview';
                targetImg.className = 'img-fluid rounded-3 border cf-image-preview';
                target.appendChild(targetImg);
                target.classList.remove('d-none');
            }
            return;
        }

        var wrap = input.nextElementSibling;
        if (!wrap || !wrap.classList.contains('cf-image-preview-wrap')) {
            wrap = document.createElement('div');
            wrap.className = 'cf-image-preview-wrap mt-2';
            input.insertAdjacentElement('afterend', wrap);
        }

        wrap.innerHTML = '';
        var img = document.createElement('img');
        img.src = src;
        img.alt = fileName || 'Selected image preview';
        img.className = 'img-fluid rounded-3 border cf-image-preview';
        wrap.appendChild(img);
    }

    /**
     * Progressive enhancement: optional auto-dismiss for alerts marked [data-auto-dismiss="ms"].
     */
    function initAutoDismissAlerts() {
        var alerts = document.querySelectorAll('.alert[data-auto-dismiss]');
        if (!alerts.length) {
            return;
        }

        alerts.forEach(function (alertEl) {
            var delay = parseInt(alertEl.getAttribute('data-auto-dismiss') || '5000', 10);
            if (isNaN(delay) || delay <= 0) {
                return;
            }

            window.setTimeout(function () {
                if (window.bootstrap && window.bootstrap.Alert) {
                    var instance = window.bootstrap.Alert.getOrCreateInstance(alertEl);
                    instance.close();
                } else if (alertEl.parentNode) {
                    alertEl.parentNode.removeChild(alertEl);
                }
            }, delay);
        });
    }

    /**
     * Progressive enhancement: instant GET form submission when filter dropdowns
     * or date inputs marked `[data-auto-submit]` change.
     */
    function initAutoFilterForms() {
        document.addEventListener('change', function (event) {
            var target = event.target;
            if (
                !(target instanceof HTMLSelectElement)
                && !(target instanceof HTMLInputElement && target.type === 'date')
            ) {
                return;
            }

            if (!target.hasAttribute('data-auto-submit')) {
                return;
            }

            var form = target.form || target.closest('form');
            if (!(form instanceof HTMLFormElement)) {
                return;
            }

            var method = (form.getAttribute('method') || 'get').toLowerCase();
            if (method !== 'get') {
                return;
            }

            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                HTMLFormElement.prototype.submit.call(form);
            }
        });
    }

    function bootstrapApp() {
        initConfirmDialog();
        initDoubleSubmitPrevention();
        initCopyButtons();
        initPasswordToggles();
        initImagePreviews();
        initAutoDismissAlerts();
        initAutoFilterForms();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootstrapApp);
    } else {
        bootstrapApp();
    }
})();
