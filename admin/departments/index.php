<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('admin');
$pageTitle = 'Departments';

$errors = [];
$op = (string) post('op', '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'delete') {
        $id = (int) post('id', 0);
        db_exec('DELETE FROM departments WHERE id = ?', 'i', [$id]);
        logActivity('department.delete', 'Deleted department #' . $id . '.');
        setFlash('success', 'Department deleted successfully.');
        go('admin/departments/index.php');
    }
    [$errors, $v] = validate(['name' => ['required', 'min:2', 'max:120'], 'code' => ['max:20'], 'description' => ['max:500']], $_POST);
    $editId = (int) post('id', 0);
    $code = strtoupper($v['code']);
    $dupe = db_one('SELECT id FROM departments WHERE name = ?' . ($editId ? ' AND id <> ?' : ''), $editId ? 'si' : 's', $editId ? [$v['name'], $editId] : [$v['name']]);
    if ($dupe) { $errors['name'] = 'A department with this name already exists.'; }
    if ($code !== '') {
        $dupeCode = db_one('SELECT id FROM departments WHERE code = ?' . ($editId ? ' AND id <> ?' : ''), $editId ? 'si' : 's', $editId ? [$code, $editId] : [$code]);
        if ($dupeCode) { $errors['code'] = 'This code is already in use.'; }
    }
    if (!$errors) {
        if ($op === 'create') {
            db_exec('INSERT INTO departments (name, code, description) VALUES (?, ?, ?)', 'sss', [$v['name'], $code ?: null, $v['description'] ?: null]);
            logActivity('department.create', 'Created department ' . $v['name'] . '.');
            setFlash('success', 'Department created successfully.');
        } else {
            db_exec('UPDATE departments SET name = ?, code = ?, description = ? WHERE id = ?', 'sssi', [$v['name'], $code ?: null, $v['description'] ?: null, $editId]);
            logActivity('department.update', 'Updated department #' . $editId . '.');
            setFlash('success', 'Department updated successfully.');
        }
        go('admin/departments/index.php');
    }
}

$editing = null;
$action = (string) getv('action', '');
if ($action === 'edit' || $action === 'create') {
    $editId = (int) getv('id', 0);
    if ($action === 'edit') {
        $editing = db_one('SELECT * FROM departments WHERE id = ?', 'i', [$editId]);
        if (!$editing) { setFlash('error', 'Department not found.'); go('admin/departments/index.php'); }
    }
}

$rows = db_all('SELECT d.*, (SELECT COUNT(*) FROM doctors x WHERE x.department_id = d.id) AS doctors,
                (SELECT COUNT(*) FROM appointments a WHERE a.department_id = d.id) AS appointments
                FROM departments d ORDER BY d.name ASC');
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading">
  <div><h1><?= $editing ? 'Edit Department' : 'Departments' ?></h1><p>Organize medical specialties and services.</p></div>
  <a class="btn btn-primary btn-sm" href="<?= e(url('admin/departments/index.php?action=create')) ?>"><i class="bi bi-plus-lg me-1"></i>Add Department</a>
</div>

<div class="row g-3">
  <div class="col-lg-5">
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm"><?= $editing ? 'Edit department' : 'New department' ?></h6><div class="section-subtitle">Fields marked * are required</div></div>
      <div class="card-body"><form method="post" action="" class="row g-3">
        <?= csrfField() ?><input type="hidden" name="op" value="<?= $editing ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
        <div class="col-12"><label class="form-label">Department name *</label><input class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" name="name" value="<?= oldValue('name', $editing) ?>" required><?= fieldError($errors, 'name') ?></div>
        <div class="col-md-6"><label class="form-label">Short code</label><input class="form-control <?= isset($errors['code']) ? 'is-invalid' : '' ?>" name="code" value="<?= oldValue('code', $editing) ?>" placeholder="e.g. CAR"><?= fieldError($errors, 'code') ?></div>
        <div class="col-md-6"><label class="form-label">Status</label><input class="form-control" value="Active" disabled></div>
        <div class="col-12"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="3"><?= oldValue('description', $editing) ?></textarea></div>
        <div class="col-12 d-flex gap-2"><button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i><?= $editing ? 'Save Changes' : 'Create Department' ?></button><?php if ($editing): ?><a class="btn btn-outline-secondary" href="<?= e(url('admin/departments/index.php')) ?>">Cancel</a><?php endif; ?></div>
      </form></div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">All Departments</h6><div class="section-subtitle"><?= count($rows) ?> department(s)</div></div>
      <div class="table-responsive"><table class="table table-ml"><thead><tr><th>Department</th><th>Code</th><th>Doctors</th><th>Appointments</th><th class="actions">Actions</th></tr></thead><tbody>
      <?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-building"></i><h6>No departments</h6></div></td></tr><?php else: ?>
      <?php foreach ($rows as $row): ?>
        <tr><td><div class="person-cell"><span class="avatar avatar-sm"><i class="bi bi-building"></i></span><div><strong><?= e($row['name']) ?></strong><small><?= e(mb_strimwidth((string)($row['description'] ?? ''), 0, 55, '...')) ?></small></div></div></td>
        <td><?= e($row['code'] ?? '—') ?></td><td><?= (int)$row['doctors'] ?></td><td><?= (int)$row['appointments'] ?></td>
        <td class="actions"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/departments/index.php?action=edit&id=' . $row['id'])) ?>"><i class="bi bi-pencil-square"></i></a>
        <?= deleteForm(url('admin/departments/index.php'), (int)$row['id'], 'Delete department', 'Delete ' . $row['name'] . '? Doctors and appointments will be unassigned.') ?></td></tr>
      <?php endforeach; endif; ?>
      </tbody></table></div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
