<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('admin');
$pageTitle = 'Doctors';

$errors = [];
$op = (string) post('op', '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'delete') {
        $id = (int) post('id', 0);
        $doc = db_one('SELECT user_id FROM doctors WHERE id = ?', 'i', [$id]);
        if ($doc) {
            db_exec('DELETE FROM users WHERE id = ?', 'i', [(int)$doc['user_id']]);
            logActivity('doctor.delete', 'Deleted doctor profile #' . $id . '.');
            setFlash('success', 'Doctor deleted successfully.');
        }
        go('admin/doctors/index.php');
    }
    if ($op === 'toggle') {
        $id = (int) post('id', 0);
        $doc = db_one('SELECT user_id, status FROM users u JOIN doctors d ON d.user_id = u.id WHERE d.id = ?', 'i', [$id]);
        if ($doc) {
            $new = $doc['status'] === 'active' ? 'inactive' : 'active';
            db_exec('UPDATE users SET status = ? WHERE id = ?', 'ss', [$new, (int)$doc['user_id']]);
            logActivity('doctor.status', 'Changed doctor #' . $id . ' status to ' . $new . '.');
            setFlash('success', 'Doctor status updated.');
        }
        go('admin/doctors/index.php');
    }
    [$errors, $v] = validate([
        'name' => ['required', 'min:2'], 'email' => ['required', 'email'],
        'phone' => [], 'department_id' => [], 'specialization' => ['required'],
        'qualification' => [], 'experience_years' => ['numeric'], 'consultation_fee' => ['numeric'], 'bio' => ['max:1000'],
    ], $_POST);
    $editId = (int) post('id', 0);
    $email = strtolower($v['email']);
    $dupe = db_one('SELECT id FROM users WHERE email = ?' . ($editId ? ' AND id <> (SELECT user_id FROM doctors WHERE id = ?)' : ''),
        $editId ? 'si' : 's', $editId ? [$email, $editId] : [$email]);
    if ($dupe) {
        $errors['email'] = 'Email address is already in use.';
    }
    if ($op === 'create' && (string) post('password', '') === '') {
        $errors['password'] = 'A temporary password is required.';
    }
    if (mb_strlen((string) post('password', '')) > 0 && mb_strlen((string) post('password', '')) < 8) {
        $errors['password'] = 'Password must be at least 8 characters.';
    }

    if (!$errors) {
        db_begin();
        try {
            $depId = $v['department_id'] !== '' ? (int)$v['department_id'] : null;
            if ($op === 'create') {
                $hash = password_hash((string) post('password'), PASSWORD_BCRYPT, ['cost' => 11]);
                $ins = db_exec('INSERT INTO users (name, email, password, role, phone, status) VALUES (?, ?, ?, "doctor", ?, ?)',
                    'sssss', [$v['name'], $email, $hash, $v['phone'], (string) post('status', 'active')]);
                db_exec('INSERT INTO doctors (user_id, department_id, specialization, qualification, experience_years, consultation_fee, bio) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    'issssss', [(int)$ins['insert_id'], $depId, $v['specialization'], $v['qualification'], $v['experience_years'] ?: 0, $v['consultation_fee'] ?: 0, $v['bio']]);
                logActivity('doctor.create', 'Created doctor profile for ' . $v['name'] . '.');
                setFlash('success', 'Doctor added successfully.');
            } else {
                $doc = db_one('SELECT user_id FROM doctors WHERE id = ?', 'i', [$editId]);
                if (!$doc) { throw new RuntimeException('Doctor not found.'); }
                db_exec('UPDATE users SET name = ?, email = ?, phone = ?, status = ? WHERE id = ?',
                    'ssssi', [$v['name'], $email, $v['phone'], (string) post('status', 'active'), (int)$doc['user_id']]);
                db_exec('UPDATE doctors SET department_id = ?, specialization = ?, qualification = ?, experience_years = ?, consultation_fee = ?, bio = ? WHERE id = ?',
                    'ssssssi', [$depId, $v['specialization'], $v['qualification'], $v['experience_years'] ?: 0, $v['consultation_fee'] ?: 0, $v['bio'], $editId]);
                if ((string) post('password', '') !== '') {
                    db_exec('UPDATE users SET password = ? WHERE id = ?', 'si', [password_hash((string) post('password'), PASSWORD_BCRYPT, ['cost' => 11]), (int)$doc['user_id']]);
                }
                logActivity('doctor.update', 'Updated doctor profile #' . $editId . '.');
                setFlash('success', 'Doctor updated successfully.');
            }
            db_commit();
            go('admin/doctors/index.php');
        } catch (Throwable $e) {
            db_rollback();
            $errors['general'] = 'Could not save doctor: ' . $e->getMessage();
        }
    }
}

