(function () {
    'use strict';

    var dialog = document.getElementById('submitRequestModal');
    if (!(dialog instanceof HTMLDialogElement) || typeof dialog.showModal !== 'function') {
        return;
    }

    var form = document.getElementById('submitRequestModalForm');
    var bodyEl = dialog.querySelector('.cf-submit-body');
    var errorBox = document.getElementById('submitRequestModalError');
    var errorText = document.getElementById('submitRequestModalErrorText');
    var titleInput = document.getElementById('submitModalTitle');
    var locationInput = document.getElementById('submitModalLocation');
    var categorySelect = document.getElementById('submitModalCategory');
    var descriptionInput = document.getElementById('submitModalDescription');
    var fileInput = document.getElementById('submitModalImage');
    var fileNameEl = document.getElementById('submitModalFileName');
    var fileClearBtn = document.getElementById('submitModalFileClear');
    var filePreviewEl = document.getElementById('submitModalImagePreview');
    var submitButton = dialog.querySelector('[data-submit-request-btn]');
    var submitLabel = dialog.querySelector('.cf-submit-btn-label');
    var submitLoading = dialog.querySelector('.cf-submit-btn-loading');
    var csrfInput = form ? form.querySelector('input[name="csrf_token"]') : null;

    var defaultFileLabel = 'Choose photo (JPG, PNG, WebP)';
    var isSubmitting = false;
    var pointerDownOnBackdrop = false;
    var lastTrigger = null;

    function syncFilePickerUi() {
        if (!(fileInput instanceof HTMLInputElement)) {
            return;
        }
        var selected = fileInput.files && fileInput.files.length > 0 ? fileInput.files[0] : null;
        if (fileNameEl) {
            fileNameEl.textContent = selected ? selected.name : defaultFileLabel;
            fileNameEl.classList.toggle('is-selected', Boolean(selected));
        }
        if (fileClearBtn instanceof HTMLButtonElement) {
            fileClearBtn.hidden = !selected;
        }
    }

    if (fileInput instanceof HTMLInputElement) {
        fileInput.addEventListener('change', syncFilePickerUi);
    }

    if (fileClearBtn instanceof HTMLButtonElement && fileInput instanceof HTMLInputElement) {
        fileClearBtn.addEventListener('click', function () {
            fileInput.value = '';
            syncFilePickerUi();
            if (filePreviewEl) {
                filePreviewEl.innerHTML = '';
                filePreviewEl.classList.add('d-none');
            }
        });
    }

    function showError(message) {
        if (!errorBox || !errorText) {
            return;
        }
        errorText.textContent = message;
        errorBox.hidden = false;
        if (bodyEl instanceof HTMLElement) {
            bodyEl.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }

    function hideError() {
        if (!errorBox || !errorText) {
            return;
        }
        errorText.textContent = '';
        errorBox.hidden = true;
    }

    function setLoading(loading) {
        isSubmitting = loading;
        if (submitButton instanceof HTMLButtonElement) {
            submitButton.disabled = loading;
            submitButton.setAttribute('aria-busy', loading ? 'true' : 'false');
        }
        if (submitLabel instanceof HTMLElement) {
            submitLabel.hidden = loading;
        }
        if (submitLoading instanceof HTMLElement) {
            submitLoading.hidden = !loading;
        }
    }

    function openModal(trigger) {
        if (trigger instanceof HTMLElement) {
            lastTrigger = trigger;
        }
        hideError();
        setLoading(false);

        if (!dialog.open) {
            dialog.showModal();
        }

        if (titleInput instanceof HTMLInputElement) {
            window.requestAnimationFrame(function () {
                titleInput.focus();
            });
        }
    }

    function closeModal() {
        if (dialog.open) {
            dialog.close();
        }
    }

    // Progressive enhancement: intercept reporter submit-request CTA clicks
    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        var openTrigger = target.closest('[data-open-submit-modal]');
        if (openTrigger instanceof HTMLElement) {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
                return;
            }
            event.preventDefault();
            openModal(openTrigger);
            return;
        }

        var closeTrigger = target.closest('[data-close-submit-modal]');
        if (closeTrigger && dialog.contains(closeTrigger)) {
            event.preventDefault();
            closeModal();
        }
    });

    // Backdrop light-dismiss fallback for browsers without native closedby="any"
    dialog.addEventListener('pointerdown', function (event) {
        pointerDownOnBackdrop = event.target === dialog;
    });

    dialog.addEventListener('click', function (event) {
        if (pointerDownOnBackdrop && event.target === dialog) {
            closeModal();
        }
        pointerDownOnBackdrop = false;
    });

    dialog.addEventListener('close', function () {
        pointerDownOnBackdrop = false;
        setLoading(false);
        if (lastTrigger instanceof HTMLElement && document.contains(lastTrigger)) {
            lastTrigger.focus();
        }
        lastTrigger = null;
    });

    if (form instanceof HTMLFormElement) {
        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (isSubmitting) {
                return;
            }

            var titleVal = titleInput instanceof HTMLInputElement ? titleInput.value.trim() : '';
            var locationVal = locationInput instanceof HTMLInputElement ? locationInput.value.trim() : '';
            var categoryVal = categorySelect instanceof HTMLSelectElement ? categorySelect.value.trim() : '';
            var descVal = descriptionInput instanceof HTMLTextAreaElement ? descriptionInput.value.trim() : '';

            if (!titleVal) {
                showError('Please enter a problem title.');
                if (titleInput instanceof HTMLInputElement) {
                    titleInput.focus();
                }
                return;
            }

            if (!locationVal) {
                showError('Please enter the issue location.');
                if (locationInput instanceof HTMLInputElement) {
                    locationInput.focus();
                }
                return;
            }

            if (!categoryVal) {
                showError('Please select a maintenance category.');
                if (categorySelect instanceof HTMLSelectElement) {
                    categorySelect.focus();
                }
                return;
            }

            if (!descVal) {
                showError('Please describe the maintenance issue.');
                if (descriptionInput instanceof HTMLTextAreaElement) {
                    descriptionInput.focus();
                }
                return;
            }

            hideError();
            setLoading(true);

            try {
                var response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                var data = null;
                var contentType = response.headers.get('content-type') || '';
                if (contentType.toLowerCase().includes('application/json')) {
                    data = await response.json();
                }

                if (data && typeof data.csrf_token === 'string' && csrfInput instanceof HTMLInputElement) {
                    csrfInput.value = data.csrf_token;
                }

                if (response.ok && data && data.ok === true && typeof data.redirect === 'string') {
                    window.location.assign(data.redirect);
                    return;
                }

                setLoading(false);
                var message = (data && typeof data.error === 'string' && data.error.trim() !== '')
                    ? data.error
                    : 'Unable to submit your request right now. Please try again.';
                showError(message);
            } catch (_error) {
                setLoading(false);
                showError('Network error. Please check your connection and try again.');
            }
        });
    }

    // Optional deep-link ?new_request=1 auto-open
    var params = new URLSearchParams(window.location.search);
    if (params.get('new_request') === '1') {
        openModal(null);
    }
})();
