<?php
/**
 * Site footer — exact homepage footer, reused by every public page.
 *
 * Expected variables (optional):
 *   $pageScripts array  list of ['src' => '/assets/js/...', 'defer' => true, 'data' => [...]]
 */
declare(strict_types=1);

$pageScripts = $pageScripts ?? [];
?>
<!-- ================= FOOTER (exact homepage footer) ================= -->
<footer class="music-launch-footer-main">
    <div class="container-fluid music-launch-container">
        <div class="d-flex flex-column flex-md-row justify-content-between music-launch-footer-main__bottom">
            <p>© Copyright 2024, All Rights Reserved</p>
            <p class="music-launch-footer-main__legal"><a href="#">Privacy Policy</a><a href="#">Terms &amp; Conditions</a></p>
        </div>
    </div>
</footer>

<script src="/vendor/bootstrap/bootstrap.bundle.min.js" defer></script>
<?php foreach ($pageScripts as $script): ?>
<?php
    $src = e($script['src'] ?? '');
    $defer = !empty($script['defer']) ? ' defer' : '';
    $extra = '';
    foreach (($script['data'] ?? []) as $k => $v) {
        $extra .= ' data-' . e($k) . '="' . e($v) . '"';
    }
?>
<script src="<?= $src ?>"<?= $defer ?><?= $extra ?>></script>
<?php endforeach; ?>
</body>
</html>
