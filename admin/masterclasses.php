<?php
/**
 * Admin — Masterclasses overview: every session across India / USA / Canada on one page,
 * with add, edit, activate/deactivate and delete (shared handler in _sessions_handler.php).
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/_sessions_handler.php';

$admin = require_admin();
$pdo = db();
$selfPath = '/admin/masterclasses.php';
$returnTo = $selfPath;

admin_handle_session_actions($selfPath);

$today = gmdate('Y-m-d');
$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS total,
            COALESCE(SUM(is_active = 1), 0) AS active,
            COALESCE(SUM(is_active = 1 AND session_date >= ?), 0) AS upcoming
     FROM masterclass_sessions'
);
$stmt->execute([$today]);
$stats = $stmt->fetch() ?: ['total' => 0, 'active' => 0, 'upcoming' => 0];

$regCounts = [];
foreach ($pdo->query('SELECT masterclass_session_id, COUNT(*) AS c FROM masterclass_registrations GROUP BY masterclass_session_id') as $row) {
    $regCounts[(int) $row['masterclass_session_id']] = (int) $row['c'];
}

$byCountry = [];
$counts = [];
foreach (ADMIN_SESSION_COUNTRIES as $c) {
    $byCountry[$c] = admin_fetch_country_sessions($c);
    $counts[$c] = count($byCountry[$c]);
}

admin_layout_start('Masterclasses', 'masterclasses', ['Masterclasses' => null]);
?>

<section class="adm-kpis" aria-label="Masterclass summary">
    <article class="adm-kpi">
        <div class="adm-kpi__top">
            <span class="adm-kpi__label">Total sessions</span>
            <span class="adm-kpi__icon"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i></span>
        </div>
        <div class="adm-kpi__value"><?= e((string) (int) $stats['total']) ?></div>
        <div class="adm-kpi__hint">Across India, USA and Canada</div>
    </article>
    <article class="adm-kpi">
        <div class="adm-kpi__top">
            <span class="adm-kpi__label">Active sessions</span>
            <span class="adm-kpi__icon"><i class="fa-solid fa-toggle-on" aria-hidden="true"></i></span>
        </div>
        <div class="adm-kpi__value"><?= e((string) (int) $stats['active']) ?></div>
        <div class="adm-kpi__hint">Shown on the public registration form</div>
    </article>
    <article class="adm-kpi">
        <div class="adm-kpi__top">
            <span class="adm-kpi__label">Upcoming</span>
            <span class="adm-kpi__icon"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i></span>
        </div>
        <div class="adm-kpi__value"><?= e((string) (int) $stats['upcoming']) ?></div>
        <div class="adm-kpi__hint">Active sessions dated today or later</div>
    </article>
    <article class="adm-kpi">
        <div class="adm-kpi__top">
            <span class="adm-kpi__label">Registrations</span>
            <span class="adm-kpi__icon"><i class="fa-solid fa-user-plus" aria-hidden="true"></i></span>
        </div>
        <div class="adm-kpi__value"><?= e((string) array_sum($regCounts)) ?></div>
        <div class="adm-kpi__hint"><a href="/admin/enquiries.php">View enquiries</a></div>
    </article>
</section>

<?php foreach (ADMIN_SESSION_COUNTRIES as $c): ?>
<?php $cid = 'country-' . strtolower($c); ?>
<section class="adm-card" id="<?= e($cid) ?>">
    <div class="adm-card__head">
        <div>
            <h2 class="adm-card__title"><?= e(country_label($c)) ?> <span class="adm-badge adm-badge--blue"><?= e((string) $counts[$c]) ?> session<?= $counts[$c] === 1 ? '' : 's' ?></span></h2>
            <p class="adm-card__hint">Edit any row inline and click Save, or use Deactivate / Delete in the Actions column.</p>
        </div>
        <a class="adm-btn adm-btn--ghost adm-btn--sm" href="/admin/country-schedules.php?tab=<?= e(rawurlencode($c)) ?>"><i class="fa-solid fa-earth-americas" aria-hidden="true"></i> Open <?= e(country_label($c)) ?> schedule</a>
    </div>
    <?php admin_render_sessions_table($c, $byCountry[$c], $selfPath, $returnTo . '#' . $cid); ?>
    <details class="adm-details adm-add-drawer">
        <summary><i class="fa-solid fa-plus" aria-hidden="true"></i> Add a new session — <?= e(country_label($c)) ?></summary>
        <div class="adm-add-drawer__body">
            <?php admin_render_add_session_form($c, $selfPath, $returnTo . '#' . $cid); ?>
        </div>
    </details>
</section>
<?php endforeach; ?>

<?php admin_layout_end(); ?>
