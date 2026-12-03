<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('receptionist', 'patient', 'admin');
header('Content-Type: text/html; charset=utf-8');

$doctorId = (int) post('doctor_id', 0);
$date = (string) post('date', '');

if (!$doctorId || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) < strtotime(date('Y-m-d'))) {
    echo '<div class="text-danger small">Choose a valid doctor and future date.</div>';
    exit;
}

$dow = (int) date('w', strtotime($date));
$slots = db_all('SELECT start_time, end_time FROM doctor_schedules WHERE doctor_id = ? AND day_of_week = ? AND is_active = 1', 'ii', [$doctorId, $dow]);
if (!$slots) {
    echo '<div class="text-muted small">This doctor has no availability on ' . e(date('l', strtotime($date))) . '.</div>';
    exit;
}

$duration = max(5, min(240, (int) setting('slot_duration_minutes', '30')));
$options = [];
foreach ($slots as $slot) {
    $options = array_merge($options, timeSlots($slot['start_time'], $slot['end_time'], $duration));
}
$options = array_values(array_unique($options));
if (!$options) {
    echo '<div class="text-muted small">No time slots configured for this day.</div>';
    exit;
}

echo '<div class="d-flex justify-content-between align-items-center mb-2"><span class="small fw-semibold">Available times for ' . e(date('D, M d', strtotime($date))) . '</span><span class="text-muted extra-small">' . count($options) . ' slots</span></div>';
echo '<div class="slot-grid" id="slotGrid">';
foreach ($options as $slot) {
    $available = slotAvailable($doctorId, $date, $slot);
    echo '<button type="button" class="slot-btn ' . ($available ? '' : 'opacity-50') . '" data-time="' . e(substr($slot, 0, 5)) . '"' . ($available ? '' : ' disabled') . '>' . e(formatTime($slot)) . '</button>';
}
echo '</div>';
