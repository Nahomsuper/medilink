<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('admin');
$pageTitle = 'Doctor Schedules';

$errors = [];
$days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$op = (string) post('op', '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'delete') {
        db_exec('DELETE FROM doctor_schedules WHERE id = ?', 'i', [(int)post('id', 0)]);
        logActivity('schedule.delete', 'Deleted schedule slot #' . post('id', 0) . '.');
        setFlash('success', 'Schedule slot removed.');
        go('admin/schedules/index.php');
    }
    [$errors, $v] = validate(['doctor_id' => ['required'], 'day_of_week' => ['required'], 'start_time' => ['required'], 'end_time' => ['required']], $_POST);
    if ($v['start_time'] !== '' && $v['end_time'] !== '' && strtotime($v['end_time']) <= strtotime($v['start_time'])) {
        $errors['end_time'] = 'End time must be after start time.';
    }
    if (!$errors) {
        if ($op === 'create') {
            db_exec('INSERT INTO doctor_schedules (doctor_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)',
                'iiss', [(int)$v['doctor_id'], (int)$v['day_of_week'], $v['start_time'], $v['end_time']]);
            logActivity('schedule.create', 'Added availability slot.');
            setFlash('success', 'Availability slot added.');
        } else {
            db_exec('UPDATE doctor_schedules SET doctor_id = ?, day_of_week = ?, start_time = ?, end_time = ? WHERE id = ?',
                'iissi', [(int)$v['doctor_id'], (int)$v['day_of_week'], $v['start_time'], $v['end_time'], (int)post('id', 0)]);
            logActivity('schedule.update', 'Updated availability slot.');
            setFlash('success', 'Availability slot updated.');
        }
        go('admin/schedules/index.php');
    }
}

$editing = null;
$action = (string) getv('action', '');
if ($action === 'edit' || $action === 'create') {
    $eid = (int) getv('id', 0);
    if ($action === 'edit') {
        $editing = db_one('SELECT * FROM doctor_schedules WHERE id = ?', 'i', [$eid]);
        if (!$editing) { setFlash('error', 'Schedule slot not found.'); go('admin/schedules/index.php'); }
    }
}
$doctorFilter = (int) getv('doctor', 0);
$where = $doctorFilter ? ' WHERE s.doctor_id = ?' : '';
$rows = db_all('SELECT s.*, u.name AS doctor_name, dep.name AS department FROM doctor_schedules s
                JOIN doctors d ON d.id = s.doctor_id JOIN users u ON u.id = d.user_id
                LEFT JOIN departments dep ON dep.id = d.department_id' . $where . ' ORDER BY u.name, s.day_of_week, s.start_time',
    $doctorFilter ? 'i' : '', $doctorFilter ? [$doctorFilter] : []);
$doctors = db_all('SELECT d.id, u.name FROM doctors d JOIN users u ON u.id = d.user_id ORDER BY u.name');
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading"><div><h1><?= $editing ? 'Edit Schedule' : 'Doctor Schedules' ?></h1><p>Define weekly availability slots used for appointment booking.</p></div><a class="btn btn-primary btn-sm" href="<?= e(url('admin/schedules/index.php?action=create')) ?>"><i class="bi bi-plus-lg me-1"></i>Add Slot</a></div>

<div class="row g-3">
  <div class="col-lg-4"><div class="card card-ml"><div class="card-header"><h6 class="card-title-sm"><?= $editing ? 'Edit availability' : 'New availability slot' ?></h6></div><div class="card-body">
    <form method="post" action="" class="row g-3"><?= csrfField() ?><input type="hidden" name="op" value="<?= $editing ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
      <div class="col-12"><label class="form-label">Doctor *</label><select class="form-select" name="doctor_id" required><?= doctorOptions($editing ? (int)$editing['doctor_id'] : ($doctorFilter ?: null), false) ?></select></div>
      <div class="col-12"><label class="form-label">Day of week *</label><select class="form-select" name="day_of_week"><?php foreach ($days as $i => $day): ?><option value="<?= $i ?>" <?= ($editing && (int)$editing['day_of_week'] === $i) ? 'selected' : '' ?>><?= $day ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label">Start time *</label><input type="time" class="form-control" name="start_time" value="<?= oldValue('start_time', $editing) ?>" required></div>
      <div class="col-md-6"><label class="form-label">End time *</label><input type="time" class="form-control <?= isset($errors['end_time']) ? 'is-invalid' : '' ?>" name="end_time" value="<?= oldValue('end_time', $editing) ?>" required><?= fieldError($errors, 'end_time') ?></div>
      <div class="col-12 d-flex gap-2"><button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Save Slot</button><a class="btn btn-outline-secondary" href="<?= e(url('admin/schedules/index.php')) ?>">Cancel</a></div>
    </form>
  </div></div></div>
  <div class="col-lg-8"><div class="card card-ml"><div class="table-toolbar"><form method="get" class="d-flex gap-2"><select name="doctor" class="form-select" style="width:220px" onchange="this.form.submit()"><option value="">All doctors</option><?php foreach ($doctors as $d): ?><option value="<?= (int)$d['id'] ?>" <?= $doctorFilter === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></form><span class="text-muted small"><?= count($rows) ?> slot(s)</span></div>
    <div class="table-responsive"><table class="table table-ml"><thead><tr><th>Doctor</th><th>Day</th><th>Time</th><th class="actions">Actions</th></tr></thead><tbody>
      <?php if (!$rows): ?><tr><td colspan="4"><div class="empty-state"><i class="bi bi-calendar2-week"></i><h6>No slots defined</h6></div></td></tr><?php else: ?>
      <?php foreach ($rows as $row): ?><tr>
        <td><div class="person-cell"><?= avatar(['name' => $row['doctor_name']]) ?><div><strong><?= e($row['doctor_name']) ?></strong><small><?= e($row['department'] ?? '—') ?></small></div></div></td>
        <td><?= e($days[(int)$row['day_of_week']]) ?></td>
        <td><?= e(formatTime($row['start_time'])) ?> – <?= e(formatTime($row['end_time'])) ?></td>
        <td class="actions"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/schedules/index.php?action=edit&id=' . $row['id'])) ?>"><i class="bi bi-pencil-square"></i></a><?= deleteForm(url('admin/schedules/index.php'), (int)$row['id'], 'Delete slot', 'Remove this availability slot?') ?></td>
      </tr><?php endforeach; endif; ?>
    </tbody></table></div>
  </div></div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
