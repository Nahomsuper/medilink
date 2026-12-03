<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('patient');
$pageTitle = 'Book Appointment';
$pid = currentPatientId();
if (!$pid) { go('logout.php'); }

$errors = [];
$doctorId = (int) (getv('doctor', 0) ?: post('doctor_id', 0));
$depId = (int) getv('department', 0);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requirePost();
    requireCsrf();
    if (setting('appointments_enabled', '1') !== '1') {
        $errors['general'] = 'Online appointment booking is currently disabled. Please contact the front desk.';
    }
    $doctorId = (int) post('doctor_id', 0);
    $date = (string) post('appointment_date', '');
    $time = (string) post('appointment_time', '');
    $reason = trim((string) post('reason', ''));
    $docRow = $doctorId ? db_one('SELECT id, department_id, user_id FROM doctors WHERE id = ?', 'i', [$doctorId]) : null;
    if (!$docRow) { $errors['doctor_id'] = 'Please choose a doctor.'; }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) < strtotime(date('Y-m-d'))) { $errors['appointment_date'] = 'Choose today or a future date.'; }
    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) { $errors['appointment_time'] = 'Choose an available time.'; }
    if ($docRow && $date && $time && !slotAvailable($doctorId, $date, $time)) {
        $errors['appointment_time'] = 'That time is no longer available. Please select another slot.';
    }
    $openApts = db_count('SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND status IN ("pending","confirmed") AND appointment_date >= CURDATE()', 'i', [$pid]);
    if ($openApts >= 5) { $errors['general'] = 'You already have 5 active appointments. Please wait until some are completed.'; }
    if (!$errors) {
        db_begin();
        try {
            $no = 'APT-' . date('Ymd', strtotime($date)) . '-' . strtoupper(bin2hex(random_bytes(3)));
            db_exec('INSERT INTO appointments (appointment_no, patient_id, doctor_id, department_id, appointment_date, appointment_time, status, reason) VALUES (?, ?, ?, ?, ?, ?, "pending", ?)',
                'siiisss', [$no, $pid, $doctorId, (int)$docRow['department_id'] ?: null, $date, $time, $reason ?: null]);
            notify((int)$docRow['user_id'], 'New appointment request', 'A patient requested an appointment on ' . formatDate($date) . ' at ' . formatTime($time) . '.', 'doctor/appointments.php');
            notifyRole('receptionist', 'New booking', $no . ' was submitted by a patient for ' . formatDate($date) . '.', 'receptionist/appointments.php');
            logActivity('appointment.book', 'Patient booked appointment ' . $no . '.');
            db_commit();
            setFlash('success', 'Appointment ' . $no . ' submitted. The hospital will confirm it shortly.');
            go('patient/appointments.php');
        } catch (Throwable $e) {
            db_rollback();
            $errors['general'] = 'Could not book appointment: ' . $e->getMessage();
        }
    }
}
$selectedDoctor = $doctorId ? db_one('SELECT d.id, d.department_id, u.name, d.specialization FROM doctors d JOIN users u ON u.id = d.user_id WHERE d.id = ?', 'i', [$doctorId]) : null;
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>Book an Appointment</h1><p>Choose a doctor, date and time. Available slots are checked in real time.</p></div><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('patient/doctors.php')) ?>"><i class="bi bi-arrow-left me-1"></i>Browse doctors</a></div>
<?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>
<div class="row g-3">
  <div class="col-lg-8"><div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Appointment Details</h6><div class="section-subtitle">Fields marked * are required</div></div><div class="card-body">
    <form method="get" action="" class="row g-2 align-items-end mb-3 pb-3 border-bottom">
      <div class="col-md-8"><label class="form-label mb-1">Filter doctors by department</label><select name="department" class="form-select" onchange="this.form.submit()"><option value="">All departments</option><?= departmentOptions($dep ?: null, false) ?></select></div>
      <div class="col-md-4"><button class="btn btn-outline-primary btn-sm" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button></div>
    </form>
    <form method="post" action="">
      <?= csrfField() ?>
      <div class="row g-3">
        <div class="col-md-12"><label class="form-label">Doctor *</label><select name="doctor_id" id="doctor_id" class="form-select <?= isset($errors['doctor_id']) ? 'is-invalid' : '' ?>" required><?= doctorOptions($doctorId ?: null, true, $dep ?: null) ?></select><?= fieldError($errors, 'doctor_id') ?></div>
        <div class="col-md-4"><label class="form-label">Date *</label><input type="date" id="appointment_date" name="appointment_date" class="form-control <?= isset($errors['appointment_date']) ? 'is-invalid' : '' ?>" value="<?= oldValue('appointment_date', null, date('Y-m-d')) ?>" min="<?= e(date('Y-m-d')) ?>" required><?= fieldError($errors, 'appointment_date') ?></div>
        <div class="col-md-4"><label class="form-label">Time *</label><input type="time" id="appointment_time" name="appointment_time" class="form-control <?= isset($errors['appointment_time']) ? 'is-invalid' : '' ?>" value="<?= oldValue('appointment_time') ?>" required><?= fieldError($errors, 'appointment_time') ?></div>
        <div class="col-md-4"><label class="form-label">Consultation fee</label><input class="form-control" id="feeDisplay" value="<?= $selectedDoctor ? '—' : 'Select a doctor' ?>" disabled></div>
        <div class="col-12"><label class="form-label">Reason for visit</label><textarea class="form-control" name="reason" rows="3" placeholder="Briefly describe your symptoms or reason for the visit"><?= oldValue('reason') ?></textarea></div>
      </div>
      <div class="mt-3 p-3 bg-light rounded" id="slotContainer"><div class="text-muted small">Select a doctor and date to see available times.</div></div>
      <div class="mt-3 d-flex gap-2"><button class="btn btn-primary" type="submit"><i class="bi bi-calendar2-check me-1"></i>Request Appointment</button><a class="btn btn-outline-secondary" href="<?= e(url('patient/dashboard.php')) ?>">Cancel</a></div>
    </form>
  </div></div></div>
  <div class="col-lg-4">
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">How it works</h6></div><div class="card-body">
      <div class="timeline-item"><strong>1. Pick a doctor</strong><div class="small">Browse by department or search by name.</div></div>
      <div class="timeline-item"><strong>2. Choose a slot</strong><div class="small">Only times inside the doctor's schedule are shown.</div></div>
      <div class="timeline-item"><strong>3. Submit request</strong><div class="small">Our front desk will confirm your appointment.</div></div>
      <div class="timeline-item"><strong>4. Get care</strong><div class="small">Your doctor records the diagnosis and prescription.</div></div>
    </div></div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Need help?</h6></div><div class="card-body small">Call us at <strong><?= e(setting('hospital_phone', '')) ?></strong> or visit the front desk during operating hours.</div></div>
  </div>
</div>
<?php
$pageScripts = '<script>window.MEDILINK_SLOT_URL="' . e(url('ajax/slots.php')) . '";</script>';
require_once __DIR__ . '/../includes/footer.php';
