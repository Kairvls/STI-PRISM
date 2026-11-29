{{-- Skeleton loaders disabled globally so views render directly without shimmer overlays. --}}
<style>
    .prism-skel,
    .prism-skel::after {
        display: none !important;
        animation: none !important;
    }
</style>
<script>
(function () {
    if (window.prismSkeleton) return;
    window.prismSkeleton = function () {
        return '';
    };
})();
</script>
