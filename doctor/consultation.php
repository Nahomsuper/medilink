<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('doctor');
$pageTitle = 'Consultation';
$did = currentDoctorId();
if (!$did) { go('logout.php'); }
$id = (int) getv('id', 0);
$apt = db_one('SELECT a.*, pu.name AS patient_name, p.medical_id, p.date_of_birth, p.gender, p.blood_group, p.address
               FROM appointments a JOIN patients p ON p.id = a.patient_id JOIN users pu ON pu.id = p.user_id
               WHERE a.id = ? AND a.doctor_id = ?', 'ii', [$id, $did]);
if (!$apt) { setFlash('error', 'Appointment not found or not assigned to you.'); go('doctor/appointments.php'); }

$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    [$errors, $v] = validate(['symptoms' => [], 'examination' => [], 'notes' => [], 'diagnosis' => ['required'], 'prescription_notes' => []], $_POST);
    $items = $_POST['medicine'] ?? [];
    $validItems = [];
    if (is_array($items)) {
        foreach ($items as $i => $med) {
            $med = trim((string)$med);
            if ($med === '') { continue; }
            $validItems[] = [
                'medicine'     => mb_substr($med, 0, 180),
                'dosage'       => mb_substr(trim((string)($_POST['dosage'][$i] ?? '')), 0, 80),
                'frequency'    => mb_substr(trim((string)($_POST['frequency'][$i] ?? '')), 0, 80),
                'duration'     => mb_substr(trim((string)($_POST['duration'][$i] ?? '')), 0, 80),
                'instructions' => trim((string)($_POST['instructions'][$i] ?? '')),
            ];
        }
    }
    if (!$errors) {
        db_begin();
        try {
            db_exec('INSERT INTO medical_records (patient_id, doctor_id, appointment_id, record_date, symptoms, examination, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE symptoms = VALUES(symptoms), examination = VALUES(examination), notes = VALUES(notes), record_date = VALUES(record_date)',
                'iiissss', [(int)$apt['patient_id'], $did, $id, $apt['appointment_date'], $v['symptoms'] ?: null, $v['examination'] ?: null, $v['notes'] ?: null]);
            db_exec('INSERT INTO diagnoses (appointment_id, patient_id, doctor_id, diagnosis, notes) VALUES (?, ?, ?, ?, ?)',
                'iiiss', [$id, (int)$apt['patient_id'], $did, $v['diagnosis'], $v['notes'] ?: null]);
            if ($validItems) {
                $presNo = 'PRE-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                $pres = db_exec('INSERT INTO prescriptions (prescription_no, appointment_id, patient_id, doctor_id, prescription_date, notes) VALUES (?, ?, ?, ?, ?, ?)',
                    'siiiss', [$presNo, $id, (int)$apt['patient_id'], $did, $apt['appointment_date'], $v['prescription_notes'] ?: null]);
                $presId = (int)$pres['insert_id'];
                foreach ($validItems as $item) {
                    db_exec('INSERT INTO prescription_items (prescription_id, medicine, dosage, frequency, duration, instructions) VALUES (?, ?, ?, ?, ?, ?)',
                        'isssss', [$presId, $item['medicine'], $item['dosage'], $item['frequency'], $item['duration'], $item['instructions']]);
                }
            }
            $complete = (string) post('complete', '') === '1';
            $newStatus = $complete ? 'completed' : 'confirmed';
            db_exec('UPDATE appointments SET status = ?, doctor_notes = ? WHERE id = ?', 'ssi', [$newStatus, $v['notes'] ?: null, $id]);
            db_commit();
            $uid = (int) db_one('SELECT user_id FROM patients WHERE id = ?', 'i', [(int)$apt['patient_id']])['user_id'];
            notify($uid, 'Consultation recorded', 'Your consultation notes and prescription from ' . formatDate($apt['appointment_date']) . ' are now available.', 'patient/medical-records.php');
            logActivity('consultation.save', 'Recorded consultation for appointment #' . $id . '.');
            setFlash('success', $complete ? 'Consultation saved and appointment completed.' : 'Consultation saved successfully.');
            go('doctor/appointments.php');
        } catch (Throwable $e) {
            db_rollback();
            $errors['general'] = 'Could not save consultation: ' . $e->getMessage();
        }
    }
}

$record = db_one('SELECT * FROM medical_records WHERE appointment_id = ?', 'i', [$id]);
$history = db_all('SELECT mr.*, a.appointment_date FROM medical_records mr LEFT JOIN appointments a ON a.id = mr.appointment_id WHERE mr.patient_id = ? AND mr.appointment_id <> ? ORDER BY mr.record_date DESC LIMIT 5', 'ii', [(int)$apt['patient_id'], $id]);
$pastDiagnoses = db_all('SELECT diagnosis, created_at FROM diagnoses WHERE patient_id = ? ORDER BY created_at DESC LIMIT 5', 'i', [(int)$apt['patient_id']]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>Consultation · <?= e($apt['appointment_no']) ?></h1><p><?= e(formatDate($apt['appointment_date'])) ?> at <?= e(formatTime($apt['appointment_time'])) ?> · <?= statusBadge($apt['status']) ?></p></div><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('doctor/appointments.php')) ?>"><i class="bi bi-arrow-left me-1"></i>Back</a></div>
<?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>

