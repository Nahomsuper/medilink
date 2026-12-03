<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('admin');
$pageTitle = 'System Users';

$errors = [];
$op = (string) post('op', '');
$roles = ['admin', 'doctor', 'receptionist', 'patient'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'delete') {
        $id = (int) post('id', 0);
        if ($id === currentUserId()) {
            setFlash('error', 'You cannot delete your own account.');
        } else {
            $target = db_one('SELECT role FROM users WHERE id = ?', 'i', [$id]);
            if ($target && $target['role'] === 'admin' && db_count('SELECT COUNT(*) FROM users WHERE role = "admin" AND status = "active"') <= 1) {
                setFlash('error', 'At least one active administrator must remain.');
            } else {
                db_exec('DELETE FROM users WHERE id = ?', 'i', [$id]);
                logActivity('user.delete', 'Deleted user #' . $id . '.');
                setFlash('success', 'User deleted successfully.');
            }
        }
        go('admin/users/index.php');
    }
    if ($op === 'toggle') {
        $id = (int) post('id', 0);
        if ($id === currentUserId()) {
            setFlash('error', 'You cannot deactivate your own account.');
        } else {
            $target = db_one('SELECT status FROM users WHERE id = ?', 'i', [$id]);
            if ($target && $target['status'] === 'active' && db_count('SELECT COUNT(*) FROM users WHERE role = "admin" AND status = "active"') <= 1 && (db_one('SELECT role FROM users WHERE id = ?', 'i', [$id])['role'] ?? '') === 'admin') {
                setFlash('error', 'At least one active administrator must remain.');
            } else {
                $new = ($target['status'] ?? '') === 'active' ? 'inactive' : 'active';
                db_exec('UPDATE users SET status = ? WHERE id = ?', 'ss', [$new, $id]);
                logActivity('user.status', 'Changed user #' . $id . ' status to ' . $new . '.');
                setFlash('success', 'User status updated.');
            }
        }
        go('admin/users/index.php');
    }
    [$errors, $v] = validate(['name' => ['required', 'min:2'], 'email' => ['required', 'email'], 'phone' => [], 'role' => ['required']], $_POST);
    $editId = (int) post('id', 0);
    $email = strtolower($v['email']);
    if (!in_array($v['role'], $roles, true)) { $errors['role'] = 'Invalid role.'; }
    $dupe = db_one('SELECT id FROM users WHERE email = ?' . ($editId ? ' AND id <> ?' : ''), $editId ? 'si' : 's', $editId ? [$email, $editId] : [$email]);
    if ($dupe) { $errors['email'] = 'Email address is already in use.'; }
    if ($op === 'create' && (string) post('password', '') === '') { $errors['password'] = 'A password is required.'; }
    if (mb_strlen((string) post('password', '')) > 0 && mb_strlen((string) post('password', '')) < 8) { $errors['password'] = 'Password must be at least 8 characters.'; }
    if ($editId === currentUserId() && $v['role'] !== 'admin') { $errors['role'] = 'You cannot change your own administrator role.'; }

    if (!$errors) {
        db_begin();
        try {
            $status = (string) post('status', 'active');
            if ($editId === currentUserId()) { $status = 'active'; }
            if ($op === 'create') {
                $ins = db_exec('INSERT INTO users (name, email, password, role, phone, status) VALUES (?, ?, ?, ?, ?, ?)',
                    'ssssss', [$v['name'], $email, password_hash((string) post('password'), PASSWORD_BCRYPT, ['cost' => 11]), $v['role'], $v['phone'], $status]);
                $uid = (int)$ins['insert_id'];
                if ($v['role'] === 'patient') {
                    db_exec('INSERT INTO patients (user_id, medical_id) VALUES (?, ?)', 'is', [$uid, 'ML-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)))]);
                } elseif ($v['role'] === 'doctor') {
                    db_exec('INSERT INTO doctors (user_id) VALUES (?)', 'i', [$uid]);
                } elseif ($v['role'] === 'receptionist') {
                    db_exec('INSERT INTO receptionists (user_id) VALUES (?)', 'i', [$uid]);
                }
                logActivity('user.create', 'Created ' . $v['role'] . ' account for ' . $v['name'] . '.');
                setFlash('success', 'User account created successfully.');
            } else {
                $old = db_one('SELECT role FROM users WHERE id = ?', 'i', [$editId]);
                db_exec('UPDATE users SET name = ?, email = ?, phone = ?, role = ?, status = ? WHERE id = ?',
                    'sssssi', [$v['name'], $email, $v['phone'], $v['role'], $status, $editId]);
                if ($old && $old['role'] !== $v['role']) {
                    if ($v['role'] === 'patient') { db_exec('INSERT IGNORE INTO patients (user_id, medical_id) VALUES (?, ?)', 'is', [$editId, 'ML-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)))]); }
                    if ($v['role'] === 'doctor') { db_exec('INSERT IGNORE INTO doctors (user_id) VALUES (?)', 'i', [$editId]); }
                    if ($v['role'] === 'receptionist') { db_exec('INSERT IGNORE INTO receptionists (user_id) VALUES (?)', 'i', [$editId]); }
                }
                if ((string) post('password', '') !== '') {
                    db_exec('UPDATE users SET password = ? WHERE id = ?', 'si', [password_hash((string) post('password'), PASSWORD_BCRYPT, ['cost' => 11]), $editId]);
                }
                logActivity('user.update', 'Updated user #' . $editId . '.');
                setFlash('success', 'User updated successfully.');
            }
            db_commit();
            go('admin/users/index.php');
        } catch (Throwable $e) {
            db_rollback();
            $errors['general'] = 'Could not save user: ' . $e->getMessage();
        }
    }
}

$editing = null;
$action = (string) getv('action', '');
if ($action === 'edit' || $action === 'create') {
    $editId = (int) getv('id', 0);
    if ($action === 'edit') {
        $editing = db_one('SELECT * FROM users WHERE id = ?', 'i', [$editId]);
        if (!$editing) { setFlash('error', 'User not found.'); go('admin/users/index.php'); }
    }
}

$search = trim((string) getv('search', ''));
$roleFilter = (string) getv('role', '');
$where = ' WHERE 1=1'; $types = ''; $params = [];
if ($search !== '') { $where .= ' AND (name LIKE ? OR email LIKE ?)'; $types .= 'ss'; $params[] = "%$search%"; $params[] = "%$search%"; }
if (in_array($roleFilter, $roles, true)) { $where .= ' AND role = ?'; $types .= 's'; $params[] = $roleFilter; }
$total = db_count('SELECT COUNT(*) FROM users' . $where, $types, $params);
$p = paginate($total, 10);
$rows = db_all('SELECT * FROM users' . $where . ' ORDER BY id DESC LIMIT ? OFFSET ?', $types . 'ii', [...$params, $p['perPage'], $p['offset']]);
$roleCounts = db_all('SELECT role, COUNT(*) AS c FROM users GROUP BY role');
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading">
  <div><h1><?= $editing ? 'Edit User' : 'System Users' ?></h1><p>Control accounts, roles and access across the platform.</p></div>
  <a class="btn btn-primary btn-sm" href="<?= e(url('admin/users/index.php?action=create')) ?>"><i class="bi bi-plus-lg me-1"></i>Add User</a>
</div>
<?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>

<div class="row g-2 mb-3"><?php foreach ($roleCounts as $rc): ?>
  <div class="col-6 col-md-3"><div class="card card-ml stat-card"><div><div class="stat-label"><?= e(ucfirst($rc['role'])) ?>s</div><div class="stat-value"><?= (int)$rc['c'] ?></div></div><div class="stat-icon blue"><i class="bi bi-person"></i></div></div></div>
<?php endforeach; ?></div>

<?php if ($editing || $action === 'create'): ?>
<div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm"><?= $editing ? 'Edit user account' : 'New user account' ?></h6></div>
<div class="card-body"><form method="post" action="" class="row g-3">
  <?= csrfField() ?><input type="hidden" name="op" value="<?= $editing ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
  <div class="col-md-4"><label class="form-label">Full name *</label><input class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" name="name" value="<?= oldValue('name', $editing) ?>" required><?= fieldError($errors, 'name') ?></div>
  <div class="col-md-4"><label class="form-label">Email *</label><input type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" name="email" value="<?= oldValue('email', $editing) ?>" required><?= fieldError($errors, 'email') ?></div>
  <div class="col-md-4"><label class="form-label">Phone</label><input class="form-control" name="phone" value="<?= oldValue('phone', $editing) ?>"></div>
  <div class="col-md-3"><label class="form-label">Role *</label><select class="form-select <?= isset($errors['role']) ? 'is-invalid' : '' ?>" name="role"><?php foreach ($roles as $r): ?><option value="<?= $r ?>" <?= ($editing && $editing['role'] === $r) ? 'selected' : '' ?>><?= ucfirst($r) ?></option><?php endforeach; ?></select><?= fieldError($errors, 'role') ?></div>
  <div class="col-md-3"><label class="form-label">Status</label><select class="form-select" name="status"><option value="active" <?= (!$editing || $editing['status'] === 'active') ? 'selected' : '' ?>>Active</option><option value="inactive" <?= ($editing && $editing['status'] === 'inactive') ? 'selected' : '' ?>>Inactive</option></select></div>
  <div class="col-md-4"><label class="form-label"><?= $editing ? 'Reset password (optional)' : 'Password *' ?></label><input type="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" name="password" <?= $editing ? '' : 'required' ?>><?= fieldError($errors, 'password') ?></div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i><?= $editing ? 'Save Changes' : 'Create User' ?></button><a class="btn btn-outline-secondary" href="<?= e(url('admin/users/index.php')) ?>">Cancel</a></div>
</form></div></div>
<?php endif; ?>

<div class="card card-ml"><div class="table-toolbar">
  <form class="d-flex gap-2" method="get"><input type="search" name="search" class="form-control" style="width:220px" placeholder="Search users" value="<?= e($search) ?>"><select name="role" class="form-select" style="width:150px" onchange="this.form.submit()"><option value="">All roles</option><?php foreach ($roles as $r): ?><option value="<?= $r ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option><?php endforeach; ?></select><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search"></i></button></form>
  <span class="text-muted small"><?= (int)$p['total'] ?> user(s)</span>
</div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>User</th><th>Role</th><th>Last login</th><th>Status</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-person-lines-fill"></i><h6>No users found</h6></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?>
  <tr><td><div class="person-cell"><?= avatar($row) ?><div><strong><?= $row['name'] ?> <?= (int)$row['id'] === currentUserId() ? '<span class="badge bg-primary-soft text-primary">You</span>' : '' ?></strong><small><?= e($row['email']) ?></small></div></div></td>
  <td><span class="badge bg-light border text-dark"><?= e(ucfirst($row['role'])) ?></span></td>
  <td><?= e($row['last_login_at'] ? formatDateTime($row['last_login_at']) : 'Never') ?></td><td><?= statusBadge($row['status']) ?></td>
  <td class="actions"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/users/index.php?action=edit&id=' . $row['id'])) ?>"><i class="bi bi-pencil-square"></i></a>
    <form method="post" class="d-inline"><?= csrfField() ?><input type="hidden" name="op" value="toggle"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-toggles"></i></button></form>
    <?= deleteForm(url('admin/users/index.php'), (int)$row['id'], 'Delete user', 'Delete ' . $row['name'] . '? This also removes the linked profile and records.') ?>
  </td></tr>
<?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($p) ?></div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
