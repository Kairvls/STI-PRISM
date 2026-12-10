{{--
    Lets the existing inline page scripts run under Turbo Drive, where the body is swapped instead of reloaded:
    - DOMContentLoaded / window load callbacks registered after a Turbo render run once the new page is in place.
    - window/document listeners and intervals added by a page script are dropped when that script runs again
      on the next page (or when the next page doesn't include it), so they don't pile up.
    - Inline scripts that would redeclare a top-level const/let/class are wrapped in a block on re-run.
    - Same-path link clicks (tabs, filters) replace the history entry and keep the scroll position.
    - GET forms (including form.submit()) become Turbo visits; files and print views keep native navigation.
    Loaded first in <head>, before any other script.
--}}
<script>
(function () {
    if (window.__prismTurboCompat) return;
    window.__prismTurboCompat = true;

    var FILE_PATH = /(export|print|pdf|download|\.png|\.svg|xlsx|docx|csv|preview|viewer|audit-pack|qr-image|template|logout)/i;
    var CLASSIC_JS = /^(|text\/javascript|application\/javascript)$/i;
    var PAGE_GUARDS = ['__prismFlashShown'];

    var nativeAdd = EventTarget.prototype.addEventListener;
    var nativeRemove = EventTarget.prototype.removeEventListener;
    var nativeSetInterval = window.setInterval;
    var nativeClearInterval = window.clearInterval;
    var nativeSubmit = HTMLFormElement.prototype.submit;

    var generation = 0;
    var rendering = false;
    var records = [];
    var nextKeys = {};
    var seen = {};
    var keyStack = [];
    var readyQueue = [];
    var readyWrappers = new WeakMap();
    var pendingScroll = null;

    window.__prismTurboStats = function () {
        return { generation: generation, listeners: records.filter(function (r) { return !r.interval; }).length, intervals: records.filter(function (r) { return r.interval; }).length };
    };
    var openGroups = null;

    function groupLabel(toggle) {
        return (toggle.textContent || '').replace(/\s+/g, ' ').trim();
    }

    // Groups the user opened stay open on the next page, unless that would hide the active item (accordions).
    function restoreOpenGroups() {
        if (!openGroups) return;
        var labels = openGroups;
        openGroups = null;
        var active = document.querySelector('#sidebar .menu-item.active, #sidebar .menu-sub-item.active');
        document.querySelectorAll('#sidebar [data-menu-group-toggle][aria-expanded="false"]').forEach(function (toggle) {
            if (labels.indexOf(groupLabel(toggle)) === -1) return;
            toggle.click();
            if (active && active.closest('[hidden]')) toggle.click();
        });
    }

    function turboActive() {
        return !!(window.Turbo && typeof window.Turbo.visit === 'function');
    }

    // Filter/tab navigation from page scripts: live when Turbo is running, a normal load otherwise.
    window.prismVisit = function (href) {
        var url = new URL(String(href), location.href);
        if (!turboActive() || url.origin !== location.origin || FILE_PATH.test(url.pathname)) {
            window.location.href = url.href;
            return;
        }
        window.Turbo.visit(url.href, { action: url.pathname === location.pathname ? 'replace' : 'advance' });
    };

    function hash(text) {
        var h = 5381;
        for (var i = 0; i < text.length; i++) {
            h = ((h << 5) + h + text.charCodeAt(i)) | 0;
        }
        return 'i' + (h >>> 0).toString(36) + '.' + text.length;
    }

    function scriptKey(script) {
        if (script.getAttribute('data-prism-key')) return script.getAttribute('data-prism-key');
        var src = script.getAttribute('src');
        return src ? 's' + src : hash(script.textContent || '');
    }

    // Key of the page script currently running, or null for head / permanent / event-handler code.
    function pageKey() {
        if (keyStack.length) return keyStack[keyStack.length - 1];
        var script = document.currentScript;
        if (!script || !document.body || !document.body.contains(script)) return null;
        if (script.closest('[data-turbo-permanent]')) return null;
        return scriptKey(script);
    }

    function dropRecord(record) {
        if (record.interval) {
            nativeClearInterval.call(window, record.interval);
        } else {
            nativeRemove.call(record.target, record.type, record.listener, record.options);
        }
    }

    // A page script ran again: forget what its previous run registered.
    function purgeOlder(key) {
        records = records.filter(function (record) {
            if (record.key === key && record.gen < generation) {
                dropRecord(record);
                return false;
            }
            return true;
        });
    }

    // After a render settles: drop leftovers of scripts the new page doesn't include.
    // Scripts that are included but registered nothing again (once-guards) keep their old listeners.
    function finalize() {
        records = records.filter(function (record) {
            if (record.gen < generation && !nextKeys[record.key]) {
                dropRecord(record);
                return false;
            }
            return true;
        });
    }

    function runWithKey(key, fn, self, args) {
        if (key) keyStack.push(key);
        try {
            return fn.apply(self, args);
        } finally {
            if (key) keyStack.pop();
        }
    }

    function queueReady(fn) {
        if (rendering) {
            readyQueue.push(fn);
        } else {
            setTimeout(fn, 0);
        }
    }

    // Alpine fires its lifecycle events once per full load; replay them for scripts arriving via Turbo.
    var alpineStarted = false;
    nativeAdd.call(document, 'alpine:initialized', function () { alpineStarted = true; });

    EventTarget.prototype.addEventListener = function (type, listener, options) {
        if (this === document && listener && alpineStarted && (type === 'alpine:init' || type === 'alpine:initialized')) {
            var alpineFn = typeof listener === 'function' ? listener : listener.handleEvent;
            var alpineSelf = typeof listener === 'function' ? document : listener;
            var alpineEvent = new CustomEvent(type);
            if (type === 'alpine:init') {
                // Body scripts run before Alpine's observer walks the new body, so registering now is in time.
                try { alpineFn.call(alpineSelf, alpineEvent); } catch (err) { setTimeout(function () { throw err; }, 0); }
            } else {
                queueReady(function () { alpineFn.call(alpineSelf, alpineEvent); });
            }
            return;
        }
        if ((this === window || this === document) && listener) {
            var key = pageKey();
            var isReady = type === 'DOMContentLoaded' || (type === 'load' && this === window);

            if (isReady) {
                var target = this;
                var wrapped = function (event) {
                    var fn = typeof listener === 'function' ? listener : listener.handleEvent;
                    var self = typeof listener === 'function' ? target : listener;
                    return runWithKey(key, fn, self, [event || new Event(type)]);
                };
                if (generation > 0) {
                    queueReady(wrapped);
                    return;
                }
                readyWrappers.set(listener, wrapped);
                return nativeAdd.call(this, type, wrapped, options);
            }

            if (key) {
                purgeOlder(key);
                records.push({ key: key, gen: generation, target: this, type: type, listener: listener, options: options });
            }
        }
        return nativeAdd.call(this, type, listener, options);
    };

    EventTarget.prototype.removeEventListener = function (type, listener, options) {
        var wrapped = listener && readyWrappers.get(listener);
        return nativeRemove.call(this, type, wrapped || listener, options);
    };

    window.setInterval = function () {
        var id = nativeSetInterval.apply(window, arguments);
        var key = pageKey();
        if (key) {
            purgeOlder(key);
            records.push({ key: key, gen: generation, interval: id });
        }
        return id;
    };

    // Would running this inline script again throw "Identifier has already been declared"?
    function redeclares(text) {
        var re = /(?:^|[\s;{}()])(?:const|let|class)\s+([A-Za-z_$][\w$]*)/g;
        var match;
        while ((match = re.exec(text))) {
            try {
                if ((0, eval)('typeof ' + match[1]) !== 'undefined') return true;
            } catch (e) {
                return true;
            }
        }
        return /(?:^|[\s;{}()])(?:const|let)\s*[{[]/.test(text);
    }

    function markSeen(root) {
        root.querySelectorAll('script:not([src])').forEach(function (script) {
            seen[scriptKey(script)] = true;
        });
    }

    nativeAdd.call(document, 'DOMContentLoaded', function () {
        markSeen(document.body);
    });

    nativeAdd.call(document, 'turbo:before-render', function (event) {
        var newBody = event.detail && event.detail.newBody;
        if (!newBody) return;

        finalize();
        generation++;
        rendering = true;
        nextKeys = {};
        openGroups = Array.prototype.map.call(
            document.querySelectorAll('#sidebar [data-menu-group-toggle][aria-expanded="true"]'),
            groupLabel
        );

        newBody.querySelectorAll('script').forEach(function (script) {
            if (script.closest('[data-turbo-permanent]')) return;
            var key = scriptKey(script);
            nextKeys[key] = true;
            if (script.getAttribute('src') || !CLASSIC_JS.test(script.getAttribute('type') || '')) return;
            if (script.getAttribute('data-turbo-eval') === 'false' || script.hasAttribute('data-turbo-raw')) return;

            script.setAttribute('data-prism-key', key);
            var text = script.textContent || '';
            if (seen[key] || redeclares(text)) {
                script.textContent = '{\n' + text + '\n}';
            }
            seen[key] = true;
        });

        PAGE_GUARDS.forEach(function (name) {
            try { delete window[name]; } catch (e) { window[name] = undefined; }
        });
    });

    nativeAdd.call(document, 'turbo:visit', function (event) {
        var main = document.querySelector('main');
        var url = new URL(event.detail.url, location.href);
        pendingScroll = event.detail.action !== 'restore' && url.pathname === location.pathname && main
            ? main.scrollTop
            : null;
    });

    nativeAdd.call(document, 'turbo:render', function () {
        var main = document.querySelector('main');
        if (pendingScroll !== null && main) main.scrollTop = pendingScroll;
        pendingScroll = null;
    });

    nativeAdd.call(document, 'turbo:load', function () {
        if (rendering) {
            rendering = false;
            var queue = readyQueue;
            readyQueue = [];
            queue.forEach(function (fn) {
                try { fn(); } catch (e) { console.error(e); }
            });
            restoreOpenGroups();

            // Re-run page scripts loaded by src may still be arriving; settle once they have.
            var pending = Array.prototype.filter.call(document.body.querySelectorAll('script[src]'), function (script) {
                return !script.closest('[data-turbo-permanent]');
            }).map(function (script) {
                return new Promise(function (resolve) {
                    nativeAdd.call(script, 'load', resolve);
                    nativeAdd.call(script, 'error', resolve);
                });
            });
            var settledGen = generation;
            Promise.race([Promise.all(pending), new Promise(function (r) { setTimeout(r, 3000); })]).then(function () {
                if (settledGen === generation) finalize();
            });
        }

        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
    });

    nativeAdd.call(document, 'turbo:click', function (event) {
        var link = event.target;
        var url = new URL(event.detail.url, location.href);

        if (FILE_PATH.test(url.pathname) || link.hasAttribute('download') || (link.target && link.target !== '_self')) {
            event.preventDefault();
            return;
        }

        // Tabs and filters on the same page: replace history instead of stacking entries.
        if (url.pathname === location.pathname && url.search !== location.search && !link.hasAttribute('data-turbo-action')) {
            event.preventDefault();
            event.detail.originalEvent.preventDefault();
            window.Turbo.visit(url.href, { action: 'replace' });
        }
    });

    function getFormUrl(form, submitter) {
        var actionAttr = (submitter && submitter.getAttribute('formaction')) || form.getAttribute('action') || location.href;
        var url = new URL(actionAttr, location.href);
        var data;
        try {
            data = new FormData(form, submitter || undefined);
        } catch (e) {
            data = new FormData(form);
            if (submitter && submitter.name) data.append(submitter.name, submitter.value || '');
        }
        var params = new URLSearchParams();
        data.forEach(function (value, name) {
            if (typeof value === 'string') params.append(name, value);
        });
        url.search = params.toString();
        return url;
    }

    function isTurboGetForm(form, submitter) {
        var method = ((submitter && submitter.getAttribute('formmethod')) || form.getAttribute('method') || 'get').toLowerCase();
        if (method !== 'get') return false;
        if (form.getAttribute('data-turbo') === 'false' || (submitter && submitter.getAttribute('data-turbo') === 'false')) return false;
        if (form.closest('[data-turbo="false"]')) return false;
        var target = (submitter && submitter.getAttribute('formtarget')) || form.getAttribute('target');
        return !target || target === '_self';
    }

    // Runs on window (bubble) so page handlers and list-soft-nav get the first chance to handle the submit.
    nativeAdd.call(window, 'submit', function (event) {
        var form = event.target;
        if (event.defaultPrevented || !turboActive() || !(form instanceof HTMLFormElement)) return;
        if (!isTurboGetForm(form, event.submitter)) return;

        var url = getFormUrl(form, event.submitter);
        if (url.origin !== location.origin || FILE_PATH.test(url.pathname)) return;

        event.preventDefault();
        window.Turbo.visit(url.href, { action: url.pathname === location.pathname ? 'replace' : 'advance' });
    });

    // form.submit() skips submit events; route GET filter forms through them so they stay live.
    HTMLFormElement.prototype.submit = function () {
        if (!turboActive() || this.__prismSubmitting || !isTurboGetForm(this, null)) {
            return nativeSubmit.call(this);
        }
        this.__prismSubmitting = true;
        var proceed;
        try {
            proceed = this.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        } finally {
            this.__prismSubmitting = false;
        }
        if (proceed) nativeSubmit.call(this);
    };
})();
</script>
