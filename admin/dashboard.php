<?php
/**
 * Admin dashboard: KPI cards, 30-day enquiry chart, Google Sheets sync summary, recent activity.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once __DIR__ . '/_layout.php';

$admin = require_admin();
$pdo = db();
$todayUtc = gmdate('Y-m-d');
$todayStart = $todayUtc . ' 00:00:00';

$totalMasterclass = (int) $pdo->query('SELECT COUNT(*) FROM masterclass_registrations')->fetchColumn();
$totalCourse = (int) $pdo->query('SELECT COUNT(*) FROM course_applications')->fetchColumn();

$mcByCountry = array_fill_keys(['India', 'USA', 'Canada'], 0);
foreach ($pdo->query('SELECT country, COUNT(*) AS c FROM masterclass_registrations GROUP BY country') as $r) {
    $mcByCountry[(string) $r['country']] = (int) $r['c'];
}
$courseByCountry = array_fill_keys(['India', 'USA', 'Canada'], 0);
foreach ($pdo->query('SELECT country, COUNT(*) AS c FROM course_applications GROUP BY country') as $r) {
    $courseByCountry[(string) $r['country']] = (int) $r['c'];
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM masterclass_registrations WHERE created_at >= ?');
$stmt->execute([$todayStart]);
$todayMasterclass = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM course_applications WHERE created_at >= ?');
$stmt->execute([$todayStart]);
$todayCourse = (int) $stmt->fetchColumn();
$todayTotal = $todayMasterclass + $todayCourse;

$stmt = $pdo->prepare('SELECT COUNT(*) FROM masterclass_sessions WHERE is_active = 1 AND session_date >= ?');
$stmt->execute([$todayUtc]);
$upcomingSchedules = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT id, country, region, title, session_date, start_time, timezone
     FROM masterclass_sessions WHERE is_active = 1 AND session_date >= ?
     ORDER BY session_date ASC, start_time ASC, sort_order ASC, id ASC LIMIT 5'
);
$stmt->execute([$todayUtc]);
$upcomingList = $stmt->fetchAll();

// ---- 30-day chart data -----------------------------------------------------
$days = [];
$chartStart = gmdate('Y-m-d', strtotime($todayUtc . ' -29 days'));
for ($i = 29; $i >= 0; $i--) {
    $days[gmdate('Y-m-d', strtotime($todayUtc . " -{$i} days"))] = ['masterclass' => 0, 'course' => 0];
}
$since = $chartStart . ' 00:00:00';
foreach (['masterclass' => 'masterclass_registrations', 'course' => 'course_applications'] as $series => $table) {
    $stmt = $pdo->prepare("SELECT DATE(created_at) AS d, COUNT(*) AS c FROM {$table} WHERE created_at >= ? GROUP BY DATE(created_at)");
    $stmt->execute([$since]);
    foreach ($stmt->fetchAll() as $r) {
        $d = (string) $r['d'];
        if (isset($days[$d])) {
            $days[$d][$series] = (int) $r['c'];
        }
    }
}
$chartMax = 1;
foreach ($days as $d) {
    $chartMax = max($chartMax, $d['masterclass'], $d['course']);
}
$chartMax = (int) ceil($chartMax * 1.15);
$chartTotalMc = array_sum(array_column($days, 'masterclass'));
$chartTotalCourse = array_sum(array_column($days, 'course'));
$chartTotalAll = $chartTotalMc + $chartTotalCourse;

// SVG geometry
$W = 940; $H = 250; $padL = 40; $padR = 12; $padT = 14; $padB = 30;
$plotW = $W - $padL - $padR;
$plotH = $H - $padT - $padB;
$slot = $plotW / 30;
$barW = max(4.0, $slot * 0.34);
$gap = 2.0;
$gridLines = 4;
$dayIndex = 0;

// ---- Google Sheets sync summary --------------------------------------------
$syncCounts = ['pending' => 0, 'success' => 0, 'failed' => 0];
$syncRows = $pdo->query(
    "SELECT google_sheet_sync_status AS s, COUNT(*) AS c FROM masterclass_registrations GROUP BY google_sheet_sync_status
     UNION ALL
     SELECT google_sheet_sync_status AS s, COUNT(*) AS c FROM course_applications GROUP BY google_sheet_sync_status"
)->fetchAll();
foreach ($syncRows as $r) {
    $s = (string) $r['s'];
    if (isset($syncCounts[$s])) {
        $syncCounts[$s] += (int) $r['c'];
    }
}

// ---- Recent activity ---------------------------------------------------------
$activity = $pdo->query(
    'SELECT a.id, a.action, a.entity, a.entity_id, a.meta_json, a.ip_address, a.created_at, u.username
     FROM admin_activity_logs a LEFT JOIN admins u ON u.id = a.admin_id
     ORDER BY a.id DESC LIMIT 10'
)->fetchAll();

admin_layout_start('Dashboard', 'dashboard', ['Dashboard' => null]);
?>

<section class="adm-kpis" aria-label="Key metrics">
    <article class="adm-kpi adm-kpi--blue">
        <div class="adm-kpi__top">
            <span class="adm-kpi__label">Masterclass registrations</span>
            <span class="adm-kpi__icon"><i class="fa-solid fa-user-plus" aria-hidden="true"></i></span>
        </div>
        <div class="adm-kpi__value"><?= e((string) $totalMasterclass) ?></div>
        <div class="adm-kpi__hint"><?= e((string) $todayMasterclass) ?> registered today</div>
        <a class="adm-kpi__more" href="/admin/enquiries.php">View enquiries <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
    </article>
    <article class="adm-kpi adm-kpi--green">
        <div class="adm-kpi__top">
            <span class="adm-kpi__label">Course applications</span>
            <span class="adm-kpi__icon"><i class="fa-solid fa-file-signature" aria-hidden="true"></i></span>
        </div>
        <div class="adm-kpi__value"><?= e((string) $totalCourse) ?></div>
        <div class="adm-kpi__hint"><?= e((string) $todayCourse) ?> applied today</div>
        <a class="adm-kpi__more" href="/admin/applications.php">View applications <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
    </article>
    <article class="adm-kpi adm-kpi--gold">
        <div class="adm-kpi__top">
            <span class="adm-kpi__label">Enquiries today</span>
            <span class="adm-kpi__icon"><i class="fa-solid fa-bolt" aria-hidden="true"></i></span>
        </div>
        <div class="adm-kpi__value"><?= e((string) $todayTotal) ?></div>
        <div class="adm-kpi__hint"><?= e((string) $todayMasterclass) ?> masterclass · <?= e((string) $todayCourse) ?> course</div>
        <a class="adm-kpi__more" href="/admin/settings.php#sync-logs">Sync status <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
    </article>
    <article class="adm-kpi adm-kpi--rose">
        <div class="adm-kpi__top">
            <span class="adm-kpi__label">Upcoming schedules</span>
            <span class="adm-kpi__icon"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i></span>
        </div>
        <div class="adm-kpi__value"><?= e((string) $upcomingSchedules) ?></div>
        <div class="adm-kpi__hint">Active future masterclass sessions</div>
        <a class="adm-kpi__more" href="/admin/masterclasses.php">Manage schedules <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
    </article>
</section>

<section class="adm-kpis" aria-label="Enquiries by country">
    <?php foreach (['India', 'USA', 'Canada'] as $c): ?>
    <article class="adm-kpi">
        <div class="adm-kpi__top">
            <span class="adm-kpi__label"><?= e(country_label($c)) ?></span>
            <span class="adm-kpi__icon"><i class="fa-solid fa-location-dot" aria-hidden="true"></i></span>
        </div>
        <div class="adm-kpi__value"><?= e((string) $mcByCountry[$c]) ?></div>
        <div class="adm-kpi__hint">Masterclass registrations</div>
        <div class="adm-kpi__split"><span>Course applications <b><?= e((string) $courseByCountry[$c]) ?></b></span></div>
    </article>
    <?php endforeach; ?>
    <article class="adm-kpi">
        <div class="adm-kpi__top">
            <span class="adm-kpi__label">All countries</span>
            <span class="adm-kpi__icon"><i class="fa-solid fa-globe" aria-hidden="true"></i></span>
        </div>
        <div class="adm-kpi__value"><?= e((string) ($totalMasterclass + $totalCourse)) ?></div>
        <div class="adm-kpi__hint">Total enquiries received</div>
    </article>
</section>

<div class="adm-grid-2">
    <section class="adm-card">
        <div class="adm-card__head">
            <div>
                <h2 class="adm-card__title">Registrations per day — last 30 days</h2>
                <p class="adm-card__hint">Masterclass registrations vs course applications (UTC dates).</p>
            </div>
        </div>
        <?php if ($chartTotalAll === 0): ?>
            <p class="adm-empty">No enquiries in the last 30 days yet.</p>
        <?php else: ?>
        <div class="adm-chart">
            <svg viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-label="Bar chart of masterclass registrations and course applications per day over the last 30 days">
                <?php for ($g = 0; $g <= $gridLines; $g++):
                    $y = $padT + $plotH - ($plotH * $g / $gridLines);
                    $val = (int) round($chartMax * $g / $gridLines);
                ?>
                <line x1="<?= $padL ?>" y1="<?= number_format($y, 1, '.', '') ?>" x2="<?= $W - $padR ?>" y2="<?= number_format($y, 1, '.', '') ?>" stroke="var(--adm-chart-grid)" stroke-width="1"/>
                <text x="<?= $padL - 8 ?>" y="<?= number_format($y + 4, 1, '.', '') ?>" fill="var(--adm-muted)" font-size="11" text-anchor="end" font-family="Manrope, sans-serif"><?= $val ?></text>
                <?php endfor; ?>
                <?php foreach ($days as $date => $vals):
                    $x0 = $padL + $dayIndex * $slot;
                    $hMc = $chartMax > 0 ? ($vals['masterclass'] / $chartMax) * $plotH : 0;
                    $hCo = $chartMax > 0 ? ($vals['course'] / $chartMax) * $plotH : 0;
                    $xMc = $x0 + ($slot - (2 * $barW + $gap)) / 2;
                    $xCo = $xMc + $barW + $gap;
                ?>
                <rect x="<?= number_format($xMc, 1, '.', '') ?>" y="<?= number_format($padT + $plotH - $hMc, 1, '.', '') ?>" width="<?= number_format($barW, 1, '.', '') ?>" height="<?= number_format($hMc, 1, '.', '') ?>" fill="var(--adm-gold)" rx="2"><title><?= e($date) ?> · Masterclass: <?= e((string) $vals['masterclass']) ?></title></rect>
                <rect x="<?= number_format($xCo, 1, '.', '') ?>" y="<?= number_format($padT + $plotH - $hCo, 1, '.', '') ?>" width="<?= number_format($barW, 1, '.', '') ?>" height="<?= number_format($hCo, 1, '.', '') ?>" fill="var(--adm-blue)" rx="2"><title><?= e($date) ?> · Course: <?= e((string) $vals['course']) ?></title></rect>
                <?php if ($dayIndex === 0 || $dayIndex === 29 || $dayIndex % 5 === 0): ?>
                <text x="<?= number_format($x0 + $slot / 2, 1, '.', '') ?>" y="<?= $H - 10 ?>" fill="var(--adm-muted)" font-size="11" text-anchor="middle" font-family="Manrope, sans-serif"><?= e(gmdate('j M', strtotime($date . ' UTC'))) ?></text>
                <?php endif; ?>
                <?php $dayIndex++; endforeach; ?>
            </svg>
        </div>
        <div class="adm-chart__legend">
            <span><i class="adm-chart__swatch" style="background:var(--adm-gold)"></i> Masterclass registrations (<?= e((string) $chartTotalMc) ?>)</span>
            <span><i class="adm-chart__swatch" style="background:var(--adm-blue)"></i> Course applications (<?= e((string) $chartTotalCourse) ?>)</span>
        </div>
        <?php endif; ?>
    </section>

    <div class="adm-stack">
        <section class="adm-card">
            <div class="adm-card__head">
                <div>
                    <h2 class="adm-card__title">Google Sheets sync</h2>
                    <p class="adm-card__hint">Sync status across both enquiry tables.</p>
                </div>
            </div>
            <div class="adm-sync-list">
                <div class="adm-sync-tile adm-sync-tile--success">
                    <span class="adm-sync-tile__num"><?= e((string) $syncCounts['success']) ?></span>
                    <span class="adm-sync-tile__label">Success</span>
                </div>
                <div class="adm-sync-tile adm-sync-tile--failed">
                    <span class="adm-sync-tile__num"><?= e((string) $syncCounts['failed']) ?></span>
                    <span class="adm-sync-tile__label">Failed</span>
                </div>
                <div class="adm-sync-tile adm-sync-tile--pending">
                    <span class="adm-sync-tile__num"><?= e((string) $syncCounts['pending']) ?></span>
                    <span class="adm-sync-tile__label">Pending</span>
                </div>
            </div>
            <div class="adm-form-actions">
                <a class="adm-btn adm-btn--sm" href="/admin/settings.php#sync-logs"><i class="fa-solid fa-rotate" aria-hidden="true"></i> Sync logs &amp; retry</a>
                <a class="adm-btn adm-btn--ghost adm-btn--sm" href="/admin/enquiries.php?sync=failed">Failed enquiries</a>
            </div>
        </section>

        <section class="adm-card">
            <div class="adm-card__head">
                <div>
                    <h2 class="adm-card__title">Upcoming masterclasses</h2>
                    <p class="adm-card__hint">Next active sessions on the public page.</p>
                </div>
            </div>
            <?php if (!$upcomingList): ?>
                <p class="adm-empty">No active upcoming sessions. <a href="/admin/masterclasses.php">Add one</a>.</p>
            <?php else: ?>
                <ul class="adm-feed">
                    <?php foreach ($upcomingList as $s): ?>
                    <li>
                        <span class="adm-feed__icon"><i class="fa-solid fa-calendar-day" aria-hidden="true"></i></span>
                        <div class="adm-feed__body">
                            <span class="adm-cell-main"><?= e((string) $s['title']) ?></span>
                            <span class="adm-cell-sub"><?= e(format_session_display((string) $s['session_date'], (string) $s['start_time'], (string) $s['timezone'])) ?></span>
                            <div class="adm-feed__meta"><?= e(country_label((string) $s['country'])) ?><?= $s['region'] ? ' · ' . e((string) $s['region']) : '' ?></div>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</div>

<section class="adm-card">
    <div class="adm-card__head">
        <div>
            <h2 class="adm-card__title">Recent activity</h2>
            <p class="adm-card__hint">Latest admin actions.</p>
        </div>
    </div>
    <?php if (!$activity): ?>
        <p class="adm-empty">No admin activity recorded yet.</p>
    <?php else: ?>
        <ul class="adm-feed">
            <?php foreach ($activity as $a):
                $meta = $a['meta_json'] ? json_decode((string) $a['meta_json'], true) : null;
                $metaText = is_array($meta) ? http_build_query($meta, '', ', ') : '';
            ?>
            <li>
                <span class="adm-feed__icon"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span>
                <div class="adm-feed__body">
                    <span class="adm-cell-main"><?= e((string) $a['action']) ?><?= $a['entity'] ? ' · ' . e((string) $a['entity']) : '' ?><?= $a['entity_id'] !== null ? ' #' . e((string) $a['entity_id']) : '' ?></span>
                    <?php if ($metaText !== ''): ?><span class="adm-cell-sub"><?= e(mb_substr($metaText, 0, 200)) ?></span><?php endif; ?>
                    <div class="adm-feed__meta"><?= e((string) ($a['username'] ?? 'System')) ?> · <?= e(admin_fmt_dt((string) $a['created_at'])) ?> · <?= e((string) $a['ip_address']) ?></div>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php admin_layout_end(); ?>
