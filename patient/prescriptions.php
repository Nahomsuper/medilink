<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('patient');
$pageTitle = 'My Prescriptions';
$pid = currentPatientId();
if (!$pid) { go('logout.php'); }
$rows = db_all('SELECT pr.*, du.name AS doctor_name FROM prescriptions pr JOIN doctors d ON d.id = pr.doctor_id JOIN users du ON du.id = d.user_id WHERE pr.patient_id = ? ORDER BY pr.prescription_date DESC', 'i', [$pid]);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>My Prescriptions</h1><p>Medicines prescribed during your consultations.</p></div></div>
<?php if (!$rows): ?><div class="card card-ml"><div class="empty-state"><i class="bi bi-capsule"></i><h6>No prescriptions yet</h6><p>Prescriptions issued by your doctor will appear here.</p></div></div><?php else: ?>
<div class="row g-3"><?php foreach ($rows as $pr): ?>
  <?php $items = db_all('SELECT * FROM prescription_items WHERE prescription_id = ? ORDER BY id', 'i', [(int)$pr['id']]); ?>
  <div class="col-lg-6"><div class="card card-ml h-100"><div class="card-header d-flex justify-content-between"><div><h6 class="card-title-sm"><?= e($pr['prescription_no']) ?></h6><div class="section-subtitle">Prescribed by <?= e($pr['doctor_name']) ?></div></div><span class="badge bg-primary-soft text-primary"><?= e(formatDate($pr['prescription_date'])) ?></span></div>
    <div class="card-body"><div class="table-responsive"><table class="table table-sm table-ml"><thead><tr><th>Medicine</th><th>Dosage</th><th>Frequency</th><th>Duration</th></tr></thead><tbody>
      <?php foreach ($items as $it): ?><tr><td class="cell-name"><?= e($it['medicine']) ?><?php if ($it['instructions']): ?><div class="cell-sub"><?= e($it['instructions']) ?></div><?php endif; ?></td><td><?= e($it['dosage'] ?: '—') ?></td><td><?= e($it['frequency'] ?: '—') ?></td><td><?= e($it['duration'] ?: '—') ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php if ($pr['notes']): ?><div class="bg-light rounded p-2 small mt-2"><strong>Notes:</strong> <?= nl2br(e($pr['notes'])) ?></div><?php endif; ?></div>
  </div></div>
<?php endforeach; ?></div>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
