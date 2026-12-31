<?php
/**
 * Shared admin layout shell (`admin_layout_start` / `admin_layout_end`) +
 * flash messages, CSRF guard, safe return URLs, CSV export, and table badges.
 */
declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(403);
    exit;
}

/** Queue a one-time flash message for the next admin page render. */
function admin_flash(string $type, string $message): void
{
    $type = in_array($type, ['success', 'error', 'info'], true) ? $type : 'info';
    if (!isset($_SESSION['_admin_flashes']) || !is_array($_SESSION['_admin_flashes'])) {
        $_SESSION['_admin_flashes'] = [];
    }
    $_SESSION['_admin_flashes'][] = ['type' => $type, 'message' => $message];
}

/** Drain queued admin flash messages. */
function admin_pull_flashes(): array
{
    $list = $_SESSION['_admin_flashes'] ?? [];
    unset($_SESSION['_admin_flashes']);
    return is_array($list) ? $list : [];
}

/** Safe internal redirect inside the admin area. */
function admin_redirect(string $path): never
{
    if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
        $path = '/admin/dashboard.php';
    }
    redirect($path);
}

/** Current request URI if it is a safe `/admin/...` path; otherwise `$fallback`. */
function admin_current_return(string $fallback): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    if ($uri !== '' && str_starts_with($uri, '/admin/') && !str_starts_with($uri, '//') && !preg_match('/[\r\n]/', $uri)) {
        return $uri;
    }
    return $fallback;
}

/** Validate a `return_to` parameter from POST/GET; fall back to `$fallback`. */
function admin_safe_return(string $fallback): string
{
    $raw = $_POST['return_to'] ?? $_GET['return_to'] ?? '';
    if (is_string($raw) && str_starts_with($raw, '/admin/') && !str_starts_with($raw, '//') && !preg_match('/[\r\n]/', $raw)) {
        return $raw;
    }
    return $fallback;
}

/** Enforce a valid CSRF token on admin POST actions; flash & redirect on mismatch. */
function admin_require_post_csrf(string $returnTo): void
{
    if (!csrf_verify()) {
        admin_flash('error', 'Your session token expired. Please try again.');
        admin_redirect($returnTo);
    }
}

/** Build a clean query string merging `$base` with `$overrides` (omitting empty values). */
function admin_query(array $base, array $overrides = []): string
{
    $merged = array_merge($base, $overrides);
    $clean = [];
    foreach ($merged as $k => $v) {
        if ($v === null || $v === '') {
            continue;
        }
        $clean[$k] = (string) $v;
    }
    return http_build_query($clean);
}

/** Stream a UTF-8 CSV download and terminate. */
function admin_export_csv(string $filename, array $headers, array $rows): never
{
    $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', $filename) ?: 'export.csv';
    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
    }
    $out = fopen('php://output', 'wb');
    if ($out !== false) {
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            $sanitised = [];
            foreach ($row as $cell) {
                $str = $cell === null ? '' : (string) $cell;
                // Neutralise spreadsheet formula injection on leading =, +, -, @, tab, CR
                // (exempting pure phone/numeric strings such as "+91 9876543210").
                $trimmedLead = ltrim($str, " ");
                if (
                    $trimmedLead !== ''
                    && in_array($trimmedLead[0], ['=', '+', '-', '@', "\t", "\r"], true)
                    && !preg_match('/^[+-]\d[\d\s-]*$/', $trimmedLead)
                ) {
                    $str = "'" . $str;
                }
                $sanitised[] = $str;
            }
            fputcsv($out, $sanitised);
        }
        fclose($out);
    }
    exit;
}

/** Format a UTC MySQL datetime string for compact admin table display. */
function admin_fmt_dt(?string $utc): string
{
    $utc = trim((string) $utc);
    if ($utc === '') {
        return '—';
    }
    try {
        $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        return $dt->format('j M Y, H:i');
    } catch (Throwable) {
        return $utc;
    }
}

