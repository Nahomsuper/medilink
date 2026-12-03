<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('receptionist');
$pageTitle = 'Appointments';

$errors = [];
$op = (string) post('op', '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ($op === 'checkin') {
        $id = (int) post('id', 0);
        db_exec('UPDATE appointments SET checked_in_at = NOW(), status = "confirmed" WHERE id = ?', 'i', [$id]);
        logActivity('appointment.checkin', 'Checked in appointment #' . $id . '.');
        setFlash('success', 'Patient checked in successfully.');
        go('receptionist/appointments.php?period=today');
    }
    if ($op === 'cancel' || $op === 'confirm' || $op === 'complete') {
        $id = (int) post('id', 0);
        $statusMap = ['cancel' => 'cancelled', 'confirm' => 'confirmed', 'complete' => 'completed'];
        db_exec('UPDATE appointments SET status = ? WHERE id = ?', 'si', [$statusMap[$op], $id]);
        $apt = db_one('SELECT patient_id FROM appointments WHERE id = ?', 'i', [$id]);
        if ($apt) {
            $uid = (int) db_one('SELECT user_id FROM patients WHERE id = ?', 'i', [(int)$apt['patient_id']])['user_id'];
            notify($uid, 'Appointment ' . $statusMap[$op], 'The front desk updated your appointment status to ' . $statusMap[$op] . '.', 'patient/appointments.php');
        }
        logActivity('appointment.status', 'Receptionist set appointment #' . $id . ' to ' . $statusMap[$op] . '.');
        setFlash('success', 'Appointment ' . $statusMap[$op] . '.');
        go('receptionist/appointments.php');
    }
    if ($op === 'book' || $op === 'reschedule') {
        $id = (int) post('id', 0);
        $pid = (int) post('patient_id', 0);
        $did = (int) post('doctor_id', 0);
        $depId = (int) post('department_id', 0);
        $date = (string) post('appointment_date', '');
        $time = (string) post('appointment_time', '');
        $reason = trim((string) post('reason', ''));
        if ($did) {
            $docRow = db_one('SELECT department_id FROM doctors WHERE id = ?', 'i', [$did]);
            $depId = $docRow ? (int)$docRow['department_id'] : $depId;
        }
        if (!$pid) { $errors['patient_id'] = 'Select a patient.'; }
        if (!$did) { $errors['doctor_id'] = 'Select a doctor.'; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) < strtotime(date('Y-m-d'))) { $errors['appointment_date'] = 'Choose a valid date from today onwards.'; }
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) { $errors['appointment_time'] = 'Choose a valid time.'; }
        if ($pid && $did && $date && $time && !slotAvailable($did, $date, $time, $op === 'reschedule' ? $id : null)) {
            $errors['appointment_time'] = 'The doctor is not available at this time. Please choose another slot.';
        }
        if (!$errors) {
            db_begin();
            try {
                if ($op === 'book') {
                    $no = 'APT-' . date('Ymd', strtotime($date)) . '-' . strtoupper(bin2hex(random_bytes(3)));
                    db_exec('INSERT INTO appointments (appointment_no, patient_id, doctor_id, department_id, appointment_date, appointment_time, status, reason, created_by) VALUES (?, ?, ?, ?, ?, ?, "confirmed", ?, ?)',
                        'siiisssi', [$no, $pid, $did, $depId ?: null, $date, $time, $reason ?: null, currentUserId()]);
                    $newId = (int) (db_one('SELECT id FROM appointments WHERE appointment_no = ?', 's', [$no])['id'] ?? 0);
                    setFlash('success', 'Appointment ' . $no . ' booked successfully.');
                } else {
                    db_exec('UPDATE appointments SET patient_id = ?, doctor_id = ?, department_id = ?, appointment_date = ?, appointment_time = ?, reason = ?, status = "confirmed" WHERE id = ?',
                        'iiissssi', [$pid, $did, $depId ?: null, $date, $time, $reason ?: null, $id]);
                    $newId = $id;
                    setFlash('success', 'Appointment rescheduled successfully.');
                }
                $uid = (int) db_one('SELECT user_id FROM patients WHERE id = ?', 'i', [$pid])['user_id'];
                notify($uid, 'Appointment booked', 'Your appointment on ' . formatDate($date) . ' at ' . formatTime($time) . ' is confirmed.', 'patient/appointments.php');
                $docUid = (int) db_one('SELECT user_id FROM doctors WHERE id = ?', 'i', [$did])['user_id'];
                notify($docUid, 'New appointment', 'A patient has been scheduled with you on ' . formatDate($date) . ' at ' . formatTime($time) . '.', 'doctor/appointments.php');
                logActivity('appointment.' . $op, 'Receptionist ' . $op . ' appointment #' . $newId . '.');
                db_commit();
                go('receptionist/appointments.php');
            } catch (Throwable $e) {
                db_rollback();
                $errors['general'] = 'Could not save appointment: ' . $e->getMessage();
            }
        }
    }
}

