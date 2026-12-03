<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('admin');
$pageTitle = 'Patients';

$errors = [];
$op = (string) post('op', '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'delete') {
        $id = (int) post('id', 0);
        $row = db_one('SELECT user_id FROM patients WHERE id = ?', 'i', [$id]);
        if ($row) {
            db_exec('DELETE FROM users WHERE id = ?', 'i', [(int)$row['user_id']]);
            logActivity('patient.delete', 'Deleted patient #' . $id . '.');
            setFlash('success', 'Patient deleted successfully.');
        }
        go('admin/patients/index.php');
    }
    if ($op === 'toggle') {
        $id = (int) post('id', 0);
        $row = db_one('SELECT u.id, u.status FROM users u JOIN patients p ON p.user_id = u.id WHERE p.id = ?', 'i', [$id]);
        if ($row) {
            $new = $row['status'] === 'active' ? 'inactive' : 'active';
            db_exec('UPDATE users SET status = ? WHERE id = ?', 'ss', [$new, (int)$row['id']]);
            logActivity('patient.status', 'Changed patient #' . $id . ' status to ' . $new . '.');
            setFlash('success', 'Patient status updated.');
        }
        go('admin/patients/index.php');
    }
    [$errors, $v] = validate([
        'name' => ['required', 'min:2'], 'email' => ['required', 'email'], 'phone' => [],
        'medical_id' => [], 'date_of_birth' => [], 'gender' => [], 'address' => ['max:500'],
        'blood_group' => ['max:10'], 'emergency_contact_name' => [], 'emergency_contact_phone' => [],
    ], $_POST);
    $editId = (int) post('id', 0);
    $email = strtolower($v['email']);
    $dupe = db_one('SELECT id FROM users WHERE email = ?' . ($editId ? ' AND id <> (SELECT user_id FROM patients WHERE id = ?)' : ''),
        $editId ? 'si' : 's', $editId ? [$email, $editId] : [$email]);
    if ($dupe) { $errors['email'] = 'Email address is already in use.'; }
    if ($v['medical_id'] !== '') {
        $dupeMed = db_one('SELECT id FROM patients WHERE medical_id = ?' . ($editId ? ' AND id <> ?' : ''),
            $editId ? 'si' : 's', $editId ? [$v['medical_id'], $editId] : [$v['medical_id']]);
        if ($dupeMed) { $errors['medical_id'] = 'Medical ID is already in use.'; }
    }
    if (!in_array($v['gender'], ['', 'male', 'female', 'other'], true)) { $errors['gender'] = 'Invalid gender.'; }
    if ($op === 'create' && (string) post('password', '') === '') { $errors['password'] = 'A temporary password is required.'; }
    if (mb_strlen((string) post('password', '')) > 0 && mb_strlen((string) post('password', '')) < 8) { $errors['password'] = 'Password must be at least 8 characters.'; }

    if (!$errors) {
        db_begin();
        try {
            $medId = $v['medical_id'] !== '' ? $v['medical_id'] : ('ML-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))));
            if ($op === 'create') {
                $ins = db_exec('INSERT INTO users (name, email, password, role, phone, status) VALUES (?, ?, ?, "patient", ?, ?)',
                    'sssss', [$v['name'], $email, password_hash((string) post('password'), PASSWORD_BCRYPT, ['cost' => 11]), $v['phone'], (string) post('status', 'active')]);
                db_exec('INSERT INTO patients (user_id, medical_id, date_of_birth, gender, address, blood_group, emergency_contact_name, emergency_contact_phone) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    'isssssss', [(int)$ins['insert_id'], $medId, $v['date_of_birth'] ?: null, $v['gender'] ?: null, $v['address'] ?: null, $v['blood_group'] ?: null, $v['emergency_contact_name'] ?: null, $v['emergency_contact_phone'] ?: null]);
                logActivity('patient.create', 'Created patient ' . $v['name'] . '.');
                setFlash('success', 'Patient added successfully.');
            } else {
                $row = db_one('SELECT user_id FROM patients WHERE id = ?', 'i', [$editId]);
                if (!$row) { throw new RuntimeException('Patient not found.'); }
                db_exec('UPDATE users SET name = ?, email = ?, phone = ?, status = ? WHERE id = ?',
                    'ssssi', [$v['name'], $email, $v['phone'], (string) post('status', 'active'), (int)$row['user_id']]);
                db_exec('UPDATE patients SET medical_id = ?, date_of_birth = ?, gender = ?, address = ?, blood_group = ?, emergency_contact_name = ?, emergency_contact_phone = ? WHERE id = ?',
                    'sssssssi', [$medId, $v['date_of_birth'] ?: null, $v['gender'] ?: null, $v['address'] ?: null, $v['blood_group'] ?: null, $v['emergency_contact_name'] ?: null, $v['emergency_contact_phone'] ?: null, $editId]);
                if ((string) post('password', '') !== '') {
                    db_exec('UPDATE users SET password = ? WHERE id = ?', 'si', [password_hash((string) post('password'), PASSWORD_BCRYPT, ['cost' => 11]), (int)$row['user_id']]);
                }
                logActivity('patient.update', 'Updated patient #' . $editId . '.');
                setFlash('success', 'Patient updated successfully.');
            }
            db_commit();
            go('admin/patients/index.php');
        } catch (Throwable $e) {
            db_rollback();
            $errors['general'] = 'Could not save patient: ' . $e->getMessage();
        }
    }
}

$editing = null;
$action = (string) getv('action', '');
if ($action === 'edit' || $action === 'create') {
    $editId = (int) getv('id', 0);
    if ($action === 'edit') {
        $editing = db_one('SELECT p.*, u.name, u.email, u.phone, u.status FROM patients p JOIN users u ON u.id = p.user_id WHERE p.id = ?', 'i', [$editId]);
        if (!$editing) { setFlash('error', 'Patient not found.'); go('admin/patients/index.php'); }
    }
}

$search = trim((string) getv('search', ''));
$where = $search !== '' ? ' WHERE (u.name LIKE ? OR u.email LIKE ? OR p.medical_id LIKE ?)' : '';
$types = $search !== '' ? 'sss' : '';
$params = $search !== '' ? ["%$search%", "%$search%", "%$search%"] : [];
$total = db_count('SELECT COUNT(*) FROM patients p JOIN users u ON u.id = p.user_id' . $where, $types, $params);
$p = paginate($total, 10);
$rows = db_all('SELECT p.id, p.medical_id, p.date_of_birth, p.blood_group, u.name, u.email, u.phone, u.status,
                (SELECT COUNT(*) FROM appointments a WHERE a.patient_id = p.id) AS visits
                FROM patients p JOIN users u ON u.id = p.user_id' . $where . ' ORDER BY p.id DESC LIMIT ? OFFSET ?',
    $types . 'ii', [...$params, $p['perPage'], $p['offset']]);

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading">
  <div><h1><?= $editing ? 'Edit Patient' : 'Patients' ?></h1><p>Manage patient registrations and demographic information.</p></div>
  <a class="btn btn-primary btn-sm" href="<?= e(url('admin/patients/index.php?action=create')) ?>"><i class="bi bi-plus-lg me-1"></i>Add Patient</a>
</div>
<?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>

<?php if ($editing || $action === 'create'): ?>
<div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm"><?= $editing ? 'Edit patient record' : 'Register new patient' ?></h6><div class="section-subtitle">Fields marked * are required</div></div>
<div class="card-body"><form method="post" action="" class="row g-3">
  <?= csrfField() ?><input type="hidden" name="op" value="<?= $editing ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
  <div class="col-md-4"><label class="form-label">Full name *</label><input class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" name="name" value="<?= oldValue('name', $editing) ?>" required><?= fieldError($errors, 'name') ?></div>
  <div class="col-md-4"><label class="form-label">Email *</label><input type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" name="email" value="<?= oldValue('email', $editing) ?>" required><?= fieldError($errors, 'email') ?></div>
  <div class="col-md-4"><label class="form-label">Phone</label><input class="form-control" name="phone" value="<?= oldValue('phone', $editing) ?>"></div>
  <div class="col-md-3"><label class="form-label">Medical ID</label><input class="form-control <?= isset($errors['medical_id']) ? 'is-invalid' : '' ?>" name="medical_id" value="<?= oldValue('medical_id', $editing) ?>" placeholder="Auto-generated if blank"><?= fieldError($errors, 'medical_id') ?></div>
  <div class="col-md-3"><label class="form-label">Date of birth</label><input type="date" class="form-control" name="date_of_birth" value="<?= oldValue('date_of_birth', $editing) ?>"></div>
  <div class="col-md-3"><label class="form-label">Gender</label><select class="form-select" name="gender"><option value="">Select</option><option value="male" <?= ($editing && $editing['gender'] === 'male') ? 'selected' : '' ?>>Male</option><option value="female" <?= ($editing && $editing['gender'] === 'female') ? 'selected' : '' ?>>Female</option><option value="other" <?= ($editing && $editing['gender'] === 'other') ? 'selected' : '' ?>>Other</option></select><?= fieldError($errors, 'gender') ?></div>
  <div class="col-md-3"><label class="form-label">Blood group</label><input class="form-control" name="blood_group" value="<?= oldValue('blood_group', $editing) ?>" placeholder="e.g. O+"></div>
  <div class="col-md-6"><label class="form-label">Address</label><input class="form-control" name="address" value="<?= oldValue('address', $editing) ?>"></div>
  <div class="col-md-6"><label class="form-label">Emergency contact</label><input class="form-control" name="emergency_contact_name" value="<?= oldValue('emergency_contact_name', $editing) ?>" placeholder="Name"></div>
  <div class="col-md-4"><label class="form-label">Emergency phone</label><input class="form-control" name="emergency_contact_phone" value="<?= oldValue('emergency_contact_phone', $editing) ?>"></div>
  <div class="col-md-4"><label class="form-label">Status</label><select class="form-select" name="status"><option value="active" <?= (!$editing || $editing['status'] === 'active') ? 'selected' : '' ?>>Active</option><option value="inactive" <?= ($editing && $editing['status'] === 'inactive') ? 'selected' : '' ?>>Inactive</option></select></div>
  <div class="col-md-4"><label class="form-label"><?= $editing ? 'New password (optional)' : 'Temporary password *' ?></label><input type="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" name="password" <?= $editing ? '' : 'required' ?>><?= fieldError($errors, 'password') ?></div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i><?= $editing ? 'Save Changes' : 'Add Patient' ?></button><a class="btn btn-outline-secondary" href="<?= e(url('admin/patients/index.php')) ?>">Cancel</a></div>
</form></div></div>
<?php endif; ?>

<div class="card card-ml"><div class="table-toolbar">
  <form class="d-flex gap-2" method="get"><input type="search" name="search" class="form-control" style="width:260px" placeholder="Search name, email or medical ID" value="<?= e($search) ?>"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search"></i></button><?php if ($search !== ''): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/patients/index.php')) ?>">Reset</a><?php endif; ?></form>
  <span class="text-muted small"><?= (int)$p['total'] ?> patient(s)</span>
</div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Patient</th><th>Medical ID</th><th>DOB</th><th>Visits</th><th>Status</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-people"></i><h6>No patients found</h6><p>Register a patient to get started.</p></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?>
  <tr><td><div class="person-cell"><?= avatar($row) ?><div><strong><?= e($row['name']) ?></strong><small><?= e($row['email']) ?></small></div></div></td>
  <td><span class="badge bg-light text-dark border"><?= e($row['medical_id'] ?? '—') ?></span></td>
  <td><?= e(formatDate($row['date_of_birth'])) ?></td><td><?= (int)$row['visits'] ?></td><td><?= statusBadge($row['status']) ?></td>
  <td class="actions">
    <a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/patients/index.php?action=edit&id=' . $row['id'])) ?>" title="Edit"><i class="bi bi-pencil-square"></i></a>
    <form method="post" class="d-inline"><?= csrfField() ?><input type="hidden" name="op" value="toggle"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-outline-secondary" title="Toggle status"><i class="bi bi-toggles"></i></button></form>
    <?= deleteForm(url('admin/patients/index.php'), (int)$row['id'], 'Delete patient', 'Delete ' . $row['name'] . ' and all medical records? This cannot be undone.') ?>
  </td></tr>
<?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($p) ?></div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
