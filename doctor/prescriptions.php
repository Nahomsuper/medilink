<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('doctor');
$pageTitle = 'Prescriptions';
$did = currentDoctorId();
if (!$did) { go('logout.php'); }

$errors = [];
$op = (string) post('op', '');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'delete') {
        $id = (int) post('id', 0);
        db_exec('DELETE FROM prescriptions WHERE id = ? AND doctor_id = ?', 'ii', [$id, $did]);
        logActivity('prescription.delete', 'Deleted prescription #' . $id . '.');
        setFlash('success', 'Prescription deleted.');
        go('doctor/prescriptions.php');
    }
    [$errors, $v] = validate(['patient_id' => ['required'], 'prescription_date' => ['required'], 'notes' => []], $_POST);
    $pid = (int) $v['patient_id'];
    if (!db_count('SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND doctor_id = ?', 'ii', [$pid, $did])) {
        $errors['general'] = 'That patient is not assigned to you.';
    }
    $items = [];
    foreach (($_POST['medicine'] ?? []) as $i => $med) {
        $med = trim((string)$med);
        if ($med === '') { continue; }
        $items[] = [$med, (string)($_POST['dosage'][$i] ?? ''), (string)($_POST['frequency'][$i] ?? ''), (string)($_POST['duration'][$i] ?? ''), (string)($_POST['instructions'][$i] ?? '')];
    }
    if (!$items) { $errors['items'] = 'Add at least one medicine.'; }
    if (!$errors) {
        db_begin();
        try {
            $aid = (int) post('appointment_id', 0) ?: null;
            if ($op === 'create') {
                $no = 'PRE-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                $res = db_exec('INSERT INTO prescriptions (prescription_no, appointment_id, patient_id, doctor_id, prescription_date, notes) VALUES (?, ?, ?, ?, ?, ?)',
                    'siiiss', [$no, $aid, $pid, $did, $v['prescription_date'], $v['notes'] ?: null]);
                $presId = (int)$res['insert_id'];
                logActivity('prescription.create', 'Issued prescription ' . $no . '.');
                setFlash('success', 'Prescription issued: ' . $no);
            } else {
                $presId = (int) post('id', 0);
                $own = db_one('SELECT id FROM prescriptions WHERE id = ? AND doctor_id = ?', 'ii', [$presId, $did]);
                if (!$own) { throw new RuntimeException('Prescription not found.'); }
                db_exec('UPDATE prescriptions SET patient_id = ?, appointment_id = ?, prescription_date = ?, notes = ? WHERE id = ?',
                    'siisi', [$pid, $aid, $v['prescription_date'], $v['notes'] ?: null, $presId]);
                db_exec('DELETE FROM prescription_items WHERE prescription_id = ?', 'i', [$presId]);
                logActivity('prescription.update', 'Updated prescription #' . $presId . '.');
                setFlash('success', 'Prescription updated.');
            }
            foreach ($items as $item) {
                db_exec('INSERT INTO prescription_items (prescription_id, medicine, dosage, frequency, duration, instructions) VALUES (?, ?, ?, ?, ?, ?)', 'isssss', [$presId, ...$item]);
            }
            db_commit();
            $uid = (int) db_one('SELECT user_id FROM patients WHERE id = ?', 'i', [$pid])['user_id'];
            notify($uid, 'New prescription', 'A prescription has been issued and is available in your records.', 'patient/prescriptions.php');
            go('doctor/prescriptions.php');
        } catch (Throwable $e) {
            db_rollback();
            $errors['general'] = 'Could not save prescription: ' . $e->getMessage();
        }
    }
}
$editing = null;
$action = (string) getv('action', '');
if ($action === 'edit' || $action === 'create') {
    if ($action === 'edit') {
        $editing = db_one('SELECT * FROM prescriptions WHERE id = ? AND doctor_id = ?', 'ii', [(int) getv('id', 0), $did]);
        if (!$editing) { setFlash('error', 'Prescription not found.'); go('doctor/prescriptions.php'); }
    }
}
$editItems = $editing ? db_all('SELECT * FROM prescription_items WHERE prescription_id = ?', 'i', [(int)$editing['id']]) : [];
$rows = db_all('SELECT pr.*, pu.name AS patient_name, COUNT(i.id) AS item_count FROM prescriptions pr
                JOIN patients p ON p.id = pr.patient_id JOIN users pu ON pu.id = p.user_id
                LEFT JOIN prescription_items i ON i.prescription_id = pr.id
                WHERE pr.doctor_id = ? GROUP BY pr.id ORDER BY pr.prescription_date DESC LIMIT 100', 'i', [$did]);
$myApts = db_all('SELECT a.id, a.appointment_date, pu.name AS patient_name FROM appointments a JOIN patients p ON p.id = a.patient_id JOIN users pu ON pu.id = p.user_id WHERE a.doctor_id = ? ORDER BY a.appointment_date DESC LIMIT 50', 'i', [$did]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>Prescriptions</h1><p>Issue and manage prescriptions for your patients.</p></div><a class="btn btn-primary btn-sm" href="<?= e(url('doctor/prescriptions.php?action=create')) ?>"><i class="bi bi-plus-lg me-1"></i>New Prescription</a></div>
<?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>
<?php if ($editing || $action === 'create'): ?>
<div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm"><?= $editing ? 'Edit prescription' : 'New prescription' ?></h6></div><div class="card-body"><form method="post" class="row g-3">
  <?= csrfField() ?><input type="hidden" name="op" value="<?= $editing ? 'update' : 'create' ?>"><input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
  <div class="col-md-4"><label class="form-label">Patient *</label><select name="patient_id" class="form-select" required><?= patientOptions($editing ? (int)$editing['patient_id'] : null, true) ?></select><?= fieldError($errors, 'patient_id') ?></div>
  <div class="col-md-4"><label class="form-label">Related appointment</label><select name="appointment_id" class="form-select"><option value="">— None —</option><?php foreach ($myApts as $a): ?><option value="<?= (int)$a['id'] ?>" <?= ($editing && (int)$editing['appointment_id'] === (int)$a['id']) ? 'selected' : '' ?>><?= e($a['patient_name'] . ' · ' . formatDate($a['appointment_date'])) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><label class="form-label">Date *</label><input type="date" class="form-control" name="prescription_date" value="<?= oldValue('prescription_date', $editing, date('Y-m-d')) ?>" required></div>
  <div class="col-12"><div class="d-flex justify-content-between align-items-center mb-2"><label class="form-label mb-0">Medicines *</label><button type="button" class="btn btn-sm btn-outline-primary" id="addItem"><i class="bi bi-plus-lg me-1"></i>Add row</button></div>
    <div id="prescriptionItems">
    <?php $itemRows = $editItems ?: [['medicine'=>'','dosage'=>'','frequency'=>'','duration'=>'','instructions'=>'']]; ?>
    <?php foreach ($itemRows as $it): ?>
      <div class="row g-2 item-row mb-2"><div class="col-md-3"><input class="form-control" name="medicine[]" placeholder="Medicine *" value="<?= e($it['medicine']) ?>"></div><div class="col-md-2"><input class="form-control" name="dosage[]" placeholder="Dosage" value="<?= e($it['dosage']) ?>"></div><div class="col-md-2"><input class="form-control" name="frequency[]" placeholder="Frequency" value="<?= e($it['frequency']) ?>"></div><div class="col-md-2"><input class="form-control" name="duration[]" placeholder="Duration" value="<?= e($it['duration']) ?>"></div><div class="col-md-2"><input class="form-control" name="instructions[]" placeholder="Instructions" value="<?= e($it['instructions']) ?>"></div><div class="col-md-1"><button type="button" class="btn btn-outline-danger btn-sm remove-item"><i class="bi bi-x-lg"></i></button></div></div>
    <?php endforeach; ?>
    </div><?= fieldError($errors, 'items') ?>
  </div>
  <div class="col-12"><label class="form-label">Notes</label><input class="form-control" name="notes" value="<?= oldValue('notes', $editing) ?>" placeholder="e.g. Take after meals"></div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save Prescription</button><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('doctor/prescriptions.php')) ?>">Cancel</a></div>
</form></div></div>
<?php endif; ?>
<div class="card card-ml"><div class="table-responsive"><table class="table table-ml"><thead><tr><th>Prescription</th><th>Patient</th><th>Date</th><th>Medicines</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-capsule"></i><h6>No prescriptions yet</h6></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?><tr>
  <td class="cell-name"><?= e($row['prescription_no']) ?> <div class="cell-sub"><?= (int)$row['item_count'] ?> item(s)</div></td>
  <td><?= e($row['patient_name']) ?></td><td><?= e(formatDate($row['prescription_date'])) ?></td>
  <td><button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#items<?= (int)$row['id'] ?>">View items</button></td>
  <td class="actions"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('doctor/prescriptions.php?action=edit&id=' . $row['id'])) ?>"><i class="bi bi-pencil-square"></i></a><?= deleteForm(url('doctor/prescriptions.php'), (int)$row['id'], 'Delete prescription', 'Delete this prescription?') ?></td>