/** Render a Google Sheets sync status badge. */
function admin_sync_badge(string $status, ?string $error = null): string
{
    $status = strtolower(trim($status));
    $titleAttr = ($error !== null && $error !== '') ? ' title="' . e($error) . '"' : '';
    return match ($status) {
        'success', 'synced' => '<span class="adm-badge adm-badge--green"' . $titleAttr . '><i class="fa-solid fa-check" aria-hidden="true"></i> Synced</span>',
        'failed'            => '<span class="adm-badge adm-badge--red"' . $titleAttr . '><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Failed</span>',
        default             => '<span class="adm-badge adm-badge--gold"' . $titleAttr . '><i class="fa-regular fa-clock" aria-hidden="true"></i> Pending</span>',
    };
}

/** Render an enquiry / application status badge. */
function admin_status_badge(string $status): string
{
    $norm = strtolower(trim($status));
    return match ($norm) {
        'enrolled', 'converted' => '<span class="adm-badge adm-badge--green">' . e(ucfirst($norm)) . '</span>',
        'contacted', 'interested' => '<span class="adm-badge adm-badge--blue">' . e(ucfirst($norm)) . '</span>',
        'rejected', 'not interested' => '<span class="adm-badge adm-badge--red">' . e(ucfirst($norm)) . '</span>',
        default => '<span class="adm-badge adm-badge--gold">' . e($status !== '' ? ucfirst($norm) : 'New') . '</span>',
    };
}

/** Render a location source badge (GPS / IP / Manual). */
function admin_source_badge(?string $source): string
{
    $norm = strtolower(trim((string) $source));
    return match ($norm) {
        'gps', 'auto' => '<span class="adm-badge adm-badge--green"><i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i> GPS</span>',
        'ip'          => '<span class="adm-badge adm-badge--blue"><i class="fa-solid fa-globe" aria-hidden="true"></i> IP</span>',
        'pincode'     => '<span class="adm-badge adm-badge--gold"><i class="fa-solid fa-map-pin" aria-hidden="true"></i> PIN</span>',
        default       => '<span class="adm-badge"><i class="fa-regular fa-keyboard" aria-hidden="true"></i> Manual</span>',
    };
}

/** Human-readable location source label for details modal & exports. */
function admin_source_label(?string $source): string
{
    return match (strtolower(trim((string) $source))) {
        'gps', 'auto' => 'GPS (Browser Geolocation)',
        'pincode'     => 'Pincode / Postal Lookup',
        'ip'          => 'IP Geolocation',
        default       => 'Manual Entry',
    };
}

/**
 * Render the shared Lead Details Popup Modal (Eye action) + Delete Confirmation Modal (Trash action).
 */
