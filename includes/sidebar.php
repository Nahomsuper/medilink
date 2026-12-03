<?php
/** Role-aware sidebar navigation. */
$role = currentRole();
$menu = [
    'admin' => [
        ['group' => 'Overview'],
        ['label' => 'Dashboard', 'icon' => 'grid-1x2-fill', 'path' => 'admin/dashboard.php'],
        ['label' => 'Reports & Analytics', 'icon' => 'bar-chart-line-fill', 'path' => 'admin/reports/index.php'],
        ['group' => 'Management'],
        ['label' => 'Doctors', 'icon' => 'person-badge', 'path' => 'admin/doctors/index.php'],
        ['label' => 'Patients', 'icon' => 'people', 'path' => 'admin/patients/index.php'],
        ['label' => 'Receptionists', 'icon' => 'person-check', 'path' => 'admin/receptionists/index.php'],
        ['label' => 'Departments', 'icon' => 'building', 'path' => 'admin/departments/index.php'],
        ['label' => 'Appointments', 'icon' => 'calendar2-check', 'path' => 'admin/appointments/index.php'],
        ['label' => 'Doctor Schedules', 'icon' => 'calendar2-week', 'path' => 'admin/schedules/index.php'],
        ['label' => 'Clinic Sessions', 'icon' => 'people', 'path' => 'admin/sessions/index.php'],
        ['label' => 'System Users', 'icon' => 'person-lines-fill', 'path' => 'admin/users/index.php'],
        ['group' => 'System'],
        ['label' => 'Activity Logs', 'icon' => 'clock-history', 'path' => 'admin/logs/index.php'],
        ['label' => 'Settings', 'icon' => 'gear-wide-connected', 'path' => 'admin/settings/index.php'],
    ],
    'doctor' => [
        ['group' => 'Workspace'],
        ['label' => 'Dashboard', 'icon' => 'grid-1x2-fill', 'path' => 'doctor/dashboard.php'],
        ['label' => 'Appointments', 'icon' => 'calendar2-check', 'path' => 'doctor/appointments.php'],
        ['label' => 'My Patients', 'icon' => 'people', 'path' => 'doctor/patients.php'],
        ['label' => 'Medical Records', 'icon' => 'file-text', 'path' => 'doctor/medical-records.php'],
        ['label' => 'Diagnoses', 'icon' => 'clipboard2-pulse', 'path' => 'doctor/diagnoses.php'],
        ['label' => 'Prescriptions', 'icon' => 'capsule', 'path' => 'doctor/prescriptions.php'],
        ['label' => 'My Schedule', 'icon' => 'calendar2-week', 'path' => 'doctor/schedule.php'],
        ['label' => 'Clinic Sessions', 'icon' => 'people', 'path' => 'doctor/sessions.php'],
    ],
    'receptionist' => [
        ['group' => 'Front Desk'],
        ['label' => 'Dashboard', 'icon' => 'grid-1x2-fill', 'path' => 'receptionist/dashboard.php'],
        ['label' => 'Patients', 'icon' => 'people', 'path' => 'receptionist/patients.php'],
        ['label' => 'Appointments', 'icon' => 'calendar2-check', 'path' => 'receptionist/appointments.php'],
        ['label' => 'Doctor Availability', 'icon' => 'calendar2-week', 'path' => 'receptionist/availability.php'],
        ['label' => 'Clinic Sessions', 'icon' => 'people', 'path' => 'receptionist/sessions.php'],
    ],
    'patient' => [
        ['group' => 'My Care'],
        ['label' => 'Dashboard', 'icon' => 'grid-1x2-fill', 'path' => 'patient/dashboard.php'],
        ['label' => 'Find a Doctor', 'icon' => 'person-badge', 'path' => 'patient/doctors.php'],
        ['label' => 'Book Appointment', 'icon' => 'calendar2-plus', 'path' => 'patient/book-appointment.php'],
        ['label' => 'My Appointments', 'icon' => 'calendar2-check', 'path' => 'patient/appointments.php'],
        ['label' => 'Medical Records', 'icon' => 'file-text', 'path' => 'patient/medical-records.php'],
        ['label' => 'Prescriptions', 'icon' => 'capsule', 'path' => 'patient/prescriptions.php'],
        ['label' => 'Clinic Sessions', 'icon' => 'people', 'path' => 'patient/sessions.php'],
    ],
];
$scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$currentPath = trim(str_replace(BASE_URL, '', $scriptName), '/');
?>
<aside class="app-sidebar" id="appSidebar">
  <div class="sidebar-brand">
    <a href="<?= e(url(roleHome())) ?>" class="brand-link">
      <img class="brand-logo" src="<?= e(url('assets/images/medilink-logo.png')) ?>" alt="MediLink" height="34">
    </a>
    <button class="sidebar-close btn d-lg-none" type="button" data-sidebar-close aria-label="Close menu"><i class="bi bi-x-lg"></i></button>
  </div>
  <nav class="sidebar-nav" data-sidebar-nav>
    <?php foreach ($menu[$role] ?? [] as $item): ?>
      <?php if (isset($item['group'])): ?>
        <div class="nav-group"><?= e($item['group']) ?></div>
      <?php else: ?>
        <?php $active = $currentPath === trim($item['path'], '/'); ?>
        <a href="<?= e(url($item['path'])) ?>" class="nav-link-item <?= $active ? 'active' : '' ?>">
          <i class="bi bi-<?= e($item['icon']) ?>"></i><span><?= e($item['label']) ?></span>
        </a>
      <?php endif; ?>
    <?php endforeach; ?>
    <div class="nav-group">AI Assistant</div>
    <a href="<?= e(url('ai/chat.php')) ?>" class="nav-link-item <?= $currentPath === 'ai/chat.php' ? 'active' : '' ?>">
      <i class="bi bi-stars"></i><span>Ask MediLink AI</span>
    </a>
    <div class="nav-group">Account</div>
    <a href="<?= e(url('profile.php')) ?>" class="nav-link-item <?= $currentPath === 'profile.php' ? 'active' : '' ?>">
      <i class="bi bi-person-circle"></i><span>My Profile</span>
    </a>
    <a href="<?= e(url('notifications.php')) ?>" class="nav-link-item <?= $currentPath === 'notifications.php' ? 'active' : '' ?>">
      <i class="bi bi-bell"></i><span>Notifications</span>
      <?php if ($unreadCount > 0): ?><span class="nav-count"><?= (int)$unreadCount ?></span><?php endif; ?>
    </a>
    <a href="<?= e(url('logout.php')) ?>" class="nav-link-item"><i class="bi bi-box-arrow-right"></i><span>Sign Out</span></a>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <?= avatar($userRow ?? ['name' => 'User']) ?>
      <div class="sidebar-user-meta"><strong><?= e($userRow['name'] ?? 'User') ?></strong><small><?= e(ucfirst($role)) ?> account</small></div>
    </div>
    <div class="sidebar-help"><i class="bi bi-shield-check"></i>Secure session</div>
  </div>
</aside>
<div class="sidebar-overlay" data-sidebar-close></div>
