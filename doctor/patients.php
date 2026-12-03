<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('doctor');
$pageTitle = 'My Patients';
$did = currentDoctorId();
if (!$did) { go('logout.php'); }
$search = trim((string) getv('search', ''));
$where = ' WHERE a.doctor_id = ?'; $types = 'i'; $params = [$did];
if ($search !== '') { $where .= ' AND (pu.name LIKE ? OR p.medical_id LIKE ?)'; $types .= 'ss'; $params[] = "%$search%"; $params[] = "%$search%"; }
$sqlFrom = 'FROM patients p JOIN users pu ON pu.id = p.user_id JOIN appointments a ON a.patient_id = p.id' . $where;
$total = db_count('SELECT COUNT(DISTINCT p.id) ' . $sqlFrom, $types, $params);
$p = paginate($total, 12);
$rows = db_all('SELECT p.id, p.medical_id, p.date_of_birth, p.gender, p.blood_group, pu.name, pu.email, pu.phone,
                COUNT(a.id) AS visits, MAX(a.appointment_date) AS last_visit
                FROM patients p JOIN users pu ON pu.id = p.user_id JOIN appointments a ON a.patient_id = p.id'
                . $where . ' GROUP BY p.id ORDER BY last_visit DESC LIMIT ? OFFSET ?', $types . 'ii', [...$params, $p['perPage'], $p['offset']]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>My Patients</h1><p>Patients you have consulted or have appointments with.</p></div></div>
<div class="card card-ml"><div class="table-toolbar"><form class="d-flex gap-2" method="get"><input type="search" name="search" class="form-control" style="width:260px" placeholder="Search patient or medical ID" value="<?= e($search) ?>"><button class="btn btn-primary btn-sm"><i class="bi bi-search"></i></button></form><span class="text-muted small"><?= (int)$p['total'] ?> patient(s)</span></div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Patient</th><th>Medical ID</th><th>DOB</th><th>Blood</th><th>Visits</th><th>Last visit</th><th class="actions">Actions</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-people"></i><h6>No patients assigned</h6><p>Patients will appear here once they book with you.</p></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?><tr>
  <td><div class="person-cell"><?= avatar($row) ?><div><strong><?= e($row['name']) ?></strong><small><?= e($row['email']) ?></small></div></div></td>
  <td><?= e($row['medical_id'] ?? '—') ?></td><td><?= e(formatDate($row['date_of_birth'])) ?></td><td><?= e($row['blood_group'] ?? '—') ?></td>
  <td><?= (int)$row['visits'] ?></td><td><?= e(formatDate($row['last_visit'])) ?></td>
  <td class="actions"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('doctor/patient.php?id=' . $row['id'])) ?>"><i class="bi bi-eye"></i> Record</a></td>
</tr><?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($p) ?></div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