$editing = null;
$action = (string) getv('action', '');
if ($action === 'book' || $action === 'reschedule') {
    $eid = (int) getv('id', 0);
    if ($action === 'reschedule') {
        $editing = db_one('SELECT * FROM appointments WHERE id = ?', 'i', [$eid]);
        if (!$editing) { setFlash('error', 'Appointment not found.'); go('receptionist/appointments.php'); }
    } elseif (getv('patient')) {
        $editing = ['patient_id' => (int) getv('patient'), 'doctor_id' => 0, 'department_id' => 0, 'appointment_date' => '', 'appointment_time' => '', 'reason' => ''];
    }
}
$search = trim((string) getv('search', ''));
$status = (string) getv('status', '');
$period = (string) getv('period', 'upcoming');
$dateFilter = (string) getv('date', '');
$where = ' WHERE 1=1'; $types = ''; $params = [];
if ($period === 'today') { $where .= ' AND a.appointment_date = CURDATE()'; }
elseif ($period === 'upcoming') { $where .= ' AND a.appointment_date >= CURDATE()'; }
elseif ($period === 'past') { $where .= ' AND a.appointment_date < CURDATE()'; }
if ($search !== '') { $where .= ' AND (pu.name LIKE ? OR a.appointment_no LIKE ?)'; $types .= 'ss'; $params[] = "%$search%"; $params[] = "%$search%"; }
if (in_array($status, appointmentStatuses(), true)) { $where .= ' AND a.status = ?'; $types .= 's'; $params[] = $status; }
if ($dateFilter !== '') { $where .= ' AND a.appointment_date = ?'; $types .= 's'; $params[] = $dateFilter; }
$base = 'FROM appointments a JOIN patients p ON p.id = a.patient_id JOIN users pu ON pu.id = p.user_id JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id' . $where;
$total = db_count('SELECT COUNT(*) ' . $base, $types, $params);
$pager = paginate($total, 12);
$rows = db_all('SELECT a.*, pu.name AS patient_name, du.name AS doctor_name ' . $base . ' ORDER BY a.appointment_date, a.appointment_time LIMIT ? OFFSET ?', $types . 'ii', [...$params, $pager['perPage'], $pager['offset']]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1><?= $editing && $action === 'reschedule' ? 'Reschedule Appointment' : 'Appointments' ?></h1><p>Book, confirm, reschedule and check in patients.</p></div><a class="btn btn-primary btn-sm" href="<?= e(url('receptionist/appointments.php?action=book')) ?>"><i class="bi bi-calendar2-plus me-1"></i>Book Appointment</a></div>
<?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>

<?php if ($editing): ?>
<div class="card card-ml mb-3"><div class="card-header d-flex justify-content-between"><h6 class="card-title-sm"><?= $action === 'reschedule' ? 'Reschedule ' . e($editing['appointment_no']) : 'New appointment' ?></h6><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('receptionist/appointments.php')) ?>">Cancel</a></div>
<div class="card-body"><form method="post" class="row g-3" id="bookingForm">
  <?= csrfField() ?><input type="hidden" name="op" value="<?= $action === 'reschedule' ? 'reschedule' : 'book' ?>"><input type="hidden" name="id" value="<?= $action === 'reschedule' ? (int)$editing['id'] : 0 ?>">
  <div class="col-md-4"><label class="form-label">Patient *</label><select name="patient_id" class="form-select <?= isset($errors['patient_id']) ? 'is-invalid' : '' ?>" required><?= patientOptions((int)($editing['patient_id'] ?? 0), true) ?></select><?= fieldError($errors, 'patient_id') ?></div>
  <div class="col-md-4"><label class="form-label">Department</label><select name="department_id" id="department_id" class="form-select"><option value="">All departments</option><?= departmentOptions((int)($editing['department_id'] ?? 0), false) ?></select></div>
  <div class="col-md-4"><label class="form-label">Doctor *</label><select name="doctor_id" id="doctor_id" class="form-select <?= isset($errors['doctor_id']) ? 'is-invalid' : '' ?>" required><?= doctorOptions((int)($editing['doctor_id'] ?? 0), true) ?></select><?= fieldError($errors, 'doctor_id') ?></div>
  <div class="col-md-3"><label class="form-label">Date *</label><input type="date" id="appointment_date" name="appointment_date" class="form-control <?= isset($errors['appointment_date']) ? 'is-invalid' : '' ?>" value="<?= oldValue('appointment_date', $editing, date('Y-m-d')) ?>" min="<?= e(date('Y-m-d')) ?>" required><?= fieldError($errors, 'appointment_date') ?></div>
  <div class="col-md-5"><label class="form-label">Time *</label><input type="time" id="appointment_time" name="appointment_time" class="form-control <?= isset($errors['appointment_time']) ? 'is-invalid' : '' ?>" value="<?= oldValue('appointment_time', $editing) ?>" required><?= fieldError($errors, 'appointment_time') ?></div>
  <div class="col-md-4"><label class="form-label">Reason</label><input class="form-control" name="reason" value="<?= oldValue('reason', $editing) ?>" placeholder="Reason for visit"></div>
  <div class="col-12"><div id="slotContainer" class="border rounded p-3 bg-light"><div class="text-muted small">Select a doctor and date to see availability.</div></div></div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-check2 me-1"></i><?= $action === 'reschedule' ? 'Reschedule' : 'Book Appointment' ?></button><a class="btn btn-outline-secondary" href="<?= e(url('receptionist/appointments.php')) ?>">Cancel</a></div>
