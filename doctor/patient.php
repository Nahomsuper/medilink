<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('doctor');
$pageTitle = 'Patient Record';
$did = currentDoctorId();
if (!$did) { go('logout.php'); }
$id = (int) getv('id', 0);
$allowed = db_count('SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND doctor_id = ?', 'ii', [$id, $did]);
if (!$allowed) { setFlash('error', 'Patient not found in your care.'); go('doctor/patients.php'); }
$patient = db_one('SELECT p.*, u.name, u.email, u.phone FROM patients p JOIN users u ON u.id = p.user_id WHERE p.id = ?', 'i', [$id]);
$records = db_all('SELECT mr.*, u.name AS doctor_name FROM medical_records mr JOIN doctors d ON d.id = mr.doctor_id JOIN users u ON u.id = d.user_id WHERE mr.patient_id = ? ORDER BY mr.record_date DESC', 'i', [$id]);
$diagnoses = db_all('SELECT dg.*, u.name AS doctor_name FROM diagnoses dg JOIN doctors d ON d.id = dg.doctor_id JOIN users u ON u.id = d.user_id WHERE dg.patient_id = ? ORDER BY dg.created_at DESC', 'i', [$id]);
$prescriptions = db_all('SELECT pr.*, u.name AS doctor_name, (SELECT GROUP_CONCAT(i.medicine SEPARATOR ", ") FROM prescription_items i WHERE i.prescription_id = pr.id) AS medicines FROM prescriptions pr JOIN doctors d ON d.id = pr.doctor_id JOIN users u ON u.id = d.user_id WHERE pr.patient_id = ? ORDER BY pr.prescription_date DESC', 'i', [$id]);
$appointments = db_all('SELECT a.*, u.name AS doctor_name FROM appointments a JOIN doctors d ON d.id = a.doctor_id JOIN users u ON u.id = d.user_id WHERE a.patient_id = ? ORDER BY a.appointment_date DESC', 'i', [$id]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1><?= e($patient['name']) ?></h1><p>Complete medical history for <?= e($patient['medical_id'] ?? 'this patient') ?></p></div><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('doctor/patients.php')) ?>"><i class="bi bi-arrow-left me-1"></i>Back</a></div>
<div class="row g-3">
  <div class="col-lg-4"><div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Patient Profile</h6></div><div class="card-body text-center">
    <div class="avatar avatar-lg mx-auto mb-2"><?= e(initials((string)$patient['name'])) ?></div><h6 class="mb-0"><?= e($patient['name']) ?></h6><div class="text-muted small"><?= e($patient['email']) ?></div>
    <ul class="info-list mt-3 text-start">
      <li><span>Medical ID</span><strong><?= e($patient['medical_id'] ?? '—') ?></strong></li>
      <li><span>DOB</span><strong><?= e(formatDate($patient['date_of_birth'])) ?></strong></li>
      <li><span>Gender</span><strong><?= e(ucfirst((string)($patient['gender'] ?? '—'))) ?></strong></li>
      <li><span>Blood group</span><strong><?= e($patient['blood_group'] ?? '—') ?></strong></li>
      <li><span>Phone</span><strong><?= e($patient['phone'] ?? '—') ?></strong></li>
      <li><span>Address</span><strong style="max-width:170px"><?= e($patient['address'] ?? '—') ?></strong></li>
      <li><span>Emergency</span><strong style="max-width:170px"><?= e($patient['emergency_contact_phone'] ?? '—') ?></strong></li>
    </ul>
  </div></div></div>
  <div class="col-lg-8">
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Medical Records</h6></div><div class="card-body">
      <?php if (!$records): ?><div class="empty-state"><i class="bi bi-file-text"></i><h6>No records</h6></div><?php else: ?>
      <?php foreach ($records as $r): ?><div class="border rounded p-3 mb-2"><div class="d-flex justify-content-between"><strong><?= e(formatDate($r['record_date'])) ?></strong><span class="text-muted small"><?= e($r['doctor_name']) ?></span></div><div class="small mt-2"><strong>Symptoms:</strong> <?= nl2br(e($r['symptoms'] ?: '—')) ?></div><div class="small"><strong>Examination:</strong> <?= nl2br(e($r['examination'] ?: '—')) ?></div><div class="small"><strong>Notes:</strong> <?= nl2br(e($r['notes'] ?: '—')) ?></div></div><?php endforeach; endif; ?>
    </div></div>
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Diagnoses</h6></div><div class="card-body">
      <?php if (!$diagnoses): ?><div class="empty-state"><i class="bi bi-clipboard2-pulse"></i><h6>No diagnoses</h6></div><?php else: ?>
      <?php foreach ($diagnoses as $d): ?><div class="border-bottom py-2"><strong><?= e($d['diagnosis']) ?></strong><div class="text-muted small"><?= e($d['notes'] ?: '') ?></div><div class="cell-sub"><?= e(formatDateTime($d['created_at'])) ?> · <?= e($d['doctor_name']) ?></div></div><?php endforeach; endif; ?>
    </div></div>
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Prescriptions</h6></div><div class="card-body">
      <?php if (!$prescriptions): ?><div class="empty-state"><i class="bi bi-capsule"></i><h6>No prescriptions</h6></div><?php else: ?>
      <?php foreach ($prescriptions as $pr): ?><div class="border-bottom py-2"><div class="d-flex justify-content-between"><strong><?= e($pr['prescription_no']) ?></strong><span class="text-muted small"><?= e(formatDate($pr['prescription_date'])) ?></span></div><div class="small"><?= e($pr['medicines'] ?: '—') ?></div><div class="cell-sub">Prescribed by <?= e($pr['doctor_name']) ?></div></div><?php endforeach; endif; ?>
    </div></div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Appointment History</h6></div><div class="table-responsive"><table class="table table-ml"><thead><tr><th>Date</th><th>Doctor</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($appointments as $a): ?><tr><td><?= e(formatDate($a['appointment_date'])) ?> <div class="cell-sub"><?= e(formatTime($a['appointment_time'])) ?></div></td><td><?= e($a['doctor_name']) ?></td><td><?= statusBadge($a['status']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
