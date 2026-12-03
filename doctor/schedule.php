<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('doctor');
$pageTitle = 'My Schedule';
$did = currentDoctorId();
if (!$did) { go('logout.php'); }
$days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$errors = [];
$op = (string) post('op', '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'delete') {
        db_exec('DELETE FROM doctor_schedules WHERE id = ? AND doctor_id = ?', 'ii', [(int)post('id', 0), $did]);
        setFlash('success', 'Availability slot removed.');
        go('doctor/schedule.php');
    }
    [$errors, $v] = validate(['day_of_week' => ['required'], 'start_time' => ['required'], 'end_time' => ['required']], $_POST);
    if ($v['end_time'] && $v['start_time'] && strtotime($v['end_time']) <= strtotime($v['start_time'])) { $errors['end_time'] = 'End time must be after start time.'; }
    if (!$errors) {
        if ($op === 'create') {
            db_exec('INSERT INTO doctor_schedules (doctor_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)', 'iiss', [$did, (int)$v['day_of_week'], $v['start_time'], $v['end_time']]);
            setFlash('success', 'Availability slot added.');
        } else {
            db_exec('UPDATE doctor_schedules SET day_of_week = ?, start_time = ?, end_time = ? WHERE id = ? AND doctor_id = ?', 'issii', [(int)$v['day_of_week'], $v['start_time'], $v['end_time'], (int)post('id', 0), $did]);
            setFlash('success', 'Availability slot updated.');
        }
        logActivity('schedule.update', 'Doctor updated availability.');
        go('doctor/schedule.php');
    }
}
$editing = null;
$action = (string) getv('action', '');
if ($action === 'edit' || $action === 'create') {
    if ($action === 'edit') {
        $editing = db_one('SELECT * FROM doctor_schedules WHERE id = ? AND doctor_id = ?', 'ii', [(int)getv('id', 0), $did]);
        if (!$editing) { setFlash('error', 'Slot not found.'); go('doctor/schedule.php'); }
    }
}
$slots = db_all('SELECT * FROM doctor_schedules WHERE doctor_id = ? ORDER BY day_of_week, start_time', 'i', [$did]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>My Schedule</h1><p>Set the weekly hours patients can book appointments.</p></div><a class="btn btn-primary btn-sm" href="<?= e(url('doctor/schedule.php?action=create')) ?>"><i class="bi bi-plus-lg me-1"></i>Add Slot</a></div>
<div class="row g-3">
  <div class="col-lg-4"><div class="card card-ml"><div class="card-header"><h6 class="card-title-sm"><?= $editing ? 'Edit slot' : 'Availability slot' ?></h6></div><div class="card-body"><form method="post" class="row g-3">
    <?= csrfField() ?><input type="hidden" name="op" value="<?= $editing ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
    <div class="col-12"><label class="form-label">Day *</label><select name="day_of_week" class="form-select"><?php foreach ($days as $i => $day): ?><option value="<?= $i ?>" <?= ($editing && (int)$editing['day_of_week'] === $i) ? 'selected' : '' ?>><?= $day ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label">Start *</label><input type="time" name="start_time" class="form-control" value="<?= oldValue('start_time', $editing) ?>" required></div>
    <div class="col-md-6"><label class="form-label">End *</label><input type="time" name="end_time" class="form-control <?= isset($errors['end_time']) ? 'is-invalid' : '' ?>" value="<?= oldValue('end_time', $editing) ?>" required><?= fieldError($errors, 'end_time') ?></div>
    <div class="col-12"><button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save Slot</button> <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('doctor/schedule.php')) ?>">Cancel</a></div>
  </form></div></div></div>
  <div class="col-lg-8"><div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Weekly Availability</h6><div class="section-subtitle">Patients can only book inside these hours</div></div>
    <div class="table-responsive"><table class="table table-ml"><thead><tr><th>Day</th><th>From</th><th>To</th><th>Status</th><th class="actions">Actions</th></tr></thead><tbody>
    <?php if (!$slots): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-calendar2-week"></i><h6>No availability set</h6><p>Add slots so patients can book time with you.</p></div></td></tr><?php else: ?>
    <?php foreach ($slots as $s): ?><tr><td class="cell-name"><?= e($days[(int)$s['day_of_week']]) ?></td><td><?= e(formatTime($s['start_time'])) ?></td><td><?= e(formatTime($s['end_time'])) ?></td><td><?= $s['is_active'] ? statusBadge('active') : statusBadge('inactive') ?></td>
    <td class="actions"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('doctor/schedule.php?action=edit&id=' . $s['id'])) ?>"><i class="bi bi-pencil-square"></i></a><?= deleteForm(url('doctor/schedule.php'), (int)$s['id'], 'Delete slot', 'Remove this availability slot?') ?></td></tr><?php endforeach; endif; ?>
    </tbody></table></div>
  </div></div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
