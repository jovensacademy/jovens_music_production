<?php
/**
 * Admin — Country schedules: tabbed masterclass session editor for India / USA / Canada.
 * Add, edit, activate/deactivate and delete go through admin/_sessions_handler.php.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/_sessions_handler.php';

$admin = require_admin();
$pdo = db();
$selfPath = '/admin/country-schedules.php';
$tab = admin_session_tab();

admin_handle_session_actions($selfPath, $tab);

$counts = array_fill_keys(ADMIN_SESSION_COUNTRIES, 0);
foreach ($pdo->query('SELECT country, COUNT(*) AS c FROM masterclass_sessions GROUP BY country') as $row) {
    $c = (string) $row['country'];
    if (in_array($c, ADMIN_SESSION_COUNTRIES, true)) {
        $counts[$c] = (int) $row['c'];
    }
}

$sessions = admin_fetch_country_sessions($tab);
$today = gmdate('Y-m-d');
$upcoming = 0;
$active = 0;
foreach ($sessions as $s) {
    if ((int) $s['is_active'] === 1) {
        $active++;
        if ((string) $s['session_date'] >= $today) {
            $upcoming++;
        }
    }
}
$returnTo = $selfPath . '?tab=' . rawurlencode($tab);

admin_layout_start('Country Schedules', 'country-schedules', [
    'Masterclasses' => '/admin/masterclasses.php',
    'Country Schedules' => null,
]);
?>

<section class="adm-card" id="schedules">
    <div class="adm-card__head">
        <div>
            <h2 class="adm-card__title"><?= e(country_label($tab)) ?> masterclass schedule</h2>
            <p class="adm-card__hint"><?= e((string) count($sessions)) ?> session<?= count($sessions) === 1 ? '' : 's' ?> · <?= e((string) $active) ?> active · <?= e((string) $upcoming) ?> upcoming. Changes go live on the public registration form immediately.</p>
        </div>
        <a class="adm-btn adm-btn--ghost adm-btn--sm" href="/admin/masterclasses.php"><i class="fa-solid fa-layer-group" aria-hidden="true"></i> All countries</a>
    </div>

    <?php admin_render_country_tabs($selfPath, $tab, $counts); ?>
    <?php admin_render_sessions_table($tab, $sessions, $selfPath, $returnTo); ?>
</section>

<section class="adm-card" id="add-session">
    <div class="adm-card__head">
        <div>
            <h2 class="adm-card__title">Add a session — <?= e(country_label($tab)) ?></h2>
            <p class="adm-card__hint">The new session appears in the <?= e(country_label($tab)) ?> schedule as soon as it is saved.</p>
        </div>
    </div>
    <?php admin_render_add_session_form($tab, $selfPath, $returnTo); ?>
</section>

<?php admin_layout_end(); ?>
