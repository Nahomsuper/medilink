<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('receptionist');
$pageTitle = 'Clinic Sessions';
$date = (string) getv('date', '');
$where = $date !== '' ? ' WHERE s.session_date = ?' : '';
$rows = db_all('SELECT s.*, u.name AS doctor_name, dep.name AS department,
 (SELECT COUNT(*) FROM appointments a WHERE a.session_id=s.id AND a.status NOT IN ("cancelled","rejected")) AS booked
 FROM clinic_sessions s JOIN doctors d ON d.id=s.doctor_id JOIN users u ON u.id=d.user_id
 LEFT JOIN departments dep ON dep.id=d.department_id' . $where . ' ORDER BY s.session_date DESC, s.start_time', $date !== '' ? 's' : '', $date !== '' ? [$date] : []);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>Clinic Sessions</h1><p>Group consultation sessions created by doctors.</p></div><a class="btn btn-outline-primary btn-sm" href="<?= e(url('ai/chat.php')) ?>"><i class="bi bi-stars me-1"></i>Ask AI Assistant</a></div>
<div class="card card-ml"><div class="table-toolbar"><form class="d-flex gap-2" method="get"><input type="date" name="date" class="form-control" style="width:170px" value="<?= e($date) ?>"><button class="btn btn-primary btn-sm"><i class="bi bi-funnel"></i> Filter</button><?php if ($date): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('receptionist/sessions.php')) ?>">Reset</a><?php endif; ?></form><span class="text-muted small"><?= count($rows) ?> session(s)</span></div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Session</th><th>Doctor</th><th>Date & Time</th><th>Booked</th><th>Status</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-calendar2-week"></i><h6>No sessions found</h6></div></td></tr><?php else: ?>
<?php foreach ($rows as $r): ?><tr>
 <td class="cell-name"><?= e($r['title']) ?><div class="cell-sub"><?= e($r['purpose'] ?? '') ?></div></td>
 <td><?= e($r['doctor_name']) ?><div class="cell-sub"><?= e($r['department'] ?? '') ?></div></td>
 <td><?= e(formatDate($r['session_date'])) ?><div class="cell-sub"><?= e(formatTime($r['start_time'])) ?> – <?= e(formatTime($r['end_time'])) ?></div></td>
 <td><?= (int)$r['booked'] ?> / <?= (int)$r['capacity'] ?></td><td><span class="badge bg-<?= $r['status'] === 'scheduled' ? 'primary-soft text-primary' : 'secondary-soft text-secondary' ?>"><?= e(ucfirst($r['status'])) ?></span></td>
</tr><?php endforeach; endif; ?>
</tbody></table></div></div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
