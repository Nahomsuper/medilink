<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('patient');
$pageTitle = 'My Health Dashboard';
$pid = currentPatientId();
if (!$pid) { setFlash('error', 'Patient profile not found.'); go('logout.php'); }

$total = db_count('SELECT COUNT(*) FROM appointments WHERE patient_id = ?', 'i', [$pid]);
$upcoming = db_count('SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND appointment_date >= CURDATE() AND status IN ("pending","confirmed")', 'i', [$pid]);
$completed = db_count('SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND status = "completed"', 'i', [$pid]);
$cancelled = db_count('SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND status IN ("cancelled","rejected")', 'i', [$pid]);
$records = db_count('SELECT COUNT(*) FROM medical_records WHERE patient_id = ?', 'i', [$pid]);
$prescriptions = db_count('SELECT COUNT(*) FROM prescriptions WHERE patient_id = ?', 'i', [$pid]);

$upcomingList = db_all('SELECT a.*, du.name AS doctor_name, dep.name AS department, d.specialization FROM appointments a
  JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id LEFT JOIN departments dep ON dep.id = a.department_id
  WHERE a.patient_id = ? AND a.appointment_date >= CURDATE() AND a.status IN ("pending","confirmed")
  ORDER BY a.appointment_date, a.appointment_time LIMIT 5', 'i', [$pid]);
$recentRecords = db_all('SELECT mr.*, du.name AS doctor_name FROM medical_records mr JOIN doctors d ON d.id = mr.doctor_id JOIN users du ON du.id = d.user_id WHERE mr.patient_id = ? ORDER BY mr.record_date DESC LIMIT 4', 'i', [$pid]);
$recentPres = db_all('SELECT pr.*, du.name AS doctor_name, (SELECT GROUP_CONCAT(i.medicine SEPARATOR ", ") FROM prescription_items i WHERE i.prescription_id = pr.id) AS medicines FROM prescriptions pr JOIN doctors d ON d.id = pr.doctor_id JOIN users du ON du.id = d.user_id WHERE pr.patient_id = ? ORDER BY pr.prescription_date DESC LIMIT 4', 'i', [$pid]);
$profile = db_one('SELECT p.*, u.name, u.email, u.phone FROM patients p JOIN users u ON u.id = p.user_id WHERE p.id = ?', 'i', [$pid]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>Hello, <?= e(explode(' ', (string)($profile['name'] ?? 'Patient'))[0]) ?></h1><p>Your health overview — appointments, records and prescriptions in one place.</p></div><a class="btn btn-primary btn-sm" href="<?= e(url('patient/book-appointment.php')) ?>"><i class="bi bi-calendar2-plus me-1"></i>Book Appointment</a></div>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Upcoming</div><div class="stat-value text-primary"><?= $upcoming ?></div><div class="stat-foot">Active bookings</div></div><div class="stat-icon blue"><i class="bi bi-calendar2-check"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Total Visits</div><div class="stat-value"><?= $total ?></div><div class="stat-foot">All appointments</div></div><div class="stat-icon purple"><i class="bi bi-calendar"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Completed</div><div class="stat-value text-success"><?= $completed ?></div><div class="stat-foot">Consultations done</div></div><div class="stat-icon green"><i class="bi bi-check2-square"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Medical Records</div><div class="stat-value"><?= $records ?></div><div class="stat-foot"><?= $prescriptions ?> prescription(s)</div></div><div class="stat-icon amber"><i class="bi bi-file-earmark-text"></i></div></div></div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="card card-ml mb-3"><div class="card-header d-flex justify-content-between"><div><h6 class="card-title-sm">Upcoming Appointments</h6><div class="section-subtitle">Your next scheduled visits</div></div><a class="btn btn-sm btn-outline-primary" href="<?= e(url('patient/appointments.php')) ?>">View all</a></div>
      <div class="table-responsive"><table class="table table-ml"><thead><tr><th>Date & Time</th><th>Doctor</th><th>Department</th><th>Status</th></tr></thead><tbody>
      <?php if (!$upcomingList): ?><tr><td colspan="4"><div class="empty-state"><i class="bi bi-calendar2-plus"></i><h6>No upcoming appointments</h6><p>Book a visit with one of our doctors.</p><a class="btn btn-primary btn-sm mt-2" href="<?= e(url('patient/book-appointment.php')) ?>">Book now</a></div></td></tr><?php else: ?>
      <?php foreach ($upcomingList as $row): ?><tr>
        <td><strong><?= e(formatDate($row['appointment_date'])) ?></strong><div class="cell-sub"><?= e(formatTime($row['appointment_time'])) ?></div></td>
        <td><div class="person-cell"><?= avatar(['name' => $row['doctor_name']]) ?><div><strong><?= e($row['doctor_name']) ?></strong><small><?= e($row['specialization'] ?? 'Doctor') ?></small></div></div></td>
        <td><?= e($row['department'] ?? '—') ?></td><td><?= statusBadge($row['status']) ?></td>
      </tr><?php endforeach; endif; ?>
      </tbody></table></div>
    </div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Latest Medical Records</h6></div><div class="card-body">
      <?php if (!$recentRecords): ?><div class="empty-state"><i class="bi bi-file-text"></i><h6>No medical records yet</h6><p>Records appear after a consultation.</p></div><?php else: ?>
      <?php foreach ($recentRecords as $r): ?><div class="border-bottom py-2"><div class="d-flex justify-content-between"><strong style="font-size:12.5px"><?= e(formatDate($r['record_date'])) ?></strong><span class="text-muted small"><?= e($r['doctor_name']) ?></span></div><div class="text-muted small"><?= e(mb_strimwidth((string)($r['notes'] ?? '—'), 0, 100, '...')) ?></div></div><?php endforeach; endif; ?>
    </div></div>
  </div>
  <div class="col-lg-4">
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Quick Actions</h6></div><div class="card-body d-grid gap-2">
      <a class="btn btn-outline-primary" href="<?= e(url('patient/doctors.php')) ?>"><i class="bi bi-person-badge me-2"></i>Find a doctor</a>
      <a class="btn btn-outline-success" href="<?= e(url('patient/medical-records.php')) ?>"><i class="bi bi-file-text me-2"></i>View medical records</a>
      <a class="btn btn-outline-warning" href="<?= e(url('patient/prescriptions.php')) ?>"><i class="bi bi-capsule me-2"></i>View prescriptions</a>
      <a class="btn btn-outline-secondary" href="<?= e(url('profile.php')) ?>"><i class="bi bi-person me-2"></i>Update my profile</a>
    </div></div>
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Recent Prescriptions</h6></div><div class="card-body">
      <?php if (!$recentPres): ?><div class="empty-state"><i class="bi bi-capsule"></i><h6>No prescriptions</h6></div><?php else: ?>
      <?php foreach ($recentPres as $pr): ?><div class="border-bottom py-2"><div class="d-flex justify-content-between"><strong style="font-size:12.5px"><?= e($pr['prescription_no']) ?></strong><span class="text-muted small"><?= e(formatDate($pr['prescription_date'])) ?></span></div><div class="text-muted small"><?= e(mb_strimwidth((string)($pr['medicines'] ?? '—'), 0, 70, '...')) ?></div></div><?php endforeach; endif; ?>
    </div></div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">My Profile</h6></div><div class="card-body text-center">
      <div class="avatar avatar-lg mx-auto mb-2"><?= e(initials((string)$profile['name'])) ?></div><h6 class="mb-0"><?= e($profile['name']) ?></h6><div class="text-muted small"><?= e($profile['medical_id'] ?? '') ?></div>
      <ul class="info-list mt-3 text-start"><li><span>Blood group</span><strong><?= e($profile['blood_group'] ?? '—') ?></strong></li><li><span>Phone</span><strong><?= e($profile['phone'] ?? '—') ?></strong></li><li><span>Email</span><strong style="font-size:11px"><?= e($profile['email']) ?></strong></li></ul>
    </div></div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