function admin_render_lead_modals(string $selfPath, string $returnTo, string $recordNoun = 'registration'): void
{
    ?>
    <!-- User / Lead Details Modal -->
    <div class="adm-modal-backdrop" id="admLeadModal" role="dialog" aria-modal="true" aria-labelledby="admModalName" hidden>
        <div class="adm-modal">
            <div class="adm-modal__head">
                <div class="adm-modal__profile">
                    <div class="adm-modal__avatar" id="admModalAvatar" aria-hidden="true">JA</div>
                    <div class="adm-modal__title-wrap">
                        <div class="adm-modal__eyebrow" id="admModalEyebrow">MASTERCLASS REGISTRATION</div>
                        <h2 class="adm-modal__name" id="admModalName">—</h2>
                        <div class="adm-modal__meta">
                            <span class="adm-modal__id" id="admModalId">ID #0</span>
                            <span class="adm-badge" id="admModalStatusBadge">New</span>
                            <span class="adm-badge" id="admModalSyncBadge">Pending</span>
                        </div>
                    </div>
                </div>
                <button type="button" class="adm-modal__close" data-modal-close aria-label="Close details modal" title="Close">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>

            <div class="adm-modal__body">
                <section class="adm-modal__section">
                    <h3 class="adm-modal__sec-title"><i class="fa-regular fa-user" aria-hidden="true"></i> Personal Information</h3>
                    <div class="adm-modal__grid">
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Full name</span>
                            <span class="adm-modal__val" id="admModalFullName">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Email address</span>
                            <span class="adm-modal__val" id="admModalEmail">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Phone / WhatsApp number</span>
                            <span class="adm-modal__val" id="admModalPhone">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Record ID</span>
                            <span class="adm-modal__val" id="admModalRecordId">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Specialization</span>
                            <span class="adm-modal__val" id="admModalSpec">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label" id="admModalExtraPersonalLabel">Details</span>
                            <span class="adm-modal__val" id="admModalExtraPersonalVal">—</span>
                        </div>
                    </div>
                </section>

                <section class="adm-modal__section">
                    <h3 class="adm-modal__sec-title"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Address &amp; Location</h3>
                    <div class="adm-modal__grid">
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Country / Region</span>
                            <span class="adm-modal__val" id="admModalCountry">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">State</span>
                            <span class="adm-modal__val" id="admModalState">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">City</span>
                            <span class="adm-modal__val" id="admModalCity">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Postal / ZIP code</span>
                            <span class="adm-modal__val" id="admModalPincode">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Timezone</span>
                            <span class="adm-modal__val" id="admModalTimezone">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Location source</span>
                            <span class="adm-modal__val" id="admModalLocSource">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Coordinates</span>
                            <span class="adm-modal__val adm-mono" id="admModalCoords">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">IP address</span>
                            <span class="adm-modal__val adm-mono" id="admModalIp">—</span>
                        </div>
                    </div>
                </section>

                <section class="adm-modal__section">
                    <h3 class="adm-modal__sec-title"><i class="fa-regular fa-clipboard" aria-hidden="true"></i> <span id="admModalSec3Title">Registration Information</span></h3>
                    <div class="adm-modal__grid">
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Registration date &amp; time (UTC)</span>
                            <span class="adm-modal__val" id="admModalCreatedAt">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Submission ID</span>
                            <span class="adm-modal__val" id="admModalRegId2">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label" id="admModalProgramLabel">Selected Masterclass</span>
                            <span class="adm-modal__val" id="admModalProgramVal">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label" id="admModalScheduleLabel">Session schedule</span>
                            <span class="adm-modal__val" id="admModalScheduleVal">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Current status</span>
                            <span class="adm-modal__val" id="admModalStatusText">—</span>
                        </div>
                        <div class="adm-modal__item">
                            <span class="adm-modal__label">Google Sheet sync</span>
                            <span class="adm-modal__val" id="admModalSyncText">—</span>
                        </div>
                    </div>

                    <div class="adm-modal__sync-alert" id="admModalSyncAlert" hidden>
                        <div class="adm-modal__sync-err" id="admModalSyncError"></div>
                        <form method="post" action="<?= e($selfPath) ?>" class="adm-inline-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="retry_sync">
                            <input type="hidden" name="id" id="admModalRetryId" value="">
                            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <button type="submit" class="adm-btn adm-btn--primary adm-btn--sm">
                                <i class="fa-solid fa-rotate" aria-hidden="true"></i> Retry sync
                            </button>
                        </form>
                    </div>
                </section>
            </div>

            <div class="adm-modal__foot">
                <button type="button" class="adm-btn adm-btn--sm" data-modal-close>Close</button>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="adm-modal-backdrop" id="admDeleteModal" role="dialog" aria-modal="true" aria-labelledby="admDeleteModalTitle" hidden>
        <div class="adm-modal adm-modal--confirm">
            <div class="adm-modal__head">
                <div class="adm-modal__profile">
                    <div class="adm-modal__avatar adm-modal__avatar--danger" aria-hidden="true">
                        <i class="fa-solid fa-trash-can"></i>
                    </div>
                    <div class="adm-modal__title-wrap">
                        <div class="adm-modal__eyebrow">CONFIRM DELETION</div>
                        <h2 class="adm-modal__name" id="admDeleteModalTitle">Delete <?= e($recordNoun) ?>?</h2>
                    </div>
                </div>
                <button type="button" class="adm-modal__close" data-modal-close aria-label="Cancel deletion" title="Close">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <div class="adm-modal__body">
                <p style="margin:0;font-size:13.75px;color:var(--adm-text-secondary);line-height:1.55">
                    Are you sure you want to permanently delete <?= e($recordNoun) ?> <strong id="admDeleteRecordLabel" style="color:var(--adm-text)">#0</strong> from the database? This action cannot be undone.
                </p>
            </div>
            <div class="adm-modal__foot">
                <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-modal-close>Cancel</button>
                <form method="post" action="<?= e($selfPath) ?>" id="admDeleteForm" class="adm-inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" id="admDeleteIdInput" value="">
                    <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                    <button type="submit" class="adm-btn adm-btn--danger-solid adm-btn--sm">
                        <i class="fa-solid fa-trash-can" aria-hidden="true"></i> Delete permanently
                    </button>
                </form>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Open the admin HTML document, sidebar, topbar (with Light/Dark theme toggle), and flash alerts.
 *
 * @param array<string, ?string> $breadcrumbs Map of label => href (null for current page)
 */
function admin_layout_start(string $title, string $activeNav, array $breadcrumbs = []): void
{
    $admin = require_admin();
    if (!admin_session_valid()) {
        admin_logout();
        redirect('/admin/login.php');
    }

    $username = (string) ($admin['username'] ?? 'Admin');
    $initial = strtoupper(mb_substr($username, 0, 1)) ?: 'A';

    $navSections = [
        'Overview' => [
            'dashboard' => ['Dashboard', '/admin/dashboard.php', 'fa-gauge-high'],
        ],
        'Submissions' => [
            'enquiries'    => ['Masterclass Enquiries', '/admin/enquiries.php', 'fa-user-plus'],
            'applications' => ['Course Applications', '/admin/applications.php', 'fa-file-signature'],
        ],
        'Scheduling' => [
            'masterclasses'     => ['Masterclasses', '/admin/masterclasses.php', 'fa-calendar-days'],
            'country-schedules' => ['Country Schedules', '/admin/country-schedules.php', 'fa-earth-americas'],
        ],
        'System' => [
            'settings' => ['Settings & Sync', '/admin/settings.php', 'fa-sliders'],
        ],
    ];

    $flashes = admin_pull_flashes();
    $cookieTheme = ($_COOKIE['ja_admin_theme'] ?? '') === 'light' ? 'light' : 'dark';
    $cookieSidebar = ($_COOKIE['ja_admin_sidebar'] ?? '') === 'collapsed' ? 'collapsed' : 'expanded';
    $isCollapsed = $cookieSidebar === 'collapsed';
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($cookieTheme) ?>" data-sidebar="<?= e($cookieSidebar) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> — Jovens Academy Admin</title>
    <script src="/assets/js/admin-init.js"></script>
    <link rel="stylesheet" href="/vendor/fonts/fonts.css">
    <link rel="stylesheet" href="/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="/assets/css/admin.css">
</head>
<body class="adm-body">
<div class="adm-shell">
    <aside class="adm-sidebar" id="admSidebar" aria-label="Admin navigation">
        <a class="adm-brand" href="/admin/dashboard.php" title="Jovens Academy Admin">
            <span class="adm-brand__mark" aria-hidden="true">JA</span>
            <span class="adm-brand__logo-wrap">
                <img src="/images/jovens-academy-logo.svg" alt="Jovens Academy" width="126" height="28">
                <span class="adm-brand__tag">Admin</span>
            </span>
        </a>

        <nav class="adm-nav">
            <?php foreach ($navSections as $sectionLabel => $items): ?>
                <div class="adm-nav__label"><span><?= e($sectionLabel) ?></span></div>
                <?php foreach ($items as $key => [$label, $href, $icon]): ?>
                    <?php $isActive = ($activeNav === $key) || ($activeNav === 'country_schedules' && $key === 'country-schedules'); ?>
                    <a class="adm-nav__link<?= $isActive ? ' is-active' : '' ?>" href="<?= e($href) ?>" title="<?= e($label) ?>" data-tooltip="<?= e($label) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                        <i class="fa-solid <?= e($icon) ?>" aria-hidden="true"></i>
                        <span class="adm-nav__text"><?= e($label) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>

        <div class="adm-sidebar__foot">
            <a class="adm-nav__link adm-nav__link--foot" href="/" target="_blank" rel="noopener" title="View live site" data-tooltip="View live site">
                <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                <span class="adm-nav__text">View live site</span>
            </a>
            <form method="post" action="/admin/logout.php" class="adm-logout-form">
                <?= csrf_field() ?>
                <button type="submit" class="adm-nav__link adm-nav__link--foot adm-nav__link--btn" title="Sign out" data-tooltip="Sign out">
                    <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                    <span class="adm-nav__text">Sign out</span>
                </button>
            </form>
        </div>
    </aside>
    <div class="adm-backdrop" id="admSidebarBackdrop" aria-hidden="true"></div>

    <div class="adm-main">
        <header class="adm-topbar">
            <div class="adm-topbar__left">
                <button type="button" class="adm-topbar__toggle" id="admSidebarToggle" aria-label="Toggle sidebar navigation" aria-controls="admSidebar" aria-expanded="<?= $isCollapsed ? 'false' : 'true' ?>" title="<?= $isCollapsed ? 'Expand sidebar' : 'Collapse sidebar' ?>">
                    <i class="fa-solid fa-bars" aria-hidden="true"></i>
                </button>

                <div class="adm-topbar__titles">
                    <h1 class="adm-topbar__title"><?= e($title) ?></h1>
                    <?php if ($breadcrumbs): ?>
                    <ol class="adm-crumbs" aria-label="Breadcrumb">
                        <li><a href="/admin/dashboard.php">Home</a></li>
                        <?php foreach ($breadcrumbs as $crumbLabel => $crumbHref): ?>
                            <li>
                                <?php if ($crumbHref !== null && $crumbHref !== ''): ?>
                                    <a href="<?= e($crumbHref) ?>"><?= e((string) $crumbLabel) ?></a>
                                <?php else: ?>
                                    <span aria-current="page"><?= e((string) $crumbLabel) ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <?php endif; ?>
                </div>
            </div>

            <div class="adm-user">
                <a href="/" target="_blank" rel="noopener" class="adm-btn adm-btn--ghost adm-btn--sm adm-topbar__site-link" title="Open public website">
                    <i class="fa-solid fa-globe" aria-hidden="true"></i>
                    <span>Live site</span>
                </a>
                <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm adm-theme-toggle" id="admThemeToggle" aria-label="Switch color theme" aria-pressed="<?= $cookieTheme === 'light' ? 'true' : 'false' ?>" title="<?= $cookieTheme === 'dark' ? 'Switch to Light theme' : 'Switch to Dark theme' ?>">
                    <i class="fa-solid fa-sun adm-theme-toggle__sun" aria-hidden="true"></i>
                    <i class="fa-solid fa-moon adm-theme-toggle__moon" aria-hidden="true"></i>
                    <span id="admThemeLabel"><?= $cookieTheme === 'dark' ? 'Light' : 'Dark' ?></span>
                </button>
                <div class="adm-user__chip" title="Signed in as <?= e($username) ?>">
                    <span class="adm-user__avatar" aria-hidden="true"><?= e($initial) ?></span>
                    <span class="adm-user__name"><?= e($username) ?></span>
                </div>
            </div>
        </header>

        <main class="adm-content" id="admMainContent">
            <?php foreach ($flashes as $f): ?>
                <?php
                $fType = (string) ($f['type'] ?? 'info');
                $cls = $fType === 'success' ? 'adm-alert--success' : ($fType === 'error' ? 'adm-alert--error' : '');
                $ico = $fType === 'success' ? 'fa-circle-check' : ($fType === 'error' ? 'fa-circle-exclamation' : 'fa-circle-info');
                ?>
                <div class="adm-alert <?= e($cls) ?>" role="alert">
                    <i class="fa-solid <?= e($ico) ?>" aria-hidden="true"></i>
                    <span><?= e((string) ($f['message'] ?? '')) ?></span>
                </div>
            <?php endforeach; ?>
    <?php
}

/** Close the admin layout shell. */
function admin_layout_end(): void
{
    ?>
        </main>
    </div>
</div>
<script src="/assets/js/admin.js" defer></script>
</body>
</html>
    <?php
}
