<?php
/**
 * MediLink database configuration and MySQLi helper layer.
 * All queries go through prepared statements.
 */

declare(strict_types=1);

define('DB_HOST', 'localhost');
define('DB_NAME', 'medilink_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_PORT', 3306);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
} catch (Throwable $e) {
    http_response_code(500);
    echo '<!doctype html><html><head><title>MediLink - Database Error</title></head><body style="font-family:Arial;padding:40px;color:#334155">'
        . '<h2 style="color:#DC2626">Database connection failed</h2>'
        . '<p>MediLink could not connect to <strong>' . htmlspecialchars(DB_NAME) . '</strong>.</p>'
        . '<ul><li>Start Apache and MySQL in XAMPP.</li><li>Import <code>database/database.sql</code> via phpMyAdmin.</li>'
        . '<li>Verify credentials in <code>config/database.php</code>.</li></ul>'
        . '<p style="color:#94A3B8;font-size:12px">' . htmlspecialchars($e->getMessage()) . '</p></body></html>';
    exit;
}
if ($mysqli->connect_errno) {
    throw new RuntimeException('Database connection failed: ' . $mysqli->connect_error);
}

$mysqli->set_charset('utf8mb4');

/**
 * Auto-detect the public base path so the app works in htdocs root or a subfolder.
 */
(function () {
    $root = realpath(dirname(__DIR__));
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $base = '';
    $rootNormalized = $root !== false ? str_replace('\\', '/', $root) : '';
    $docNormalized = $docRoot !== false ? str_replace('\\', '/', $docRoot) : '';
    if ($docNormalized !== '' && $rootNormalized !== '' && strpos($rootNormalized . '/', $docNormalized . '/') === 0) {
        $base = substr($rootNormalized, strlen($docNormalized));
    } else {
        $parts = array_values(array_filter(explode('/', str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'))), 'strlen'));
        $moduleDirs = ['admin', 'doctor', 'receptionist', 'patient', 'departments', 'doctors', 'patients', 'appointments', 'reports', 'settings', 'notifications', 'includes', 'config', 'database', 'assets'];
        while ($parts && in_array(end($parts), $moduleDirs, true)) {
            array_pop($parts);
        }
        $base = '/' . implode('/', $parts);
    }
    define('BASE_URL', rtrim($base, '/'));
})();

/** Build an application URL. */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

/** Redirect to an application URL and stop execution. */
function go(string $path = ''): void
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Run a prepared SELECT and return all rows.
 *
 * @param string $sql
 * @param string $types e.g. 'isi'
 * @param array  $params
 * @return array<int, array<string, mixed>>
 */
function db_all(string $sql, string $types = '', array $params = []): array
{
    global $mysqli;
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Database prepare error: ' . $mysqli->error);
    }
    if ($types !== '' && $params) {
        $refs = [];
        foreach ($params as $i => $_) {
            $refs[$i] = &$params[$i];
        }
        $stmt->bind_param($types, ...$refs);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

/**
 * Run a prepared SELECT and return the first row or null.
 *
 * @return array<string, mixed>|null
 */
function db_one(string $sql, string $types = '', array $params = []): ?array
{
    $rows = db_all($sql, $types, $params);
    return $rows[0] ?? null;
}

/**
 * Run a prepared INSERT / UPDATE / DELETE.
 *
 * @return array{affected:int, insert_id:int}
 */
function db_exec(string $sql, string $types = '', array $params = []): array
{
    global $mysqli;
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Database prepare error: ' . $mysqli->error);
    }
    if ($types !== '' && $params) {
        $refs = [];
        foreach ($params as $i => $_) {
            $refs[$i] = &$params[$i];
        }
        $stmt->bind_param($types, ...$refs);
    }
    $stmt->execute();
    $info = [
        'affected'  => $stmt->affected_rows,
        'insert_id' => $stmt->insert_id,
    ];
    $stmt->close();
    return $info;
}

/** Scalar helper: SELECT COUNT(*) style queries. */
function db_count(string $sql, string $types = '', array $params = []): int
{
    $row = db_one($sql, $types, $params);
    return $row ? (int) reset($row) : 0;
}

function db_begin(): void
{
    global $mysqli;
    $mysqli->begin_transaction();
}

function db_commit(): void
{
    global $mysqli;
    $mysqli->commit();
}

function db_rollback(): void
{
    global $mysqli;
    $mysqli->rollback();
}

/** Generate a unique document number, e.g. APT-20261126-8F3A21. */
function make_number(string $prefix): string
{
    return $prefix . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}
