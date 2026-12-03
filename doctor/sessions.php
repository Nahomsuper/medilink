<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('doctor');
$pageTitle = 'Clinic Sessions';
$did = currentDoctorId();
if (!$did) { go('logout.php'); }

$errors = [];
$op = (string) post('op', '');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'delete') {
        db_exec('DELETE FROM clinic_sessions WHERE id = ? AND doctor_id = ?', 'ii', [(int)post('id', 0), $did]);
        logActivity('session.delete', 'Deleted clinic session #' . post('id', 0) . '.');
        setFlash('success', 'Clinic session deleted.');
        go('doctor/sessions.php');
    }
    [$errors, $v] = validate(['title' => ['required', 'min:2'], 'purpose' => ['max:500'], 'session_date' => ['required'], 'start_time' => ['required'], 'end_time' => ['required']], $_POST);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['session_date']) || strtotime($v['session_date']) < strtotime(date('Y-m-d'))) { $errors['session_date'] = 'Choose today or a future date.'; }
    if ($v['end_time'] && $v['start_time'] && strtotime($v['end_time']) <= strtotime($v['start_time'])) { $errors['end_time'] = 'End time must be after start time.'; }
    $capacity = max(1, min(50, (int) post('capacity', 1)));
    if (!$errors) {
        if ($op === 'create') {
            db_exec('INSERT INTO clinic_sessions (doctor_id, title, purpose, session_date, start_time, end_time, capacity) VALUES (?, ?, ?, ?, ?, ?, ?)',
                'isssssi', [$did, $v['title'], $v['purpose'] ?: null, $v['session_date'], $v['start_time'], $v['end_time'], $capacity]);
            logActivity('session.create', 'Created clinic session ' . $v['title'] . '.');
            setFlash('success', 'Clinic session created successfully.');
        } else {
            db_exec('UPDATE clinic_sessions SET title = ?, purpose = ?, session_date = ?, start_time = ?, end_time = ?, capacity = ?, status = ? WHERE id = ? AND doctor_id = ?',
                'ssssisiii', [$v['title'], $v['purpose'] ?: null, $v['session_date'], $v['start_time'], $v['end_time'], $capacity, (string)post('status', 'scheduled'), (int)post('id', 0), $did]);
            logActivity('session.update', 'Updated clinic session #' . post('id', 0) . '.');
            setFlash('success', 'Clinic session updated.');
        }
        go('doctor/sessions.php');
    }
}
$editing = null;
$action = (string) getv('action', '');
if ($action === 'edit' || $action === 'create') {
    if ($action === 'edit') {
        $editing = db_one('SELECT * FROM clinic_sessions WHERE id = ? AND doctor_id = ?', 'ii', [(int)getv('id', 0), $did]);
        if (!$editing) { setFlash('error', 'Session not found.'); go('doctor/sessions.php'); }
    }
}
$rows = db_all('SELECT s.*, (SELECT COUNT(*) FROM appointments a WHERE a.session_id = s.id AND a.status NOT IN ("cancelled","rejected")) AS booked
                FROM clinic_sessions s WHERE s.doctor_id = ? ORDER BY s.session_date DESC, s.start_time', 'i', [$did]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1><?= $editing ? 'Edit Clinic Session' : 'Clinic Sessions' ?></h1><p>Create group consultation sessions with a title, time and patient capacity.</p></div><a class="btn btn-primary btn-sm" href="<?= e(url('doctor/sessions.php?action=create')) ?>"><i class="bi bi-plus-lg me-1"></i>New Session</a></div>
<div class="row g-3">
  <div class="col-lg-4"><div class="card card-ml"><div class="card-header"><h6 class="card-title-sm"><?= $editing ? 'Edit session' : 'New session' ?></h6></div><div class="card-body"><form method="post" class="row g-3">
    <?= csrfField() ?><input type="hidden" name="op" value="<?= $editing ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
    <div class="col-12"><label class="form-label">Title *</label><input class="form-control <?= isset($errors['title']) ? 'is-invalid' : '' ?>" name="title" value="<?= oldValue('title', $editing) ?>" placeholder="e.g. Cardiology Follow-Up Clinic" required><?= fieldError($errors, 'title') ?></div>
    <div class="col-12"><label class="form-label">Purpose</label><textarea class="form-control" name="purpose" rows="2"><?= oldValue('purpose', $editing) ?></textarea></div>
    <div class="col-12"><label class="form-label">Date *</label><input type="date" class="form-control <?= isset($errors['session_date']) ? 'is-invalid' : '' ?>" name="session_date" value="<?= oldValue('session_date', $editing, date('Y-m-d')) ?>" min="<?= e(date('Y-m-d')) ?>" required><?= fieldError($errors, 'session_date') ?></div>
    <div class="col-md-6"><label class="form-label">Start *</label><input type="time" class="form-control" name="start_time" value="<?= oldValue('start_time', $editing, '09:00') ?>" required></div>
    <div class="col-md-6"><label class="form-label">End *</label><input type="time" class="form-control <?= isset($errors['end_time']) ? 'is-invalid' : '' ?>" name="end_time" value="<?= oldValue('end_time', $editing, '12:00') ?>" required><?= fieldError($errors, 'end_time') ?></div>
    <div class="col-md-6"><label class="form-label">Capacity (patients)</label><input type="number" min="1" max="50" class="form-control" name="capacity" value="<?= oldValue('capacity', $editing, '1') ?>"></div>
    <?php if ($editing): ?><div class="col-md-6"><label class="form-label">Status</label><select class="form-select" name="status"><option value="scheduled" <?= $editing['status'] === 'scheduled' ? 'selected' : '' ?>>Scheduled</option><option value="completed" <?= $editing['status'] === 'completed' ? 'selected' : '' ?>>Completed</option><option value="cancelled" <?= $editing['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option></select></div><?php endif; ?>
    <div class="col-12 d-flex gap-2"><button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save Session</button><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('doctor/sessions.php')) ?>">Cancel</a></div>
  </form></div></div></div>
  <div class="col-lg-8"><div class="card card-ml"><div class="table-responsive"><table class="table table-ml"><thead><tr><th>Session</th><th>Date & Time</th><th>Capacity</th><th>Status</th><th class="actions">Actions</th></tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-calendar2-week"></i><h6>No sessions yet</h6><p>Create one manually or ask the AI assistant to create it for you.</p><a class="btn btn-primary btn-sm mt-2" href="<?= e(url('ai/chat.php')) ?>">Ask AI</a></div></td></tr><?php else: ?>
  <?php foreach ($rows as $row): ?><tr>
    <td class="cell-name"><?= e($row['title']) ?><div class="cell-sub"><?= e(mb_strimwidth((string)($row['purpose'] ?? ''), 0, 50, '...')) ?></div></td>
    <td><?= e(formatDate($row['session_date'])) ?><div class="cell-sub"><?= e(formatTime($row['start_time'])) ?> – <?= e(formatTime($row['end_time'])) ?></div></td>
    <td><?= (int)$row['booked'] ?> / <?= (int)$row['capacity'] ?></td><td><span class="badge bg-<?= $row['status'] === 'scheduled' ? 'primary-soft text-primary' : 'secondary-soft text-secondary' ?>"><?= e(ucfirst($row['status'])) ?></span></td>
    <td class="actions"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('doctor/sessions.php?action=edit&id=' . $row['id'])) ?>"><i class="bi bi-pencil-square"></i></a><?= deleteForm(url('doctor/sessions.php'), (int)$row['id'], 'Delete session', 'Delete session ' . $row['title'] . '? Appointments linked to it will remain.') ?></td>
  </tr><?php endforeach; endif; ?>
  </tbody></table></div></div></div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
