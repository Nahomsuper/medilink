<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('admin');
$pageTitle = 'Admin Dashboard';

$totalPatients   = db_count('SELECT COUNT(*) FROM patients');
$totalDoctors    = db_count('SELECT COUNT(*) FROM doctors');
$totalAppts      = db_count('SELECT COUNT(*) FROM appointments');
$todayAppts      = db_count('SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE()');
$pendingAppts    = db_count('SELECT COUNT(*) FROM appointments WHERE status = "pending"');
$confirmedAppts  = db_count('SELECT COUNT(*) FROM appointments WHERE status = "confirmed"');
$completedAppts  = db_count('SELECT COUNT(*) FROM appointments WHERE status = "completed"');
$activeUsers     = db_count('SELECT COUNT(*) FROM users WHERE status = "active"');

$chartLabels = [];
$chartTotals = [];
$chartCompleted = [];
for ($i = 5; $i >= 0; $i--) {
    $monthKey = date('Y-m', strtotime("-$i months"));
    $chartLabels[] = date('M', strtotime($monthKey . '-01'));
    $chartTotals[] = db_count('SELECT COUNT(*) FROM appointments WHERE DATE_FORMAT(appointment_date, "%Y-%m") = ?', 's', [$monthKey]);
    $chartCompleted[] = db_count('SELECT COUNT(*) FROM appointments WHERE DATE_FORMAT(appointment_date, "%Y-%m") = ? AND status = "completed"', 's', [$monthKey]);
}

$depStats = db_all(
    'SELECT d.name, COUNT(a.id) AS total,
            SUM(a.status = "completed") AS completed,
            SUM(a.status = "pending") AS pending
     FROM departments d LEFT JOIN appointments a ON a.department_id = d.id
     GROUP BY d.id, d.name ORDER BY total DESC'
);
$maxDep = max(1, ...array_map(fn($r) => (int)$r['total'], $depStats));

$recentAppointments = db_all(
    'SELECT a.id, a.appointment_no, a.appointment_date, a.appointment_time, a.status,
            pu.name AS patient_name, du.name AS doctor_name, dep.name AS department
     FROM appointments a
     JOIN patients p ON p.id = a.patient_id JOIN users pu ON pu.id = p.user_id
     JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id
     LEFT JOIN departments dep ON dep.id = a.department_id
     ORDER BY a.created_at DESC LIMIT 6'
);
$recentActivity = db_all(
    'SELECT al.id, al.action, al.description, al.created_at, u.name AS user_name
     FROM activity_logs al LEFT JOIN users u ON u.id = al.user_id
     ORDER BY al.created_at DESC LIMIT 6'
);
$todaySchedule = db_all(
    'SELECT a.appointment_time, a.status, a.appointment_no, pu.name AS patient_name, du.name AS doctor_name
     FROM appointments a
     JOIN patients p ON p.id = a.patient_id JOIN users pu ON pu.id = p.user_id
     JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id
     WHERE a.appointment_date = CURDATE() AND a.status IN ("pending", "confirmed")
     ORDER BY a.appointment_time ASC LIMIT 8'
);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading">
  <div><h1>Overview</h1><p>Welcome back, <?= e($_SESSION['user_name'] ?? 'Administrator') ?>. Here's what's happening at <?= e(setting('hospital_name', 'MediLink')) ?> today.</p></div>
  <div class="d-flex gap-2"><a class="btn btn-outline-primary btn-sm" href="<?= e(url('admin/appointments/index.php')) ?>"><i class="bi bi-calendar2-check me-1"></i>Appointments</a><a class="btn btn-primary btn-sm" href="<?= e(url('admin/reports/index.php')) ?>"><i class="bi bi-bar-chart-line me-1"></i>View reports</a></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Total Patients</div><div class="stat-value"><?= $totalPatients ?></div><div class="stat-foot">Registered patients</div></div><div class="stat-icon blue"><i class="bi bi-people"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Total Doctors</div><div class="stat-value"><?= $totalDoctors ?></div><div class="stat-foot">Across all departments</div></div><div class="stat-icon purple"><i class="bi bi-person-badge"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Total Appointments</div><div class="stat-value"><?= $totalAppts ?></div><div class="stat-foot">All time bookings</div></div><div class="stat-icon amber"><i class="bi bi-calendar2-check"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Today's Visits</div><div class="stat-value"><?= $todayAppts ?></div><div class="stat-foot">Scheduled for today</div></div><div class="stat-icon green"><i class="bi bi-calendar2-day"></i></div></div></div>
