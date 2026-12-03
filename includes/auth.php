<?php
/**
 * MediLink authentication, session security and role-based access control.
 * Include this file at the top of every application page.
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', '7200');
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    session_name('medilink_session');
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

/** True when a valid session exists. */
function isLoggedIn(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['user_role']);
}

function currentRole(): string
{
    return (string)($_SESSION['user_role'] ?? '');
}

function currentUserId(): int
{
    return (int)($_SESSION['user_id'] ?? 0);
}

/** Fresh user row from the database (never trust role/name from the session alone). */
function currentUser(): ?array
{
    static $cache = null;
    if ($cache === null) {
        $cache = currentUserId() ? db_one('SELECT * FROM users WHERE id = ?', 'i', [currentUserId()]) : null;
    }
    if ($cache && $cache['status'] !== 'active') {
        return null;
    }
    return $cache;
}

function hasRole(string ...$roles): bool
{
    return isLoggedIn() && in_array(currentRole(), $roles, true);
}

function roleHome(string $role = ''): string
{
    $role = $role ?: currentRole();
    return [
        'admin'        => 'admin/dashboard.php',
        'doctor'       => 'doctor/dashboard.php',
        'receptionist' => 'receptionist/dashboard.php',
        'patient'      => 'patient/dashboard.php',
    ][$role] ?? 'login.php';
}

/** Require any authenticated user. */
function requireLogin(): void
{
    if (!isLoggedIn() || !currentUser()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        setFlash('warning', 'Please sign in to continue.');
        go('login.php');
    }
    if (!empty($_SESSION['redirect_after_login'])) {
        unset($_SESSION['redirect_after_login']);
    }
}

/** Require one of the given roles. */
function requireRole(string ...$roles): void
{
    requireLogin();
    if (!hasRole(...$roles)) {
        setFlash('error', 'You do not have permission to access that page.');
        go(roleHome());
    }
}

/** Send already-authenticated users to their dashboard. */
function redirectIfLoggedIn(): void
{
    if (isLoggedIn() && currentUser()) {
        go(roleHome());
    }
}

/** Authenticate a user with brute-force protection. */
function attemptLogin(string $email, string $password): array
{
    $now = time();
    $lockedUntil = (int)($_SESSION['login_locked_until'] ?? 0);
    if ($lockedUntil > $now) {
        $remaining = (int)ceil(($lockedUntil - $now) / 60);
        return [false, "Too many failed attempts. Try again in $remaining minute(s)."];
    }
    if ($lockedUntil && $lockedUntil <= $now) {
        unset($_SESSION['login_locked_until'], $_SESSION['login_attempts']);
    }

    $user = db_one('SELECT * FROM users WHERE email = ? LIMIT 1', 's', [strtolower(trim($email))]);
    if (!$user || !password_verify($password, (string)$user['password'])) {
        $_SESSION['login_attempts'] = (int)($_SESSION['login_attempts'] ?? 0) + 1;
        if ((int)$_SESSION['login_attempts'] >= 5) {
            $_SESSION['login_locked_until'] = $now + 900;
            $_SESSION['login_attempts'] = 0;
            return [false, 'Too many failed attempts. Access locked for 15 minutes.'];
        }
        $left = 5 - (int)$_SESSION['login_attempts'];
        return [false, "Invalid email or password. $left attempt(s) remaining."];
    }
    if ($user['status'] !== 'active') {
        return [false, 'This account has been deactivated. Please contact the administrator.'];
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_role'] = (string)$user['role'];
    $_SESSION['user_name'] = (string)$user['name'];
    $_SESSION['login_attempts'] = 0;
    unset($_SESSION['login_locked_until']);

    db_exec('UPDATE users SET last_login_at = NOW() WHERE id = ?', 'i', [(int)$user['id']]);
    logActivity('login', 'Signed in successfully.');
    return [true, roleHome((string)$user['role'])];
}

/** Patient profile id for the logged-in patient (null for other roles). */
function currentPatientId(): ?int
{
    static $id = null;
    if ($id === null && currentRole() === 'patient') {
        $row = db_one('SELECT id FROM patients WHERE user_id = ?', 'i', [currentUserId()]);
        $id = $row ? (int)$row['id'] : 0;
    }
    return $id ?: null;
}

/** Doctor profile id for the logged-in doctor (null for other roles). */
function currentDoctorId(): ?int
{
    static $id = null;
    if ($id === null && currentRole() === 'doctor') {
        $row = db_one('SELECT id FROM doctors WHERE user_id = ?', 'i', [currentUserId()]);
        $id = $row ? (int)$row['id'] : 0;
    }
    return $id ?: null;
}
