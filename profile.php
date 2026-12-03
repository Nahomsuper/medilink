<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
$pageTitle = 'My Profile';
$user = currentUser();
if (!$user) { go('logout.php'); }
$uid = currentUserId();
$role = currentRole();

$profile = null;
if ($role === 'patient') { $profile = db_one('SELECT * FROM patients WHERE user_id = ?', 'i', [$uid]); }
elseif ($role === 'doctor') { $profile = db_one('SELECT * FROM doctors WHERE user_id = ?', 'i', [$uid]); }
elseif ($role === 'receptionist') { $profile = db_one('SELECT * FROM receptionists WHERE user_id = ?', 'i', [$uid]); }

$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    if ((string) post('op', '') === 'password') {
        $current = (string) post('current_password', '');
        $new = (string) post('new_password', '');
        $confirm = (string) post('confirm_password', '');
        if (!password_verify($current, (string)$user['password'])) { $errors['current_password'] = 'Current password is incorrect.'; }
        if (mb_strlen($new) < 8) { $errors['new_password'] = 'New password must be at least 8 characters.'; }
        if ($new !== $confirm) { $errors['confirm_password'] = 'Passwords do not match.'; }
        if (!$errors) {
            db_exec('UPDATE users SET password = ? WHERE id = ?', 'si', [password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]), $uid]);
            logActivity('profile.password', 'Changed account password.');
            setFlash('success', 'Password changed successfully.');
            go('profile.php');
        }
    } else {
        [$errors, $v] = validate(['name' => ['required', 'min:2'], 'email' => ['required', 'email'], 'phone' => ['max:30']], $_POST);
        $email = strtolower($v['email']);
        if (db_count('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', 'si', [$email, $uid])) { $errors['email'] = 'Email address is already in use.'; }
        if (!$errors) {
            db_begin();
            try {
                db_exec('UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?', 'sssi', [$v['name'], $email, $v['phone'], $uid]);
                if ($role === 'patient') {
                    db_exec('UPDATE patients SET date_of_birth = ?, gender = ?, address = ?, blood_group = ?, emergency_contact_name = ?, emergency_contact_phone = ? WHERE user_id = ?',
                        'ssssssi', [post('date_of_birth') ?: null, post('gender') ?: null, post('address') ?: null, post('blood_group') ?: null, post('emergency_contact_name') ?: null, post('emergency_contact_phone') ?: null, $uid]);
                } elseif ($role === 'doctor') {
                    db_exec('UPDATE doctors SET specialization = ?, qualification = ?, consultation_fee = ?, bio = ? WHERE user_id = ?',
                        'sssss', [post('specialization'), post('qualification'), post('consultation_fee') ?: 0, post('bio'), $uid]);
                } elseif ($role === 'receptionist') {
                    db_exec('UPDATE receptionists SET shift = ? WHERE user_id = ?', 'si', [post('shift') ?: null, $uid]);
                }
                db_commit();
                $_SESSION['user_name'] = $v['name'];
                logActivity('profile.update', 'Updated personal profile.');
                setFlash('success', 'Profile updated successfully.');
                go('profile.php');
            } catch (Throwable $e) {
                db_rollback();
                $errors['general'] = 'Could not update profile: ' . $e->getMessage();
            }
        }
    }
}
require_once __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><h1>My Profile</h1><p>Keep your personal and contact information up to date.</p></div></div>
<?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>
<div class="row g-3">
  <div class="col-lg-4"><div class="card card-ml"><div class="card-body text-center">
    <div class="avatar avatar-lg mx-auto mb-3" style="width:80px;height:80px;font-size:26px"><?= e(initials((string)$user['name'])) ?></div>
    <h5 class="mb-1"><?= e($user['name']) ?></h5><div class="text-muted small"><?= e(ucfirst($role)) ?></div>
    <ul class="info-list mt-3 text-start">
      <li><span>Email</span><strong style="font-size:11.5px"><?= e($user['email']) ?></strong></li>
      <li><span>Phone</span><strong><?= e($user['phone'] ?? '—') ?></strong></li>
      <li><span>Member since</span><strong><?= e(formatDate($user['created_at'])) ?></strong></li>
      <li><span>Last login</span><strong><?= e($user['last_login_at'] ? formatDateTime($user['last_login_at']) : '—') ?></strong></li>
      <?php if ($role === 'patient' && $profile): ?><li><span>Medical ID</span><strong><?= e($profile['medical_id'] ?? '—') ?></strong></li><?php endif; ?>
    </ul>
  </div></div></div>
  <div class="col-lg-8">
    <div class="card card-ml mb-3"><div class="card-header"><h6 class="card-title-sm">Personal Information</h6></div><div class="card-body"><form method="post" class="row g-3">
      <?= csrfField() ?>
      <div class="col-md-6"><label class="form-label">Full name *</label><input class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" name="name" value="<?= oldValue('name', $user) ?>" required><?= fieldError($errors, 'name') ?></div>
      <div class="col-md-6"><label class="form-label">Email *</label><input type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" name="email" value="<?= oldValue('email', $user) ?>" required><?= fieldError($errors, 'email') ?></div>
      <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="phone" value="<?= oldValue('phone', $user) ?>"></div>
      <?php if ($role === 'patient' && $profile): ?>
        <div class="col-md-6"><label class="form-label">Date of birth</label><input type="date" class="form-control" name="date_of_birth" value="<?= oldValue('date_of_birth', $profile) ?>"></div>
        <div class="col-md-4"><label class="form-label">Gender</label><select class="form-select" name="gender"><option value="">Select</option><option value="male" <?= $profile['gender'] === 'male' ? 'selected' : '' ?>>Male</option><option value="female" <?= $profile['gender'] === 'female' ? 'selected' : '' ?>>Female</option><option value="other" <?= $profile['gender'] === 'other' ? 'selected' : '' ?>>Other</option></select></div>
        <div class="col-md-4"><label class="form-label">Blood group</label><input class="form-control" name="blood_group" value="<?= oldValue('blood_group', $profile) ?>"></div>
        <div class="col-md-4"><label class="form-label">Emergency phone</label><input class="form-control" name="emergency_contact_phone" value="<?= oldValue('emergency_contact_phone', $profile) ?>"></div>
        <div class="col-12"><label class="form-label">Address</label><input class="form-control" name="address" value="<?= oldValue('address', $profile) ?>"></div>
        <div class="col-12"><label class="form-label">Emergency contact name</label><input class="form-control" name="emergency_contact_name" value="<?= oldValue('emergency_contact_name', $profile) ?>"></div>
      <?php elseif ($role === 'doctor' && $profile): ?>
        <div class="col-md-6"><label class="form-label">Specialization</label><input class="form-control" name="specialization" value="<?= oldValue('specialization', $profile) ?>"></div>
        <div class="col-md-6"><label class="form-label">Qualification</label><input class="form-control" name="qualification" value="<?= oldValue('qualification', $profile) ?>"></div>
        <div class="col-md-6"><label class="form-label">Consultation fee</label><input type="number" step="0.01" min="0" class="form-control" name="consultation_fee" value="<?= oldValue('consultation_fee', $profile) ?>"></div>
        <div class="col-12"><label class="form-label">Bio</label><textarea class="form-control" name="bio" rows="3"><?= oldValue('bio', $profile) ?></textarea></div>
      <?php elseif ($role === 'receptionist' && $profile): ?>
        <div class="col-md-6"><label class="form-label">Shift</label><input class="form-control" name="shift" value="<?= oldValue('shift', $profile) ?>"></div>
      <?php endif; ?>
      <div class="col-12"><button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save Profile</button></div>
    </form></div></div>
    <div class="card card-ml"><div class="card-header"><h6 class="card-title-sm">Change Password</h6><div class="section-subtitle">Use at least 8 characters</div></div><div class="card-body"><form method="post" class="row g-3">
      <?= csrfField() ?><input type="hidden" name="op" value="password">
      <div class="col-md-4"><label class="form-label">Current password</label><input type="password" class="form-control <?= isset($errors['current_password']) ? 'is-invalid' : '' ?>" name="current_password" required><?= fieldError($errors, 'current_password') ?></div>
      <div class="col-md-4"><label class="form-label">New password</label><input type="password" class="form-control <?= isset($errors['new_password']) ? 'is-invalid' : '' ?>" name="new_password" required><?= fieldError($errors, 'new_password') ?></div>
      <div class="col-md-4"><label class="form-label">Confirm password</label><input type="password" class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>" name="confirm_password" required><?= fieldError($errors, 'confirm_password') ?></div>
      <div class="col-12"><button class="btn btn-outline-primary btn-sm"><i class="bi bi-shield-lock me-1"></i>Update Password</button></div>
    </form></div></div>
  </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
