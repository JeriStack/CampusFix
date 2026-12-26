(function () {
    'use strict';

    const dialog = document.getElementById('registerModal');
    if (!(dialog instanceof HTMLDialogElement) || typeof dialog.showModal !== 'function') {
        return;
    }

    const form = document.getElementById('registerModalForm');
    const errorBox = document.getElementById('registerModalError');
    const errorText = document.getElementById('registerModalErrorText');
    const successBox = document.getElementById('registerModalSuccess');
    const successText = document.getElementById('registerModalSuccessText');
    const nameInput = document.getElementById('registerModalFullName');
    const emailInput = document.getElementById('registerModalEmail');
    const passwordInput = document.getElementById('registerModalPassword');
    const roleSelect = document.getElementById('registerModalRole');
    const passwordToggle = dialog.querySelector('[data-toggle-register-password]');
    const submitButton = dialog.querySelector('[data-register-submit]');
    const submitLabel = dialog.querySelector('.cf-login-submit-label');
    const submitLoading = dialog.querySelector('.cf-login-submit-loading');
    const csrfInput = form ? form.querySelector('input[name="csrf_token"]') : null;

    const supportsUserInvalid = typeof CSS !== 'undefined' && typeof CSS.supports === 'function'
        && CSS.supports('selector(:user-invalid)');
    const dirtyFields = new WeakMap();

    let isSubmitting = false;
    let lastTrigger = null;

    function showError(message) {
        if (!errorBox || !errorText) {
            return;
        }
        hideSuccess();
        errorText.textContent = message;
        errorBox.hidden = false;
    }

    function hideError() {
        if (!errorBox || !errorText) {
            return;
        }
        errorText.textContent = '';
        errorBox.hidden = true;
    }

    function showSuccess(message) {
        if (!successBox || !successText) {
            return;
        }
        hideError();
        successText.textContent = message;
        successBox.hidden = false;
    }

    function hideSuccess() {
        if (!successBox || !successText) {
            return;
        }
        successText.textContent = '';
        successBox.hidden = true;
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

    function resetPasswordVisibility() {
        if (!(passwordInput instanceof HTMLInputElement) || !(passwordToggle instanceof HTMLButtonElement)) {
            return;
        }
        passwordInput.type = 'password';
        passwordToggle.setAttribute('aria-pressed', 'false');
        passwordToggle.setAttribute('aria-label', 'Show password');
        const icon = passwordToggle.querySelector('i');
        if (icon) {
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    }

    function linkError(field, shown) {
        const errorId = field.dataset ? field.dataset.error : '';
        if (!errorId) {
            return;
        }
        const ids = (field.getAttribute('aria-describedby') || '')
            .split(/\s+/)
            .filter(function (id) { return id && id !== errorId; });
        if (shown) {
            ids.push(errorId);
        }
        if (ids.length > 0) {
            field.setAttribute('aria-describedby', ids.join(' '));
        } else {
            field.removeAttribute('aria-describedby');
        }
    }

    function syncFieldValidation(field, forceCheck) {
        if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement)) {
            return true;
        }

        if (field === nameInput && field instanceof HTMLInputElement) {
            const trimmedLen = field.value.trim().length;
            if (field.value.length > 0 && trimmedLen < 2) {
                field.setCustomValidity('Enter a full name (at least 2 characters).');
            } else {
                field.setCustomValidity('');
            }
        }

        const isValid = field.validity.valid;
        let showInvalid = false;

        if (forceCheck) {
            showInvalid = !isValid;
            field.classList.toggle('cf-user-invalid', showInvalid);
        } else if (supportsUserInvalid) {
            showInvalid = field.matches(':user-invalid');
            field.classList.toggle('cf-user-invalid', showInvalid);
        } else {
            const state = dirtyFields.get(field);
            showInvalid = Boolean(state && state.blurred && state.interacted && !isValid);
            field.classList.toggle('cf-user-invalid', showInvalid);
        }

        field.setAttribute('aria-invalid', showInvalid ? 'true' : 'false');
        linkError(field, showInvalid);
        return isValid;
    }

    function clearFieldValidation() {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        form.querySelectorAll('input, select').forEach(function (field) {
            if (field instanceof HTMLInputElement || field instanceof HTMLSelectElement) {
                dirtyFields.delete(field);
                field.classList.remove('cf-user-invalid');
                field.setAttribute('aria-invalid', 'false');
                linkError(field, false);
            }
        });
    }

    function openModal(trigger, preserveMessages) {
        const loginDialog = document.getElementById('loginModal');
        if (loginDialog instanceof HTMLDialogElement && loginDialog.open) {
            loginDialog.close();
        }

        if (trigger instanceof HTMLElement) {
            lastTrigger = trigger;
        }

        if (!preserveMessages) {
            hideError();
            hideSuccess();
            clearFieldValidation();
        }
        setLoading(false);

        if (!dialog.open) {
            dialog.showModal();
        }

        if (nameInput instanceof HTMLInputElement) {
            window.requestAnimationFrame(function () {
                nameInput.focus();
            });
        }
    }

    function closeModal() {
        if (dialog.open) {
            dialog.close();
        }
    }

    // Intercept trigger clicks (progressive enhancement for <a href="../auth/register.php" data-open-register-modal>)
    document.addEventListener('click', function (event) {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const openTrigger = target.closest('[data-open-register-modal]');
        if (openTrigger instanceof HTMLElement) {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
                return;
            }
            event.preventDefault();
            openModal(openTrigger, false);
            return;
        }

        const closeTrigger = target.closest('[data-close-register-modal]');
        if (closeTrigger && dialog.contains(closeTrigger)) {
            event.preventDefault();
            closeModal();
        }
    });

    // Pointer-position light-dismiss fallback for browsers without native closedby="any"
    if (!('closedBy' in HTMLDialogElement.prototype)) {
        const isOutsideDialog = function (e) {
            const rect = dialog.getBoundingClientRect();
            return e.clientX < rect.left || e.clientX > rect.right || e.clientY < rect.top || e.clientY > rect.bottom;
        };
        let pressedOutside = false;
        dialog.addEventListener('pointerdown', function (event) {
            pressedOutside = isOutsideDialog(event);
        });
        dialog.addEventListener('pointerup', function (event) {
            if (pressedOutside && isOutsideDialog(event)) {
                closeModal();
            }
            pressedOutside = false;
        });
    }

    // Clear sensitive inputs, returnValue, and restore focus on close
    dialog.addEventListener('close', function () {
        dialog.returnValue = '';
        setLoading(false);
        resetPasswordVisibility();
        if (passwordInput instanceof HTMLInputElement) {
            passwordInput.value = '';
        }
        if (lastTrigger instanceof HTMLElement && document.contains(lastTrigger)) {
            lastTrigger.focus();
        }
        lastTrigger = null;
    });

    // Accessible Show/Hide password toggle
    if (passwordToggle instanceof HTMLButtonElement && passwordInput instanceof HTMLInputElement) {
        passwordToggle.addEventListener('click', function () {
            const isHidden = passwordInput.type === 'password';
            passwordInput.type = isHidden ? 'text' : 'password';
            passwordToggle.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
            passwordToggle.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');

            const icon = passwordToggle.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-eye', !isHidden);
                icon.classList.toggle('fa-eye-slash', isHidden);
            }

            passwordInput.focus();
        });
    }

    // Post-interaction validation feedback
    if (form instanceof HTMLFormElement) {
        form.addEventListener('blur', function (event) {
            const target = event.target;
            if (target instanceof HTMLInputElement || target instanceof HTMLSelectElement) {
                const state = dirtyFields.get(target) || { interacted: false, blurred: false };
                state.blurred = true;
                dirtyFields.set(target, state);
                syncFieldValidation(target, false);
            }
        }, true);

        form.addEventListener('input', function (event) {
            const target = event.target;
            if (target instanceof HTMLInputElement) {
                const state = dirtyFields.get(target) || { interacted: false, blurred: false };
                state.interacted = true;
                dirtyFields.set(target, state);
                if (target.getAttribute('aria-invalid') === 'true' || state.blurred) {
                    syncFieldValidation(target, false);
                }
            }
        });

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (isSubmitting) {
                return;
            }

            const fields = [nameInput, emailInput, passwordInput, roleSelect];
            let firstInvalid = null;

            fields.forEach(function (field) {
                if (!field) {
                    return;
                }
                const valid = syncFieldValidation(field, true);
                if (!valid && !firstInvalid) {
                    firstInvalid = field;
                }
            });

            if (firstInvalid instanceof HTMLElement) {
                showError('Please check the highlighted fields and try again.');
                firstInvalid.focus();
                return;
            }

            hideError();
            hideSuccess();
            setLoading(true);

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                let data = null;
                const contentType = response.headers.get('content-type') || '';
                if (contentType.toLowerCase().includes('application/json')) {
                    data = await response.json();
                }

                if (data && typeof data.csrf_token === 'string' && csrfInput instanceof HTMLInputElement) {
                    csrfInput.value = data.csrf_token;
                }

                if (response.ok && data && data.ok === true) {
                    if (typeof data.redirect === 'string' && data.redirect !== '') {
                        window.location.assign(data.redirect);
                        return;
                    }
                    setLoading(false);
                    form.reset();
                    clearFieldValidation();
                    showSuccess(typeof data.message === 'string' ? data.message : 'User registered successfully.');
                    return;
                }

                setLoading(false);
                const message = (data && typeof data.error === 'string' && data.error.trim() !== '')
                    ? data.error
                    : 'Unable to complete registration right now. Please try again.';
                showError(message);

                if (message.toLowerCase().includes('email') && emailInput instanceof HTMLInputElement) {
                    emailInput.focus();
                    emailInput.select();
                } else if (message.toLowerCase().includes('password') && passwordInput instanceof HTMLInputElement) {
                    passwordInput.focus();
                    passwordInput.select();
                }
            } catch (_error) {
                setLoading(false);
                showError('Network error. Please check your connection and try again.');
            }
        });
    }

    // Auto-open modal when ?register=1 is present or page marks data-auto-open="true" (e.g. /auth/register.php)
    const params = new URLSearchParams(window.location.search);
    if (params.get('register') === '1' || dialog.dataset.autoOpen === 'true') {
        openModal(null, true);
    }
})();
