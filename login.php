<?php
require_once __DIR__ . '/includes/auth.php';
redirectIfLoggedIn();

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    [$ok, $result] = attemptLogin((string) post('email', ''), (string) post('password', ''));
    if ($ok) {
        setFlash('success', 'Welcome back, ' . ($_SESSION['user_name'] ?? '') . '!');
        go($result);
    }
    $error = $result;
}
$pageTitle = 'Sign In';
$bodyClass = 'auth-login';
require_once __DIR__ . '/includes/public-header.php';
?>
  <div class="auth-panel">
    <div>
      <div class="d-flex align-items-center gap-2 mb-5">
        <img class="auth-logo" src="<?= e(url('assets/images/medilink-logo.png')) ?>" alt="MediLink" height="40">
      </div>
      <h2>Care, connected.</h2>
      <p>One secure platform for patients, doctors, receptionists and administrators to work together — from first appointment to final prescription.</p>
      <div class="auth-feature"><i class="bi bi-calendar2-check"></i><div><strong>Smart appointments</strong><span>Book, confirm and manage visits without double bookings.</span></div></div>
      <div class="auth-feature"><i class="bi bi-file-earmark-text"></i><div><strong>Complete medical history</strong><span>Diagnoses, records and prescriptions in one place.</span></div></div>
      <div class="auth-feature"><i class="bi bi-shield-lock"></i><div><strong>Role-based security</strong><span>Every user sees exactly what they are allowed to see.</span></div></div>
      <svg class="auth-art" viewBox="0 0 320 160" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" role="img">
        <rect x="8" y="24" width="304" height="112" rx="14" stroke="currentColor" stroke-width="1.5" opacity=".35"/>
        <rect x="24" y="40" width="72" height="80" rx="10" fill="currentColor" opacity=".12"/>
        <path d="M56 60v16M48 68h16" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
        <rect x="56" y="92" width="24" height="4" rx="2" fill="currentColor" opacity=".5"/>
        <rect x="112" y="44" width="90" height="8" rx="4" fill="currentColor" opacity=".45"/>
        <rect x="112" y="60" width="60" height="6" rx="3" fill="currentColor" opacity=".25"/>
        <path d="M112 92h96" stroke="currentColor" stroke-width="1.5" opacity=".25"/>
        <path d="M112 92h20l8-18 10 30 9-22 7 10h40" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
        <circle cx="270" cy="72" r="22" stroke="currentColor" stroke-width="1.5" opacity=".35"/>
        <path d="M270 60v12M264 66h12" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/>
        <rect x="112" y="108" width="120" height="14" rx="7" stroke="currentColor" stroke-width="1.5" opacity=".3"/>
      </svg>
    </div>
    <div style="font-size:11px;color:#94A3B8;position:relative;z-index:1">© 2026 MediLink Medical Center</div>
  </div>
  <div class="auth-form-side">
    <a class="btn btn-outline-secondary btn-sm mb-3" href="<?= e(url('index.html')) ?>"><i class="bi bi-arrow-left me-1"></i>Back</a>
    <h1>Welcome back</h1>
    <p class="lead">Sign in to access your MediLink account.</p>
    <?php if (db_count('SELECT COUNT(*) FROM users') === 0): ?>
      <div class="alert alert-warning"><i class="bi bi-exclamation-triangle-fill me-2"></i>No accounts found. Import <code>database/database.sql</code>, then <a href="<?= e(url('database/seed.php')) ?>">run the seeder</a> to create the demo users.</div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
      <div class="alert alert-danger alert-dismissible fade show" role="alert"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($error ?: 'Unable to sign in.') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?= flashHtml() ?>
    <form method="post" action="" autocomplete="on">
      <?= csrfField() ?>
      <div class="mb-3">
        <label class="form-label" for="email">Email address</label>
        <input type="email" class="form-control" id="email" name="email" placeholder="you@example.com" value="<?= e(post('email', '')) ?>" required autofocus>
      </div>
      <div class="mb-3">
        <div class="d-flex justify-content-between"><label class="form-label" for="password">Password</label></div>
        <input type="password" class="form-control" id="password" name="password" placeholder="Enter your password" required>
      </div>
      <div class="d-grid mb-3"><button type="submit" class="btn btn-primary"><i class="bi bi-box-arrow-in-right me-2"></i>Sign In</button></div>
      <div class="text-center" style="font-size:12.5px">New patient? <a href="<?= e(url('register.php')) ?>">Create an account</a></div>
    </form>
  </div>
<?php require_once __DIR__ . '/includes/public-footer.php'; ?>