</form></div></div>
<?php endif; ?>

<div class="card card-ml"><div class="table-toolbar"><form class="d-flex gap-2 flex-wrap" method="get">
  <input type="search" name="search" class="form-control" style="width:190px" placeholder="Patient or ref no" value="<?= e($search) ?>">
  <select name="period" class="form-select" style="width:120px"><option value="upcoming" <?= $period === 'upcoming' ? 'selected' : '' ?>>Upcoming</option><option value="today" <?= $period === 'today' ? 'selected' : '' ?>>Today</option><option value="past" <?= $period === 'past' ? 'selected' : '' ?>>Past</option><option value="all" <?= $period === 'all' ? 'selected' : '' ?>>All</option></select>
  <select name="status" class="form-select" style="width:140px"><option value="">All statuses</option><?php foreach (appointmentStatuses() as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select>
  <input type="date" name="date" class="form-control" style="width:150px" value="<?= e($dateFilter) ?>">
  <button class="btn btn-primary btn-sm"><i class="bi bi-funnel"></i> Filter</button>
</form><span class="text-muted small"><?= (int)$pager['total'] ?> appointment(s)</span></div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Reference</th><th>Patient</th><th>Doctor</th><th>Date & Time</th><th>Status</th><th>Check-in</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-calendar2-x"></i><h6>No appointments found</h6></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?><tr>
  <td class="cell-name"><?= e($row['appointment_no']) ?></td>
  <td><?= e($row['patient_name']) ?></td><td><?= e($row['doctor_name']) ?></td>
  <td><?= e(formatDate($row['appointment_date'])) ?><div class="cell-sub"><?= e(formatTime($row['appointment_time'])) ?></div></td>
  <td><?= statusBadge($row['status']) ?></td>
  <td><?php if ($row['checked_in_at']): ?><span class="badge bg-success-soft text-success">Checked in</span><?php else: ?>—<?php endif; ?></td>
  <td class="actions">
    <?php if (!$row['checked_in_at'] && in_array($row['status'], ['pending', 'confirmed'], true)): ?>
    <form method="post" class="d-inline"><?= csrfField() ?><input type="hidden" name="op" value="checkin"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-outline-success" title="Check in"><i class="bi bi-person-check"></i></button></form><?php endif; ?>
    <a class="btn btn-sm btn-outline-primary" href="<?= e(url('receptionist/appointments.php?action=reschedule&id=' . $row['id'])) ?>" title="Reschedule"><i class="bi bi-calendar2-week"></i></a>
    <?php if ($row['status'] === 'pending'): ?><form method="post" class="d-inline"><?= csrfField() ?><input type="hidden" name="op" value="confirm"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-outline-primary" title="Confirm"><i class="bi bi-check-lg"></i></button></form><?php endif; ?>
    <?php if (in_array($row['status'], ['pending', 'confirmed'], true)): ?><form method="post" class="confirm-form d-inline" data-confirm="Cancel this appointment?"><?= csrfField() ?><input type="hidden" name="op" value="cancel"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Cancel"><i class="bi bi-x-lg"></i></button></form><?php endif; ?>
  </td>
</tr><?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($pager) ?></div>
<?php
$pageScripts = '<script>window.MEDILINK_SLOT_URL="' . e(url('ajax/slots.php')) . '";</script>';
require_once __DIR__ . '/../includes/footer.php';
