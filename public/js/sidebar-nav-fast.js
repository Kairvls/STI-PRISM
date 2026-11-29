/**
 * Direct navigation for role sidebar + portal switcher links.
 * No loading progress bar, no click-blocking overlay, and no speculative prefetch.
 */
(function () {
    if (window.PrismSidebarNavFast) {
        return;
    }

    function clearNavState() {
        document.documentElement.classList.remove('prism-nav-leaving');
        var bar = document.getElementById('prismSidebarNavProgress');
        if (bar && bar.parentNode) {
            bar.parentNode.removeChild(bar);
        }
    }

    window.addEventListener('pageshow', clearNavState);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', clearNavState);
    } else {
        clearNavState();
    }

    window.PrismSidebarNavFast = {
        warm: function () {},
        refresh: function () {},
    };
})();
