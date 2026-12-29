/* Load print helpers on the first print. The printer setup page sets ARK_PRINT_HELPERS_LOAD_NOW. */
(function () {
    var pending = null;

    function load(src) {
        return new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            script.src = src;
            script.onload = function () { resolve(); };
            script.onerror = function () { reject(new Error('Print helpers failed to load.')); };
            document.head.appendChild(script);
        });
    }

    window.arkLoadPrintHelpers = function () {
        if (window.__ARK_PRINT_HELPERS_LOADED) {
            return Promise.resolve();
        }
        if (pending) {
            return pending;
        }
        pending = load(window.ARK_QZ_KEY_TAG_SCRIPT_URL).then(function () {
            return load(window.ARK_PRINT_HELPERS_SCRIPT_URL);
        }).then(function () {
            window.__ARK_PRINT_HELPERS_LOADED = true;
        }).catch(function (error) {
            pending = null;
            throw error;
        });
        return pending;
    };

    [
        'arkPrintDocument',
        'arkPrintKeyTagsBatch',
        'arkPrintPartsLabelsBatch',
        'arkPrintLocationDiagnosticTestLabel',
        'arkReprintFromHistory',
        'arkReprintFailed',
        'arkCancelPrintQueue',
    ].forEach(function (name) {
        window[name] = function () {
            var args = arguments;
            return window.arkLoadPrintHelpers().then(function () {
                return window[name].apply(window, args);
            });
        };
    });

    if (window.ARK_PRINT_HELPERS_LOAD_NOW) {
        window.arkLoadPrintHelpers();
    }
})();
