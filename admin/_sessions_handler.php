<?php
/**
 * Shared masterclass-session CRUD handler + schedule table renderer for
 * admin/masterclasses.php and admin/country-schedules.php.
 */
declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(403);
    exit;
}

const ADMIN_SESSION_COUNTRIES = ['India', 'USA', 'Canada'];

/** @return array{ok:true,data:array{country:string,country_code:string,region:string,title:string,session_date:string,start_time:string,timezone:string,sort_order:int,is_active:int}}|array{ok:false,errors:list<string>} */
function admin_validate_session_input(array $src, string $forcedCountry = ''): array
{
    $errors = [];
    $country = canonical_country(input_str($src, 'country', 30));
    if ($forcedCountry !== '') {
        $country = $forcedCountry;
    }
    if ($country === null || !in_array($country, ADMIN_SESSION_COUNTRIES, true)) {
        $errors[] = 'Country must be India, USA or Canada.';
        $country = 'India';
    }

    $title = input_str($src, 'title', 150);
    if (mb_strlen($title) < 2 || mb_strlen($title) > 150) {
        $errors[] = 'Title must be between 2 and 150 characters.';
    }

    $region = input_str($src, 'region', 100);
    if (mb_strlen($region) > 100) {
        $errors[] = 'Region must be 100 characters or fewer.';
    }

    $date = input_str($src, 'session_date', 10);
    $dt = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        $errors[] = 'Session date must be a valid date (YYYY-MM-DD).';
    }

    $time = input_str($src, 'start_time', 8);
    if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $time, $m)) {
        $time = $m[1] . ':' . $m[2] . ':' . ($m[3] ?? '00');
    } else {
        $errors[] = 'Start time must be a valid 24-hour time (HH:MM).';
    }

    $timezone = input_str($src, 'timezone', 64);
    if (!in_array($timezone, timezones_for_country($country), true)) {
        $errors[] = 'Timezone must be one of the supported timezones for ' . country_label($country) . '.';
    }

    $sortRaw = input_str($src, 'sort_order', 6);
    if ($sortRaw === '') {
        $sortOrder = 0;
    } elseif (preg_match('/^\d{1,4}$/', $sortRaw)) {
        $sortOrder = (int) $sortRaw;
    } else {
        $sortOrder = 0;
        $errors[] = 'Sort order must be a whole number between 0 and 9999.';
    }

    $isActive = !empty($src['is_active']) ? 1 : 0;

    if ($errors) {
        return ['ok' => false, 'errors' => $errors];
    }

    return ['ok' => true, 'data' => [
        'country'      => $country,
        'country_code' => country_code_for($country),
        'region'       => $region,
        'title'        => $title,
        'session_date' => $date,
        'start_time'   => $time,
        'timezone'     => $timezone,
        'sort_order'   => $sortOrder,
        'is_active'    => $isActive,
    ]];
}

/**
 * Process POST actions (create / update / toggle / delete) and redirect back.
 * On GET this is a no-op.
 */
