<?php
/** Top navigation bar with search, notifications and user menu. */
$notifications = isLoggedIn()
    ? db_all('SELECT id, title, message, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5', 'i', [currentUserId()])
    : [];
$roleLabel = ucfirst(currentRole());
$searchAction = e(basename($_SERVER['SCRIPT_NAME'] ?? ''));
$searchValue = e(getv('search', ''));
?>
<header class="app-navbar">
  <div class="navbar-left">
    <button class="btn sidebar-toggle d-lg-none" type="button" data-sidebar-toggle aria-label="Open menu"><i class="bi bi-list"></i></button>
    <nav aria-label="breadcrumb" class="app-breadcrumb">
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="<?= e(url(roleHome())) ?>"><?= e($roleLabel) ?></a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= e($pageTitle ?? 'Dashboard') ?></li>
      </ol>
    </nav>
  </div>
  <div class="navbar-right">
    <form class="navbar-search d-none d-md-flex" method="get" action="<?= $searchAction ?>">
      <i class="bi bi-search"></i>
      <input type="search" name="search" class="form-control" placeholder="Search this page..." value="<?= $searchValue ?>" aria-label="Search">
    </form>
    <div class="dropdown">
      <button class="icon-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
        <i class="bi bi-bell"></i>
        <?php if ($unreadCount > 0): ?><span class="dot-badge"><?= $unreadCount > 9 ? '9+' : (int)$unreadCount ?></span><?php endif; ?>
      </button>
      <div class="dropdown-menu dropdown-menu-end notification-menu">
        <div class="dropdown-header d-flex justify-content-between align-items-center">
          <span>Notifications</span>
          <form method="post" action="<?= e(url('notifications.php')) ?>" class="d-inline">
            <?= csrfField() ?><input type="hidden" name="op" value="read_all">
            <button class="btn btn-link btn-sm p-0">Mark all read</button>
          </form>
        </div>
        <?php if (!$notifications): ?>
          <div class="dropdown-item-text text-center text-muted py-4"><i class="bi bi-bell-slash d-block fs-4 mb-2"></i>No notifications yet</div>
        <?php else: ?>
          <?php foreach ($notifications as $note): ?>
            <a class="dropdown-item notification-item <?= $note['is_read'] ? '' : 'unread' ?>" href="<?= e(url($note['link'] ?: 'notifications.php')) ?>">
              <div class="fw-semibold small"><?= e($note['title']) ?></div>
              <div class="text-muted small text-truncate"><?= e($note['message']) ?></div>
              <div class="text-muted extra-small"><?= e(formatDateTime($note['created_at'])) ?></div>
            </a>
          <?php endforeach; ?>
          <div class="dropdown-footer"><a href="<?= e(url('notifications.php')) ?>">View all notifications</a></div>
        <?php endif; ?>
      </div>
    </div>
    <div class="dropdown">
      <button class="user-menu dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
        <?= avatar($userRow ?? ['name' => 'User']) ?>
        <span class="user-meta d-none d-sm-block"><strong><?= e($userRow['name'] ?? 'User') ?></strong><small><?= e($roleLabel) ?></small></span>
      </button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><a class="dropdown-item" href="<?= e(url('profile.php')) ?>"><i class="bi bi-person me-2"></i>My Profile</a></li>
        <li><a class="dropdown-item" href="<?= e(url('notifications.php')) ?>"><i class="bi bi-bell me-2"></i>Notifications</a></li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item text-danger" href="<?= e(url('logout.php')) ?>"><i class="bi bi-box-arrow-right me-2"></i>Sign Out</a></li>
      </ul>
    </div>
  </div>
</header>
