<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('admin');
$pageTitle = 'Receptionists';

$errors = [];
$op = (string) post('op', '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'delete') {
        $id = (int) post('id', 0);
        $row = db_one('SELECT user_id FROM receptionists WHERE id = ?', 'i', [$id]);
        if ($row) {
            db_exec('DELETE FROM users WHERE id = ?', 'i', [(int)$row['user_id']]);
            logActivity('receptionist.delete', 'Deleted receptionist #' . $id . '.');
            setFlash('success', 'Receptionist deleted successfully.');
        }
        go('admin/receptionists/index.php');
    }
    if ($op === 'toggle') {
        $id = (int) post('id', 0);
        $row = db_one('SELECT u.id, u.status FROM users u JOIN receptionists r ON r.user_id = u.id WHERE r.id = ?', 'i', [$id]);
        if ($row) {
            $new = $row['status'] === 'active' ? 'inactive' : 'active';
            db_exec('UPDATE users SET status = ? WHERE id = ?', 'ss', [$new, (int)$row['id']]);
            setFlash('success', 'Receptionist status updated.');
        }
        go('admin/receptionists/index.php');
    }
    [$errors, $v] = validate(['name' => ['required', 'min:2'], 'email' => ['required', 'email'], 'phone' => [], 'shift' => ['max:60']], $_POST);
    $editId = (int) post('id', 0);
    $email = strtolower($v['email']);
    $dupe = db_one('SELECT id FROM users WHERE email = ?' . ($editId ? ' AND id <> (SELECT user_id FROM receptionists WHERE id = ?)' : ''), $editId ? 'si' : 's', $editId ? [$email, $editId] : [$email]);
    if ($dupe) { $errors['email'] = 'Email address is already in use.'; }
    if ($op === 'create' && (string) post('password', '') === '') { $errors['password'] = 'A temporary password is required.'; }
    if (mb_strlen((string) post('password', '')) > 0 && mb_strlen((string) post('password', '')) < 8) { $errors['password'] = 'Password must be at least 8 characters.'; }

    if (!$errors) {
        db_begin();
        try {
            if ($op === 'create') {
                $ins = db_exec('INSERT INTO users (name, email, password, role, phone, status) VALUES (?, ?, ?, "receptionist", ?, ?)',
                    'sssss', [$v['name'], $email, password_hash((string) post('password'), PASSWORD_BCRYPT, ['cost' => 11]), $v['phone'], (string) post('status', 'active')]);
                db_exec('INSERT INTO receptionists (user_id, shift) VALUES (?, ?)', 'is', [(int)$ins['insert_id'], $v['shift'] ?: null]);
                logActivity('receptionist.create', 'Created receptionist ' . $v['name'] . '.');
                setFlash('success', 'Receptionist added successfully.');
            } else {
                $row = db_one('SELECT user_id FROM receptionists WHERE id = ?', 'i', [$editId]);
                if (!$row) { throw new RuntimeException('Receptionist not found.'); }
                db_exec('UPDATE users SET name = ?, email = ?, phone = ?, status = ? WHERE id = ?', 'ssssi', [$v['name'], $email, $v['phone'], (string) post('status', 'active'), (int)$row['user_id']]);
                db_exec('UPDATE receptionists SET shift = ? WHERE id = ?', 'si', [$v['shift'] ?: null, $editId]);
                if ((string) post('password', '') !== '') {
                    db_exec('UPDATE users SET password = ? WHERE id = ?', 'si', [password_hash((string) post('password'), PASSWORD_BCRYPT, ['cost' => 11]), (int)$row['user_id']]);
                }
                logActivity('receptionist.update', 'Updated receptionist #' . $editId . '.');
                setFlash('success', 'Receptionist updated successfully.');
            }
            db_commit();
            go('admin/receptionists/index.php');
        } catch (Throwable $e) {
            db_rollback();
            $errors['general'] = 'Could not save receptionist: ' . $e->getMessage();
        }
    }
}

$editing = null;
$action = (string) getv('action', '');
if ($action === 'edit' || $action === 'create') {
    $editId = (int) getv('id', 0);
    if ($action === 'edit') {
        $editing = db_one('SELECT r.*, u.name, u.email, u.phone, u.status FROM receptionists r JOIN users u ON u.id = r.user_id WHERE r.id = ?', 'i', [$editId]);
        if (!$editing) { setFlash('error', 'Receptionist not found.'); go('admin/receptionists/index.php'); }
    }
}

