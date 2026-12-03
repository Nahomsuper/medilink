<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('patient');
$pageTitle = 'Find a Doctor';
$search = trim((string) getv('search', ''));
$dep = (int) getv('department', 0);
$where = ' WHERE u.status = "active"'; $types = ''; $params = [];
if ($search !== '') { $where .= ' AND (u.name LIKE ? OR d.specialization LIKE ?)'; $types .= 'ss'; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($dep) { $where .= ' AND d.department_id = ?'; $types .= 'i'; $params[] = $dep; }
$rows = db_all('SELECT d.id, d.specialization, d.qualification, d.experience_years, d.consultation_fee, d.bio, u.name, dep.name AS department FROM doctors d JOIN users u ON u.id = d.user_id LEFT JOIN departments dep ON dep.id = d.department_id' . $where . ' ORDER BY u.name', $types, $params);
$departments = db_all('SELECT id, name FROM departments ORDER BY name');
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>Find a Doctor</h1><p>Browse our specialists and book an appointment that suits you.</p></div></div>
<div class="card card-ml mb-3"><div class="card-body py-3"><form method="get" class="row g-2 align-items-end">
  <div class="col-md-5"><label class="form-label mb-1">Search</label><input type="search" name="search" class="form-control" placeholder="Doctor name or specialization" value="<?= e($search) ?>"></div>
  <div class="col-md-4"><label class="form-label mb-1">Department</label><select name="department" class="form-select" onchange="this.form.submit()"><option value="">All departments</option><?= departmentOptions($dep ?: null, false) ?></select></div>
  <div class="col-md-3"><button class="btn btn-primary w-100"><i class="bi bi-search me-1"></i>Search</button></div>
</form></div></div>
<div class="row g-3">
<?php if (!$rows): ?><div class="col-12"><div class="card card-ml"><div class="empty-state"><i class="bi bi-person-badge"></i><h6>No doctors found</h6><p>Try a different search or department.</p></div></div></div><?php endif; ?>
<?php foreach ($rows as $row): ?>
  <div class="col-md-6 col-xl-4"><div class="card card-ml doctor-card h-100"><div class="card-body">
    <div class="d-flex align-items-start gap-3 mb-3"><div class="doctor-avatar"><?= e(initials((string)$row['name'])) ?></div><div><h6 class="mb-1"><?= e($row['name']) ?></h6><div class="text-primary small fw-semibold"><?= e($row['specialization'] ?? 'General Physician') ?></div><div class="text-muted extra-small"><?= e($row['department'] ?? '—') ?></div></div></div>
    <div class="mb-3 small text-muted" style="min-height:36px"><?= e(mb_strimwidth((string)($row['bio'] ?? ''), 0, 110, '...')) ?></div>
    <ul class="info-list mb-3"><li><span>Experience</span><strong><?= (int)$row['experience_years'] ?> years</strong></li><li><span>Qualification</span><strong><?= e($row['qualification'] ?? '—') ?></strong></li><li><span>Consultation fee</span><strong><?= e(money($row['consultation_fee'])) ?></strong></li></ul>
    <a class="btn btn-primary btn-sm w-100" href="<?= e(url('patient/book-appointment.php?doctor=' . $row['id'])) ?>"><i class="bi bi-calendar2-plus me-1"></i>Book Appointment</a>
  </div></div></div>
<?php endforeach; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
