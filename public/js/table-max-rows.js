/**
 * Global 8-row client-side pagination for data tables that do not already use
 * server-side pagination (server-side tables are already set to 8 per page).
 * Skips printable paper forms (RIS, ATP, RFC, RR, LR) and restores all rows on print.
 */
(function () {
    // Turbo re-runs body scripts on every visit; keep one instance (and one state map) per session.
    if (window.__paayoTableRows) {
        window.__paayoTableRows.rescan();
        return;
    }

    const PER_PAGE = 8;

    const EXCLUDED_SELECTOR = [
        '[data-no-row-limit]',
        '[data-no-paginate]',
        '.ris-sheet',
        '.ris-paper',
        '.atp-paper',
        '.rfc-paper',
        '.liq-paper',
        '.rr-paper',
        '.bo-paper',
        '.paper-sheet',
        '.print-sheet',
        '[data-print-sheet]',
        '.printable-sheet',
        '.ris-table',
        '.ris-items-table',
        '.ris-original-form',
        '.president-ris-form',
        '.admin-da-ris-form',
        '.rr-print-sheet',
    ].join(', ');

    const stateMap = new WeakMap();
    const SERVER_PAGER = 'nav[aria-label="Pagination Navigation"], [data-page-carousel], .receiving-pager';

    // Server-paginated tables already have their own pager next to them.
    function hasServerPagination(table) {
        let node = table.parentElement;
        for (let depth = 0; node && depth < 4; depth++, node = node.parentElement) {
            // Past this point a pager may belong to another table.
            const tables = node.querySelectorAll('table');
            for (let i = 0; i < tables.length; i++) {
                if (tables[i] !== table && !table.contains(tables[i]) && !tables[i].contains(table)) return false;
            }
            const navs = node.querySelectorAll(SERVER_PAGER);
            for (let i = 0; i < navs.length; i++) {
                if (!table.contains(navs[i])) return true;
            }
        }
        return false;
    }

    function isTableExcluded(table) {
        if (!table || table.nodeName !== 'TABLE') return true;
        if (table.matches(EXCLUDED_SELECTOR) || table.closest(EXCLUDED_SELECTOR)) return true;
        if (table.querySelector('tbody td[rowspan]')) return true;
        if (!table.tBodies || table.tBodies.length === 0) return true;
        if (hasServerPagination(table)) return true;
        return false;
    }

    function releaseTable(table) {
        const st = stateMap.get(table);
        if (st && st.bar && st.bar.parentNode) st.bar.parentNode.removeChild(st.bar);
        stateMap.delete(table);
        const anchor = getAnchorParent(table);
        const next = anchor && anchor.nextElementSibling;
        if (next && next.classList.contains('paayo-pg-bar')) next.remove();
        table.querySelectorAll('tr.paayo-pg-hidden').forEach(function (tr) {
            tr.classList.remove('paayo-pg-hidden');
        });
    }

    function getEligibleRows(table) {
        const rows = [];
        for (let b = 0; b < table.tBodies.length; b++) {
            const tbody = table.tBodies[b];
            if (window.getComputedStyle(tbody).display === 'none') continue;
            const trs = tbody.children;
            for (let i = 0; i < trs.length; i++) {
                const tr = trs[i];
                if (tr.nodeName !== 'TR') continue;
                // Ignore rows hidden by Alpine/app filters (not by our paginator)
                // and ignore expandable group-detail rows tied to a group header.
                if (tr.hasAttribute('data-pkg-group-body') || tr.id === 'pkgNoMatchRow') continue;
                const hiddenByApp =
                    tr.hidden ||
                    tr.style.display === 'none' ||
                    tr.classList.contains('hidden');
                if (hiddenByApp) {
                    tr.classList.remove('paayo-pg-hidden');
                    continue;
                }
                rows.push(tr);
            }
        }
        return rows;
    }

    function getAnchorParent(table) {
        const parent = table.parentElement;
        if (!parent) return null;
        if (
            (parent.classList.contains('overflow-x-auto') || parent.classList.contains('overflow-auto')) &&
            parent.children.length === 1
        ) {
            return parent;
        }
        return table;
    }

    function buildPageList(current, total) {
        if (total <= 7) {
            const out = [];
            for (let i = 1; i <= total; i++) out.push(i);
            return out;
        }
        const pages = [1];
        const start = Math.max(2, current - 1);
        const end = Math.min(total - 1, current + 1);
        if (start > 2) pages.push('...');
        for (let i = start; i <= end; i++) pages.push(i);
        if (end < total - 1) pages.push('...');
        pages.push(total);
        return pages;
    }

    function renderTable(table) {
        if (isTableExcluded(table)) {
            const anchor = table.nodeName === 'TABLE' ? getAnchorParent(table) : null;
            const next = anchor && anchor.nextElementSibling;
            if (stateMap.has(table) || (next && next.classList.contains('paayo-pg-bar'))) releaseTable(table);
            return;
        }

        const rows = getEligibleRows(table);
        let st = stateMap.get(table);

        if (rows.length <= PER_PAGE) {
            for (let i = 0; i < rows.length; i++) {
                rows[i].classList.remove('paayo-pg-hidden');
                const gKey = rows[i].getAttribute('data-pkg-group-header');
                if (gKey) {
                    const gBody = table.querySelector('tr[data-pkg-group-body="' + gKey + '"]');
                    if (gBody) gBody.classList.remove('paayo-pg-hidden');
                }
            }
            if (st && st.bar && st.bar.parentNode) {
                st.bar.parentNode.removeChild(st.bar);
                st.bar = null;
            }
            return;
        }

        if (!st) {
            st = { page: 1, totalRows: rows.length, bar: null };
            stateMap.set(table, st);
        }

        const totalPages = Math.ceil(rows.length / PER_PAGE);
        if (st.totalRows !== rows.length) {
            st.totalRows = rows.length;
            st.page = 1;
        }
        if (st.page > totalPages) st.page = totalPages;
        if (st.page < 1) st.page = 1;

        const startIdx = (st.page - 1) * PER_PAGE;
        const endIdx = Math.min(startIdx + PER_PAGE, rows.length);

        for (let i = 0; i < rows.length; i++) {
            const onPage = i >= startIdx && i < endIdx;
            rows[i].classList.toggle('paayo-pg-hidden', !onPage);
            const gKey = rows[i].getAttribute('data-pkg-group-header');
            if (gKey) {
                const gBody = table.querySelector('tr[data-pkg-group-body="' + gKey + '"]');
                if (gBody) gBody.classList.toggle('paayo-pg-hidden', !onPage);
            }
        }

        const anchor = getAnchorParent(table);
        if (st.bar && (!st.bar.isConnected || !anchor || st.bar.previousElementSibling !== anchor)) {
            st.bar.remove();
            st.bar = null;
        }
        if (!st.bar && anchor && anchor.parentNode) {
            let bar = anchor.nextElementSibling;
            if (!bar || !bar.classList.contains('paayo-pg-bar')) {
                bar = document.createElement('div');
                bar.className = 'paayo-pg-bar';
                anchor.parentNode.insertBefore(bar, anchor.nextSibling);
            }
            st.bar = bar;
        }
        let extra = st.bar ? st.bar.nextElementSibling : null;
        while (extra && extra.classList.contains('paayo-pg-bar')) {
            const following = extra.nextElementSibling;
            extra.remove();
            extra = following;
        }

        if (!st.bar) return;

        st.bar.innerHTML = '';

        const info = document.createElement('span');
        info.className = 'paayo-pg-info';
        info.textContent = 'Showing ' + (startIdx + 1) + ' to ' + endIdx + ' of ' + rows.length;
        st.bar.appendChild(info);

        const controls = document.createElement('div');
        controls.className = 'paayo-pg-controls';

        const prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.className = 'paayo-pg-btn';
        prevBtn.textContent = '‹';
        prevBtn.setAttribute('aria-label', 'Previous page');
        prevBtn.disabled = st.page <= 1;
        prevBtn.addEventListener('click', function () {
            if (st.page > 1) {
                st.page--;
                renderTable(table);
            }
        });
        controls.appendChild(prevBtn);

        const pageList = buildPageList(st.page, totalPages);
        pageList.forEach(function (item) {
            if (item === '...') {
                const dots = document.createElement('span');
                dots.className = 'paayo-pg-dots';
                dots.textContent = '…';
                controls.appendChild(dots);
                return;
            }
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'paayo-pg-btn' + (item === st.page ? ' is-active' : '');
            btn.textContent = String(item);
            btn.addEventListener('click', function () {
                st.page = item;
                renderTable(table);
            });
            controls.appendChild(btn);
        });

        const nextBtn = document.createElement('button');
        nextBtn.type = 'button';
        nextBtn.className = 'paayo-pg-btn';
        nextBtn.textContent = '›';
        nextBtn.setAttribute('aria-label', 'Next page');
        nextBtn.disabled = st.page >= totalPages;
        nextBtn.addEventListener('click', function () {
            if (st.page < totalPages) {
                st.page++;
                renderTable(table);
            }
        });
        controls.appendChild(nextBtn);

        st.bar.appendChild(controls);
    }

    function scanAllTables() {
        const tables = document.querySelectorAll('table');
        for (let i = 0; i < tables.length; i++) {
            renderTable(tables[i]);
        }
    }
    window.paayoRefreshTablePagination = scanAllTables;
    window.__paayoTableRows = { rescan: function () { scheduleScan(20); } };

    let timer = null;
    function scheduleScan(delay) {
        if (timer) clearTimeout(timer);
        timer = setTimeout(function () {
            timer = null;
            scanAllTables();
        }, delay || 60);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            scheduleScan(20);
            setTimeout(scanAllTables, 250);
        });
    } else {
        scheduleScan(20);
        setTimeout(scanAllTables, 250);
    }

    window.addEventListener('load', function () { scheduleScan(50); });
    document.addEventListener('turbo:load', function () { scheduleScan(20); });

    const observer = new MutationObserver(function (mutations) {
        for (let i = 0; i < mutations.length; i++) {
            const m = mutations[i];
            if (m.target && m.target.closest && m.target.closest('.paayo-pg-bar')) continue;
            if (m.type === 'childList' && (m.addedNodes.length || m.removedNodes.length)) {
                let ignore = true;
                for (let j = 0; j < m.addedNodes.length; j++) {
                    const n = m.addedNodes[j];
                    if (!(n.classList && n.classList.contains('paayo-pg-bar'))) { ignore = false; break; }
                }
                for (let j = 0; j < m.removedNodes.length; j++) {
                    const n = m.removedNodes[j];
                    if (!(n.classList && n.classList.contains('paayo-pg-bar'))) { ignore = false; break; }
                }
                if (!ignore) {
                    scheduleScan(80);
                    return;
                }
            }
        }
    });

    // Observe the root, not <body>: Turbo swaps the body element on every visit.
    observer.observe(document.documentElement, {
        childList: true,
        subtree: true,
    });
})();