<div class="row g-3">
  <div class="col-lg-4">
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Patient</h6></div><div class="card-body text-center">
      <div class="avatar avatar-lg mx-auto mb-2"><?= e(initials((string)$apt['patient_name'])) ?></div>
      <h6 class="mb-0"><?= e($apt['patient_name']) ?></h6><div class="text-muted small"><?= e($apt['medical_id'] ?? '—') ?></div>
      <ul class="info-list mt-3 text-start">
        <li><span>DOB</span><strong><?= e(formatDate($apt['date_of_birth'])) ?></strong></li>
        <li><span>Gender</span><strong><?= e(ucfirst((string)($apt['gender'] ?? '—'))) ?></strong></li>
        <li><span>Blood group</span><strong><?= e($apt['blood_group'] ?? '—') ?></strong></li>
        <li><span>Address</span><strong style="max-width:170px"><?= e($apt['address'] ?? '—') ?></strong></li>
      </ul>
    </div></div>
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Reason for Visit</h6></div><div class="card-body"><div style="font-size:13px"><?= nl2br(e($apt['reason'] ?: 'No reason provided.')) ?></div></div></div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Medical History</h6></div><div class="card-body">
      <?php if (!$history && !$pastDiagnoses): ?><div class="empty-state"><i class="bi bi-file-text"></i><h6>No previous records</h6><p>This is the first visit on file.</p></div><?php else: ?>
        <?php foreach ($history as $h): ?><div class="border-bottom pb-2 mb-2"><div class="small fw-semibold"><?= e(formatDate($h['appointment_date'] ?: $h['record_date'])) ?></div><div class="text-muted small"><?= e(mb_strimwidth((string)($h['notes'] ?? ''), 0, 90, '...')) ?></div></div><?php endforeach; ?>
        <?php foreach ($pastDiagnoses as $d): ?><div class="mb-1"><span class="badge bg-light border text-dark"><?= e($d['diagnosis']) ?></span></div><?php endforeach; ?>
      <?php endif; ?>
    </div></div>
  </div>
  <div class="col-lg-8">
    <form method="post" action=""><?= csrfField() ?>
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Examination & Clinical Notes</h6><div class="section-subtitle">Recorded in the patient's medical record</div></div><div class="card-body">
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label">Symptoms</label><textarea class="form-control" name="symptoms" rows="3" placeholder="Reported symptoms"><?= oldValue('symptoms', $record) ?></textarea></div>
        <div class="col-md-6"><label class="form-label">Examination findings</label><textarea class="form-control" name="examination" rows="3" placeholder="Vitals, observations"><?= oldValue('examination', $record) ?></textarea></div>
        <div class="col-12"><label class="form-label">Clinical notes</label><textarea class="form-control" name="notes" rows="2" placeholder="General notes and advice"><?= oldValue('notes', $record) ?></textarea></div>
      </div>
    </div></div>
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Diagnosis *</h6></div><div class="card-body">
      <input class="form-control <?= isset($errors['diagnosis']) ? 'is-invalid' : '' ?>" name="diagnosis" value="<?= oldValue('diagnosis') ?>" placeholder="e.g. Mild angina" required><?= fieldError($errors, 'diagnosis') ?>
    </div></div>
    <div class="card card-ml mb-3"><div class="card-header d-flex justify-content-between align-items-center"><div><h6 class="card-title-sm">Prescription</h6><div class="section-subtitle">Add medicines, dosage and instructions</div></div><button type="button" class="btn btn-sm btn-outline-primary" id="addItem"><i class="bi bi-plus-lg me-1"></i>Add Medicine</button></div>
      <div class="card-body"><div id="prescriptionItems">
        <div class="row g-2 item-row mb-2">
          <div class="col-md-3"><input class="form-control" name="medicine[]" placeholder="Medicine name *"></div>
          <div class="col-md-2"><input class="form-control" name="dosage[]" placeholder="Dosage"></div>
          <div class="col-md-2"><input class="form-control" name="frequency[]" placeholder="Frequency"></div>
          <div class="col-md-2"><input class="form-control" name="duration[]" placeholder="Duration"></div>
          <div class="col-md-2"><input class="form-control" name="instructions[]" placeholder="Instructions"></div>
          <div class="col-md-1"><button type="button" class="btn btn-outline-danger btn-sm remove-item" title="Remove"><i class="bi bi-x-lg"></i></button></div>
        </div>
      </div>
      <div class="mt-2"><label class="form-label">Prescription notes</label><input class="form-control" name="prescription_notes" placeholder="e.g. Take after meals"></div>
      </div></div>
    <div class="card card-ml"><div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div class="form-check"><input class="form-check-input" type="checkbox" name="complete" value="1" id="completeCheck"><label class="form-check-label" for="completeCheck">Mark appointment as completed</label></div>
      <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="<?= e(url('doctor/appointments.php')) ?>">Cancel</a><button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Save Consultation</button></div>
    </div></div>
    </form>
  </div>
</div>
<?php
$pageScripts = '<script>
document.getElementById("addItem").addEventListener("click",function(){
  var box=document.getElementById("prescriptionItems");
  var row=box.querySelector(".item-row").cloneNode(true);
  row.querySelectorAll("input").forEach(function(i){i.value="";});
  box.appendChild(row);
});
document.addEventListener("click",function(e){
  if(e.target.closest(".remove-item") && document.querySelectorAll("#prescriptionItems .item-row").length>1){
    e.target.closest(".item-row").remove();
  }
});
</script>';
require_once __DIR__ . '/../includes/footer.php';
