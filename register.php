<?php
require_once __DIR__ . '/includes/auth.php';
redirectIfLoggedIn();

$errors = [];
$form = ['name' => '', 'email' => '', 'phone' => '', 'password' => '', 'confirm_password' => '', 'gender' => '', 'date_of_birth' => '', 'address' => '', 'blood_group' => ''];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    [$errors, $values] = validate([
        'name'             => ['required', 'min:2', 'max:120'],
        'email'            => ['required', 'email', 'max:190'],
        'phone'            => ['max:30'],
        'password'         => ['required', 'min:8'],
        'confirm_password' => ['required'],
        'date_of_birth'    => [],
        'gender'           => [],
        'address'          => ['max:500'],
        'blood_group'      => ['max:10'],
    ], $_POST);
    $form = array_merge($form, array_intersect_key($values, $form));

    if (($values['password'] ?? '') !== ($values['confirm_password'] ?? '')) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }
    $email = strtolower($values['email'] ?? '');
    if ($email !== '' && db_count('SELECT COUNT(*) FROM users WHERE email = ?', 's', [$email]) > 0) {
        $errors['email'] = 'This email address is already registered.';
    }
    if (!in_array($values['gender'] ?? '', ['', 'male', 'female', 'other'], true)) {
        $errors['gender'] = 'Invalid gender selection.';
    }

    if (!$errors) {
        db_begin();
        try {
            $passwordHash = password_hash($values['password'], PASSWORD_BCRYPT, ['cost' => 12]);
            $userInsert = db_exec(
                'INSERT INTO users (name, email, password, role, phone, status) VALUES (?, ?, ?, "patient", ?, "active")',
                'ssss',
                [$values['name'], $email, $passwordHash, $values['phone']]
            );
            $userId = (int) $userInsert['insert_id'];
            $medicalId = 'ML-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
            db_exec(
                'INSERT INTO patients (user_id, medical_id, date_of_birth, gender, address, blood_group) VALUES (?, ?, ?, ?, ?, ?)',
                'isssss',
                [$userId, $medicalId, $values['date_of_birth'] ?: null, $values['gender'] ?: null, $values['address'] ?: null, $values['blood_group'] ?: null]
            );
            db_commit();
            notifyRole('admin', 'New patient registered', $values['name'] . ' created a patient account.', 'admin/patients/index.php');
            setFlash('success', 'Registration successful. You can now sign in with your email and password.');
            go('login.php');
        } catch (Throwable $e) {
            db_rollback();
            $errors['general'] = 'Registration failed. Please try again. (' . $e->getMessage() . ')';
        }
    }
}
$pageTitle = 'Create Account';
require_once __DIR__ . '/includes/public-header.php';
?>
  <div class="auth-panel">
    <div>
      <div class="d-flex align-items-center gap-2 mb-5">
        <span class="auth-mark"><i class="bi bi-heart-pulse-fill"></i></span>
        <span class="auth-brand-text">Medi<span>Link</span></span>
      </div>
      <h2>Your health, simplified.</h2>
      <p>Create a patient account to book appointments, track your visits and keep all your medical information in one secure place.</p>
      <div class="auth-feature"><i class="bi bi-person-check"></i><div><strong>One profile</strong><span>Your complete medical history stays with you.</span></div></div>
      <div class="auth-feature"><i class="bi bi-calendar2-plus"></i><div><strong>Easy booking</strong><span>Choose a doctor, date and time in seconds.</span></div></div>
    </div>
    <div style="font-size:11px;color:#475569;position:relative;z-index:1">© 2026 MediLink Medical Center</div>
  </div>
  <div class="auth-form-side">
    <h1>Create patient account</h1>
    <p class="lead">All fields marked with * are required.</p>
    <?php if (!empty($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>
    <form method="post" action="">
      <?= csrfField() ?>
      <div class="mb-3"><label class="form-label" for="name">Full name *</label><input type="text" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" id="name" name="name" value="<?= oldValue('name', null, $form['name']) ?>" required><?= fieldError($errors, 'name') ?></div>
      <div class="row g-3 mb-3">
        <div class="col-md-7"><label class="form-label" for="email">Email address *</label><input type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" id="email" name="email" value="<?= oldValue('email', null, $form['email']) ?>" required><?= fieldError($errors, 'email') ?></div>
        <div class="col-md-5"><label class="form-label" for="phone">Phone</label><input type="tel" class="form-control" id="phone" name="phone" value="<?= oldValue('phone', null, $form['phone']) ?>"></div>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-md-6"><label class="form-label" for="password">Password *</label><input type="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" id="password" name="password" required minlength="8"><?= fieldError($errors, 'password') ?></div>
        <div class="col-md-6"><label class="form-label" for="confirm_password">Confirm password *</label><input type="password" class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>" id="confirm_password" name="confirm_password" required><?= fieldError($errors, 'confirm_password') ?></div>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-md-5"><label class="form-label" for="date_of_birth">Date of birth</label><input type="date" class="form-control" id="date_of_birth" name="date_of_birth" value="<?= oldValue('date_of_birth', null, $form['date_of_birth']) ?>"></div>
        <div class="col-md-3"><label class="form-label" for="gender">Gender</label><select class="form-select" id="gender" name="gender"><option value="">Select</option><option value="male" <?= ($form['gender'] === 'male') ? 'selected' : '' ?>>Male</option><option value="female" <?= ($form['gender'] === 'female') ? 'selected' : '' ?>>Female</option><option value="other" <?= ($form['gender'] === 'other') ? 'selected' : '' ?>>Other</option></select><?= fieldError($errors, 'gender') ?></div>
        <div class="col-md-4"><label class="form-label" for="blood_group">Blood group</label><input type="text" class="form-control" id="blood_group" name="blood_group" placeholder="e.g. O+" value="<?= oldValue('blood_group', null, $form['blood_group']) ?>"></div>
      </div>
      <div class="mb-3"><label class="form-label" for="address">Address</label><textarea class="form-control" id="address" name="address" rows="2"><?= oldValue('address', null, $form['address']) ?></textarea></div>
      <div class="d-grid mb-3"><button type="submit" class="btn btn-primary"><i class="bi bi-person-plus me-2"></i>Create Account</button></div>
      <div class="text-center" style="font-size:12.5px">Already registered? <a href="<?= e(url('login.php')) ?>">Sign in instead</a></div>
    </form>
  </div>
<?php require_once __DIR__ . '/includes/public-footer.php'; ?>
