<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('doctor');
$pageTitle = 'Medical Records';
$did = currentDoctorId();
if (!$did) { go('logout.php'); }

$errors = [];
$op = (string) post('op', '');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'delete') {
        $id = (int) post('id', 0);
        db_exec('DELETE FROM medical_records WHERE id = ? AND doctor_id = ?', 'ii', [$id, $did]);
        logActivity('record.delete', 'Deleted medical record #' . $id . '.');
        setFlash('success', 'Medical record deleted.');
        go('doctor/medical-records.php');
    }
    [$errors, $v] = validate(['symptoms' => [], 'examination' => [], 'notes' => []], $_POST);
    if (!$errors) {
        db_exec('UPDATE medical_records SET symptoms = ?, examination = ?, notes = ? WHERE id = ? AND doctor_id = ?',
            'sssii', [$v['symptoms'] ?: null, $v['examination'] ?: null, $v['notes'] ?: null, (int) post('id', 0), $did]);
        logActivity('record.update', 'Updated medical record #' . post('id', 0) . '.');
        setFlash('success', 'Medical record updated.');
        go('doctor/medical-records.php');
    }
}
$editing = null;
if (getv('action') === 'edit') {
    $editing = db_one('SELECT mr.*, pu.name AS patient_name FROM medical_records mr JOIN patients p ON p.id = mr.patient_id JOIN users pu ON pu.id = p.user_id WHERE mr.id = ? AND mr.doctor_id = ?', 'ii', [(int) getv('id', 0), $did]);
    if (!$editing) { setFlash('error', 'Record not found.'); go('doctor/medical-records.php'); }
}
$search = trim((string) getv('search', ''));
$where = ' WHERE mr.doctor_id = ?'; $types = 'i'; $params = [$did];
if ($search !== '') { $where .= ' AND pu.name LIKE ?'; $types .= 's'; $params[] = "%$search%"; }
$base = 'FROM medical_records mr JOIN patients p ON p.id = mr.patient_id JOIN users pu ON pu.id = p.user_id' . $where;
$total = db_count('SELECT COUNT(*) ' . $base, $types, $params);
$p = paginate($total, 10);
$rows = db_all('SELECT mr.*, pu.name AS patient_name ' . $base . ' ORDER BY mr.record_date DESC LIMIT ? OFFSET ?', $types . 'ii', [...$params, $p['perPage'], $p['offset']]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>Medical Records</h1><p>Clinical notes you have recorded for your patients.</p></div></div>
<?php if ($editing): ?>
<div class="card card-ml mb-3"><div class="card-header d-flex justify-content-between"><h6 class="card-title-sm">Edit record · <?= e($editing['patient_name']) ?></h6><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('doctor/medical-records.php')) ?>">Cancel</a></div><div class="card-body"><form method="post" class="row g-3">
  <?= csrfField() ?><input type="hidden" name="op" value="update"><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>">
  <div class="col-md-6"><label class="form-label">Symptoms</label><textarea name="symptoms" class="form-control" rows="3"><?= oldValue('symptoms', $editing) ?></textarea></div>
  <div class="col-md-6"><label class="form-label">Examination</label><textarea name="examination" class="form-control" rows="3"><?= oldValue('examination', $editing) ?></textarea></div>
  <div class="col-12"><label class="form-label">Clinical notes</label><textarea name="notes" class="form-control" rows="2"><?= oldValue('notes', $editing) ?></textarea></div>
  <div class="col-12"><button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save Changes</button></div>
</form></div></div>
<?php endif; ?>
<div class="card card-ml"><div class="table-toolbar"><form class="d-flex gap-2" method="get"><input type="search" name="search" class="form-control" style="width:240px" placeholder="Search patient" value="<?= e($search) ?>"><button class="btn btn-primary btn-sm"><i class="bi bi-search"></i></button></form><span class="text-muted small"><?= (int)$p['total'] ?> record(s)</span></div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Patient</th><th>Record date</th><th>Notes</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="4"><div class="empty-state"><i class="bi bi-file-text"></i><h6>No medical records</h6><p>Records created during consultations appear here.</p></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?><tr>
  <td><div class="person-cell"><?= avatar(['name' => $row['patient_name']]) ?><div><strong><?= e($row['patient_name']) ?></strong><small>Record #<?= (int)$row['id'] ?></small></div></div></td>
  <td><?= e(formatDate($row['record_date'])) ?></td>
  <td><?= e(mb_strimwidth((string)($row['notes'] ?? '—'), 0, 60, '...')) ?></td>
  <td class="actions"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('doctor/medical-records.php?action=edit&id=' . $row['id'])) ?>"><i class="bi bi-pencil-square"></i></a><?= deleteForm(url('doctor/medical-records.php'), (int)$row['id'], 'Delete record', 'Delete this medical record?') ?></td>
</tr><?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($p) ?></div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
