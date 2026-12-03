<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('admin');
$pageTitle = 'Activity Logs';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string) post('op', '') === 'clear') {
    requireCsrf();
    db_exec('DELETE FROM activity_logs');
    logActivity('logs.clear', 'Cleared all activity logs.');
    setFlash('success', 'Activity logs cleared.');
    go('admin/logs/index.php');
}

$search = trim((string) getv('search', ''));
$actionFilter = (string) getv('action', '');
$where = ' WHERE 1=1'; $types = ''; $params = [];
if ($search !== '') { $where .= ' AND (al.action LIKE ? OR al.description LIKE ? OR u.name LIKE ?)'; $types .= 'sss'; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($actionFilter !== '') { $where .= ' AND al.action LIKE ?'; $types .= 's'; $params[] = "%$actionFilter%"; }
$base = 'FROM activity_logs al LEFT JOIN users u ON u.id = al.user_id' . $where;
$total = db_count('SELECT COUNT(*) ' . $base, $types, $params);
$p = paginate($total, 15);
$rows = db_all('SELECT al.*, u.name AS user_name ' . $base . ' ORDER BY al.created_at DESC LIMIT ? OFFSET ?', $types . 'ii', [...$params, $p['perPage'], $p['offset']]);
$actions = db_all('SELECT DISTINCT action FROM activity_logs ORDER BY action LIMIT 20');
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading"><div><h1>Activity Logs</h1><p>Audit trail of significant actions across the system.</p></div>
<form method="post"><?= csrfField() ?><input type="hidden" name="op" value="clear"><button class="btn btn-outline-danger btn-sm" onclick="return confirm('Delete all activity logs?')"><i class="bi bi-trash3 me-1"></i>Clear Logs</button></form>
</div>
<div class="card card-ml"><div class="table-toolbar"><form class="d-flex gap-2" method="get">
  <input type="search" name="search" class="form-control" style="width:240px" placeholder="Search action or user" value="<?= e($search) ?>">
  <select name="action" class="form-select" style="width:180px"><option value="">All actions</option><?php foreach ($actions as $a): ?><option value="<?= e($a['action']) ?>" <?= $actionFilter === $a['action'] ? 'selected' : '' ?>><?= e($a['action']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search"></i></button>
</form><span class="text-muted small"><?= (int)$p['total'] ?> entries</span></div>
<div class="table-responsive"><table class="table table-ml"><thead><tr><th>Time</th><th>User</th><th>Action</th><th>Description</th><th>IP</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-clock-history"></i><h6>No activity recorded</h6></div></td></tr><?php else: ?>
<?php foreach ($rows as $row): ?><tr>
  <td class="text-muted" style="white-space:nowrap"><?= e(formatDateTime($row['created_at'])) ?></td>
  <td><?= e($row['user_name'] ?? 'System') ?></td>
  <td><span class="badge bg-light border text-dark"><?= e($row['action']) ?></span></td>
  <td><?= e($row['description'] ?? '—') ?></td>
  <td class="text-muted small"><?= e($row['ip_address'] ?? '—') ?></td>
</tr><?php endforeach; endif; ?>
</tbody></table></div><?= paginationHtml($p) ?></div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
