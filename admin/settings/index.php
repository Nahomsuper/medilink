<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('admin');
$pageTitle = 'System Settings';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    $map = ['hospital_name', 'hospital_address', 'hospital_phone', 'hospital_email', 'slot_duration_minutes', 'appointments_enabled', 'footer_text'];
    foreach ($map as $key) {
        saveSetting($key, trim((string) post($key, '')));
    }
    logActivity('settings.update', 'Updated system settings.');
    setFlash('success', 'System settings saved successfully.');
    go('admin/settings/index.php');
}

$keys = ['hospital_name', 'hospital_address', 'hospital_phone', 'hospital_email', 'slot_duration_minutes', 'appointments_enabled', 'footer_text'];
$settings = [];
foreach ($keys as $key) { $settings[$key] = setting($key, ''); }
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading"><div><h1>System Settings</h1><p>Configure hospital identity and appointment behaviour.</p></div></div>
<div class="row g-3">
  <div class="col-lg-7"><div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Hospital Information</h6></div><div class="card-body"><form method="post" action="" class="row g-3">
    <?= csrfField() ?>
    <div class="col-12"><label class="form-label">Hospital name</label><input class="form-control" name="hospital_name" value="<?= e($settings['hospital_name']) ?>" required></div>
    <div class="col-12"><label class="form-label">Address</label><input class="form-control" name="hospital_address" value="<?= e($settings['hospital_address']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="hospital_phone" value="<?= e($settings['hospital_phone']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" name="hospital_email" value="<?= e($settings['hospital_email']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Slot duration (minutes)</label><input type="number" min="5" max="240" class="form-control" name="slot_duration_minutes" value="<?= e($settings['slot_duration_minutes']) ?>"></div>
    <div class="col-md-6"><label class="form-label">New appointments</label><select class="form-select" name="appointments_enabled"><option value="1" <?= $settings['appointments_enabled'] === '1' ? 'selected' : '' ?>>Enabled</option><option value="0" <?= $settings['appointments_enabled'] === '0' ? 'selected' : '' ?>>Disabled</option></select></div>
    <div class="col-12"><label class="form-label">Footer text</label><input class="form-control" name="footer_text" value="<?= e($settings['footer_text']) ?>"></div>
    <div class="col-12"><button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Save Settings</button></div>
  </form></div></div></div>
  <div class="col-lg-5">
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">System Information</h6></div><div class="card-body"><ul class="info-list">
      <li><span>Application</span><strong>MediLink v1.0</strong></li>
      <li><span>PHP version</span><strong><?= e(PHP_VERSION) ?></strong></li>
      <li><span>Database</span><strong>medilink_db (MySQLi)</strong></li>
      <li><span>Session security</span><strong><span class="badge bg-success-soft text-success">Enabled</span></strong></li>
      <li><span>Password hashing</span><strong>bcrypt</strong></li>
    </ul></div></div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Getting Started</h6></div><div class="card-body" style="font-size:13px;line-height:1.8">
      <div><i class="bi bi-check2-circle text-success me-2"></i>Import <code>database/database.sql</code></div>
      <div><i class="bi bi-check2-circle text-success me-2"></i>Run <code>database/seed.php</code> once for demo data</div>
      <div><i class="bi bi-check2-circle text-success me-2"></i>Add doctors and availability slots</div>
      <div><i class="bi bi-check2-circle text-success me-2"></i>Patients can then book appointments online</div>
    </div></div>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
