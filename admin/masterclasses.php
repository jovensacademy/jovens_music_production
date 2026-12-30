<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once BASE_PATH . '/includes/auth.php';
require_once __DIR__ . '/_layout.php';

requireAdminAuth();
$pdo = getDbConnection();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $title = sanitizeText($_POST['title'] ?? '', 200);
        $instructor = sanitizeText($_POST['instructor_name'] ?? 'Jovens Academy Faculty', 150);
        $desc = sanitizeText($_POST['description'] ?? '', 2000);
        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $title) ?? '', '-')) . '-' . time();
        if ($title !== '') {
            $pdo->prepare('INSERT INTO masterclasses (title, slug, instructor_name, description, is_active, registration_enabled) VALUES (?, ?, ?, ?, 1, 1)')
                ->execute([$title, $slug, $instructor, $desc]);
            $msg = 'Masterclass created successfully.';
        }
    } elseif ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        $field = ($_POST['field'] ?? '') === 'registration_enabled' ? 'registration_enabled' : 'is_active';
        $pdo->prepare("UPDATE masterclasses SET {$field} = IF({$field} = 1, 0, 1) WHERE id = ?")->execute([$id]);
        $msg = 'Masterclass updated.';
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM masterclasses WHERE id = ?')->execute([$id]);
            $msg = 'Masterclass deleted.';
        } catch (Throwable $e) {
            $msg = 'Cannot delete masterclass with existing enquiries. Deactivate it instead.';
        }
    }
}

$masterclasses = $pdo->query('SELECT * FROM masterclasses ORDER BY id DESC')->fetchAll();
renderAdminHeader('Masterclass Management', 'masterclasses');
?>
<?php if ($msg !== ''): ?>
    <div class="alert alert-info py-2 small"><?= e($msg) ?></div>
<?php endif; ?>

<div class="ja-panel p-3 mb-4">
    <h2 class="h6 text-warning mb-3">Create New Masterclass</h2>
    <form method="POST" class="row g-2">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create">
        <div class="col-md-4">
            <input type="text" name="title" class="form-control form-control-sm" placeholder="Masterclass Title" required>
        </div>
        <div class="col-md-3">
            <input type="text" name="instructor_name" class="form-control form-control-sm" placeholder="Instructor Name" value="Jovens Academy Faculty" required>
        </div>
        <div class="col-md-3">
            <input type="text" name="description" class="form-control form-control-sm" placeholder="Short description">
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-sm btn-warning w-100">Create</button>
        </div>
    </form>
</div>

<div class="ja-panel p-3">
    <div class="table-responsive">
        <table class="table table-dark-ja table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Title</th>
                    <th>Instructor</th>
                    <th>Active</th>
                    <th>Registration</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($masterclasses as $m): ?>
                    <tr>
                        <td>#<?= (int) $m['id'] ?></td>
                        <td>
                            <div class="fw-semibold"><?= e($m['title']) ?></div>
                            <div class="small text-secondary"><?= e($m['description']) ?></div>
                        </td>
                        <td><?= e($m['instructor_name']) ?></td>
                        <td>
                            <form method="POST" class="d-inline">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="field" value="is_active">
                                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                <button class="btn btn-xs btn-sm <?= $m['is_active'] ? 'btn-success' : 'btn-secondary' ?>">
                                    <?= $m['is_active'] ? 'Active' : 'Inactive' ?>
                                </button>
                            </form>
                        </td>
                        <td>
                            <form method="POST" class="d-inline">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="field" value="registration_enabled">
                                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                <button class="btn btn-xs btn-sm <?= $m['registration_enabled'] ? 'btn-info' : 'btn-outline-secondary' ?>">
                                    <?= $m['registration_enabled'] ? 'Open' : 'Closed' ?>
                                </button>
                            </form>
                        </td>
                        <td>
                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this masterclass?');">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php renderAdminFooter(); ?>
