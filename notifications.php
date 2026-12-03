<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
$pageTitle = 'Notifications';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrf();
    $op = (string) post('op', '');
    if ($op === 'read_all') {
        db_exec('UPDATE notifications SET is_read = 1 WHERE user_id = ?', 'i', [currentUserId()]);
        setFlash('success', 'All notifications marked as read.');
    } elseif ($op === 'read') {
        db_exec('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', 'ii', [(int)post('id', 0), currentUserId()]);
    } elseif ($op === 'delete') {
        db_exec('DELETE FROM notifications WHERE id = ? AND user_id = ?', 'ii', [(int)post('id', 0), currentUserId()]);
        setFlash('success', 'Notification removed.');
    } elseif ($op === 'clear') {
        db_exec('DELETE FROM notifications WHERE user_id = ?', 'i', [currentUserId()]);
        setFlash('success', 'All notifications cleared.');
    }
    go('notifications.php');
}
$rows = db_all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100', 'i', [currentUserId()]);
$unread = db_count('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', 'i', [currentUserId()]);
require_once __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><h1>Notifications</h1><p><?= $unread ?> unread notification(s)</p></div>
  <div class="d-flex gap-2">
    <?php if ($unread): ?><form method="post"><?= csrfField() ?><input type="hidden" name="op" value="read_all"><button class="btn btn-outline-primary btn-sm"><i class="bi bi-check2-all me-1"></i>Mark all read</button></form><?php endif; ?>
    <?php if ($rows): ?><form method="post"><?= csrfField() ?><input type="hidden" name="op" value="clear"><button class="btn btn-outline-danger btn-sm" onclick="return confirm('Delete all notifications?')"><i class="bi bi-trash3 me-1"></i>Clear all</button></form><?php endif; ?>
  </div>
</div>
<div class="card card-ml">
<?php if (!$rows): ?><div class="empty-state"><i class="bi bi-bell-slash"></i><h6>No notifications</h6><p>Important updates about your appointments will appear here.</p></div><?php else: ?>
<div class="list-group list-group-flush">
<?php foreach ($rows as $row): ?>
  <div class="list-group-item d-flex justify-content-between align-items-start gap-3 p-3 <?= $row['is_read'] ? '' : 'bg-primary-soft' ?>">
    <div>
      <div class="d-flex align-items-center gap-2"><i class="bi bi-<?= $row['is_read'] ? 'envelope-open' : 'envelope-fill' ?> text-primary"></i><strong style="font-size:13px"><?= e($row['title']) ?></strong><?php if (!$row['is_read']): ?><span class="badge bg-primary">New</span><?php endif; ?></div>
      <div class="small mt-1"><?= e($row['message']) ?></div>
      <div class="text-muted extra-small mt-1"><?= e(formatDateTime($row['created_at'])) ?></div>
    </div>
    <div class="d-flex gap-1 flex-shrink-0">
      <?php if (!$row['is_read']): ?><form method="post"><?= csrfField() ?><input type="hidden" name="op" value="read"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-outline-primary" title="Mark read"><i class="bi bi-check2"></i></button></form><?php endif; ?>
      <form method="post"><?= csrfField() ?><input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-x-lg"></i></button></form>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
