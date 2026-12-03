<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('admin');
$pageTitle = 'Reports & Analytics';

$from = (string) getv('from', date('Y-m-01'));
$to = (string) getv('to', date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $from = date('Y-m-01'); }
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $to = date('Y-m-d'); }
if ($from > $to) { [$from, $to] = [$to, $from]; }

$rangeWhere = ' WHERE appointment_date BETWEEN ? AND ?';
$summary = db_one('SELECT COUNT(*) AS total,
    SUM(status="pending") AS pending, SUM(status="confirmed") AS confirmed,
    SUM(status="completed") AS completed, SUM(status="cancelled") AS cancelled,
    SUM(status="rejected") AS rejected, SUM(status IN ("pending","confirmed")) AS upcoming
    FROM appointments' . $rangeWhere, 'ss', [$from, $to]) ?: [];
$newPatients = db_count('SELECT COUNT(*) FROM patients WHERE created_at BETWEEN ? AND ?', 'ss', [$from . ' 00:00:00', $to . ' 23:59:59']);

$statusData = db_all('SELECT status, COUNT(*) AS c FROM appointments' . $rangeWhere . ' GROUP BY status', 'ss', [$from, $to]);
$depData = db_all('SELECT COALESCE(dep.name, "Unassigned") AS name, COUNT(*) AS c, SUM(a.status="completed") AS done
                   FROM appointments a LEFT JOIN departments dep ON dep.id = a.department_id' . $rangeWhere . ' GROUP BY dep.id, dep.name ORDER BY c DESC', 'ss', [$from, $to]);
$doctorData = db_all('SELECT u.name, COUNT(*) AS total, SUM(a.status="completed") AS completed FROM appointments a
                     JOIN doctors d ON d.id = a.doctor_id JOIN users u ON u.id = d.user_id' . $rangeWhere . ' GROUP BY d.id, u.name ORDER BY total DESC LIMIT 8', 'ss', [$from, $to]);

$months = []; $monthTotals = []; $monthCompleted = [];
$cursor = strtotime($from);
$end = strtotime($to);
$guard = 0;
while ($cursor <= $end && $guard < 24) {
    $key = date('Y-m', $cursor);
    if (!in_array($key, $months, true)) {
        $months[] = $key;
        $monthTotals[] = db_count('SELECT COUNT(*) FROM appointments WHERE DATE_FORMAT(appointment_date, "%Y-%m") = ?', 's', [$key]);
        $monthCompleted[] = db_count('SELECT COUNT(*) FROM appointments WHERE DATE_FORMAT(appointment_date, "%Y-%m") = ? AND status = "completed"', 's', [$key]);
    }
    $cursor = strtotime('+1 month', strtotime($key . '-01'));
    $guard++;
}
$monthLabels = array_map(fn($m) => date('M Y', strtotime($m . '-01')), $months);

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading"><div><h1>Reports & Analytics</h1><p>Operational insights backed by live database records.</p></div></div>
<div class="card card-ml mb-3"><div class="card-body py-3"><form method="get" class="row g-2 align-items-end">
  <div class="col-auto"><label class="form-label mb-1">From</label><input type="date" name="from" class="form-control" value="<?= e($from) ?>"></div>
  <div class="col-auto"><label class="form-label mb-1">To</label><input type="date" name="to" class="form-control" value="<?= e($to) ?>"></div>
  <div class="col-auto"><button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Apply</button></div>
  <div class="col-auto"><a class="btn btn-outline-secondary" href="<?= e(url('admin/reports/index.php')) ?>">Reset</a></div>
</form></div></div>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-2"><div class="card card-ml stat-card"><div><div class="stat-label">Appointments</div><div class="stat-value"><?= (int)($summary['total'] ?? 0) ?></div></div><div class="stat-icon blue"><i class="bi bi-calendar2-check"></i></div></div></div>
  <div class="col-6 col-xl-2"><div class="card card-ml stat-card"><div><div class="stat-label">Completed</div><div class="stat-value text-success"><?= (int)($summary['completed'] ?? 0) ?></div></div><div class="stat-icon green"><i class="bi bi-check2-square"></i></div></div></div>
  <div class="col-6 col-xl-2"><div class="card card-ml stat-card"><div><div class="stat-label">Upcoming</div><div class="stat-value text-primary"><?= (int)($summary['upcoming'] ?? 0) ?></div></div><div class="stat-icon blue"><i class="bi bi-clock"></i></div></div></div>
  <div class="col-6 col-xl-2"><div class="card card-ml stat-card"><div><div class="stat-label">Cancelled</div><div class="stat-value text-warning"><?= (int)($summary['cancelled'] ?? 0) ?></div></div><div class="stat-icon amber"><i class="bi bi-x-circle"></i></div></div></div>
  <div class="col-6 col-xl-2"><div class="card card-ml stat-card"><div><div class="stat-label">New Patients</div><div class="stat-value"><?= (int)$newPatients ?></div></div><div class="stat-icon purple"><i class="bi bi-person-plus"></i></div></div></div>
  <div class="col-6 col-xl-2"><div class="card card-ml stat-card"><div><div class="stat-label">Rejected</div><div class="stat-value text-danger"><?= (int)($summary['rejected'] ?? 0) ?></div></div><div class="stat-icon red"><i class="bi bi-x-octagon"></i></div></div></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-8"><div class="card card-ml h-100"><div class="card-header"><h6 class="card-title-sm">Appointment Volume</h6><div class="section-subtitle">Bookings and completions by month</div></div><div class="card-body"><div class="chart-box"><canvas id="reportChart"></canvas></div></div></div></div>
  <div class="col-lg-4"><div class="card card-ml h-100"><div class="card-header"><h6 class="card-title-sm">Status Breakdown</h6></div><div class="card-body"><div class="chart-box"><canvas id="statusChart"></canvas></div></div></div></div>
</div>

<div class="row g-3">
  <div class="col-lg-6"><div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Department Performance</h6></div><div class="table-responsive"><table class="table table-ml"><thead><tr><th>Department</th><th>Appointments</th><th>Completed</th></tr></thead><tbody>
  <?php if (!$depData): ?><tr><td colspan="3"><div class="empty-state"><i class="bi bi-bar-chart"></i><h6>No data in range</h6></div></td></tr><?php else: ?>
  <?php foreach ($depData as $d): ?><tr><td class="cell-name"><?= e($d['name']) ?></td><td><?= (int)$d['c'] ?></td><td><span class="badge bg-success-soft text-success"><?= (int)$d['done'] ?></span></td></tr><?php endforeach; endif; ?>
  </tbody></table></div></div></div>
  <div class="col-lg-6"><div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Doctor Workload</h6></div><div class="table-responsive"><table class="table table-ml"><thead><tr><th>Doctor</th><th>Appointments</th><th>Completed</th></tr></thead><tbody>
  <?php if (!$doctorData): ?><tr><td colspan="3"><div class="empty-state"><i class="bi bi-person-badge"></i><h6>No data in range</h6></div></td></tr><?php else: ?>
  <?php foreach ($doctorData as $d): ?><tr><td class="cell-name"><?= e($d['name']) ?></td><td><?= (int)$d['total'] ?></td><td><span class="badge bg-success-soft text-success"><?= (int)$d['completed'] ?></span></td></tr><?php endforeach; endif; ?>
  </tbody></table></div></div></div>
</div>

<?php
$statusLabels = []; $statusCounts = [];
foreach ($statusData as $s) { $statusLabels[] = ucfirst($s['status']); $statusCounts[] = (int)$s['c']; }
$pageScripts = '<script>
new Chart(document.getElementById("reportChart"),{type:"bar",data:{labels:' . json_encode($monthLabels) . ',datasets:[
{label:"Appointments",data:' . json_encode($monthTotals) . ',backgroundColor:"rgba(37,99,235,.75)",borderRadius:5},
{label:"Completed",data:' . json_encode($monthCompleted) . ',backgroundColor:"rgba(22,163,74,.75)",borderRadius:5}]},
options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{labels:{boxWidth:12,font:{size:11}}}},scales:{y:{beginAtZero:true,ticks:{precision:0},grid:{color:"#F1F5F9"}},x:{grid:{display:false}}}}});
new Chart(document.getElementById("statusChart"),{type:"doughnut",data:{labels:' . json_encode($statusLabels) . ',datasets:[{data:' . json_encode($statusCounts) . ',backgroundColor:["#F59E0B","#2563EB","#16A34A","#94A3B8","#DC2626"],borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,cutout:"68%",plugins:{legend:{position:"bottom",labels:{boxWidth:10,font:{size:11}}}}}});
</script>';
require_once __DIR__ . '/../../includes/footer.php';
