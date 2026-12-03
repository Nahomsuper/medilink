<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('doctor');
$pageTitle = 'My Appointments';
$did = currentDoctorId();
if (!$did) { go('logout.php'); }

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ((string) post('op', '') === 'status') {
        $id = (int) post('id', 0);
        $status = (string) post('status', '');
        $own = db_one('SELECT patient_id FROM appointments WHERE id = ? AND doctor_id = ?', 'ii', [$id, $did]);
        if ($own && in_array($status, appointmentStatuses(), true)) {
            db_exec('UPDATE appointments SET status = ? WHERE id = ?', 'si', [$status, $id]);
            $uid = (int) db_one('SELECT user_id FROM patients WHERE id = ?', 'i', [(int)$own['patient_id']])['user_id'];
            notify($uid, 'Appointment ' . $status, 'Your appointment has been updated to ' . $status . '.', 'patient/appointments.php');
            logActivity('appointment.status', 'Doctor updated appointment #' . $id . ' to ' . $status . '.');
            setFlash('success', 'Appointment marked as ' . $status . '.');
        }
        go('doctor/appointments.php');
    }
}

$search = trim((string) getv('search', ''));
$status = (string) getv('status', '');
$date = (string) getv('date', '');
$period = (string) getv('period', 'upcoming');
$where = ' WHERE a.doctor_id = ?'; $types = 'i'; $params = [$did];
if ($period === 'today') { $where .= ' AND a.appointment_date = CURDATE()'; }
elseif ($period === 'upcoming') { $where .= ' AND a.appointment_date >= CURDATE()'; }
elseif ($period === 'past') { $where .= ' AND a.appointment_date < CURDATE()'; }
if ($search !== '') { $where .= ' AND (pu.name LIKE ? OR a.appointment_no LIKE ?)'; $types .= 'ss'; $params[] = "%$search%"; $params[] = "%$search%"; }
if (in_array($status, appointmentStatuses(), true)) { $where .= ' AND a.status = ?'; $types .= 's'; $params[] = $status; }
if ($date !== '') { $where .= ' AND a.appointment_date = ?'; $types .= 's'; $params[] = $date; }
$base = 'FROM appointments a JOIN patients p ON p.id = a.patient_id JOIN users pu ON pu.id = p.user_id' . $where;
$total = db_count('SELECT COUNT(*) ' . $base, $types, $params);
$p = paginate($total, 12);
$rows = db_all('SELECT a.*, pu.name AS patient_name, p.medical_id ' . $base . ' ORDER BY a.appointment_date ASC, a.appointment_time ASC LIMIT ? OFFSET ?', $types . 'ii', [...$params, $p['perPage'], $p['offset']]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>My Appointments</h1><p>Review your schedule, examine patients and update visit status.</p></div></div>
<div class="card card-ml"><div class="table-toolbar">
  <form class="d-flex gap-2 flex-wrap" method="get">
    <input type="search" name="search" class="form-control" style="width:190px" placeholder="Patient or ref no" value="<?= e($search) ?>">
    <select name="period" class="form-select" style="width:130px"><option value="upcoming" <?= $period === 'upcoming' ? 'selected' : '' ?>>Upcoming</option><option value="today" <?= $period === 'today' ? 'selected' : '' ?>>Today</option><option value="past" <?= $period === 'past' ? 'selected' : '' ?>>Past</option><option value="all" <?= $period === 'all' ? 'selected' : '' ?>>All</option></select>
    <select name="status" class="form-select" style="width:140px"><option value="">All statuses</option><?php foreach (appointmentStatuses() as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select>
    <input type="date" name="date" class="form-control" style="width:150px" value="<?= e($date) ?>">
    <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
  </form><span class="text-muted small"><?= (int)$p['total'] ?> appointment(s)</span>
</div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Reference</th><th>Patient</th><th>Date & Time</th><th>Reason</th><th>Status</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-calendar2-x"></i><h6>No appointments found</h6><p>Adjust your filters to see more results.</p></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?><tr>
  <td class="cell-name"><?= e($row['appointment_no']) ?></td>
  <td><div class="person-cell"><?= avatar(['name' => $row['patient_name']]) ?><div><strong><?= e($row['patient_name']) ?></strong><small><?= e($row['medical_id'] ?? '') ?></small></div></div></td>
  <td><?= e(formatDate($row['appointment_date'])) ?><div class="cell-sub"><?= e(formatTime($row['appointment_time'])) ?></div></td>
  <td><?= e(mb_strimwidth((string)($row['reason'] ?? '—'), 0, 42, '...')) ?></td>
  <td><?= statusBadge($row['status']) ?></td>
  <td class="actions">
    <a class="btn btn-sm btn-primary" href="<?= e(url('doctor/consultation.php?id=' . $row['id'])) ?>" title="Open consultation"><i class="bi bi-stethoscope"></i></a>
    <form method="post" class="d-inline"><?= csrfField() ?><input type="hidden" name="op" value="status"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><select name="status" class="form-select form-select-sm d-inline-block" style="width:115px" onchange="this.form.submit()"><?php foreach (appointmentStatuses() as $s): ?><option value="<?= $s ?>" <?= $row['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></form>
  </td>
</tr><?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($p) ?></div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
