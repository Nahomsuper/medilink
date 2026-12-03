<?php
/** Common document head + shell opening. Set $pageTitle before including. */
$pageTitle = $pageTitle ?? 'Dashboard';
$userRow = currentUser();
$unreadCount = 0;
if (isLoggedIn()) {
    $unreadCount = db_count('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', 'i', [currentUserId()]);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="MediLink Hospital Appointment & Patient Management System">
  <meta name="theme-color" content="#2563EB">
  <title><?= e($pageTitle) ?> · MediLink</title>
  <link rel="icon" href="<?= e(url('assets/images/medilink-logo.png')) ?>" type="image/png">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<div class="app-wrapper">
  <?php require __DIR__ . '/sidebar.php'; ?>
  <div class="main-content">
    <?php require __DIR__ . '/navbar.php'; ?>
    <main class="content-area">
      <?= flashHtml() ?>
