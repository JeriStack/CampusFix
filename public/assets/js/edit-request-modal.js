(function () {
    'use strict';

    var dialog = document.getElementById('editRequestModal');
    if (!(dialog instanceof HTMLDialogElement) || typeof dialog.showModal !== 'function') {
        return;
    }

    var MAX_PHOTOS = 2;

    var form = document.getElementById('editRequestModalForm');
    var bodyEl = dialog.querySelector('.cf-submit-body');
    var errorBox = document.getElementById('editRequestModalError');
    var errorText = document.getElementById('editRequestModalErrorText');
    var titleInput = document.getElementById('editModalTitle');
    var locationInput = document.getElementById('editModalLocation');
    var categorySelect = document.getElementById('editModalCategory');
    var descriptionInput = document.getElementById('editModalDescription');
    var photoCountEl = document.getElementById('editModalPhotoCount');
    var existingPhotosEl = document.getElementById('editModalExistingPhotos');
    var fileInput = document.getElementById('editModalImages');
    var fileDropEl = document.getElementById('editModalFileDrop');
    var fileNameEl = document.getElementById('editModalFileName');
    var newPhotosEl = document.getElementById('editModalNewPhotos');
    var submitButton = dialog.querySelector('[data-edit-request-btn]');
    var submitLabel = dialog.querySelector('.cf-submit-btn-label');
    var submitLoading = dialog.querySelector('.cf-submit-btn-loading');
    var csrfInput = form ? form.querySelector('input[name="csrf_token"]') : null;

    var isSubmitting = false;
    var pointerDownOnBackdrop = false;
    var lastTrigger = null;

    /** @type {Array<{file: File, url: string | null}>} */
    var stagedNewFiles = [];

    function formatBytes(bytes) {
        if (!bytes || bytes <= 0) {
            return '1 KB';
        }
        if (bytes >= 1048576) {
            return (bytes / 1048576).toFixed(2) + ' MB';
        }
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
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

    function getKeptExistingCount() {
        if (!(existingPhotosEl instanceof HTMLElement)) {
            return 0;
        }
        var items = existingPhotosEl.querySelectorAll('[data-existing-photo]');
        var kept = 0;
        items.forEach(function (item) {
            var checkbox = item.querySelector('[data-remove-checkbox]');
            if (!(checkbox instanceof HTMLInputElement) || !checkbox.checked) {
                kept += 1;
            }
        });
        return kept;
    }

    function getTotalPhotoCount() {
        return getKeptExistingCount() + stagedNewFiles.length;
    }

    function getRemainingNewSlots() {
        return Math.max(0, MAX_PHOTOS - getTotalPhotoCount());
    }

    function revokeStagedUrls() {
        stagedNewFiles.forEach(function (entry) {
            if (entry.url) {
                URL.revokeObjectURL(entry.url);
                entry.url = null;
            }
        });
    }

    function syncInputFiles() {
        if (!(fileInput instanceof HTMLInputElement) || typeof DataTransfer !== 'function') {
            return;
        }
        var dt = new DataTransfer();
        stagedNewFiles.forEach(function (entry) {
            dt.items.add(entry.file);
        });
        fileInput.files = dt.files;
    }

    function renderPhotosUi() {
        var total = getTotalPhotoCount();
        var remaining = Math.max(0, MAX_PHOTOS - total);
        var isFull = remaining === 0;

        if (photoCountEl) {
            photoCountEl.textContent = '\u00B7 ' + total + '/' + MAX_PHOTOS;
        }

        if (fileNameEl) {
            if (isFull) {
                fileNameEl.textContent = MAX_PHOTOS + '/' + MAX_PHOTOS + ' photos attached';
            } else if (remaining === 1) {
                fileNameEl.textContent = 'Add another photo (1 remaining)';
            } else {
                fileNameEl.textContent = 'Add photos (JPG, PNG, WebP)';
            }
            fileNameEl.classList.toggle('is-selected', stagedNewFiles.length > 0);
        }

        if (fileDropEl instanceof HTMLElement) {
            fileDropEl.classList.toggle('is-disabled', isFull);
            fileDropEl.setAttribute('aria-disabled', isFull ? 'true' : 'false');
        }

        // Keep input enabled (never disabled=true) so FormData(form) always includes staged images[]
        if (fileInput instanceof HTMLInputElement) {
            fileInput.tabIndex = isFull ? -1 : 0;
        }

        if (!(newPhotosEl instanceof HTMLElement)) {
            return;
        }

        newPhotosEl.innerHTML = '';
        newPhotosEl.hidden = stagedNewFiles.length === 0;

        stagedNewFiles.forEach(function (entry, index) {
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
                var removed = stagedNewFiles.splice(index, 1)[0];
                if (removed && removed.url) {
                    URL.revokeObjectURL(removed.url);
                }
                syncInputFiles();
                hideError();
                renderPhotosUi();
            });

            itemEl.appendChild(removeBtn);
            newPhotosEl.appendChild(itemEl);
        });
    }

    // Existing attachment Remove / Undo toggles
    if (existingPhotosEl instanceof HTMLElement) {
        existingPhotosEl.addEventListener('click', function (event) {
            var target = event.target;
            if (!(target instanceof Element)) {
                return;
            }
            var toggleBtn = target.closest('[data-toggle-remove-photo]');
            if (!(toggleBtn instanceof HTMLButtonElement)) {
                return;
            }
            var item = toggleBtn.closest('[data-existing-photo]');
            if (!(item instanceof HTMLElement)) {
                return;
            }
            var checkbox = item.querySelector('[data-remove-checkbox]');
            if (!(checkbox instanceof HTMLInputElement)) {
                return;
            }

            var willRestore = checkbox.checked;
            if (willRestore && getTotalPhotoCount() >= MAX_PHOTOS) {
                showError('Remove a selected photo before restoring this attachment (maximum ' + MAX_PHOTOS + ' photos total).');
                return;
            }

            checkbox.checked = !willRestore;
            var isRemoved = checkbox.checked;
            item.classList.toggle('is-removed', isRemoved);
            toggleBtn.textContent = isRemoved ? 'Undo' : 'Remove';
            toggleBtn.setAttribute('aria-pressed', isRemoved ? 'true' : 'false');

            var nameSpan = item.querySelector('.cf-photo-name');
            var photoLabel = nameSpan ? (nameSpan.textContent || 'photo') : 'photo';
            toggleBtn.setAttribute('aria-label', (isRemoved ? 'Undo remove ' : 'Remove ') + photoLabel);

            var statusEl = item.querySelector('[data-existing-status]');
            if (statusEl instanceof HTMLElement) {
                var originalSize = statusEl.getAttribute('data-original-size') || '';
                statusEl.textContent = isRemoved ? 'Will remove' : originalSize;
            }

            hideError();
            renderPhotosUi();
        });
    }

    // New photo upload picker (DataTransfer accumulation up to remaining slots)
    function preventPickerWhenFull(event) {
        if (getRemainingNewSlots() <= 0) {
            event.preventDefault();
            showError('Maximum ' + MAX_PHOTOS + ' photos allowed. Remove a photo to add another.');
        }
    }

    if (fileDropEl instanceof HTMLElement) {
        fileDropEl.addEventListener('click', preventPickerWhenFull);
    }

    if (fileInput instanceof HTMLInputElement) {
        fileInput.addEventListener('click', preventPickerWhenFull);

        fileInput.addEventListener('change', function () {
            var incoming = fileInput.files ? Array.prototype.slice.call(fileInput.files) : [];
            if (!incoming.length) {
                syncInputFiles();
                renderPhotosUi();
                return;
            }

            var remaining = getRemainingNewSlots();
            var exceeded = incoming.length > remaining;
            var accepted = remaining > 0 ? incoming.slice(0, remaining) : [];

            accepted.forEach(function (file) {
                stagedNewFiles.push({ file: file, url: null });
            });

            syncInputFiles();
            renderPhotosUi();

            if (exceeded) {
                showError('Maximum ' + MAX_PHOTOS + ' photos allowed per request.');
            } else {
                hideError();
            }
        });
    }

    function openModal(trigger) {
        if (trigger instanceof HTMLElement) {
            lastTrigger = trigger;
        }
        hideError();
        setLoading(false);
        renderPhotosUi();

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

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        var openTrigger = target.closest('[data-open-edit-modal]');
        if (openTrigger instanceof HTMLElement) {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
                return;
            }
            event.preventDefault();
            openModal(openTrigger);
            return;
        }

        var closeTrigger = target.closest('[data-close-edit-modal]');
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
        revokeStagedUrls();
        if (lastTrigger instanceof HTMLElement && document.contains(lastTrigger)) {
            lastTrigger.focus();
        }
        lastTrigger = null;
    });

    window.addEventListener('beforeunload', revokeStagedUrls);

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

            if (getTotalPhotoCount() > MAX_PHOTOS) {
                showError('Maximum ' + MAX_PHOTOS + ' photos allowed per request.');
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

                if (response.ok && data && data.ok === true) {
                    if (typeof data.redirect === 'string' && data.redirect !== '') {
                        window.location.assign(data.redirect);
                    } else {
                        window.location.reload();
                    }
                    return;
                }

                setLoading(false);
                var message = (data && typeof data.error === 'string' && data.error.trim() !== '')
                    ? data.error
                    : 'Unable to update your request right now. Please try again.';
                showError(message);
            } catch (_error) {
                setLoading(false);
                showError('Network error. Please check your connection and try again.');
            }
        });
    }

    renderPhotosUi();
})();
