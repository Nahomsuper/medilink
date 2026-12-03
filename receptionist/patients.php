<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('receptionist');
$pageTitle = 'Patients';

$errors = [];
$op = (string) post('op', '');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    [$errors, $v] = validate(['name' => ['required', 'min:2'], 'email' => ['required', 'email'], 'phone' => [], 'date_of_birth' => [], 'gender' => [], 'address' => ['max:500'], 'blood_group' => [], 'emergency_contact_name' => [], 'emergency_contact_phone' => []], $_POST);
    $editId = (int) post('id', 0);
    $email = strtolower($v['email']);
    $dupe = db_one('SELECT id FROM users WHERE email = ?' . ($editId ? ' AND id <> (SELECT user_id FROM patients WHERE id = ?)' : ''), $editId ? 'si' : 's', $editId ? [$email, $editId] : [$email]);
    if ($dupe) { $errors['email'] = 'Email address is already registered.'; }
    if ($op === 'create' && mb_strlen((string) post('password', '')) < 8) { $errors['password'] = 'Password must be at least 8 characters.'; }
    if ($op === 'update' && (string) post('password', '') !== '' && mb_strlen((string) post('password', '')) < 8) { $errors['password'] = 'Password must be at least 8 characters.'; }
    if (!$errors) {
        db_begin();
        try {
            if ($op === 'create') {
                $ins = db_exec('INSERT INTO users (name, email, password, role, phone, status) VALUES (?, ?, ?, "patient", ?, "active")',
                    'ssss', [$v['name'], $email, password_hash((string) post('password'), PASSWORD_BCRYPT, ['cost' => 11]), $v['phone']]);
                db_exec('INSERT INTO patients (user_id, medical_id, date_of_birth, gender, address, blood_group, emergency_contact_name, emergency_contact_phone) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    'isssssss', [(int)$ins['insert_id'], 'ML-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))), $v['date_of_birth'] ?: null, $v['gender'] ?: null, $v['address'] ?: null, $v['blood_group'] ?: null, $v['emergency_contact_name'] ?: null, $v['emergency_contact_phone'] ?: null]);
                notifyRole('admin', 'New patient registered', $v['name'] . ' was registered at the front desk.', 'admin/patients/index.php');
                logActivity('patient.create', 'Receptionist registered patient ' . $v['name'] . '.');
                setFlash('success', 'Patient registered successfully.');
            } else {
                $row = db_one('SELECT user_id FROM patients WHERE id = ?', 'i', [$editId]);
                if (!$row) { throw new RuntimeException('Patient not found.'); }
                db_exec('UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?', 'sssi', [$v['name'], $email, $v['phone'], (int)$row['user_id']]);
                db_exec('UPDATE patients SET date_of_birth = ?, gender = ?, address = ?, blood_group = ?, emergency_contact_name = ?, emergency_contact_phone = ? WHERE id = ?',
                    'ssssssi', [$v['date_of_birth'] ?: null, $v['gender'] ?: null, $v['address'] ?: null, $v['blood_group'] ?: null, $v['emergency_contact_name'] ?: null, $v['emergency_contact_phone'] ?: null, $editId]);
                if ((string) post('password', '') !== '') {
                    db_exec('UPDATE users SET password = ? WHERE id = ?', 'si', [password_hash((string) post('password'), PASSWORD_BCRYPT, ['cost' => 11]), (int)$row['user_id']]);
                }
                logActivity('patient.update', 'Receptionist updated patient #' . $editId . '.');
                setFlash('success', 'Patient details updated.');
            }
            db_commit();
            go('receptionist/patients.php');
        } catch (Throwable $e) {
            db_rollback();
            $errors['general'] = 'Could not save patient: ' . $e->getMessage();
        }
    }
}
$editing = null;
$action = (string) getv('action', '');
if ($action === 'edit' || $action === 'create') {
    if ($action === 'edit') {
        $editing = db_one('SELECT p.*, u.name, u.email, u.phone FROM patients p JOIN users u ON u.id = p.user_id WHERE p.id = ?', 'i', [(int) getv('id', 0)]);
        if (!$editing) { setFlash('error', 'Patient not found.'); go('receptionist/patients.php'); }
    }
}
$search = trim((string) getv('search', ''));
$where = $search !== '' ? ' WHERE (u.name LIKE ? OR u.email LIKE ? OR p.medical_id LIKE ?)' : '';
$types = $search !== '' ? 'sss' : ''; $params = $search !== '' ? ["%$search%", "%$search%", "%$search%"] : [];
$total = db_count('SELECT COUNT(*) FROM patients p JOIN users u ON u.id = p.user_id' . $where, $types, $params);
$p = paginate($total, 10);
$rows = db_all('SELECT p.*, u.name, u.email, u.phone, u.status FROM patients p JOIN users u ON u.id = p.user_id' . $where . ' ORDER BY p.id DESC LIMIT ? OFFSET ?', $types . 'ii', [...$params, $p['perPage'], $p['offset']]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1><?= $editing ? 'Edit Patient' : 'Patient Registry' ?></h1><p>Register new patients and keep their details up to date.</p></div><a class="btn btn-primary btn-sm" href="<?= e(url('receptionist/patients.php?action=create')) ?>"><i class="bi bi-person-plus me-1"></i>Register Patient</a></div>
<?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>
<?php if ($editing || $action === 'create'): ?>
<div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm"><?= $editing ? 'Edit patient details' : 'New patient registration' ?></h6><div class="section-subtitle">Fields marked * are required</div></div><div class="card-body"><form method="post" class="row g-3">
  <?= csrfField() ?><input type="hidden" name="op" value="<?= $editing ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
  <div class="col-md-4"><label class="form-label">Full name *</label><input class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" name="name" value="<?= oldValue('name', $editing) ?>" required><?= fieldError($errors, 'name') ?></div>
  <div class="col-md-4"><label class="form-label">Email *</label><input type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" name="email" value="<?= oldValue('email', $editing) ?>" required><?= fieldError($errors, 'email') ?></div>
  <div class="col-md-4"><label class="form-label">Phone</label><input class="form-control" name="phone" value="<?= oldValue('phone', $editing) ?>"></div>
  <div class="col-md-3"><label class="form-label">Date of birth</label><input type="date" class="form-control" name="date_of_birth" value="<?= oldValue('date_of_birth', $editing) ?>"></div>
  <div class="col-md-3"><label class="form-label">Gender</label><select class="form-select" name="gender"><option value="">Select</option><option value="male" <?= ($editing && $editing['gender'] === 'male') ? 'selected' : '' ?>>Male</option><option value="female" <?= ($editing && $editing['gender'] === 'female') ? 'selected' : '' ?>>Female</option><option value="other" <?= ($editing && $editing['gender'] === 'other') ? 'selected' : '' ?>>Other</option></select></div>
  <div class="col-md-3"><label class="form-label">Blood group</label><input class="form-control" name="blood_group" value="<?= oldValue('blood_group', $editing) ?>"></div>
  <div class="col-md-3"><label class="form-label"><?= $editing ? 'Reset password (optional)' : 'Password *' ?></label><input type="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" name="password" <?= $editing ? '' : 'required' ?>><?= fieldError($errors, 'password') ?></div>
  <div class="col-md-6"><label class="form-label">Address</label><input class="form-control" name="address" value="<?= oldValue('address', $editing) ?>"></div>
  <div class="col-md-6"><label class="form-label">Emergency contact name</label><input class="form-control" name="emergency_contact_name" value="<?= oldValue('emergency_contact_name', $editing) ?>"></div>
  <div class="col-md-6"><label class="form-label">Emergency contact phone</label><input class="form-control" name="emergency_contact_phone" value="<?= oldValue('emergency_contact_phone', $editing) ?>"></div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-check2 me-1"></i><?= $editing ? 'Save Changes' : 'Register Patient' ?></button><a class="btn btn-outline-secondary" href="<?= e(url('receptionist/patients.php')) ?>">Cancel</a></div>
</form></div></div>
<?php endif; ?>
<div class="card card-ml"><div class="table-toolbar"><form class="d-flex gap-2" method="get"><input type="search" name="search" class="form-control" style="width:260px" placeholder="Search name, email or medical ID" value="<?= e($search) ?>"><button class="btn btn-primary btn-sm"><i class="bi bi-search"></i></button></form><span class="text-muted small"><?= (int)$p['total'] ?> patient(s)</span></div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Patient</th><th>Medical ID</th><th>Phone</th><th>DOB</th><th>Registered</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-people"></i><h6>No patients found</h6><p>Register a patient to get started.</p></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?><tr>
  <td><div class="person-cell"><?= avatar($row) ?><div><strong><?= e($row['name']) ?></strong><small><?= e($row['email']) ?></small></div></div></td>
  <td><?= e($row['medical_id'] ?? '—') ?></td><td><?= e($row['phone'] ?? '—') ?></td><td><?= e(formatDate($row['date_of_birth'])) ?></td><td><?= e(formatDate($row['created_at'])) ?></td>
  <td class="actions"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('receptionist/patients.php?action=edit&id=' . $row['id'])) ?>"><i class="bi bi-pencil-square"></i></a><a class="btn btn-sm btn-outline-success" href="<?= e(url('receptionist/appointments.php?action=book&patient=' . $row['id'])) ?>"><i class="bi bi-calendar2-plus"></i></a></td>
</tr><?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($p) ?></div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
