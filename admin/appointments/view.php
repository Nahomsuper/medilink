<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('admin');
$pageTitle = 'Appointment Details';
$id = (int) getv('id', 0);
$apt = db_one('SELECT a.*, pu.name AS patient_name, pu.email AS patient_email, p.medical_id, du.name AS doctor_name, d.specialization, dep.name AS department
               FROM appointments a
               JOIN patients p ON p.id = a.patient_id JOIN users pu ON pu.id = p.user_id
               JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id
               LEFT JOIN departments dep ON dep.id = a.department_id WHERE a.id = ?', 'i', [$id]);
if (!$apt) { setFlash('error', 'Appointment not found.'); go('admin/appointments/index.php'); }
$record = db_one('SELECT * FROM medical_records WHERE appointment_id = ?', 'i', [$id]);
$diagnoses = db_all('SELECT * FROM diagnoses WHERE appointment_id = ? ORDER BY created_at DESC', 'i', [$id]);
$prescriptions = db_all('SELECT pr.*, (SELECT GROUP_CONCAT(CONCAT_WS(" - ", i.medicine, i.dosage, i.frequency, i.duration) SEPARATOR "; ") FROM prescription_items i WHERE i.prescription_id = pr.id) AS items FROM prescriptions pr WHERE pr.appointment_id = ? ORDER BY pr.created_at DESC', 'i', [$id]);
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading"><div><h1>Appointment <?= e($apt['appointment_no']) ?></h1><p>Full consultation details and clinical documentation.</p></div><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/appointments/index.php')) ?>"><i class="bi bi-arrow-left me-1"></i>Back to appointments</a></div>

<div class="row g-3">
  <div class="col-lg-4">
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Appointment Info</h6></div><div class="card-body">
      <ul class="info-list">
        <li><span>Status</span><strong><?= statusBadge($apt['status']) ?></strong></li>
        <li><span>Date</span><strong><?= e(formatDate($apt['appointment_date'])) ?></strong></li>
        <li><span>Time</span><strong><?= e(formatTime($apt['appointment_time'])) ?></strong></li>
        <li><span>Department</span><strong><?= e($apt['department'] ?? '—') ?></strong></li>
        <li><span>Created</span><strong><?= e(formatDateTime($apt['created_at'])) ?></strong></li>
      </ul>
      <?php if ($apt['reason']): ?><div class="mt-3"><div class="form-label">Reason for visit</div><div class="bg-light rounded p-3" style="font-size:13px"><?= nl2br(e($apt['reason'])) ?></div></div><?php endif; ?>
      <?php if ($apt['doctor_notes']): ?><div class="mt-3"><div class="form-label">Doctor notes</div><div class="bg-light rounded p-3" style="font-size:13px"><?= nl2br(e($apt['doctor_notes'])) ?></div></div><?php endif; ?>
    </div></div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Patient & Doctor</h6></div><div class="card-body">
      <div class="person-cell mb-3"><?= avatar(['name' => $apt['patient_name']], 'md') ?><div><strong><?= e($apt['patient_name']) ?></strong><small><?= e($apt['medical_id'] ?? '—') ?></small><small><?= e($apt['patient_email']) ?></small></div></div>
      <div class="person-cell"><?= avatar(['name' => $apt['doctor_name']], 'md') ?><div><strong><?= e($apt['doctor_name']) ?></strong><small><?= e($apt['specialization'] ?? 'Doctor') ?></small></div></div>
    </div></div>
  </div>
  <div class="col-lg-8">
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Medical Record</h6></div><div class="card-body">
      <?php if (!$record): ?><div class="empty-state"><i class="bi bi-file-text"></i><h6>No medical record</h6><p>A record will appear once the doctor completes the consultation.</p></div><?php else: ?>
        <div class="row g-3"><div class="col-md-6"><div class="form-label">Symptoms</div><div class="bg-light rounded p-3 small"><?= nl2br(e($record['symptoms'] ?: '—')) ?></div></div><div class="col-md-6"><div class="form-label">Examination</div><div class="bg-light rounded p-3 small"><?= nl2br(e($record['examination'] ?: '—')) ?></div></div><div class="col-12"><div class="form-label">Clinical notes</div><div class="bg-light rounded p-3 small"><?= nl2br(e($record['notes'] ?: '—')) ?></div></div></div>
      <?php endif; ?>
    </div></div>
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Diagnosis</h6></div><div class="card-body">
      <?php if (!$diagnoses): ?><div class="empty-state"><i class="bi bi-clipboard2-pulse"></i><h6>No diagnosis recorded</h6></div><?php else: ?>
        <?php foreach ($diagnoses as $d): ?><div class="border-bottom pb-2 mb-2"><strong><?= e($d['diagnosis']) ?></strong><div class="text-muted small"><?= e($d['notes'] ?: '') ?></div><div class="text-muted extra-small"><?= e(formatDateTime($d['created_at'])) ?></div></div><?php endforeach; ?>
      <?php endif; ?>
    </div></div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Prescriptions</h6></div><div class="card-body">
      <?php if (!$prescriptions): ?><div class="empty-state"><i class="bi bi-capsule"></i><h6>No prescription issued</h6></div><?php else: ?>
        <?php foreach ($prescriptions as $pr): ?><div class="border rounded p-3 mb-2"><div class="d-flex justify-content-between"><strong><?= e($pr['prescription_no']) ?></strong><span class="text-muted small"><?= e(formatDate($pr['prescription_date'])) ?></span></div><div class="small mt-2"><?= nl2br(e($pr['items'] ?: 'No items')) ?></div><?php if ($pr['notes']): ?><div class="text-muted small mt-2"><?= e($pr['notes']) ?></div><?php endif; ?></div><?php endforeach; ?>
      <?php endif; ?>
    </div></div>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
