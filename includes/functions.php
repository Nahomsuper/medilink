<?php
/**
 * MediLink shared helper functions.
 * Loaded after config/database.php by includes/auth.php.
 */

declare(strict_types=1);

/** HTML-escape any output. */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Shortcut for a escaped request value. */
function post(string $key, $default = '')
{
    return $_POST[$key] ?? $default;
}

function getv(string $key, $default = '')
{
    return $_GET[$key] ?? $default;
}

function trimv(string $key): string
{
    return trim((string) post($key, ''));
}

/** Flash messages stored in the session. */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function clearFlash(): void
{
    unset($_SESSION['flash']);
}

function hasFlash(): bool
{
    return !empty($_SESSION['flash']);
}

function flashHtml(): string
{
    if (!hasFlash()) {
        return '';
    }
    $flash = $_SESSION['flash'];
    clearFlash();
    $icons = [
        'success' => 'check-circle-fill',
        'error'   => 'exclamation-triangle-fill',
        'warning' => 'exclamation-circle-fill',
        'info'    => 'info-circle-fill',
    ];
    $type = in_array($flash['type'], ['success', 'error', 'warning', 'info'], true) ? $flash['type'] : 'info';
    $icon = $icons[$type];
    return '<div class="alert alert-' . $type . ' alert-dismissible fade show app-alert" role="alert">'
        . '<i class="bi bi-' . $icon . ' me-2"></i>' . e($flash['message'])
        . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
}

/** CSRF protection. */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function csrfValid(): bool
{
    $token = (string) post('csrf_token', '');
    return $token !== '' && hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token);
}

function requirePost(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        exit('Method not allowed.');
    }
}

function requireCsrf(): void
{
    if (!csrfValid()) {
        http_response_code(419);
        exit('Invalid or expired security token. Please reload the page and try again.');
    }
}

/** Write an audit log entry. */
function logActivity(string $action, string $description = ''): void
{
    try {
        db_exec(
            'INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)',
            'isss',
            [
                $_SESSION['user_id'] ?? null,
                $action,
                $description,
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]
        );
    } catch (Throwable $e) {
        error_log('MediLink activity log failed: ' . $e->getMessage());
    }
}

/** Create an in-app notification. */
function notify(int $userId, string $title, string $message, ?string $link = null): void
{
    try {
        db_exec(
            'INSERT INTO notifications (user_id, title, message, link) VALUES (?, ?, ?, ?)',
            'isss',
            [$userId, $title, $message, $link]
        );
    } catch (Throwable $e) {
        error_log('MediLink notification failed: ' . $e->getMessage());
    }
}

/** Notify all users holding a given role. */
function notifyRole(string $role, string $title, string $message, ?string $link = null): void
{
    $users = db_all('SELECT id FROM users WHERE role = ? AND status = "active"', 's', [$role]);
    foreach ($users as $user) {
        notify((int)$user['id'], $title, $message, $link);
    }
}

/** Read a system setting with a fallback value. */
function setting(string $key, string $default = ''): string
{
    static $cache = [];
    if (!array_key_exists($key, $cache)) {
        try {
            $row = db_one('SELECT setting_value FROM system_settings WHERE setting_key = ?', 's', [$key]);
            $cache[$key] = $row ? (string)$row['setting_value'] : $default;
        } catch (Throwable $e) {
            $cache[$key] = $default;
        }
    }
    return $cache[$key];
}

function saveSetting(string $key, string $value): void
{
    db_exec(
        'INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
        'ss',
        [$key, $value]
    );
}

/** Status badge helper. */
function statusBadge(string $status): string
{
    $map = [
        'pending'   => ['warning', 'Hourglass', 'Pending'],
        'confirmed' => ['primary', 'Check', 'Confirmed'],
        'completed' => ['success', 'Check2', 'Completed'],
        'cancelled' => ['secondary', 'X', 'Cancelled'],
        'rejected'  => ['danger', 'XOctagon', 'Rejected'],
        'active'    => ['success', 'Check2', 'Active'],
        'inactive'  => ['secondary', 'Pause', 'Inactive'],
    ];
    $status = strtolower($status);
    [$color, $icon, $label] = $map[$status] ?? ['secondary', 'Circle', ucfirst($status)];
    return '<span class="badge bg-' . $color . '-soft text-' . $color . ' status-badge"><i class="bi bi-' . $icon . ' me-1"></i>' . e($label) . '</span>';
}

function appointmentStatuses(): array
{
    return ['pending', 'confirmed', 'completed', 'cancelled', 'rejected'];
}