$search = trim((string) getv('search', ''));
$where = $search !== '' ? ' WHERE (u.name LIKE ? OR u.email LIKE ?)' : '';
$types = $search !== '' ? 'ss' : '';
$params = $search !== '' ? ["%$search%", "%$search%"] : [];
$total = db_count('SELECT COUNT(*) FROM receptionists r JOIN users u ON u.id = r.user_id' . $where, $types, $params);
$p = paginate($total, 10);
$rows = db_all('SELECT r.id, r.shift, u.name, u.email, u.phone, u.status, u.last_login_at FROM receptionists r JOIN users u ON u.id = r.user_id' . $where . ' ORDER BY u.name ASC LIMIT ? OFFSET ?', $types . 'ii', [...$params, $p['perPage'], $p['offset']]);

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading">
  <div><h1><?= $editing ? 'Edit Receptionist' : 'Receptionists' ?></h1><p>Manage front-desk staff and their access.</p></div>
  <a class="btn btn-primary btn-sm" href="<?= e(url('admin/receptionists/index.php?action=create')) ?>"><i class="bi bi-plus-lg me-1"></i>Add Receptionist</a>
</div>
<?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>

<?php if ($editing || $action === 'create'): ?>
<div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm"><?= $editing ? 'Edit receptionist' : 'New receptionist' ?></h6></div>
<div class="card-body"><form method="post" action="" class="row g-3">
  <?= csrfField() ?><input type="hidden" name="op" value="<?= $editing ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
  <div class="col-md-4"><label class="form-label">Full name *</label><input class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" name="name" value="<?= oldValue('name', $editing) ?>" required><?= fieldError($errors, 'name') ?></div>
  <div class="col-md-4"><label class="form-label">Email *</label><input type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" name="email" value="<?= oldValue('email', $editing) ?>" required><?= fieldError($errors, 'email') ?></div>
  <div class="col-md-4"><label class="form-label">Phone</label><input class="form-control" name="phone" value="<?= oldValue('phone', $editing) ?>"></div>
  <div class="col-md-4"><label class="form-label">Shift</label><input class="form-control" name="shift" value="<?= oldValue('shift', $editing) ?>" placeholder="e.g. 08:00 – 16:00"></div>
  <div class="col-md-4"><label class="form-label">Status</label><select class="form-select" name="status"><option value="active" <?= (!$editing || $editing['status'] === 'active') ? 'selected' : '' ?>>Active</option><option value="inactive" <?= ($editing && $editing['status'] === 'inactive') ? 'selected' : '' ?>>Inactive</option></select></div>
  <div class="col-md-4"><label class="form-label"><?= $editing ? 'New password (optional)' : 'Temporary password *' ?></label><input type="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" name="password" <?= $editing ? '' : 'required' ?>><?= fieldError($errors, 'password') ?></div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i><?= $editing ? 'Save Changes' : 'Add Receptionist' ?></button><a class="btn btn-outline-secondary" href="<?= e(url('admin/receptionists/index.php')) ?>">Cancel</a></div>
</form></div></div>
<?php endif; ?>

<div class="card card-ml"><div class="table-toolbar">
  <form class="d-flex gap-2" method="get"><input type="search" name="search" class="form-control" style="width:240px" placeholder="Search staff" value="<?= e($search) ?>"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search"></i></button></form>
  <span class="text-muted small"><?= (int)$p['total'] ?> receptionist(s)</span>
</div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Staff member</th><th>Shift</th><th>Last login</th><th>Status</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-person-check"></i><h6>No receptionists found</h6></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?>
  <tr><td><div class="person-cell"><?= avatar($row) ?><div><strong><?= e($row['name']) ?></strong><small><?= e($row['email']) ?></small></div></div></td>
  <td><?= e($row['shift'] ?? '—') ?></td><td><?= e($row['last_login_at'] ? formatDateTime($row['last_login_at']) : 'Never') ?></td><td><?= statusBadge($row['status']) ?></td>
  <td class="actions">
    <a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/receptionists/index.php?action=edit&id=' . $row['id'])) ?>"><i class="bi bi-pencil-square"></i></a>
    <form method="post" class="d-inline"><?= csrfField() ?><input type="hidden" name="op" value="toggle"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-toggles"></i></button></form>
    <?= deleteForm(url('admin/receptionists/index.php'), (int)$row['id'], 'Delete receptionist', 'Delete ' . $row['name'] . '?') ?>
  </td></tr>
<?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($p) ?></div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
