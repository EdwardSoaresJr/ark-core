const STORAGE_KEY = 'ark-customer-theme';
const COOKIE_NAME = 'ark_display_theme';

function themeHelpers() {
    return window.__arkCustomerTheme || null;
}

function siteDefaultAppearance() {
    const helpers = themeHelpers();
    const fromHelpers = helpers?.normalizeTheme?.(helpers.siteDefault);
    if (fromHelpers === 'light' || fromHelpers === 'dark' || fromHelpers === 'system') {
        return fromHelpers;
    }

    const attr = document.documentElement.getAttribute('data-default-appearance');

    return attr === 'light' || attr === 'dark' || attr === 'system' ? attr : 'system';
}

function visitorChoiceAllowed() {
    const helpers = themeHelpers();
    if (typeof helpers?.allowVisitorChoice === 'boolean') {
        return helpers.allowVisitorChoice;
    }

    return document.documentElement.getAttribute('data-appearance-toggle') !== '0';
}

function readCookieTheme() {
    const helpers = themeHelpers();

    if (! helpers) {
        return null;
    }

    return helpers.normalizeTheme(helpers.readCookie(COOKIE_NAME));
}

function readStoredTheme() {
    if (! visitorChoiceAllowed()) {
        return null;
    }

    const fromCookie = readCookieTheme();

    if (fromCookie === 'light' || fromCookie === 'dark') {
        return fromCookie;
    }

    try {
        const stored = localStorage.getItem(STORAGE_KEY);

        return stored === 'light' || stored === 'dark' ? stored : null;
    } catch {
        return null;
    }
}

function resolvePreference() {
    const stored = readStoredTheme();

    if (stored === 'light' || stored === 'dark') {
        return stored;
    }

    return siteDefaultAppearance();
}

function persistTheme(theme) {
    const helpers = themeHelpers();

    try {
        localStorage.setItem(STORAGE_KEY, theme);
    } catch {
        // Ignore storage failures - still apply for this page view.
    }

    if (helpers?.writeCookie) {
        helpers.writeCookie(COOKIE_NAME, theme);
    }
}

function systemPrefersDark() {
    return window.matchMedia('(prefers-color-scheme: dark)').matches;
}

function effectiveThemeIsDark() {
    const preference = resolvePreference();

    if (preference === 'dark') {
        return true;
    }

    if (preference === 'light') {
        return false;
    }

    return systemPrefersDark();
}

function applyPublicSurfaceTheme() {
    const root = document.documentElement;
    const dark = effectiveThemeIsDark();
    const preference = resolvePreference();
    const stored = readStoredTheme();

    root.classList.toggle('dark', dark);
    root.dataset.customerTheme = preference === 'light' || preference === 'dark' ? preference : 'system';
    root.dataset.defaultAppearance = siteDefaultAppearance();
    root.style.colorScheme = dark ? 'dark' : 'light';

    document.querySelectorAll('[data-public-surface-theme-toggle]').forEach((toggle) => {
        toggle.setAttribute('aria-pressed', dark ? 'true' : 'false');
        toggle.setAttribute(
            'aria-label',
            dark ? 'Switch to light mode' : 'Switch to dark mode',
        );

        const followingDevice = stored === null && preference === 'system';
        toggle.setAttribute(
            'title',
            followingDevice
                ? (dark ? 'Dark mode (device). Click for light.' : 'Light mode (device). Click for dark.')
                : (dark ? 'Switch to light mode' : 'Switch to dark mode'),
        );
    });
}

export function initPublicSurfaceTheme() {
    if (! document.body.classList.contains('public-surface')) {
        return;
    }

    applyPublicSurfaceTheme();

    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
        if (readStoredTheme() === null && resolvePreference() === 'system') {
            applyPublicSurfaceTheme();
        }
    });

    document.querySelectorAll('[data-public-surface-theme-toggle]').forEach((toggle) => {
        if (toggle.dataset.arkThemeBound === '1') {
            return;
        }

        toggle.dataset.arkThemeBound = '1';
        toggle.addEventListener('click', () => {
            if (! visitorChoiceAllowed()) {
                return;
            }

            const nextTheme = effectiveThemeIsDark() ? 'light' : 'dark';

            persistTheme(nextTheme);
            applyPublicSurfaceTheme();
        });
    });
}