$editing = null;
$action = (string) getv('action', '');
if ($action === 'edit' || $action === 'create') {
    $editId = (int) getv('id', 0);
    if ($action === 'edit') {
        $editing = db_one('SELECT d.*, u.name, u.email, u.phone, u.status FROM doctors d JOIN users u ON u.id = d.user_id WHERE d.id = ?', 'i', [$editId]);
        if (!$editing) { setFlash('error', 'Doctor not found.'); go('admin/doctors/index.php'); }
    }
}

$search = trim((string) getv('search', ''));
$depFilter = (int) getv('department', 0);
$where = ' WHERE 1=1';
$types = '';
$params = [];
if ($search !== '') { $where .= ' AND (u.name LIKE ? OR u.email LIKE ? OR d.specialization LIKE ?)'; $types .= 'sss'; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($depFilter) { $where .= ' AND d.department_id = ?'; $types .= 'i'; $params[] = $depFilter; }
$total = db_count('SELECT COUNT(*) FROM doctors d JOIN users u ON u.id = d.user_id' . $where, $types, $params);
$p = paginate($total, 10);
$rows = db_all('SELECT d.id, d.specialization, d.experience_years, d.consultation_fee, u.name, u.email, u.phone, u.status, dep.name AS department
                FROM doctors d JOIN users u ON u.id = d.user_id LEFT JOIN departments dep ON dep.id = d.department_id'
                . $where . ' ORDER BY u.name ASC LIMIT ? OFFSET ?', $types . 'ii', [...$params, $p['perPage'], $p['offset']]);
$departments = db_all('SELECT id, name FROM departments ORDER BY name');

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading">
  <div><h1><?= $editing ? 'Edit Doctor' : 'Doctors' ?></h1><p>Manage doctor profiles, specialties and consultation details.</p></div>
  <a class="btn btn-primary btn-sm" href="<?= e(url('admin/doctors/index.php?action=create')) ?>"><i class="bi bi-plus-lg me-1"></i>Add Doctor</a>
</div>

<?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>

<?php if ($editing || $action === 'create'): ?>
<div class="card card-ml mb-3"><div class="card-header d-flex justify-content-between align-items-center"><div><h6 class="card-title-sm"><?= $editing ? 'Edit doctor profile' : 'New doctor profile' ?></h6><div class="section-subtitle">Fields marked * are required</div></div><a href="<?= e(url('admin/doctors/index.php')) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x-lg me-1"></i>Cancel</a></div>
  <div class="card-body"><form method="post" action="" class="row g-3">
    <?= csrfField() ?><input type="hidden" name="op" value="<?= $editing ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
    <div class="col-md-4"><label class="form-label">Full name *</label><input class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" name="name" value="<?= oldValue('name', $editing) ?>" required><?= fieldError($errors, 'name') ?></div>
    <div class="col-md-4"><label class="form-label">Email *</label><input type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" name="email" value="<?= oldValue('email', $editing) ?>" required><?= fieldError($errors, 'email') ?></div>
    <div class="col-md-4"><label class="form-label">Phone</label><input class="form-control" name="phone" value="<?= oldValue('phone', $editing) ?>"></div>
    <div class="col-md-4"><label class="form-label">Department</label><select class="form-select" name="department_id"><option value="">— None —</option><?= departmentOptions($editing ? (int)$editing['department_id'] : null, false) ?></select></div>
    <div class="col-md-4"><label class="form-label">Specialization *</label><input class="form-control <?= isset($errors['specialization']) ? 'is-invalid' : '' ?>" name="specialization" value="<?= oldValue('specialization', $editing) ?>" required><?= fieldError($errors, 'specialization') ?></div>
    <div class="col-md-4"><label class="form-label">Qualification</label><input class="form-control" name="qualification" value="<?= oldValue('qualification', $editing) ?>" placeholder="e.g. MBBS, MD"></div>
    <div class="col-md-3"><label class="form-label">Experience (years)</label><input type="number" min="0" class="form-control" name="experience_years" value="<?= oldValue('experience_years', $editing, '0') ?>"></div>
    <div class="col-md-3"><label class="form-label">Consultation fee</label><input type="number" min="0" step="0.01" class="form-control" name="consultation_fee" value="<?= oldValue('consultation_fee', $editing, '0') ?>"></div>
    <div class="col-md-3"><label class="form-label">Status</label><select class="form-select" name="status"><option value="active" <?= (!$editing || $editing['status'] === 'active') ? 'selected' : '' ?>>Active</option><option value="inactive" <?= ($editing && $editing['status'] === 'inactive') ? 'selected' : '' ?>>Inactive</option></select></div>
    <div class="col-md-3"><label class="form-label"><?= $editing ? 'New password (optional)' : 'Temporary password *' ?></label><input type="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" name="password" <?= $editing ? '' : 'required' ?>><?= fieldError($errors, 'password') ?></div>
    <div class="col-12"><label class="form-label">Bio</label><textarea class="form-control" name="bio" rows="2"><?= oldValue('bio', $editing) ?></textarea></div>
    <div class="col-12 d-flex gap-2"><button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i><?= $editing ? 'Save Changes' : 'Add Doctor' ?></button><a class="btn btn-outline-secondary" href="<?= e(url('admin/doctors/index.php')) ?>">Cancel</a></div>
  </form></div>
</div>
<?php endif; ?>

<div class="card card-ml"><div class="table-toolbar">
  <form class="d-flex gap-2 flex-wrap" method="get" action="">
    <input type="search" name="search" class="form-control" style="width:220px" placeholder="Search name, email, specialty" value="<?= e($search) ?>">
    <select name="department" class="form-select" style="width:190px" onchange="this.form.submit()"><option value="">All departments</option><?= departmentOptions($depFilter ?: null, false) ?></select>
    <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search"></i></button>
    <?php if ($search || $depFilter): ?><a href="<?= e(url('admin/doctors/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a><?php endif; ?>
  </form>
  <span class="text-muted small"><?= (int)$p['total'] ?> doctor(s)</span>
</div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Doctor</th><th>Specialization</th><th>Department</th><th>Fee</th><th>Status</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-person-badge"></i><h6>No doctors found</h6><p>Add a doctor or adjust your filters.</p></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?>
  <tr>
    <td><div class="person-cell"><?= avatar($row) ?><div><strong><?= e($row['name']) ?></strong><small><?= e($row['email']) ?></small></div></div></td>
    <td><?= e($row['specialization']) ?><div class="cell-sub"><?= (int)$row['experience_years'] ?> yrs experience</div></td>
    <td><?= e($row['department'] ?? '—') ?></td>
    <td><?= e(money($row['consultation_fee'])) ?></td>
    <td><?= statusBadge($row['status']) ?></td>
    <td class="actions">
      <a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/doctors/index.php?action=edit&id=' . $row['id'])) ?>" title="Edit"><i class="bi bi-pencil-square"></i></a>
      <form method="post" class="d-inline" action=""><?= csrfField() ?><input type="hidden" name="op" value="toggle"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-outline-secondary" title="Toggle status"><i class="bi bi-toggles"></i></button></form>
      <?= deleteForm(url('admin/doctors/index.php'), (int)$row['id'], 'Delete doctor', 'Delete ' . $row['name'] . ' and all related records? This cannot be undone.') ?>
    </td>
  </tr>
<?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($p) ?></div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
