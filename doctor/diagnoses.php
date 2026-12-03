<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('doctor');
$pageTitle = 'Diagnoses';
$did = currentDoctorId();
if (!$did) { go('logout.php'); }

$errors = [];
$op = (string) post('op', '');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'delete') {
        $id = (int) post('id', 0);
        db_exec('DELETE FROM diagnoses WHERE id = ? AND doctor_id = ?', 'ii', [$id, $did]);
        logActivity('diagnosis.delete', 'Deleted diagnosis #' . $id . '.');
        setFlash('success', 'Diagnosis deleted.');
        go('doctor/diagnoses.php');
    }
    [$errors, $v] = validate(['diagnosis' => ['required'], 'notes' => []], $_POST);
    if (!$errors) {
        $pid = (int) post('patient_id', 0);
        $allowed = db_count('SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND doctor_id = ?', 'ii', [$pid, $did]);
        if (!$allowed) { $errors['general'] = 'Patient is not assigned to you.'; }
        else {
            $aid = (int) post('appointment_id', 0) ?: null;
            if ($op === 'create') {
                db_exec('INSERT INTO diagnoses (appointment_id, patient_id, doctor_id, diagnosis, notes) VALUES (?, ?, ?, ?, ?)', 'iiiss', [$aid, $pid, $did, $v['diagnosis'], $v['notes'] ?: null]);
                logActivity('diagnosis.create', 'Added diagnosis for patient #' . $pid . '.');
                setFlash('success', 'Diagnosis recorded.');
            } else {
                db_exec('UPDATE diagnoses SET diagnosis = ?, notes = ? WHERE id = ? AND doctor_id = ?', 'ssii', [$v['diagnosis'], $v['notes'] ?: null, (int) post('id', 0), $did]);
                logActivity('diagnosis.update', 'Updated diagnosis #' . post('id', 0) . '.');
                setFlash('success', 'Diagnosis updated.');
            }
            go('doctor/diagnoses.php');
        }
    }
}
$editing = null;
$action = (string) getv('action', '');
if ($action === 'edit' || $action === 'create') {
    if ($action === 'edit') {
        $editing = db_one('SELECT * FROM diagnoses WHERE id = ? AND doctor_id = ?', 'ii', [(int) getv('id', 0), $did]);
        if (!$editing) { setFlash('error', 'Diagnosis not found.'); go('doctor/diagnoses.php'); }
    }
}
$myPatients = db_all('SELECT DISTINCT p.id, u.name FROM appointments a JOIN patients p ON p.id = a.patient_id JOIN users u ON u.id = p.user_id WHERE a.doctor_id = ? ORDER BY u.name', 'i', [$did]);
$rows = db_all('SELECT dg.*, pu.name AS patient_name FROM diagnoses dg JOIN patients p ON p.id = dg.patient_id JOIN users pu ON pu.id = p.user_id WHERE dg.doctor_id = ? ORDER BY dg.created_at DESC LIMIT 100', 'i', [$did]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>Diagnoses</h1><p>Search and manage diagnoses you have recorded.</p></div><a class="btn btn-primary btn-sm" href="<?= e(url('doctor/diagnoses.php?action=create')) ?>"><i class="bi bi-plus-lg me-1"></i>Add Diagnosis</a></div>
<?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>
<?php if ($editing || $action === 'create'): ?>
<div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm"><?= $editing ? 'Edit diagnosis' : 'New diagnosis' ?></h6></div><div class="card-body"><form method="post" class="row g-3">
  <?= csrfField() ?><input type="hidden" name="op" value="<?= $editing ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
  <div class="col-md-5"><label class="form-label">Patient *</label><select name="patient_id" class="form-select" required><?= patientOptions($editing ? (int)$editing['patient_id'] : null, true) ?></select></div>
  <div class="col-md-7"><label class="form-label">Diagnosis *</label><input class="form-control" name="diagnosis" value="<?= oldValue('diagnosis', $editing) ?>" placeholder="e.g. Mild angina" required></div>
  <div class="col-12"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="2"><?= oldValue('notes', $editing) ?></textarea></div>
  <div class="col-12"><button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save Diagnosis</button> <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('doctor/diagnoses.php')) ?>">Cancel</a></div>
</form></div></div>
<?php endif; ?>
<div class="card card-ml"><div class="table-responsive"><table class="table table-ml"><thead><tr><th>Patient</th><th>Diagnosis</th><th>Notes</th><th>Recorded</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-clipboard2-pulse"></i><h6>No diagnoses recorded</h6></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?><tr>
  <td class="cell-name"><?= e($row['patient_name']) ?></td><td><span class="badge bg-primary-soft text-primary"><?= e($row['diagnosis']) ?></span></td>
  <td><?= e(mb_strimwidth((string)($row['notes'] ?? '—'), 0, 50, '...')) ?></td><td><?= e(formatDateTime($row['created_at'])) ?></td>
  <td class="actions"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('doctor/diagnoses.php?action=edit&id=' . $row['id'])) ?>"><i class="bi bi-pencil-square"></i></a><?= deleteForm(url('doctor/diagnoses.php'), (int)$row['id'], 'Delete diagnosis', 'Delete this diagnosis?') ?></td>
</tr><?php endforeach; endif; ?>
</tbody></table></div></div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
