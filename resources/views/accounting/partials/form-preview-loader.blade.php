@once
    window.saFormPreview = window.saFormPreview || (function () {
        const cache = new Map();
        const inflight = new Map();

        const skeleton = '';

        function stored(url) {
            const nodes = document.querySelectorAll('template[data-preview-store]');
            for (let i = 0; i < nodes.length; i++) {
                if (nodes[i].getAttribute('data-url') === url) {
                    return nodes[i].innerHTML;
                }
            }
            return '';
        }

        function prime(map) {
            if (!map) return;
            Object.keys(map).forEach(function (url) {
                if (map[url]) cache.set(url, map[url]);
            });
        }

        function load(url) {
            if (!url) return Promise.reject(new Error('Missing preview'));
            if (cache.has(url)) return Promise.resolve(cache.get(url));
            const inline = stored(url);
            if (inline) {
                cache.set(url, inline);
                return Promise.resolve(inline);
            }
            if (inflight.has(url)) return inflight.get(url);
            const job = fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                credentials: 'same-origin',
            }).then(function (response) {
                if (!response.ok) throw new Error('Preview failed');
                return response.text();
            }).then(function (html) {
                cache.set(url, html);
                inflight.delete(url);
                return html;
            }).catch(function (error) {
                inflight.delete(url);
                throw error;
            });
            inflight.set(url, job);
            return job;
        }

        document.addEventListener('mouseover', function (event) {
            const trigger = event.target.closest('[data-preview-url]');
            if (!trigger) return;
            const url = trigger.getAttribute('data-preview-url') || '';
            if (url) load(url).catch(function () {});
        });

        return { skeleton: skeleton, load: load, prime: prime };
    })();
@endonce