function admin_handle_session_actions(string $returnPath, string $defaultTab = 'India'): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    $admin = admin_user();
    if (!$admin) {
        redirect('/admin/login.php');
    }
    admin_require_post_csrf($returnPath);
    $pdo = db();
    $back = admin_safe_return($returnPath);
    $action = input_str($_POST, 'action', 30);
    $id = input_int($_POST, 'id');

    if ($action === 'create') {
        $v = admin_validate_session_input($_POST);
        if (!$v['ok']) {
            $_SESSION['admin_sessions_old'] = [
                'country' => input_str($_POST, 'country', 30), 'region' => input_str($_POST, 'region', 100),
                'title' => input_str($_POST, 'title', 150), 'session_date' => input_str($_POST, 'session_date', 10),
                'start_time' => input_str($_POST, 'start_time', 8), 'timezone' => input_str($_POST, 'timezone', 64),
                'sort_order' => input_str($_POST, 'sort_order', 6), 'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            ];
            admin_flash('error', 'Could not add session: ' . implode(' ', $v['errors']));
            admin_redirect($back);
        }
        $d = $v['data'];
        $pdo->prepare(
            'INSERT INTO masterclass_sessions (country_code, country, region, title, session_date, start_time, timezone, is_active, sort_order, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $d['country_code'], $d['country'], $d['region'], $d['title'], $d['session_date'], $d['start_time'],
            $d['timezone'], $d['is_active'], $d['sort_order'], now_utc(), now_utc(),
        ]);
        $newId = (int) $pdo->lastInsertId();
        admin_log_activity((int) $admin['id'], 'masterclass.create', 'masterclass_session', $newId, [
            'country' => $d['country'], 'title' => $d['title'], 'date' => $d['session_date'], 'time' => $d['start_time'], 'timezone' => $d['timezone'],
        ]);
        admin_flash('success', 'Masterclass session added for ' . country_label($d['country']) . '.');
        admin_redirect($back);
    }

    if (in_array($action, ['update', 'toggle', 'delete'], true)) {
        if (!$id) {
            admin_flash('error', 'Missing session id.');
            admin_redirect($back);
        }
        $stmt = $pdo->prepare('SELECT * FROM masterclass_sessions WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            admin_flash('error', 'Masterclass session not found.');
            admin_redirect($back);
        }
        $rowCountry = (string) $row['country'];

        if ($action === 'update') {
            $v = admin_validate_session_input($_POST, in_array($rowCountry, ADMIN_SESSION_COUNTRIES, true) ? $rowCountry : '');
            if (!$v['ok']) {
                admin_flash('error', 'Could not save session: ' . implode(' ', $v['errors']));
                admin_redirect($back);
            }
            $d = $v['data'];
            $pdo->prepare(
                'UPDATE masterclass_sessions SET region = ?, title = ?, session_date = ?, start_time = ?, timezone = ?, is_active = ?, sort_order = ?, updated_at = ? WHERE id = ?'
            )->execute([$d['region'], $d['title'], $d['session_date'], $d['start_time'], $d['timezone'], $d['is_active'], $d['sort_order'], now_utc(), $id]);
            admin_log_activity((int) $admin['id'], 'masterclass.update', 'masterclass_session', $id, [
                'country' => $rowCountry, 'title' => $d['title'], 'date' => $d['session_date'], 'time' => $d['start_time'], 'timezone' => $d['timezone'], 'active' => $d['is_active'],
            ]);
            admin_flash('success', 'Session #' . $id . ' updated.');
            admin_redirect($back);
        }

        if ($action === 'toggle') {
            $newState = ((int) $row['is_active'] === 1) ? 0 : 1;
            $pdo->prepare('UPDATE masterclass_sessions SET is_active = ?, updated_at = ? WHERE id = ?')->execute([$newState, now_utc(), $id]);
            admin_log_activity((int) $admin['id'], 'masterclass.toggle', 'masterclass_session', $id, ['country' => $rowCountry, 'is_active' => $newState]);
            admin_flash('success', 'Session #' . $id . ' ' . ($newState ? 'activated' : 'deactivated') . '.');
            admin_redirect($back);
        }

        if ($action === 'delete') {
            $cnt = $pdo->prepare('SELECT COUNT(*) FROM masterclass_registrations WHERE masterclass_session_id = ?');
            $cnt->execute([$id]);
            $n = (int) $cnt->fetchColumn();
            if ($n > 0) {
                admin_flash('error', 'Cannot delete session #' . $id . ': ' . $n . ' registration(s) reference it. Deactivate it instead.');
                admin_redirect($back);
            }
            $pdo->prepare('DELETE FROM masterclass_sessions WHERE id = ?')->execute([$id]);
            admin_log_activity((int) $admin['id'], 'masterclass.delete', 'masterclass_session', $id, [
                'country' => $rowCountry, 'title' => (string) $row['title'], 'date' => (string) $row['session_date'],
            ]);
            admin_flash('success', 'Session #' . $id . ' deleted.');
            admin_redirect($back);
        }
    }

    admin_flash('error', 'Unknown action.');
    admin_redirect($back);
}

/** Active tab from ?tab=India|USA|Canada. */
function admin_session_tab(string $default = 'India'): string
{
    $tab = input_str($_GET, 'tab', 20);
    return in_array($tab, ADMIN_SESSION_COUNTRIES, true) ? $tab : $default;
}

/**
 * Editable single-line table of all sessions for one country.
 * Uses HTML5 `form="sess-{id}"` so every input/select sits in its own `<td>`
 * directly aligned under its `<th>` header, with Save / Deactivate / Delete on one line.
 *
 * @param list<array<string,mixed>> $sessions
 */
