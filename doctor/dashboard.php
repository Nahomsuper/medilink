<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('doctor');
$pageTitle = 'Doctor Dashboard';
$did = currentDoctorId();
if (!$did) { setFlash('error', 'Doctor profile not found. Please contact the administrator.'); go('logout.php'); }

$today = db_count('SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appointment_date = CURDATE()', 'i', [$did]);
$patients = db_count('SELECT COUNT(DISTINCT patient_id) FROM appointments WHERE doctor_id = ?', 'i', [$did]);
$upcoming = db_count('SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appointment_date >= CURDATE() AND status IN ("pending","confirmed")', 'i', [$did]);
$completed = db_count('SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND status = "completed"', 'i', [$did]);
$pending = db_count('SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND status = "pending"', 'i', [$did]);

$profile = db_one('SELECT d.*, u.name, u.email, u.phone, dep.name AS department FROM doctors d JOIN users u ON u.id = d.user_id LEFT JOIN departments dep ON dep.id = d.department_id WHERE d.id = ?', 'i', [$did]);
$todayList = db_all('SELECT a.*, pu.name AS patient_name, p.medical_id FROM appointments a JOIN patients p ON p.id = a.patient_id JOIN users pu ON pu.id = p.user_id WHERE a.doctor_id = ? AND a.appointment_date = CURDATE() ORDER BY a.appointment_time', 'i', [$did]);
$upcomingList = db_all('SELECT a.*, pu.name AS patient_name FROM appointments a JOIN patients p ON p.id = a.patient_id JOIN users pu ON pu.id = p.user_id WHERE a.doctor_id = ? AND a.appointment_date > CURDATE() AND a.status IN ("pending","confirmed") ORDER BY a.appointment_date, a.appointment_time LIMIT 6', 'i', [$did]);
$recentRecords = db_all('SELECT mr.*, pu.name AS patient_name FROM medical_records mr JOIN patients p ON p.id = mr.patient_id JOIN users pu ON pu.id = p.user_id WHERE mr.doctor_id = ? ORDER BY mr.created_at DESC LIMIT 5', 'i', [$did]);
$weekCounts = []; $weekLabels = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $weekLabels[] = date('D', strtotime($d));
    $weekCounts[] = db_count('SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appointment_date = ?', 'ii', [$did, $d]);
}
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>Good day, Dr. <?= e(preg_replace('/^Dr\.\s*/', '', (string)$profile['name'])) ?></h1><p><?= e($profile['department'] ?? 'General Practice') ?> · <?= e(date('l, F d, Y')) ?></p></div><a class="btn btn-primary btn-sm" href="<?= e(url('doctor/appointments.php')) ?>"><i class="bi bi-calendar2-check me-1"></i>My Appointments</a></div>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Today's Appointments</div><div class="stat-value"><?= $today ?></div><div class="stat-foot">Scheduled for today</div></div><div class="stat-icon blue"><i class="bi bi-calendar2-day"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Assigned Patients</div><div class="stat-value"><?= $patients ?></div><div class="stat-foot">Unique patients seen</div></div><div class="stat-icon purple"><i class="bi bi-people"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Upcoming</div><div class="stat-value text-warning"><?= $upcoming ?></div><div class="stat-foot">Pending & confirmed</div></div><div class="stat-icon amber"><i class="bi bi-clock-history"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Completed</div><div class="stat-value text-success"><?= $completed ?></div><div class="stat-foot">Consultations finished</div></div><div class="stat-icon green"><i class="bi bi-check2-square"></i></div></div></div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="card card-ml mb-3"><div class="card-header d-flex justify-content-between align-items-center"><div><h6 class="card-title-sm">Today's Schedule</h6><div class="section-subtitle"><?= $today ? 'Patient visits for ' . e(date('M d')) : 'No visits scheduled today' ?></div></div><a class="btn btn-sm btn-outline-primary" href="<?= e(url('doctor/appointments.php')) ?>">View all</a></div>
      <div class="table-responsive"><table class="table table-ml"><thead><tr><th>Time</th><th>Patient</th><th>Reason</th><th>Status</th><th class="actions">Action</th></tr></thead><tbody>
      <?php if (!$todayList): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-calendar2"></i><h6>No appointments today</h6><p>Your schedule is clear.</p></div></td></tr><?php else: ?>
      <?php foreach ($todayList as $row): ?><tr>
        <td><strong><?= e(formatTime($row['appointment_time'])) ?></strong></td>
        <td><div class="person-cell"><?= avatar(['name' => $row['patient_name']]) ?><div><strong><?= e($row['patient_name']) ?></strong><small><?= e($row['medical_id'] ?? '') ?></small></div></div></td>
        <td><?= e(mb_strimwidth((string)($row['reason'] ?? '—'), 0, 40, '...')) ?></td>
        <td><?= statusBadge($row['status']) ?></td>
        <td class="actions"><a class="btn btn-sm btn-primary" href="<?= e(url('doctor/consultation.php?id=' . $row['id'])) ?>"><i class="bi bi-stethoscope me-1"></i>Consult</a></td>
      </tr><?php endforeach; endif; ?>
      </tbody></table></div>
    </div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">This Week's Volume</h6><div class="section-subtitle">Appointments in the last 7 days</div></div><div class="card-body"><div class="chart-box" style="height:200px"><canvas id="weekChart"></canvas></div></div></div>
  </div>
  <div class="col-lg-4">
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">My Profile</h6></div><div class="card-body text-center">
      <div class="avatar avatar-lg mx-auto mb-2" style="background:#DBEAFE;color:#2563EB"><?= e(initials((string)$profile['name'])) ?></div>
      <h6 class="mb-0"><?= e($profile['name']) ?></h6><div class="text-muted small"><?= e($profile['specialization'] ?? 'Doctor') ?></div>
      <ul class="info-list mt-3 text-start"><li><span>Department</span><strong><?= e($profile['department'] ?? '—') ?></strong></li><li><span>Experience</span><strong><?= (int)$profile['experience_years'] ?> years</strong></li><li><span>Consultation fee</span><strong><?= e(money($profile['consultation_fee'])) ?></strong></li><li><span>Email</span><strong style="font-size:11px"><?= e($profile['email']) ?></strong></li></ul>
    </div></div>
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Upcoming Visits</h6></div><div class="card-body">
      <?php if (!$upcomingList): ?><div class="empty-state"><i class="bi bi-calendar2"></i><h6>Nothing upcoming</h6></div><?php else: ?>
      <?php foreach ($upcomingList as $row): ?><div class="d-flex justify-content-between border-bottom py-2"><div><strong style="font-size:12.5px"><?= e($row['patient_name']) ?></strong><div class="cell-sub"><?= e(formatDate($row['appointment_date'])) ?> · <?= e(formatTime($row['appointment_time'])) ?></div></div><?= statusBadge($row['status']) ?></div><?php endforeach; endif; ?>
    </div></div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Recent Records</h6></div><div class="card-body">
      <?php if (!$recentRecords): ?><div class="empty-state"><i class="bi bi-file-text"></i><h6>No records yet</h6></div><?php else: ?>
      <?php foreach ($recentRecords as $row): ?><div class="border-bottom py-2"><div style="font-size:12.5px"><strong><?= e($row['patient_name']) ?></strong></div><div class="cell-sub"><?= e(formatDate($row['record_date'])) ?> · <?= e(mb_strimwidth((string)($row['notes'] ?? ''), 0, 45, '...')) ?></div></div><?php endforeach; endif; ?>
    </div></div>
  </div>
</div>
<?php
$pageScripts = '<script>new Chart(document.getElementById("weekChart"),{type:"bar",data:{labels:' . json_encode($weekLabels) . ',datasets:[{label:"Appointments",data:' . json_encode($weekCounts) . ',backgroundColor:"rgba(37,99,235,.75)",borderRadius:5}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{precision:0},grid:{color:"#F1F5F9"}},x:{grid:{display:false}}}}});</script>';
require_once __DIR__ . '/../includes/footer.php';
