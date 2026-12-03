<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('receptionist');
$pageTitle = 'Doctor Availability';

$date = (string) getv('date', date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $date = date('Y-m-d'); }
$dow = (int) date('w', strtotime($date));
$doctorFilter = (int) getv('doctor', 0);
$depFilter = (int) getv('department', 0);

$where = ' WHERE 1=1'; $types = ''; $params = [];
if ($doctorFilter) { $where .= ' AND d.id = ?'; $types .= 'i'; $params[] = $doctorFilter; }
if ($depFilter) { $where .= ' AND d.department_id = ?'; $types .= 'i'; $params[] = $depFilter; }
$doctors = db_all('SELECT d.id, u.name, d.specialization, dep.name AS department FROM doctors d JOIN users u ON u.id = d.user_id LEFT JOIN departments dep ON dep.id = d.department_id' . $where . ' ORDER BY u.name', $types, $params);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>Doctor Availability</h1><p>Check which doctors are working and which times are still open.</p></div><a class="btn btn-primary btn-sm" href="<?= e(url('receptionist/appointments.php?action=book')) ?>"><i class="bi bi-calendar2-plus me-1"></i>Book Appointment</a></div>
<div class="card card-ml mb-3"><div class="card-body py-3"><form method="get" class="row g-2 align-items-end">
  <div class="col-auto"><label class="form-label mb-1">Date</label><input type="date" name="date" class="form-control" value="<?= e($date) ?>"></div>
  <div class="col-auto"><label class="form-label mb-1">Department</label><select name="department" class="form-select" style="width:180px"><option value="">All</option><?= departmentOptions($depFilter ?: null, false) ?></select></div>
  <div class="col-auto"><label class="form-label mb-1">Doctor</label><select name="doctor" class="form-select" style="width:190px"><option value="">All doctors</option><?= doctorOptions($doctorFilter ?: null, true, $depFilter ?: null) ?></select></div>
  <div class="col-auto"><button class="btn btn-primary"><i class="bi bi-search me-1"></i>Check</button></div>
</form></div></div>
<div class="card card-ml"><div class="table-responsive"><table class="table table-ml"><thead><tr><th>Doctor</th><th>Department</th><th>Scheduled hours</th><th>Open slots</th><th>Actions</th></tr></thead><tbody>
<?php if (!$doctors): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-calendar2-week"></i><h6>No doctors found</h6></div></td></tr><?php else: ?>
<?php foreach ($doctors as $doc): ?>
  <?php $slots = db_all('SELECT start_time, end_time FROM doctor_schedules WHERE doctor_id = ? AND day_of_week = ? AND is_active = 1 ORDER BY start_time', 'ii', [(int)$doc['id'], $dow]); ?>
  <?php $duration = max(5, (int) setting('slot_duration_minutes', '30')); $open = 0; $times = []; foreach ($slots as $s) { foreach (timeSlots($s['start_time'], $s['end_time'], $duration) as $t) { $times[$t] = true; } } foreach (array_keys($times) as $t) { if (slotAvailable((int)$doc['id'], $date, $t)) { $open++; } } ?>
  <tr>
    <td><div class="person-cell"><?= avatar(['name' => $doc['name']]) ?><div><strong><?= e($doc['name']) ?></strong><small><?= e($doc['specialization'] ?? 'Doctor') ?></small></div></div></td>
    <td><?= e($doc['department'] ?? '—') ?></td>
    <td><?php if ($slots): foreach ($slots as $s): ?><div><?= e(formatTime($s['start_time'])) ?> – <?= e(formatTime($s['end_time'])) ?></div><?php endforeach; else: ?><span class="text-muted">Not scheduled on <?= e(date('l', strtotime($date))) ?></span><?php endif; ?></td>
    <td><span class="badge <?= $open ? 'bg-success-soft text-success' : 'bg-secondary-soft text-secondary' ?>"><?= $open ?> open</span></td>
    <td><a class="btn btn-sm btn-outline-primary" href="<?= e(url('receptionist/appointments.php?action=book&doctor=' . $doc['id'])) ?>">Book</a></td>
  </tr>
<?php endforeach; endif; ?>
</tbody></table></div></div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