function admin_render_sessions_table(string $country, array $sessions, string $selfPath, string $returnTo): void
{
    $tzOptionsBase = timezones_for_country($country);
    ?>
    <div class="adm-table-wrap">
        <table class="adm-table adm-schedule-table">
            <thead>
                <tr>
                    <th class="col-id">ID</th>
                    <th class="col-title">Title</th>
                    <th class="col-region">Region</th>
                    <th class="col-date">Date</th>
                    <th class="col-time">Start time</th>
                    <th class="col-tz">Timezone</th>
                    <th class="col-order">Order</th>
                    <th class="col-active">Active</th>
                    <th class="col-actions is-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$sessions): ?>
                <tr>
                    <td colspan="9"><div class="adm-empty">No sessions for <?= e(country_label($country)) ?> yet. Add the first one below.</div></td>
                </tr>
                <?php endif; ?>
                <?php foreach ($sessions as $s):
                    $sid = (int) $s['id'];
                    $formId = 'sess-' . $sid;
                    $tz = (string) $s['timezone'];
                    $tzList = in_array($tz, $tzOptionsBase, true) ? $tzOptionsBase : array_merge([$tz], $tzOptionsBase);
                    $isActive = (int) $s['is_active'] === 1;
                ?>
                <tr class="<?= $isActive ? '' : 'is-inactive-row' ?>">
                    <td class="col-id">
                        <span class="adm-id-pill">#<?= e((string) $sid) ?></span>
                    </td>
                    <td class="col-title">
                        <label class="adm-visually-hidden" for="t-<?= e((string) $sid) ?>">Title</label>
                        <input class="adm-input adm-sched-input" form="<?= e($formId) ?>" id="t-<?= e((string) $sid) ?>" type="text" name="title" value="<?= e((string) $s['title']) ?>" maxlength="150" required>
                    </td>
                    <td class="col-region">
                        <label class="adm-visually-hidden" for="r-<?= e((string) $sid) ?>">Region</label>
                        <input class="adm-input adm-sched-input" form="<?= e($formId) ?>" id="r-<?= e((string) $sid) ?>" type="text" name="region" value="<?= e((string) $s['region']) ?>" maxlength="100" placeholder="Optional">
                    </td>
                    <td class="col-date">
                        <label class="adm-visually-hidden" for="d-<?= e((string) $sid) ?>">Date</label>
                        <input class="adm-input adm-sched-input" form="<?= e($formId) ?>" id="d-<?= e((string) $sid) ?>" type="date" name="session_date" value="<?= e((string) $s['session_date']) ?>" required>
                    </td>
                    <td class="col-time">
                        <label class="adm-visually-hidden" for="tm-<?= e((string) $sid) ?>">Start time</label>
                        <input class="adm-input adm-sched-input" form="<?= e($formId) ?>" id="tm-<?= e((string) $sid) ?>" type="time" name="start_time" value="<?= e(substr((string) $s['start_time'], 0, 5)) ?>" required>
                    </td>
                    <td class="col-tz">
                        <label class="adm-visually-hidden" for="tz-<?= e((string) $sid) ?>">Timezone</label>
                        <select class="adm-select adm-sched-input" form="<?= e($formId) ?>" id="tz-<?= e((string) $sid) ?>" name="timezone" required>
                            <?php foreach ($tzList as $opt): ?>
                            <option value="<?= e($opt) ?>"<?= $opt === $tz ? ' selected' : '' ?>><?= e(timezone_abbrev($opt) . ' — ' . $opt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td class="col-order">
                        <label class="adm-visually-hidden" for="o-<?= e((string) $sid) ?>">Sort order</label>
                        <input class="adm-input adm-sched-input adm-sched-input--order" form="<?= e($formId) ?>" id="o-<?= e((string) $sid) ?>" type="number" name="sort_order" value="<?= e((string) $s['sort_order']) ?>" min="0" max="9999" step="1">
                    </td>
                    <td class="col-active">
                        <label class="adm-check adm-sched-active-toggle">
                            <input type="checkbox" form="<?= e($formId) ?>" name="is_active" value="1"<?= $isActive ? ' checked' : '' ?>>
                            <span class="adm-badge <?= $isActive ? 'adm-badge--green' : '' ?>"><?= $isActive ? 'Active' : 'Paused' ?></span>
                        </label>
                    </td>
                    <td class="col-actions is-right">
                        <div class="adm-sched-actions">
                            <form method="post" action="<?= e($selfPath) ?>" id="<?= e($formId) ?>" class="adm-inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="id" value="<?= e((string) $sid) ?>">
                                <input type="hidden" name="country" value="<?= e($country) ?>">
                                <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                <button type="submit" class="adm-btn adm-btn--primary adm-btn--sm" title="Save changes to session #<?= e((string) $sid) ?>">
                                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save
                                </button>
                            </form>
                            <form method="post" action="<?= e($selfPath) ?>" class="adm-inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= e((string) $sid) ?>">
                                <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                <button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm" title="<?= $isActive ? 'Deactivate session' : 'Activate session' ?>">
                                    <i class="fa-solid <?= $isActive ? 'fa-toggle-on' : 'fa-toggle-off' ?>" aria-hidden="true"></i>
                                    <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                            <form method="post" action="<?= e($selfPath) ?>" class="adm-inline-form" data-confirm="Delete session #<?= e((string) $sid) ?> (<?= e((string) $s['title']) ?>)? This cannot be undone.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= e((string) $sid) ?>">
                                <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                <button type="submit" class="adm-btn adm-btn--danger adm-btn--sm" title="Delete session #<?= e((string) $sid) ?>">
                                    <i class="fa-regular fa-trash-can" aria-hidden="true"></i> Delete
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}

/** "Add a new session" form for a country (repopulated from old input after an error). */
function admin_render_add_session_form(string $country, string $selfPath, string $returnTo): void
{
    $old = $_SESSION['admin_sessions_old'] ?? null;
    unset($_SESSION['admin_sessions_old']);
    $oldCountry = is_array($old) ? (canonical_country((string) ($old['country'] ?? '')) ?? '') : '';
    $useOld = is_array($old) && $oldCountry === $country;
    $val = static fn(string $k, string $d = ''): string => $useOld ? (string) ($old[$k] ?? $d) : $d;
    $tzOptions = timezones_for_country($country);
    $selectedTz = $val('timezone', $tzOptions[0] ?? '');
    if (!in_array($selectedTz, $tzOptions, true)) {
        $selectedTz = $tzOptions[0] ?? '';
    }
    $slug = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $country) ?: 'c');
    ?>
    <form method="post" action="<?= e($selfPath) ?>" class="adm-sched-add">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <input type="hidden" name="country" value="<?= e($country) ?>">
        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
        <div class="adm-field adm-field--wide">
            <label for="new-title-<?= e($slug) ?>">Title</label>
            <input class="adm-input" id="new-title-<?= e($slug) ?>" type="text" name="title" value="<?= e($val('title')) ?>" maxlength="150" placeholder="Music Production Masterclass" required>
        </div>
        <div class="adm-field">
            <label for="new-region-<?= e($slug) ?>">Region (optional)</label>
            <input class="adm-input" id="new-region-<?= e($slug) ?>" type="text" name="region" value="<?= e($val('region')) ?>" maxlength="100" placeholder="e.g. <?= $country === 'USA' ? 'East Coast' : ($country === 'Canada' ? 'Eastern' : 'All India') ?>">
        </div>
        <div class="adm-field">
            <label for="new-date-<?= e($slug) ?>">Date</label>
            <input class="adm-input" id="new-date-<?= e($slug) ?>" type="date" name="session_date" value="<?= e($val('session_date')) ?>" required>
        </div>
        <div class="adm-field">
            <label for="new-time-<?= e($slug) ?>">Start time</label>
            <input class="adm-input" id="new-time-<?= e($slug) ?>" type="time" name="start_time" value="<?= e($val('start_time')) ?>" required>
        </div>
        <div class="adm-field">
            <label for="new-tz-<?= e($slug) ?>">Timezone (<?= e(country_label($country)) ?>)</label>
            <select class="adm-select" id="new-tz-<?= e($slug) ?>" name="timezone" required>
                <?php foreach ($tzOptions as $tz): ?>
                <option value="<?= e($tz) ?>"<?= $tz === $selectedTz ? ' selected' : '' ?>><?= e(timezone_abbrev($tz) . ' — ' . $tz) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="adm-field">
            <label for="new-order-<?= e($slug) ?>">Sort order</label>
            <input class="adm-input" id="new-order-<?= e($slug) ?>" type="number" name="sort_order" value="<?= e($val('sort_order', '0')) ?>" min="0" max="9999" step="1">
        </div>
        <div class="adm-field adm-field--check">
            <label class="adm-check"><input type="checkbox" name="is_active" value="1"<?= (!$useOld || (int) $val('is_active', '1') === 1) ? ' checked' : '' ?>> Active (visible on public page)</label>
        </div>
        <div class="adm-sched-add__foot">
            <button type="submit" class="adm-btn adm-btn--primary adm-btn--sm">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Add session
            </button>
        </div>
    </form>
    <?php
}

/**
 * Tabs for India / USA / Canada.
 *
 * @param array<string,int> $counts
 */
function admin_render_country_tabs(string $selfPath, string $activeTab, array $counts): void
{
    ?>
    <div class="adm-tabs" role="tablist" aria-label="Country schedules">
        <?php foreach (ADMIN_SESSION_COUNTRIES as $c): ?>
        <a class="adm-tab<?= $c === $activeTab ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $c === $activeTab ? 'true' : 'false' ?>" href="<?= e($selfPath . '?tab=' . rawurlencode($c)) ?>">
            <?= e(country_label($c)) ?> <span class="adm-tab__count"><?= e((string) ($counts[$c] ?? 0)) ?></span>
        </a>
        <?php endforeach; ?>
    </div>
    <?php
}

/** Fetch all sessions for a country, soonest first for upcoming, past last. */
function admin_fetch_country_sessions(string $country): array
{
    $stmt = db()->prepare('SELECT * FROM masterclass_sessions WHERE country = ? ORDER BY (session_date < ?) ASC, session_date ASC, start_time ASC, sort_order ASC, id ASC');
    $stmt->execute([$country, gmdate('Y-m-d')]);
    return $stmt->fetchAll();
}
