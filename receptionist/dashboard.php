<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('receptionist');
$pageTitle = 'Reception Dashboard';

$today = db_count('SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE()');
$patients = db_count('SELECT COUNT(*) FROM patients');
$pending = db_count('SELECT COUNT(*) FROM appointments WHERE status = "pending"');
$confirmed = db_count('SELECT COUNT(*) FROM appointments WHERE status = "confirmed"');
$checkins = db_count('SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE() AND checked_in_at IS NOT NULL');

$todayList = db_all('SELECT a.*, pu.name AS patient_name, du.name AS doctor_name FROM appointments a
  JOIN patients p ON p.id = a.patient_id JOIN users pu ON pu.id = p.user_id
  JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id
  WHERE a.appointment_date = CURDATE() ORDER BY a.appointment_time');
$recentPatients = db_all('SELECT p.id, p.medical_id, u.name, u.email, u.phone, p.created_at FROM patients p JOIN users u ON u.id = p.user_id ORDER BY p.created_at DESC LIMIT 5');
$pendingList = db_all('SELECT a.*, pu.name AS patient_name, du.name AS doctor_name FROM appointments a
  JOIN patients p ON p.id = a.patient_id JOIN users pu ON pu.id = p.user_id
  JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id
  WHERE a.status = "pending" ORDER BY a.appointment_date, a.appointment_time LIMIT 5');
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>Front Desk Overview</h1><p>Welcome, <?= e($_SESSION['user_name'] ?? '') ?>. Here is today's activity at <?= e(setting('hospital_name', 'MediLink')) ?>.</p></div><div class="d-flex gap-2"><a class="btn btn-primary btn-sm" href="<?= e(url('receptionist/appointments.php?action=book')) ?>"><i class="bi bi-calendar2-plus me-1"></i>Book Appointment</a><a class="btn btn-outline-primary btn-sm" href="<?= e(url('receptionist/patients.php?action=create')) ?>"><i class="bi bi-person-plus me-1"></i>Register Patient</a></div></div>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Today's Appointments</div><div class="stat-value"><?= $today ?></div><div class="stat-foot">Scheduled today</div></div><div class="stat-icon blue"><i class="bi bi-calendar2-day"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Registered Patients</div><div class="stat-value"><?= $patients ?></div><div class="stat-foot">Total in system</div></div><div class="stat-icon purple"><i class="bi bi-people"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Pending</div><div class="stat-value text-warning"><?= $pending ?></div><div class="stat-foot">Need confirmation</div></div><div class="stat-icon amber"><i class="bi bi-hourglass-split"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Confirmed</div><div class="stat-value text-success"><?= $confirmed ?></div><div class="stat-foot">Ready for check-in</div></div><div class="stat-icon green"><i class="bi bi-check2-circle"></i></div></div></div>
</div>

<div class="row g-3">
  <div class="col-lg-8"><div class="card card-ml mb-3"><div class="card-header d-flex justify-content-between"><div><h6 class="card-title-sm">Today's Schedule</h6><div class="section-subtitle"><?= e(date('l, F d, Y')) ?> · <?= $checkins ?> checked in</div></div><a class="btn btn-sm btn-outline-primary" href="<?= e(url('receptionist/appointments.php?period=today')) ?>">Manage</a></div>
    <div class="table-responsive"><table class="table table-ml"><thead><tr><th>Time</th><th>Patient</th><th>Doctor</th><th>Status</th><th class="actions">Check-in</th></tr></thead><tbody>
    <?php if (!$todayList): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-calendar2"></i><h6>No appointments today</h6></div></td></tr><?php else: ?>
    <?php foreach ($todayList as $row): ?><tr>
      <td><strong><?= e(formatTime($row['appointment_time'])) ?></strong></td><td><?= e($row['patient_name']) ?></td><td><?= e($row['doctor_name']) ?></td>
      <td><?= statusBadge($row['status']) ?></td>
      <td><?php if ($row['checked_in_at']): ?><span class="badge bg-success-soft text-success"><i class="bi bi-check2 me-1"></i>Checked in</span><?php else: ?>
        <form method="post" action="<?= e(url('receptionist/appointments.php')) ?>"><?= csrfField() ?><input type="hidden" name="op" value="checkin"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-outline-primary">Check in</button></form>
      <?php endif; ?></td>
    </tr><?php endforeach; endif; ?>
    </tbody></table></div></div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Pending Appointments</h6></div><div class="card-body">
      <?php if (!$pendingList): ?><div class="empty-state"><i class="bi bi-check2-circle"></i><h6>All caught up</h6><p>No pending appointments.</p></div><?php else: ?>
      <?php foreach ($pendingList as $row): ?><div class="d-flex justify-content-between border-bottom py-2"><div><strong style="font-size:12.5px"><?= e($row['patient_name']) ?></strong><div class="cell-sub"><?= e($row['doctor_name']) ?> · <?= e(formatDate($row['appointment_date'])) ?></div></div><?= statusBadge('pending') ?></div><?php endforeach; endif; ?>
    </div></div>
  </div>
  <div class="col-lg-4"><div class="card card-ml"><div class="card-header d-flex justify-content-between"><h6 class="card-title-sm">Recent Registrations</h6><a href="<?= e(url('receptionist/patients.php')) ?>" class="btn btn-sm btn-link">View all</a></div><div class="card-body">
    <?php if (!$recentPatients): ?><div class="empty-state"><i class="bi bi-people"></i><h6>No patients yet</h6></div><?php else: ?>
    <?php foreach ($recentPatients as $row): ?><div class="person-cell border-bottom py-2"><?= avatar($row) ?><div><strong><?= e($row['name']) ?></strong><small><?= e($row['medical_id'] ?? '') ?> · <?= e(formatDate($row['created_at'])) ?></small></div></div><?php endforeach; endif; ?>
  </div></div></div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
