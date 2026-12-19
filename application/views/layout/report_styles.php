<?php // Inline CSS is intentional: server-side PDF rendering must not fetch localhost URLs. ?>
<style type="text/css">
<?php readfile(APPPATH . '../backend/custom/report-print.css'); ?>
</style>
<script>
// PDF engines ignore scripts. Browser printouts omit missing logos rather than broken-image labels.
document.addEventListener('error', function (event) {
    var image = event.target;
    if (image instanceof HTMLImageElement && image.src.indexOf('/uploads/school_content/logo/') !== -1) {
        image.style.display = 'none';
    }
}, true);
</script>
