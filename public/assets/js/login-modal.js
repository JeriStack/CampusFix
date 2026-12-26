(function () {
    'use strict';

    const dialog = document.getElementById('loginModal');
    if (!(dialog instanceof HTMLDialogElement) || typeof dialog.showModal !== 'function') {
        return;
    }

    const form = document.getElementById('loginModalForm');
    const errorBox = document.getElementById('loginModalError');
    const errorText = document.getElementById('loginModalErrorText');
    const emailInput = document.getElementById('loginModalEmail');
    const passwordInput = document.getElementById('loginModalPassword');
    const passwordToggle = dialog.querySelector('[data-toggle-password]');
    const submitButton = dialog.querySelector('[data-login-submit]');
    const submitLabel = dialog.querySelector('.cf-login-submit-label');
    const submitLoading = dialog.querySelector('.cf-login-submit-loading');
    const csrfInput = form ? form.querySelector('input[name="csrf_token"]') : null;

    let isSubmitting = false;
    let pointerDownOnBackdrop = false;
    let lastTrigger = null;

    function showError(message) {
        if (!errorBox || !errorText) {
            return;
        }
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

    function openModal(trigger, preserveError) {
        const registerDialog = document.getElementById('registerModal');
        if (registerDialog instanceof HTMLDialogElement && registerDialog.open) {
            registerDialog.close();
        }
        if (trigger instanceof HTMLElement) {
            lastTrigger = trigger;
        }
        if (!preserveError) {
            hideError();
        }
        setLoading(false);

        if (!dialog.open) {
            dialog.showModal();
        }

        if (emailInput instanceof HTMLInputElement) {
            window.requestAnimationFrame(function () {
                emailInput.focus();
            });
        }
    }

    function closeModal() {
        if (dialog.open) {
            dialog.close();
        }
    }

    // Intercept trigger clicks (progressive enhancement for <a href="auth/login.php" data-open-login-modal>)
    document.addEventListener('click', function (event) {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const openTrigger = target.closest('[data-open-login-modal]');
        if (openTrigger instanceof HTMLElement) {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
                return;
            }
            event.preventDefault();
            openModal(openTrigger);
            return;
        }

        const closeTrigger = target.closest('[data-close-login-modal]');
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

    // Clean up sensitive state when dialog closes
    dialog.addEventListener('close', function () {
        pointerDownOnBackdrop = false;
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

    // AJAX form submission with inline error display and CSRF token refresh
    if (form instanceof HTMLFormElement) {
        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (isSubmitting) {
                return;
            }

            const emailVal = emailInput instanceof HTMLInputElement ? emailInput.value.trim() : '';
            const passwordVal = passwordInput instanceof HTMLInputElement ? passwordInput.value : '';

            if (!emailVal || !passwordVal) {
                showError('Please enter both email and password.');
                if (!emailVal && emailInput instanceof HTMLInputElement) {
                    emailInput.focus();
                } else if (passwordInput instanceof HTMLInputElement) {
                    passwordInput.focus();
                }
                return;
            }

            hideError();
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

                if (response.ok && data && data.ok === true && typeof data.redirect === 'string') {
                    window.location.assign(data.redirect);
                    return;
                }

                setLoading(false);
                const message = (data && typeof data.error === 'string' && data.error.trim() !== '')
                    ? data.error
                    : 'Unable to sign in right now. Please try again.';
                showError(message);

                if (passwordInput instanceof HTMLInputElement) {
                    passwordInput.focus();
                    passwordInput.select();
                }
            } catch (_error) {
                setLoading(false);
                showError('Network error. Please check your connection and try again.');
            }
        });
    }

    // Auto-open modal when ?login=1 is present or page marks data-auto-open="true" (e.g. /auth/login.php)
    const params = new URLSearchParams(window.location.search);
    if (params.get('login') === '1' || dialog.dataset.autoOpen === 'true') {
        openModal(null, true);
    }
})();
