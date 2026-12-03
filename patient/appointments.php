<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('patient');
$pageTitle = 'My Appointments';
$pid = currentPatientId();
if (!$pid) { go('logout.php'); }

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requirePost();
    requireCsrf();
    if ((string) post('op', '') === 'cancel') {
        $id = (int) post('id', 0);
        $apt = db_one('SELECT appointment_date, status, appointment_no FROM appointments WHERE id = ? AND patient_id = ?', 'ii', [$id, $pid]);
        if ($apt && in_array($apt['status'], ['pending', 'confirmed'], true) && strtotime($apt['appointment_date']) >= strtotime(date('Y-m-d'))) {
            db_exec('UPDATE appointments SET status = "cancelled" WHERE id = ?', 'i', [$id]);
            notifyRole('receptionist', 'Appointment cancelled', $apt['appointment_no'] . ' was cancelled by the patient.', 'receptionist/appointments.php');
            logActivity('appointment.cancel', 'Patient cancelled appointment ' . $apt['appointment_no'] . '.');
            setFlash('success', 'Appointment cancelled successfully.');
        } else {
            setFlash('error', 'This appointment can no longer be cancelled.');
        }
        go('patient/appointments.php');
    }
}
$search = trim((string) getv('search', ''));
$status = (string) getv('status', '');
$period = (string) getv('period', 'all');
$where = ' WHERE a.patient_id = ?'; $types = 'i'; $params = [$pid];
if ($status && in_array($status, appointmentStatuses(), true)) { $where .= ' AND a.status = ?'; $types .= 's'; $params[] = $status; }
if ($period === 'upcoming') { $where .= ' AND a.appointment_date >= CURDATE()'; }
elseif ($period === 'past') { $where .= ' AND a.appointment_date < CURDATE()'; }
if ($search !== '') { $where .= ' AND (a.appointment_no LIKE ? OR du.name LIKE ?)'; $types .= 'ss'; $params[] = "%$search%"; $params[] = "%$search%"; }
$base = 'FROM appointments a JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id LEFT JOIN departments dep ON dep.id = a.department_id' . $where;
$total = db_count('SELECT COUNT(*) ' . $base, $types, $params);
$p = paginate($total, 10);
$rows = db_all('SELECT a.*, du.name AS doctor_name, d.specialization, dep.name AS department ' . $base . ' ORDER BY a.appointment_date DESC, a.appointment_time DESC LIMIT ? OFFSET ?', $types . 'ii', [...$params, $p['perPage'], $p['offset']]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>My Appointments</h1><p>Track your bookings and view consultation details.</p></div><a class="btn btn-primary btn-sm" href="<?= e(url('patient/book-appointment.php')) ?>"><i class="bi bi-calendar2-plus me-1"></i>Book New</a></div>
<div class="card card-ml"><div class="table-toolbar"><form class="d-flex gap-2 flex-wrap" method="get">
  <input type="search" name="search" class="form-control" style="width:190px" placeholder="Ref no or doctor" value="<?= e($search) ?>">
  <select name="period" class="form-select" style="width:130px"><option value="all" <?= $period === 'all' ? 'selected' : '' ?>>All time</option><option value="upcoming" <?= $period === 'upcoming' ? 'selected' : '' ?>>Upcoming</option><option value="past" <?= $period === 'past' ? 'selected' : '' ?>>Past</option></select>
  <select name="status" class="form-select" style="width:140px"><option value="">All statuses</option><?php foreach (appointmentStatuses() as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select>
  <button class="btn btn-primary btn-sm"><i class="bi bi-funnel"></i> Filter</button>
</form><span class="text-muted small"><?= (int)$p['total'] ?> appointment(s)</span></div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Reference</th><th>Doctor</th><th>Date & Time</th><th>Department</th><th>Status</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-calendar2-x"></i><h6>No appointments found</h6><p>Book your first appointment with a doctor.</p><a class="btn btn-primary btn-sm mt-2" href="<?= e(url('patient/book-appointment.php')) ?>">Book now</a></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?><tr>
  <td class="cell-name"><?= e($row['appointment_no']) ?></td>
  <td><div class="person-cell"><?= avatar(['name' => $row['doctor_name']]) ?><div><strong><?= e($row['doctor_name']) ?></strong><small><?= e($row['specialization'] ?? 'Doctor') ?></small></div></div></td>
  <td><?= e(formatDate($row['appointment_date'])) ?><div class="cell-sub"><?= e(formatTime($row['appointment_time'])) ?></div></td>
  <td><?= e($row['department'] ?? '—') ?></td><td><?= statusBadge($row['status']) ?></td>
  <td class="actions">
    <a class="btn btn-sm btn-outline-primary" href="<?= e(url('patient/appointment.php?id=' . $row['id'])) ?>"><i class="bi bi-eye"></i></a>
    <?php if (in_array($row['status'], ['pending', 'confirmed'], true) && strtotime($row['appointment_date']) >= strtotime(date('Y-m-d'))): ?>
    <form method="post" class="confirm-form d-inline" data-confirm="Cancel appointment <?= e($row['appointment_no']) ?>?"><?= csrfField() ?><input type="hidden" name="op" value="cancel"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Cancel appointment"><i class="bi bi-x-lg"></i></button></form>
    <?php endif; ?>
  </td>
</tr><?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($p) ?></div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