/** Formatting helpers. */
function formatDate($date, string $format = 'M d, Y'): string
{
    if (empty($date) || $date === '0000-00-00') {
        return '—';
    }
    $ts = strtotime((string)$date);
    return $ts ? date($format, $ts) : '—';
}

function formatTime($time, string $format = 'h:i A'): string
{
    if (empty($time) || $time === '00:00:00') {
        return '—';
    }
    $ts = strtotime((string)$time);
    return $ts ? date($format, $ts) : '—';
}

function formatDateTime($dateTime): string
{
    return formatDate($dateTime, 'M d, Y h:i A');
}

function money($amount): string
{
    return '$' . number_format((float)$amount, 2);
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $out .= strtoupper(mb_substr($part, 0, 1));
    }
    return $out !== '' ? $out : '?';
}

function avatar(array $user, string $size = 'sm'): string
{
    return '<span class="avatar avatar-' . $size . '">' . e(initials((string)($user['name'] ?? ''))) . '</span>';
}

/** Pagination calculation and renderer. */
function paginate(int $total, int $perPage = 10, ?int $page = null): array
{
    $perPage = max(1, $perPage);
    $pages = max(1, (int)ceil($total / $perPage));
    $page = $page ?? max(1, min($pages, (int) getv('page', 1)));
    $page = max(1, min($pages, $page));
    return [
        'total'   => $total,
        'perPage' => $perPage,
        'page'    => $page,
        'pages'   => $pages,
        'offset'  => ($page - 1) * $perPage,
        'from'    => $total ? ($page - 1) * $perPage + 1 : 0,
        'to'      => min($page * $perPage, $total),
    ];
}

function paginationHtml(array $p, string $path = ''): string
{
    if ($p['pages'] <= 1) {
        return '';
    }
    $query = $_GET;
    unset($query['page']);
    $build = function (int $page) use ($query, $path): string {
        $query['page'] = $page;
        return url($path) . '?' . http_build_query($query);
    };
    $html = '<nav class="pagination-wrap" aria-label="Pagination"><span class="pagination-info">Showing '
        . (int)$p['from'] . '–' . (int)$p['to'] . ' of ' . (int)$p['total'] . '</span><ul class="pagination mb-0">';
    $html .= '<li class="page-item ' . ($p['page'] <= 1 ? 'disabled' : '') . '"><a class="page-link" href="' . e($build(max(1, $p['page'] - 1))) . '">&laquo;</a></li>';
    $start = max(1, $p['page'] - 2);
    $end = min($p['pages'], $p['page'] + 2);
    for ($i = $start; $i <= $end; $i++) {
        $html .= '<li class="page-item ' . ($i === $p['page'] ? 'active' : '') . '"><a class="page-link" href="' . e($build($i)) . '">' . $i . '</a></li>';
    }
    $html .= '<li class="page-item ' . ($p['page'] >= $p['pages'] ? 'disabled' : '') . '"><a class="page-link" href="' . e($build(min($p['pages'], $p['page'] + 1))) . '">&raquo;</a></li>';
    return $html . '</ul></nav>';
}

/** Confirmation button used for destructive actions. */
function deleteForm(string $action, int $id, string $label = 'Delete', string $question = 'Are you sure? This action cannot be undone.', string $op = 'delete'): string
{
    return '<form method="post" action="' . e($action) . '" class="confirm-form d-inline" data-confirm="' . e($question) . '">'
        . csrfField() . '<input type="hidden" name="op" value="' . e($op) . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<button type="submit" class="btn btn-sm btn-outline-danger" title="' . e($label) . '"><i class="bi bi-trash3"></i></button></form>';
}

/** Options for select boxes. */
function departmentOptions(?int $selected = null, bool $includeEmpty = true): string
{
    $rows = db_all('SELECT id, name FROM departments ORDER BY name ASC');
    $html = $includeEmpty ? '<option value="">All departments</option>' : '';
    foreach ($rows as $row) {
        $sel = (int)$row['id'] === $selected ? ' selected' : '';
        $html .= '<option value="' . (int)$row['id'] . '"' . $sel . '>' . e($row['name']) . '</option>';
    }
    return $html;
}

function doctorOptions(?int $selected = null, bool $includeEmpty = true, ?int $departmentId = null): string
{
    $sql = 'SELECT d.id, u.name, dep.name AS department FROM doctors d
            JOIN users u ON u.id = d.user_id
            LEFT JOIN departments dep ON dep.id = d.department_id
            WHERE u.status = "active"';
    $params = [];
    $types = '';
    if ($departmentId) {
        $sql .= ' AND d.department_id = ?';
        $types = 'i';
        $params = [$departmentId];
    }
    $sql .= ' ORDER BY u.name ASC';
    $rows = db_all($sql, $types, $params);
    $html = $includeEmpty ? '<option value="">Select doctor</option>' : '';
    foreach ($rows as $row) {
        $sel = (int)$row['id'] === $selected ? ' selected' : '';
        $label = e($row['name']) . ($row['department'] ? ' — ' . e($row['department']) : '');
        $html .= '<option value="' . (int)$row['id'] . '"' . $sel . '>' . $label . '</option>';
    }
    return $html;
}

