(function () {
    'use strict';

    var MAX_PHOTOS = 2;

    function formatBytes(bytes) {
        if (!bytes || bytes <= 0) {
            return '1 KB';
        }
        if (bytes >= 1048576) {
            return (bytes / 1048576).toFixed(2) + ' MB';
        }
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    /**
     * Reusable 2-photo DataTransfer accumulator + thumbnail strip controller.
     * Works for both #submitRequestModal and the standalone submit_request.php page.
     */
    function createPhotoPicker(options) {
        var fileInput = options.fileInput;
        var dropLabel = options.dropLabel;
        var fileNameEl = options.fileNameEl;
        var countEl = options.countEl;
        var listEl = options.listEl;
        var onError = options.onError;
        var onClearError = options.onClearError;

        if (!(fileInput instanceof HTMLInputElement)) {
            return null;
        }

        /** @type {Array<{file: File, url: string | null}>} */
        var items = [];

        function revokeAllUrls() {
            items.forEach(function (entry) {
                if (entry.url) {
                    URL.revokeObjectURL(entry.url);
                    entry.url = null;
                }
            });
        }

        function syncInputFiles() {
            if (typeof DataTransfer !== 'function') {
                return;
            }
            var dt = new DataTransfer();
            items.forEach(function (entry) {
                dt.items.add(entry.file);
            });
            fileInput.files = dt.files;
        }

        function render() {
            var count = items.length;
            var isFull = count >= MAX_PHOTOS;

            if (countEl) {
                countEl.textContent = '\u00B7 ' + count + '/' + MAX_PHOTOS;
            }

            if (fileNameEl) {
                if (isFull) {
                    fileNameEl.textContent = MAX_PHOTOS + '/' + MAX_PHOTOS + ' photos attached';
                } else if (count === 1) {
                    fileNameEl.textContent = 'Add another photo (1 remaining)';
                } else {
                    fileNameEl.textContent = 'Add photos (JPG, PNG, WebP)';
                }
                fileNameEl.classList.toggle('is-selected', count > 0);
            }

            if (dropLabel instanceof HTMLElement) {
                dropLabel.classList.toggle('is-disabled', isFull);
                dropLabel.setAttribute('aria-disabled', isFull ? 'true' : 'false');
            }

            // Keep input enabled (never disabled=true) so FormData(form) always submits images[]
            fileInput.tabIndex = isFull ? -1 : 0;

            if (!(listEl instanceof HTMLElement)) {
                return;
            }

            listEl.innerHTML = '';
            listEl.hidden = count === 0;

            items.forEach(function (entry, index) {
                var itemEl = document.createElement('div');
                itemEl.className = 'cf-photo-item';

                if (entry.file.type && entry.file.type.indexOf('image/') === 0) {
                    if (!entry.url) {
                        entry.url = URL.createObjectURL(entry.file);
                    }
                    var thumb = document.createElement('img');
                    thumb.src = entry.url;
                    thumb.alt = entry.file.name || 'Selected photo';
                    thumb.className = 'cf-photo-thumb';
                    itemEl.appendChild(thumb);
                } else {
                    var fallback = document.createElement('span');
                    fallback.className = 'cf-photo-thumb cf-photo-thumb-fallback';
                    fallback.setAttribute('aria-hidden', 'true');
                    fallback.innerHTML = '<i class="fa-regular fa-file-image"></i>';
                    itemEl.appendChild(fallback);
                }

                var meta = document.createElement('div');
                meta.className = 'cf-photo-meta';

                var nameEl = document.createElement('span');
                nameEl.className = 'cf-photo-name';
                nameEl.textContent = entry.file.name || 'Photo ' + (index + 1);
                nameEl.title = nameEl.textContent;

                var sizeEl = document.createElement('span');
                sizeEl.className = 'cf-photo-size';
                sizeEl.textContent = formatBytes(entry.file.size);

                meta.appendChild(nameEl);
                meta.appendChild(sizeEl);
                itemEl.appendChild(meta);

                var removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'cf-photo-remove';
                removeBtn.setAttribute('aria-label', 'Remove ' + nameEl.textContent);
                removeBtn.innerHTML = '<i class="fa-solid fa-xmark" aria-hidden="true"></i>';
                removeBtn.addEventListener('click', function () {
                    var removed = items.splice(index, 1)[0];
                    if (removed && removed.url) {
                        URL.revokeObjectURL(removed.url);
                    }
                    syncInputFiles();
                    if (typeof onClearError === 'function') {
                        onClearError();
                    }
                    render();
                });

                itemEl.appendChild(removeBtn);
                listEl.appendChild(itemEl);
            });
        }

        function preventWhenFull(event) {
            if (items.length >= MAX_PHOTOS) {
                event.preventDefault();
                if (typeof onError === 'function') {
                    onError('Maximum ' + MAX_PHOTOS + ' photos allowed.');
                }
            }
        }

        if (dropLabel instanceof HTMLElement) {
            dropLabel.addEventListener('click', preventWhenFull);
        }
        fileInput.addEventListener('click', preventWhenFull);

        fileInput.addEventListener('change', function () {
            var incoming = fileInput.files ? Array.prototype.slice.call(fileInput.files) : [];
            if (!incoming.length) {
                syncInputFiles();
                render();
                return;
            }

            var remaining = MAX_PHOTOS - items.length;
            var exceeded = incoming.length > remaining;
            var accepted = remaining > 0 ? incoming.slice(0, remaining) : [];

            accepted.forEach(function (file) {
                items.push({ file: file, url: null });
            });

            syncInputFiles();
            render();

            if (exceeded) {
                if (typeof onError === 'function') {
                    onError('Maximum ' + MAX_PHOTOS + ' photos allowed.');
                }
            } else if (typeof onClearError === 'function') {
                onClearError();
            }
        });

        window.addEventListener('beforeunload', revokeAllUrls);
        render();

        return {
            render: render,
            revokeUrls: revokeAllUrls,
            getCount: function () {
                return items.length;
            }
        };
    }

    // Standalone /user/submit_request.php page multi-photo picker (if present)
    var pagePhotoInput = document.getElementById('pageSubmitImages');
    if (pagePhotoInput instanceof HTMLInputElement) {
        var pageErrorBox = document.getElementById('pageSubmitPhotoError');
        var pageErrorText = document.getElementById('pageSubmitPhotoErrorText');

        createPhotoPicker({
            fileInput: pagePhotoInput,
            dropLabel: document.getElementById('pageSubmitFileDrop'),
            fileNameEl: document.getElementById('pageSubmitFileName'),
            countEl: document.getElementById('pageSubmitPhotoCount'),
            listEl: document.getElementById('pageSubmitPhotoList'),
            onError: function (message) {
                if (pageErrorBox && pageErrorText) {
                    pageErrorText.textContent = message;
                    pageErrorBox.hidden = false;
                }
            },
            onClearError: function () {
                if (pageErrorBox && pageErrorText) {
                    pageErrorText.textContent = '';
                    pageErrorBox.hidden = true;
                }
            }
        });
    }

    // Native top-layer #submitRequestModal dialog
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
    var submitButton = dialog.querySelector('[data-submit-request-btn]');
    var submitLabel = dialog.querySelector('.cf-submit-btn-label');
    var submitLoading = dialog.querySelector('.cf-submit-btn-loading');
    var csrfInput = form ? form.querySelector('input[name="csrf_token"]') : null;

    var isSubmitting = false;
    var pointerDownOnBackdrop = false;
    var lastTrigger = null;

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

    var modalPhotoPicker = createPhotoPicker({
        fileInput: fileInput,
        dropLabel: document.getElementById('submitModalFileDrop'),
        fileNameEl: document.getElementById('submitModalFileName'),
        countEl: document.getElementById('submitModalPhotoCount'),
        listEl: document.getElementById('submitModalPhotoList'),
        onError: showError,
        onClearError: hideError
    });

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

        if (modalPhotoPicker) {
            modalPhotoPicker.render();
        }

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
        if (modalPhotoPicker) {
            modalPhotoPicker.revokeUrls();
        }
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

            if (modalPhotoPicker && modalPhotoPicker.getCount() > MAX_PHOTOS) {
                showError('Maximum ' + MAX_PHOTOS + ' photos allowed.');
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
