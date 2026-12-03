<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('patient');
$pageTitle = 'My Medical Records';
$pid = currentPatientId();
if (!$pid) { go('logout.php'); }
$search = trim((string) getv('search', ''));
$where = ' WHERE mr.patient_id = ?'; $types = 'i'; $params = [$pid];
if ($search !== '') { $where .= ' AND (mr.notes LIKE ? OR mr.symptoms LIKE ? OR du.name LIKE ?)'; $types .= 'sss'; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }
$base = 'FROM medical_records mr JOIN doctors d ON d.id = mr.doctor_id JOIN users du ON du.id = d.user_id' . $where;
$total = db_count('SELECT COUNT(*) ' . $base, $types, $params);
$p = paginate($total, 10);
$rows = db_all('SELECT mr.*, du.name AS doctor_name ' . $base . ' ORDER BY mr.record_date DESC LIMIT ? OFFSET ?', $types . 'ii', [...$params, $p['perPage'], $p['offset']]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>My Medical Records</h1><p>Consultation notes recorded by your doctors. Only you and your care team can see these.</p></div></div>
<div class="card card-ml"><div class="table-toolbar"><form class="d-flex gap-2" method="get"><input type="search" name="search" class="form-control" style="width:260px" placeholder="Search notes or doctor" value="<?= e($search) ?>"><button class="btn btn-primary btn-sm"><i class="bi bi-search"></i></button></form><span class="text-muted small"><?= (int)$p['total'] ?> record(s)</span></div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Date</th><th>Doctor</th><th>Symptoms</th><th>Notes</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-file-text"></i><h6>No medical records yet</h6><p>Records will appear after your first consultation.</p></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?><tr>
  <td><strong><?= e(formatDate($row['record_date'])) ?></strong><div class="cell-sub">#<?= (int)$row['id'] ?></div></td>
  <td><?= e($row['doctor_name']) ?></td>
  <td><?= e(mb_strimwidth((string)($row['symptoms'] ?? '—'), 0, 50, '...')) ?></td>
  <td><?= e(mb_strimwidth((string)($row['notes'] ?? '—'), 0, 50, '...')) ?></td>
  <td class="actions"><button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#rec<?= (int)$row['id'] ?>"><i class="bi bi-eye"></i></button></td>
</tr>
<tr class="collapse" id="rec<?= (int)$row['id'] ?>"><td colspan="5" class="bg-light"><div class="p-3 row g-3"><div class="col-md-6"><div class="form-label">Symptoms</div><div class="small"><?= nl2br(e($row['symptoms'] ?: '—')) ?></div></div><div class="col-md-6"><div class="form-label">Examination</div><div class="small"><?= nl2br(e($row['examination'] ?: '—')) ?></div></div><div class="col-12"><div class="form-label">Clinical notes</div><div class="small"><?= nl2br(e($row['notes'] ?: '—')) ?></div></div></div></td></tr>
<?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($p) ?></div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