function patientOptions(?int $selected = null, bool $includeEmpty = true): string
{
    $rows = db_all('SELECT p.id, u.name, p.medical_id FROM patients p JOIN users u ON u.id = p.user_id WHERE u.status = "active" ORDER BY u.name ASC');
    $html = $includeEmpty ? '<option value="">Select patient</option>' : '';
    foreach ($rows as $row) {
        $sel = (int)$row['id'] === $selected ? ' selected' : '';
        $html .= '<option value="' . (int)$row['id'] . '"' . $sel . '>' . e($row['name']) . ($row['medical_id'] ? ' (' . e($row['medical_id']) . ')' : '') . '</option>';
    }
    return $html;
}

/** Basic server-side validation: returns [errors, values]. */
function validate(array $rules, array $data): array
{
    $errors = [];
    $values = [];
    foreach ($rules as $field => $ruleList) {
        $value = trim((string)($data[$field] ?? ''));
        $values[$field] = $value;
        foreach ($ruleList as $rule) {
            if ($rule === 'required' && $value === '') {
                $errors[$field] = 'This field is required.';
                break;
            }
            if ($rule === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$field] = 'Enter a valid email address.';
                break;
            }
            if (strpos($rule, 'min:') === 0 && $value !== '') {
                $min = (int) substr($rule, 4);
                if (mb_strlen($value) < $min) {
                    $errors[$field] = "Must be at least $min characters.";
                    break;
                }
            }
            if (strpos($rule, 'max:') === 0 && $value !== '') {
                $max = (int) substr($rule, 4);
                if (mb_strlen($value) > $max) {
                    $errors[$field] = "Must not exceed $max characters.";
                    break;
                }
            }
            if ($rule === 'numeric' && $value !== '' && !is_numeric($value)) {
                $errors[$field] = 'Must be a number.';
                break;
            }
        }
    }
    return [$errors, $values];
}

function fieldError(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<div class="invalid-feedback d-block">' . e($errors[$field]) . '</div>' : '';
}

function oldValue(string $field, $row = null, $default = ''): string
{
    if (isset($_POST[$field])) {
        return e((string)$_POST[$field]);
    }
    if ($row && isset($row[$field])) {
        return e((string)$row[$field]);
    }
    return e($default);
}

/** Determine whether a doctor is available at a given date/time (used by booking). */
function slotAvailable(int $doctorId, string $date, string $time, ?int $ignoreAppointmentId = null): bool
{
    $dow = (int) date('w', strtotime($date));
    $slots = db_all(
        'SELECT start_time, end_time FROM doctor_schedules WHERE doctor_id = ? AND day_of_week = ? AND is_active = 1',
        'ii',
        [$doctorId, $dow]
    );
    if (!$slots) {
        return false;
    }
    $minutes = function (string $t): int {
        $parts = explode(':', $t);
        return ((int)$parts[0] * 60) + (int)$parts[1];
    };
    $wanted = $minutes(substr($time, 0, 5));
    $withinSchedule = false;
    foreach ($slots as $slot) {
        if ($wanted >= $minutes($slot['start_time']) && $wanted < $minutes($slot['end_time'])) {
            $withinSchedule = true;
            break;
        }
    }
    if (!$withinSchedule) {
        return false;
    }
    $sql = 'SELECT COUNT(*) AS c FROM appointments
            WHERE doctor_id = ? AND appointment_date = ? AND appointment_time = ?
              AND status NOT IN ("cancelled", "rejected")';
    $types = 'iss';
    $params = [$doctorId, $date, substr($time, 0, 5)];
    if ($ignoreAppointmentId) {
        $sql .= ' AND id <> ?';
        $types .= 'i';
        $params[] = $ignoreAppointmentId;
    }
    return db_count($sql, $types, $params) === 0;
}

/** Build an array of time slots between two times at a fixed interval. */
function timeSlots(string $start, string $end, int $minutes = 30): array
{
    $cur = strtotime($start);
    $last = strtotime($end);
    $slots = [];
    while ($cur !== false && $last !== false && $cur < $last) {
        $slots[] = date('H:i:s', $cur);
        $cur = strtotime("+$minutes minutes", $cur);
    }
    return $slots;
}
