<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('admin');
$pageTitle = 'Appointments';

$errors = [];
$op = (string) post('op', '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'delete') {
        $id = (int) post('id', 0);
        db_exec('DELETE FROM appointments WHERE id = ?', 'i', [$id]);
        logActivity('appointment.delete', 'Deleted appointment #' . $id . '.');
        setFlash('success', 'Appointment deleted successfully.');
        go('admin/appointments/index.php');
    }
    if ($op === 'status') {
        $id = (int) post('id', 0);
        $status = (string) post('status', '');
        if (in_array($status, appointmentStatuses(), true)) {
            db_exec('UPDATE appointments SET status = ? WHERE id = ?', 'si', [$status, $id]);
            $apt = db_one('SELECT patient_id, doctor_id, appointment_date, appointment_time FROM appointments WHERE id = ?', 'i', [$id]);
            if ($apt) {
                $pid = (int) db_one('SELECT user_id FROM patients WHERE id = ?', 'i', [(int)$apt['patient_id']])['user_id'];
                notify($pid, 'Appointment ' . $status, 'Your appointment scheduled for ' . formatDate($apt['appointment_date']) . ' at ' . formatTime($apt['appointment_time']) . ' is now ' . $status . '.', 'patient/appointments.php');
            }
            logActivity('appointment.status', 'Changed appointment #' . $id . ' to ' . $status . '.');
            setFlash('success', 'Appointment status updated to ' . ucfirst($status) . '.');
        }
        go('admin/appointments/index.php');
    }
}

$search = trim((string) getv('search', ''));
$statusFilter = (string) getv('status', '');
$dateFilter = (string) getv('date', '');
$depFilter = (int) getv('department', 0);
$where = ' WHERE 1=1'; $types = ''; $params = [];
if ($search !== '') { $where .= ' AND (a.appointment_no LIKE ? OR pu.name LIKE ? OR du.name LIKE ?)'; $types .= 'sss'; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }
if (in_array($statusFilter, appointmentStatuses(), true)) { $where .= ' AND a.status = ?'; $types .= 's'; $params[] = $statusFilter; }
if ($dateFilter !== '') { $where .= ' AND a.appointment_date = ?'; $types .= 's'; $params[] = $dateFilter; }
if ($depFilter) { $where .= ' AND a.department_id = ?'; $types .= 'i'; $params[] = $depFilter; }
$baseSql = 'FROM appointments a
  JOIN patients p ON p.id = a.patient_id JOIN users pu ON pu.id = p.user_id
  JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id
  LEFT JOIN departments dep ON dep.id = a.department_id' . $where;
$total = db_count('SELECT COUNT(*) ' . $baseSql, $types, $params);
$p = paginate($total, 12);
$rows = db_all('SELECT a.*, pu.name AS patient_name, du.name AS doctor_name, dep.name AS department ' . $baseSql . ' ORDER BY a.appointment_date DESC, a.appointment_time DESC LIMIT ? OFFSET ?', $types . 'ii', [...$params, $p['perPage'], $p['offset']]);
$counts = db_all('SELECT status, COUNT(*) AS c FROM appointments GROUP BY status');
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading"><div><h1>Appointments</h1><p>View and manage every appointment across the hospital.</p></div></div>

<div class="row g-2 mb-3"><?php foreach ($counts as $c): ?>
  <div class="col-6 col-md-2"><div class="card card-ml stat-card"><div><div class="stat-label"><?= e(ucfirst($c['status'])) ?></div><div class="stat-value"><?= (int)$c['c'] ?></div></div><div class="stat-icon blue"><i class="bi bi-calendar2"></i></div></div></div>
<?php endforeach; ?></div>

<div class="card card-ml"><div class="table-toolbar">
  <form class="d-flex gap-2 flex-wrap" method="get">
    <input type="search" name="search" class="form-control" style="width:200px" placeholder="Ref no, patient or doctor" value="<?= e($search) ?>">
    <select name="status" class="form-select" style="width:140px"><option value="">All statuses</option><?php foreach (appointmentStatuses() as $s): ?><option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select>
    <input type="date" name="date" class="form-control" style="width:150px" value="<?= e($dateFilter) ?>">
    <select name="department" class="form-select" style="width:170px"><option value="">All departments</option><?= departmentOptions($depFilter ?: null, false) ?></select>
    <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-funnel"></i> Filter</button>
    <?php if ($search || $statusFilter || $dateFilter || $depFilter): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/appointments/index.php')) ?>">Reset</a><?php endif; ?>
  </form>
  <span class="text-muted small"><?= (int)$p['total'] ?> appointment(s)</span>
</div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Reference</th><th>Patient</th><th>Doctor</th><th>Date & Time</th><th>Department</th><th>Status</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-calendar2-x"></i><h6>No appointments found</h6><p>Try adjusting your filters.</p></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?>
  <tr>
    <td><a href="<?= e(url('admin/appointments/view.php?id=' . $row['id'])) ?>" class="fw-semibold"><?= e($row['appointment_no']) ?></a></td>
    <td><?= e($row['patient_name']) ?></td><td><?= e($row['doctor_name']) ?></td>
    <td><?= e(formatDate($row['appointment_date'])) ?><div class="cell-sub"><?= e(formatTime($row['appointment_time'])) ?></div></td>
    <td><?= e($row['department'] ?? '—') ?></td><td><?= statusBadge($row['status']) ?></td>
    <td class="actions">
      <a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/appointments/view.php?id=' . $row['id'])) ?>" title="View"><i class="bi bi-eye"></i></a>
      <form method="post" class="d-inline"><?= csrfField() ?><input type="hidden" name="op" value="status"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><select name="status" class="form-select form-select-sm d-inline-block" style="width:118px" onchange="this.form.submit()"><?php foreach (appointmentStatuses() as $s): ?><option value="<?= $s ?>" <?= $row['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></form>
      <?= deleteForm(url('admin/appointments/index.php'), (int)$row['id'], 'Delete appointment', 'Delete appointment ' . $row['appointment_no'] . '?') ?>
    </td>
  </tr>
<?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($p) ?></div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
