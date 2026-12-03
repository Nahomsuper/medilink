<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('patient');
$pageTitle = 'Clinic Sessions';
$pid = currentPatientId();
if (!$pid) { go('logout.php'); }

$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requirePost();
    requireCsrf();
    $sid = (int) post('session_id', 0);
    $session = db_one('SELECT s.*, u.name AS doctor_name FROM clinic_sessions s JOIN doctors d ON d.id=s.doctor_id JOIN users u ON u.id=d.user_id WHERE s.id=? AND s.status="scheduled" AND s.session_date >= CURDATE()', 'i', [$sid]);
    if (!$session) { $errors['general'] = 'That session is not available.'; }
    else {
        $booked = db_count('SELECT COUNT(*) FROM appointments WHERE session_id=? AND status NOT IN ("cancelled","rejected")', 'i', [$sid]);
        if ($booked >= (int)$session['capacity']) { $errors['general'] = 'This session is fully booked.'; }
        $has = db_count('SELECT COUNT(*) FROM appointments WHERE patient_id=? AND session_id=? AND status NOT IN ("cancelled","rejected")', 'ii', [$pid, $sid]);
        if ($has) { $errors['general'] = 'You already have an appointment in this session.'; }
        $conflict = db_count('SELECT COUNT(*) FROM appointments WHERE doctor_id=? AND appointment_date=? AND appointment_time=? AND status NOT IN ("cancelled","rejected")', 'iss', [(int)$session['doctor_id'], $session['session_date'], $session['start_time']]);
        if ($conflict) { $errors['general'] = 'That session time has just been taken. Please choose another session.'; }
    }
    if (!$errors) {
        db_begin();
        try {
            $no = 'APT-' . date('Ymd', strtotime($session['session_date'])) . '-' . strtoupper(bin2hex(random_bytes(3)));
            db_exec('INSERT INTO appointments (appointment_no, patient_id, doctor_id, department_id, session_id, appointment_date, appointment_time, status, reason) VALUES (?, ?, ?, ?, ?, ?, ?, "pending", ?)',
                'siiiisss', [$no, $pid, (int)$session['doctor_id'], null, $sid, $session['session_date'], $session['start_time'], 'Session: ' . $session['title']]);
            notifyRole('receptionist', 'Session booking', $no . ' was requested for ' . $session['title'] . '.', 'receptionist/appointments.php');
            logActivity('session.book', 'Patient booked session ' . $no . '.');
            db_commit();
            setFlash('success', 'You joined "' . $session['title'] . '". Your appointment is pending confirmation.');
            go('patient/appointments.php');
        } catch (Throwable $e) {
            db_rollback();
            $errors['general'] = 'Could not join session: ' . $e->getMessage();
        }
    }
}
$rows = db_all('SELECT s.*, u.name AS doctor_name, d.specialization,
  (SELECT COUNT(*) FROM appointments a WHERE a.session_id=s.id AND a.status NOT IN ("cancelled","rejected")) AS booked
  FROM clinic_sessions s JOIN doctors d ON d.id=s.doctor_id JOIN users u ON u.id=d.user_id
  WHERE s.status="scheduled" AND s.session_date >= CURDATE() ORDER BY s.session_date, s.start_time');
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>Clinic Sessions</h1><p>Join a group consultation session with one of our doctors.</p></div><a class="btn btn-outline-primary btn-sm" href="<?= e(url('ai/chat.php')) ?>"><i class="bi bi-stars me-1"></i>Ask AI Assistant</a></div>
<?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>
<?php if (!$rows): ?><div class="card card-ml"><div class="empty-state"><i class="bi bi-calendar2-week"></i><h6>No upcoming sessions</h6><p>Check back later or ask the AI assistant for help.</p></div></div><?php else: ?>
<div class="row g-3"><?php foreach ($rows as $row): $full = (int)$row['booked'] >= (int)$row['capacity']; ?>
  <div class="col-md-6 col-xl-4"><div class="card card-ml h-100"><div class="card-body">
    <div class="d-flex justify-content-between align-items-start mb-2"><span class="badge bg-primary-soft text-primary"><i class="bi bi-calendar2 me-1"></i><?= e(formatDate($row['session_date'])) ?></span><span class="badge <?= $full ? 'bg-danger-soft text-danger' : 'bg-success-soft text-success' ?>"><?= $full ? 'Full' : ((int)$row['capacity'] - (int)$row['booked']) . ' spots' ?></span></div>
    <h6 class="mb-1"><?= e($row['title']) ?></h6><div class="text-muted small mb-2"><?= e($row['doctor_name']) ?> · <?= e($row['specialization'] ?? 'Doctor') ?></div>
    <p class="small text-muted" style="min-height:36px"><?= e($row['purpose'] ?? 'Consultation session') ?></p>
    <ul class="info-list mb-3"><li><span>Time</span><strong><?= e(formatTime($row['start_time'])) ?> – <?= e(formatTime($row['end_time'])) ?></strong></li><li><span>Booked</span><strong><?= (int)$row['booked'] ?> / <?= (int)$row['capacity'] ?></strong></li></ul>
    <?php if ($full): ?><button class="btn btn-sm btn-outline-secondary w-100" disabled>Session full</button><?php else: ?>
      <form method="post"><?= csrfField() ?><input type="hidden" name="session_id" value="<?= (int)$row['id'] ?>"><button class="btn btn-primary btn-sm w-100"><i class="bi bi-calendar2-check me-1"></i>Join Session</button></form>
    <?php endif; ?>
  </div></div></div>
<?php endforeach; ?></div>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
