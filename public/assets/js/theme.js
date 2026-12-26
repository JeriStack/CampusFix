(function () {
    'use strict';

    var STORAGE_KEY = 'color-scheme';
    var MEDIA_QUERY = '(prefers-color-scheme: dark)';
    var colorSchemeQuery = window.matchMedia ? window.matchMedia(MEDIA_QUERY) : null;

    function getStoredPreference() {
        try {
            var value = localStorage.getItem(STORAGE_KEY);
            return value === 'light' || value === 'dark' ? value : null;
        } catch (e) {
            return null;
        }
    }

    function setStoredPreference(value) {
        try {
            if (value === 'light' || value === 'dark') {
                localStorage.setItem(STORAGE_KEY, value);
            } else {
                localStorage.removeItem(STORAGE_KEY);
            }
        } catch (e) {
            // Ignore storage errors in restricted browsing modes
        }
    }

    function getOsTheme() {
        return colorSchemeQuery && colorSchemeQuery.matches ? 'dark' : 'light';
    }

    function resolveTheme(preference) {
        return preference === 'light' || preference === 'dark' ? preference : getOsTheme();
    }

    function updateMetaColorScheme(preference) {
        var meta = document.querySelector('meta[name="color-scheme"]');
        if (meta) {
            meta.setAttribute('content', preference || 'light dark');
        }
    }

    function syncToggleButtons(resolvedTheme) {
        var isDark = resolvedTheme === 'dark';
        var nextLabel = isDark ? 'Light' : 'Dark';
        var ariaLabel = isDark ? 'Switch to light mode' : 'Switch to dark mode';
        var buttons = document.querySelectorAll('[data-theme-toggle]');

        buttons.forEach(function (button) {
            button.setAttribute('aria-pressed', isDark ? 'true' : 'false');
            button.setAttribute('aria-label', ariaLabel);
            button.setAttribute('title', ariaLabel);

            var labelEl = button.querySelector('[data-theme-label]');
            if (labelEl) {
                labelEl.textContent = nextLabel;
            }
        });
    }

    function applyTheme(preference) {
        var validPreference = preference === 'light' || preference === 'dark' ? preference : null;
        var resolved = resolveTheme(validPreference);
        var root = document.documentElement;

        root.dataset.theme = resolved;
        root.setAttribute('data-bs-theme', resolved);
        updateMetaColorScheme(validPreference);
        syncToggleButtons(resolved);

        try {
            document.dispatchEvent(new CustomEvent('campusfix:themechange', {
                detail: {
                    theme: resolved,
                    preference: validPreference
                }
            }));
        } catch (e) {
            // Ignore CustomEvent issues in legacy environments
        }

        return resolved;
    }

    function toggleTheme() {
        var current = document.documentElement.dataset.theme;
        if (current !== 'light' && current !== 'dark') {
            current = resolveTheme(getStoredPreference());
        }

        var target = current === 'dark' ? 'light' : 'dark';
        var osTheme = getOsTheme();

        if (target === osTheme) {
            setStoredPreference(null);
            applyTheme(null);
        } else {
            setStoredPreference(target);
            applyTheme(target);
        }
    }

    function initThemeControls() {
        applyTheme(getStoredPreference());

        var buttons = document.querySelectorAll('[data-theme-toggle]');
        buttons.forEach(function (button) {
            if (button.dataset.themeBound === 'true') {
                return;
            }
            button.dataset.themeBound = 'true';
            button.addEventListener('click', toggleTheme);
        });
    }

    // Cross-tab synchronization
    window.addEventListener('storage', function (event) {
        if (event.key === STORAGE_KEY || event.key === null) {
            applyTheme(getStoredPreference());
        }
    });

    // OS preference synchronization when following system
    if (colorSchemeQuery) {
        var handleMediaChange = function () {
            if (getStoredPreference() === null) {
                applyTheme(null);
            }
        };

        if (typeof colorSchemeQuery.addEventListener === 'function') {
            colorSchemeQuery.addEventListener('change', handleMediaChange);
        } else if (typeof colorSchemeQuery.addListener === 'function') {
            colorSchemeQuery.addListener(handleMediaChange);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initThemeControls);
    } else {
        initThemeControls();
    }
})();