</div>
<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Pending</div><div class="stat-value text-warning"><?= $pendingAppts ?></div><div class="stat-foot">Awaiting confirmation</div></div><div class="stat-icon amber"><i class="bi bi-hourglass-split"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Confirmed</div><div class="stat-value text-primary"><?= $confirmedAppts ?></div><div class="stat-foot">Ready for visit</div></div><div class="stat-icon blue"><i class="bi bi-check2-circle"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Completed</div><div class="stat-value text-success"><?= $completedAppts ?></div><div class="stat-foot">Consultations finished</div></div><div class="stat-icon green"><i class="bi bi-check2-square"></i></div></div></div>
  <div class="col-6 col-xl-3"><div class="card card-ml stat-card"><div><div class="stat-label">Active Users</div><div class="stat-value"><?= $activeUsers ?></div><div class="stat-foot">Staff and patients</div></div><div class="stat-icon slate"><i class="bi bi-shield-check"></i></div></div></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-8">
    <div class="card card-ml h-100"><div class="card-header d-flex justify-content-between align-items-center"><div><h6 class="card-title-sm">Appointment Trends</h6><div class="section-subtitle">Bookings vs. completed visits over the last 6 months</div></div><span class="badge bg-primary-soft text-primary">Live data</span></div>
      <div class="card-body"><div class="chart-box"><canvas id="appointmentChart"></canvas></div></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card card-ml h-100"><div class="card-header"><h6 class="card-title-sm">Appointments by Department</h6><div class="section-subtitle">Distribution across specialties</div></div>
      <div class="card-body">
        <?php if (!$depStats): ?><div class="empty-state"><i class="bi bi-diagram-3"></i><h6>No departments yet</h6></div><?php else: ?>
        <?php foreach ($depStats as $row): $pct = (int) round(((int)$row['total'] / $maxDep) * 100); ?>
          <div class="mb-3"><div class="d-flex justify-content-between small mb-1"><span class="fw-semibold"><?= e($row['name']) ?></span><span class="text-muted"><?= (int)$row['total'] ?></span></div><div class="progress" style="height:7px"><div class="progress-bar" style="width:<?= $pct ?>%;background:var(--ml-primary)"></div></div></div>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="card card-ml"><div class="card-header d-flex justify-content-between align-items-center"><div><h6 class="card-title-sm">Recent Appointments</h6><div class="section-subtitle">Latest bookings in the system</div></div><a href="<?= e(url('admin/appointments/index.php')) ?>" class="btn btn-sm btn-outline-primary">View all</a></div>
      <div class="table-responsive"><table class="table table-ml"><thead><tr><th>Patient</th><th>Doctor</th><th>Date</th><th>Status</th></tr></thead><tbody>
        <?php if (!$recentAppointments): ?><tr><td colspan="4"><div class="empty-state"><i class="bi bi-calendar-x"></i><h6>No appointments</h6><p>Bookings will appear here.</p></div></td></tr><?php else: ?>
        <?php foreach ($recentAppointments as $row): ?>
          <tr><td><div class="person-cell"><?= avatar(['name' => $row['patient_name']]) ?><div><strong><?= e($row['patient_name']) ?></strong><small><?= e($row['appointment_no']) ?></small></div></div></td><td><?= e($row['doctor_name']) ?><div class="cell-sub"><?= e($row['department'] ?? '—') ?></div></td><td><?= e(formatDate($row['appointment_date'])) ?><div class="cell-sub"><?= e(formatTime($row['appointment_time'])) ?></div></td><td><?= statusBadge($row['status']) ?></td></tr>
        <?php endforeach; endif; ?>
      </tbody></table></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Today's Schedule</h6><div class="section-subtitle"><?= e(date('l, F d, Y')) ?></div></div><div class="card-body">
      <?php if (!$todaySchedule): ?><div class="empty-state"><i class="bi bi-calendar2"></i><h6>Nothing scheduled</h6><p>No active appointments today.</p></div><?php else: ?>
        <?php foreach ($todaySchedule as $row): ?>
          <div class="d-flex justify-content-between align-items-start border-bottom py-2"><div><strong style="font-size:13px"><?= e(formatTime($row['appointment_time'])) ?></strong><div class="cell-sub"><?= e($row['patient_name']) ?> · <?= e($row['doctor_name']) ?></div></div><?= statusBadge($row['status']) ?></div>
        <?php endforeach; endif; ?>
    </div></div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Recent Activity</h6></div><div class="card-body">
      <?php if (!$recentActivity): ?><div class="empty-state"><i class="bi bi-clock-history"></i><h6>No activity yet</h6></div><?php else: ?>
        <?php foreach ($recentActivity as $row): ?>
          <div class="timeline-item"><div style="font-size:12.5px"><strong><?= e($row['user_name'] ?? 'System') ?></strong> <?= e(str_replace('_', ' ', $row['action'])) ?></div><div class="small"><?= e($row['description'] ?? '') ?></div><div class="small"><?= e(formatDateTime($row['created_at'])) ?></div></div>
        <?php endforeach; endif; ?>
    </div></div>
  </div>
</div>

<?php
$pageScripts = '<script>
const ctx = document.getElementById("appointmentChart");
if (ctx) new Chart(ctx, {type:"line",data:{labels:' . json_encode($chartLabels) . ',datasets:[
{label:"Appointments",data:' . json_encode($chartTotals) . ',borderColor:"#2563EB",backgroundColor:"rgba(37,99,235,.10)",fill:true,tension:.35,borderWidth:2,pointBackgroundColor:"#2563EB"},
{label:"Completed",data:' . json_encode($chartCompleted) . ',borderColor:"#16A34A",backgroundColor:"transparent",fill:false,tension:.35,borderWidth:2,pointBackgroundColor:"#16A34A"}]},
options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:"top",labels:{boxWidth:12,font:{size:11}}}},scales:{y:{beginAtZero:true,ticks:{precision:0},grid:{color:"#F1F5F9"}},x:{grid:{display:false}}}}});
</script>';
require_once __DIR__ . '/../includes/footer.php';
