<script>
(function () {
    var storageKey = 'ark-customer-theme';
    var cookieName = 'ark_display_theme';
    var cookieDomain = @json(config('ark-ecosystem.cookie_domain'));
    var root = document.documentElement;

    function normalizeTheme(value) {
        return value === 'light' || value === 'dark' || value === 'system' ? value : null;
    }

    var siteDefault = normalizeTheme(root.getAttribute('data-default-appearance')) || 'system';
    var allowVisitorChoice = root.getAttribute('data-appearance-toggle') !== '0';

    function cookieValues(name) {
        var pattern = new RegExp('(?:^|; )' + name.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1') + '=([^;]*)', 'g');
        var values = [];
        var match;

        while ((match = pattern.exec(document.cookie)) !== null) {
            values.push(decodeURIComponent(match[1]));
        }

        return values;
    }

    function readCookie(name) {
        var values = cookieValues(name);
        var explicit = [];
        var fallback = null;

        for (var i = 0; i < values.length; i++) {
            if (values[i] === 'light' || values[i] === 'dark') {
                explicit.push(values[i]);
            } else {
                fallback = values[i];
            }
        }

        if (explicit.length === 0) {
            return fallback;
        }

        var distinct = explicit.filter(function (value, index) {
            return explicit.indexOf(value) === index;
        });

        // One explicit choice, even if a leftover "system" cookie is also present.
        if (distinct.length === 1) {
            return distinct[0];
        }

        // Host and parent-domain cookies disagree. The visitor toggle writes localStorage
        // on every click; that value wins so a stale Domain cookie cannot freeze the theme.
        try {
            var stored = localStorage.getItem(storageKey);

            if (stored === 'light' || stored === 'dark') {
                return stored;
            }
        } catch (error) {
            // ignore
        }

        return explicit[explicit.length - 1];
    }

    function expireCookie(name, domain) {
        var parts = [name + '=', 'path=/', 'max-age=0', 'SameSite=Lax'];

        if (domain) {
            parts.push('domain=' + domain);
        }

        if (window.location.protocol === 'https:') {
            parts.push('Secure');
        }

        document.cookie = parts.join('; ');
    }

    function writeCookie(name, value) {
        var domains = [];
        var host = window.location.hostname || '';

        if (cookieDomain) {
            domains.push(cookieDomain);
        }

        if (host.indexOf('.') !== -1) {
            domains.push('.' + host);
            domains.push(host);
        }

        expireCookie(name, '');

        for (var i = 0; i < domains.length; i++) {
            expireCookie(name, domains[i]);
        }

        var parts = [
            name + '=' + encodeURIComponent(value),
            'path=/',
            'max-age=' + String(60 * 60 * 24 * 365),
            'SameSite=Lax',
        ];

        if (cookieDomain) {
            parts.push('domain=' + cookieDomain);
        }

        if (window.location.protocol === 'https:') {
            parts.push('Secure');
        }

        document.cookie = parts.join('; ');
    }

    function resolveDark(preference) {
        var systemDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        if (preference === 'dark') {
            return true;
        }
        if (preference === 'light') {
            return false;
        }
        return systemDark;
    }

    var fromCookie = normalizeTheme(readCookie(cookieName));
    var fromStorage = null;

    try {
        fromStorage = normalizeTheme(localStorage.getItem(storageKey));
    } catch (error) {
        fromStorage = null;
    }

    var explicitCookie = fromCookie === 'light' || fromCookie === 'dark' ? fromCookie : null;
    var explicitStorage = fromStorage === 'light' || fromStorage === 'dark' ? fromStorage : null;
    var visitorChoice = allowVisitorChoice ? (explicitCookie || explicitStorage) : null;
    var preference = visitorChoice || siteDefault;
    var dark = resolveDark(preference);

    root.classList.toggle('dark', dark);
    root.dataset.customerTheme = preference === 'light' || preference === 'dark' ? preference : 'system';
    root.dataset.defaultAppearance = siteDefault;
    root.style.colorScheme = dark ? 'dark' : 'light';

    // Keep localStorage and shared cookie aligned across website + portal hosts.
    if (visitorChoice === 'light' || visitorChoice === 'dark') {
        try {
            localStorage.setItem(storageKey, visitorChoice);
        } catch (error) {
            // ignore
        }

        if (fromCookie !== visitorChoice) {
            writeCookie(cookieName, visitorChoice);
        }
    }

    window.__arkCustomerTheme = {
        storageKey: storageKey,
        cookieName: cookieName,
        cookieDomain: cookieDomain,
        readCookie: readCookie,
        writeCookie: writeCookie,
        normalizeTheme: normalizeTheme,
        siteDefault: siteDefault,
        allowVisitorChoice: allowVisitorChoice,
    };
})();
</script>