</tr>
<tr class="collapse" id="items<?= (int)$row['id'] ?>"><td colspan="5" class="bg-light"><div class="p-2"><?php $itemsRow = db_all('SELECT * FROM prescription_items WHERE prescription_id = ?', 'i', [(int)$row['id']]); foreach ($itemsRow as $it): ?><div class="small border-bottom py-1"><strong><?= e($it['medicine']) ?></strong> · <?= e($it['dosage'] ?: '—') ?> · <?= e($it['frequency'] ?: '—') ?> · <?= e($it['duration'] ?: '—') ?><div class="text-muted"><?= e($it['instructions'] ?: '') ?></div></div><?php endforeach; ?></div></td></tr>
<?php endforeach; endif; ?>
</tbody></table></div></div>
<?php
$pageScripts = '<script>
var addBtn=document.getElementById("addItem");
if(addBtn) addBtn.addEventListener("click",function(){var box=document.getElementById("prescriptionItems");var row=box.querySelector(".item-row").cloneNode(true);row.querySelectorAll("input").forEach(function(i){i.value="";});box.appendChild(row);});
document.addEventListener("click",function(e){if(e.target.closest(".remove-item")&&document.querySelectorAll("#prescriptionItems .item-row").length>1){e.target.closest(".item-row").remove();}});
</script>';
require_once __DIR__ . '/../includes/footer.php';
