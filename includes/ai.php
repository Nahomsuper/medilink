<?php
/**
 * MediLink AI assistant engine (Google Gemini, native REST endpoint).
 * The key lives in config/ai.php and never reaches the browser.
 */

require_once __DIR__ . '/../config/ai.php';

/** Call Gemini and return decoded response JSON. */
function geminiGenerate(string $system, string $message, array $history = []): array
{
    $contents = [];
    foreach ($history as $h) {
        $role = ($h['sender'] ?? '') === 'user' ? 'user' : 'model';
        $text = (string)($h['message'] ?? '');
        if ($text !== '') {
            $contents[] = ['role' => $role, 'parts' => [['text' => $text]]];
        }
    }
    $contents[] = ['role' => 'user', 'parts' => [['text' => $message]]];

    $payload = [
        'systemInstruction' => ['parts' => [['text' => $system]]],
        'contents' => $contents,
        'generationConfig' => [
            'temperature' => 0.3,
            'maxOutputTokens' => 1024,
        ],
    ];

    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'PHP cURL extension is not enabled. Enable php_curl in php.ini.'];
    }
    $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $endpoints = [GEMINI_ENDPOINT];
    if (defined('GEMINI_FALLBACK_ENDPOINT') && GEMINI_FALLBACK_ENDPOINT !== GEMINI_ENDPOINT) {
        $endpoints[] = GEMINI_FALLBACK_ENDPOINT;
    }
    $error = '';

    foreach ($endpoints as $endpoint) {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $ch = curl_init($endpoint);
            $options = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => [
                    'x-goog-api-key: ' . GEMINI_API_KEY,
                    'Content-Type: application/json',
                ],
                CURLOPT_POSTFIELDS => $jsonBody,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_CONNECTTIMEOUT => 20,
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_SSL_VERIFYPEER => true,
            ];
            if ($attempt === 1) {
                $ips = [];
                $records = @dns_get_record('generativelanguage.googleapis.com', DNS_A);
                if (is_array($records)) {
                    foreach ($records as $rec) { if (!empty($rec['ip'])) { $ips[] = $rec['ip']; } }
                }
                if (!$ips) { $ips = @gethostbynamel('generativelanguage.googleapis.com') ?: []; }
                if (!$ips) { $ips = ['172.217.117.4', '172.217.119.4', '172.217.116.4']; }
                $options[CURLOPT_RESOLVE] = ['generativelanguage.googleapis.com:443:' . $ips[array_rand($ips)]];
            }
            curl_setopt_array($ch, $options);
            $raw = curl_exec($ch);
            $curlError = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($raw === false) {
                $error = $curlError;
                continue;
            }
            $data = json_decode($raw, true);
            if ($status !== 200) {
                $error = 'Gemini error: ' . ($data['error']['message'] ?? ('HTTP ' . $status));
                continue;
            }
            $text = trim((string)($data['candidates'][0]['content']['parts'][0]['text'] ?? ''));
            if ($text === '') {
                $error = 'The AI returned an empty answer. Please try again.';
                continue;
            }
            return ['ok' => true, 'text' => $text];
        }
    }

    if ($error === '') {
        $error = 'Could not reach Gemini. Check your internet connection.';
    } elseif (!str_starts_with($error, 'Gemini error:') && !str_starts_with($error, 'The AI returned')) {
        $error = 'Could not reach Gemini (' . $error . '). Check your internet connection.';
    }
    return ['ok' => false, 'error' => $error];
}

/** Build the role-aware system instruction. */
function aiSystemPrompt(string $role, string $context, string $name): string
{
    $hospital = setting('hospital_name', 'MediLink Medical Center');
    $base = "You are MediLink Assistant, a helpful hospital web-app assistant for {$hospital}. "
        . "You are talking to {$name} (role: {$role}). Today is " . date('l, F d, Y') . ".\n"
        . "Answer in plain text, maximum 150 words. No JSON, no code blocks. Be concise, warm and clear. "
        . "When the user asks you to create or book something, say it is being done; never ask them to confirm.\n"
        . "When you refer to a record, appointment or page, say its name and the exact URL from CONTEXT so the app can offer a link.\n"
        . "For medical questions: give simple general first-aid guidance, then advise professional care. "
        . "Never diagnose definitively, never prescribe medicines, and tell the user to seek emergency help for chest pain, difficulty breathing, severe bleeding, stroke signs or loss of consciousness.\n"
        . "If the user asks about data you do not have, say so instead of guessing.\n\n";

    $roleRules = [
        'patient' => "You help this patient understand their own appointments, diagnoses, prescriptions and medical records. "
            . "When mentioning a record or appointment, include a link from CONTEXT. "
            . "If the patient asks to book, confirm the details; the app will perform the booking. Ask which doctor and time if missing. Only book for this patient.\n",
        'receptionist' => "You help the front desk look up patients by name or by date, e.g. 'last record of Nahom' or 'records saved on 2026-11-26'. "
            . "Use CONTEXT data only and include links to the exact record/appointment pages. "
            . "If the staff member asks to book, confirm the details; the app will perform the booking. Confirm missing details first.\n",
        'doctor' => "You help the doctor review their appointments and patients, and create consultation sessions. "
            . "If the doctor asks to create a session, confirm the title, date, start/end time and capacity; the app will create it. "
            . "The app can also book appointments for the doctor's patients when requested.\n",
        'admin' => "You give the administrator operational status: counts, recent activity, departments and staffing. "
            . "Do not perform mutating actions. Point them to the relevant admin page with a link from CONTEXT.\n",
    ];

    return $base . ($roleRules[$role] ?? '') . "\nCONTEXT:\n" . $context;
}

/** Build a compact, safe context string for the logged-in user. */
function aiBuildContext(string $role): string
{
    $lines = [];
    $uid = currentUserId();

    if ($role === 'patient') {
        $pid = currentPatientId();
        $lines[] = 'PATIENT ID: ' . (int)$pid;
        $apts = db_all('SELECT a.id, a.appointment_no, a.appointment_date, a.appointment_time, a.status, u.name AS doctor FROM appointments a JOIN doctors d ON d.id=a.doctor_id JOIN users u ON u.id=d.user_id WHERE a.patient_id=? ORDER BY a.appointment_date DESC LIMIT 8', 'i', [$pid]);
        foreach ($apts as $a) {
            $lines[] = 'APPOINTMENT ' . $a['appointment_no'] . ' | ' . $a['appointment_date'] . ' ' . $a['appointment_time'] . ' | ' . $a['status'] . ' | Dr ' . $a['doctor'] . ' | URL patient/appointment.php?id=' . $a['id'];
        }
        $recs = db_all('SELECT id, record_date, symptoms, notes FROM medical_records WHERE patient_id=? ORDER BY record_date DESC LIMIT 8', 'i', [$pid]);
        foreach ($recs as $r) {
            $lines[] = 'RECORD #' . $r['id'] . ' | ' . $r['record_date'] . ' | ' . mb_strimwidth((string)($r['symptoms'] ?: $r['notes']), 0, 120) . ' | URL patient/medical-records.php';
        }
        $diags = db_all('SELECT diagnosis, created_at FROM diagnoses WHERE patient_id=? ORDER BY created_at DESC LIMIT 8', 'i', [$pid]);
        foreach ($diags as $d) {
            $lines[] = 'DIAGNOSIS ' . $d['diagnosis'] . ' | ' . $d['created_at'];
        }
        $pres = db_all('SELECT prescription_no, prescription_date FROM prescriptions WHERE patient_id=? ORDER BY prescription_date DESC LIMIT 5', 'i', [$pid]);
        foreach ($pres as $p) {
            $lines[] = 'PRESCRIPTION ' . $p['prescription_no'] . ' | ' . $p['prescription_date'] . ' | URL patient/prescriptions.php';
        }
        $lines[] = 'BOOK PAGE: patient/book-appointment.php';
        $lines[] = 'CANCEL PAGE: patient/appointments.php';
    } elseif ($role === 'receptionist') {
        $recents = db_all('SELECT p.id, u.name, p.medical_id, p.created_at FROM patients p JOIN users u ON u.id=p.user_id ORDER BY p.created_at DESC LIMIT 20');
        foreach ($recents as $r) {
            $lines[] = 'PATIENT ' . $r['name'] . ' | ' . $r['medical_id'] . ' | registered ' . $r['created_at'] . ' | URL receptionist/patients.php?action=edit&id=' . $r['id'];
        }
        $apts = db_all('SELECT a.id, a.appointment_no, a.appointment_date, a.appointment_time, a.status, u.name AS patient FROM appointments a JOIN patients p ON p.id=a.patient_id JOIN users u ON u.id=p.user_id ORDER BY a.appointment_date DESC LIMIT 20');
        foreach ($apts as $a) {
            $lines[] = 'APPOINTMENT ' . $a['appointment_no'] . ' | ' . $a['patient'] . ' | ' . $a['appointment_date'] . ' ' . $a['appointment_time'] . ' | ' . $a['status'] . ' | URL receptionist/appointments.php';
        }
        $lines[] = 'PATIENT LIST: receptionist/patients.php';
        $lines[] = 'APPOINTMENT LIST: receptionist/appointments.php';
        $lines[] = 'AVAILABILITY: receptionist/availability.php';
    } elseif ($role === 'doctor') {
        $did = currentDoctorId();
        $lines[] = 'DOCTOR ID: ' . (int)$did;
        $apts = db_all('SELECT a.id, a.appointment_no, a.appointment_date, a.appointment_time, a.status, u.name AS patient FROM appointments a JOIN patients p ON p.id=a.patient_id JOIN users u ON u.id=p.user_id WHERE a.doctor_id=? ORDER BY a.appointment_date DESC LIMIT 12', 'i', [$did]);
        foreach ($apts as $a) {
            $lines[] = 'APPOINTMENT ' . $a['appointment_no'] . ' | ' . $a['patient'] . ' | ' . $a['appointment_date'] . ' ' . $a['appointment_time'] . ' | ' . $a['status'] . ' | URL doctor/consultation.php?id=' . $a['id'];
        }
        $recs = db_all('SELECT mr.id, mr.record_date, u.name AS patient, mr.notes FROM medical_records mr JOIN patients p ON p.id=mr.patient_id JOIN users u ON u.id=p.user_id WHERE mr.doctor_id=? ORDER BY mr.record_date DESC LIMIT 10', 'i', [$did]);
        foreach ($recs as $r) {
            $lines[] = 'RECORD #' . $r['id'] . ' | ' . $r['patient'] . ' | ' . $r['record_date'] . ' | URL doctor/medical-records.php';
        }
        $sessions = db_all('SELECT id, title, session_date, start_time, capacity, status FROM clinic_sessions WHERE doctor_id=? ORDER BY session_date DESC LIMIT 10', 'i', [$did]);
        foreach ($sessions as $s) {
            $lines[] = 'SESSION ' . $s['title'] . ' | ' . $s['session_date'] . ' ' . $s['start_time'] . ' | cap ' . $s['capacity'] . ' | ' . $s['status'] . ' | URL doctor/sessions.php';
        }
        $lines[] = 'SESSIONS PAGE: doctor/sessions.php';
        $lines[] = 'SCHEDULE PAGE: doctor/schedule.php';
    } elseif ($role === 'admin') {
        foreach (['patients', 'doctors', 'appointments', 'users'] as $t) {
            $lines[] = 'TOTAL ' . strtoupper($t) . ': ' . db_count('SELECT COUNT(*) FROM ' . $t);
        }
        $lines[] = "TODAY'S APPOINTMENTS: " . db_count('SELECT COUNT(*) FROM appointments WHERE appointment_date=CURDATE()');
        $lines[] = 'PENDING: ' . db_count('SELECT COUNT(*) FROM appointments WHERE status="pending"');
        $lines[] = 'COMPLETED: ' . db_count('SELECT COUNT(*) FROM appointments WHERE status="completed"');
        $deps = db_all('SELECT name FROM departments ORDER BY name');
        foreach ($deps as $d) { $lines[] = 'DEPARTMENT: ' . $d['name']; }
        $logs = db_all('SELECT action, description, created_at FROM activity_logs ORDER BY created_at DESC LIMIT 8');
        foreach ($logs as $l) { $lines[] = 'ACTIVITY ' . $l['action'] . ' | ' . $l['description'] . ' | ' . $l['created_at']; }
        $lines[] = 'DASHBOARD: admin/dashboard.php';
        $lines[] = 'REPORTS: admin/reports/index.php';
        $lines[] = 'APPOINTMENTS: admin/appointments/index.php';
        $lines[] = 'LOGS: admin/logs/index.php';
    }

    $lines[] = 'ADDITIONAL VALID URLS: profile.php, notifications.php, logout.php';
    return implode("\n", $lines);
}

/** Only allow internal app links in AI output. */
function safeAiUrl(string $url): ?string
{
    $url = trim($url);
    if ($url === '' || strpos($url, '://') !== false || strpos($url, '//') === 0) { return null; }
    $url = ltrim($url, '/');
    if (preg_match('#^(admin|doctor|receptionist|patient|ai)/[A-Za-z0-9_./?=&-]*$#', $url)) { return $url; }
    if (in_array($url, ['profile.php', 'notifications.php', 'logout.php'], true)) { return $url; }
    return null;
}

/** Minimal safe markdown rendering for AI answers. */
function aiMarkdown(string $text): string
{
    $text = e($text);
    $text = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text) ?? $text;
    $text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text) ?? $text;
    $text = preg_replace('/^[-*]\s+/m', '• ', $text) ?? $text;
    return nl2br($text);
}

/** Pull internal links out of a plain-text AI answer. */
function aiLinksFromText(string $text, string $role): array
{
    $links = [];
    if (preg_match_all('#\b((?:admin|doctor|receptionist|patient|ai)/[A-Za-z0-9_./?=&-]+\.php(?:\?[^\s,;)]*)?)#', $text, $m)) {
        foreach ($m[1] as $url) {
            $safe = safeAiUrl($url);
            if ($safe && !in_array($safe, array_column($links, 'url'), true)) {
                $links[] = ['label' => 'Open ' . basename(explode('?', $safe)[0]), 'url' => $safe];
            }
            if (count($links) >= 4) { break; }
        }
    }
    if (!$links) {
        $defaults = [
            'patient' => ['Book a visit' => 'patient/book-appointment.php'],
            'receptionist' => ['Appointments' => 'receptionist/appointments.php'],
            'doctor' => ['My appointments' => 'doctor/appointments.php'],
            'admin' => ['Dashboard' => 'admin/dashboard.php'],
        ];
        foreach (($defaults[$role] ?? []) as $label => $url) { $links[] = ['label' => $label, 'url' => $url]; }
    }
    return $links;
}

/** Suggested follow-up prompts by role. */
function aiSuggestions(string $role): array
{
    return [
        'patient' => ['Summarize my medical history', 'What appointments do I have?', 'Book a check-up'],
        'receptionist' => ['Show today\'s appointments', 'Find a patient record', 'Check doctor availability'],
        'doctor' => ['Show my upcoming appointments', 'Create a clinic session', 'Review my patient records'],
        'admin' => ['Give me hospital status', 'Show recent activity', 'How many appointments are pending?'],
    ][$role] ?? ['How can you help me?'];
}

/** Execute a validated AI action. */
function executeAiAction(array $action, string $role): array
{
    $type = strtolower((string)($action['type'] ?? ''));
    $role = strtolower($role);

    if ($type === 'book_appointment') {
        $pid = (int)($action['patient_id'] ?? 0);
        if ($role === 'patient') { $pid = (int)currentPatientId(); }
        $did = (int)($action['doctor_id'] ?? 0);
        $sid = (int)($action['session_id'] ?? 0);
        $date = (string)($action['date'] ?? '');
        $time = (string)($action['time'] ?? '');
        $reason = mb_substr(trim((string)($action['reason'] ?? 'AI assistant booking')), 0, 255);

        if (!$pid || !$did) { return ['ok' => false, 'message' => 'I need both a patient and a doctor to book that appointment.']; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) < strtotime(date('Y-m-d'))) { return ['ok' => false, 'message' => 'Please give a valid date from today onwards.']; }
        if (!preg_match('/^\d{2}:\d{2}$/', $time)) { $time = substr($time, 0, 5); }
        if (!preg_match('/^\d{2}:\d{2}$/', $time)) { return ['ok' => false, 'message' => 'Please give a valid time such as 09:30.']; }

        $doc = db_one('SELECT d.id, d.department_id, d.user_id FROM doctors d JOIN users u ON u.id=d.user_id WHERE d.id=? AND u.status="active"', 'i', [$did]);
        if (!$doc) { return ['ok' => false, 'message' => 'That doctor is not available.']; }
        $patient = db_one('SELECT p.id, p.user_id FROM patients p JOIN users u ON u.id=p.user_id WHERE p.id=? AND u.status="active"', 'i', [$pid]);
        if (!$patient) { return ['ok' => false, 'message' => 'That patient record was not found.']; }

        if ($sid) {
            $session = db_one('SELECT * FROM clinic_sessions WHERE id=? AND doctor_id=? AND status="scheduled"', 'ii', [$sid, $did]);
            if (!$session) { return ['ok' => false, 'message' => 'That clinic session is not available.']; }
            $booked = db_count('SELECT COUNT(*) FROM appointments WHERE session_id=? AND status NOT IN ("cancelled","rejected")', 'i', [$sid]);
            if ($booked >= (int)$session['capacity']) { return ['ok' => false, 'message' => 'That session is already full.']; }
            if ($date !== $session['session_date'] || strtotime($time) < strtotime($session['start_time']) || strtotime($time) >= strtotime($session['end_time'])) {
                return ['ok' => false, 'message' => 'The time must be inside the session hours.'];
            }
            $conflict = db_count('SELECT COUNT(*) FROM appointments WHERE doctor_id=? AND appointment_date=? AND appointment_time=? AND status NOT IN ("cancelled","rejected")', 'iss', [$did, $date, $time]);
            if ($conflict) { return ['ok' => false, 'message' => 'That time has just been taken. Choose another slot.']; }
        } elseif (!slotAvailable($did, $date, $time)) {
            return ['ok' => false, 'message' => 'The doctor is not available at that time. Choose another slot.'];
        }

        db_begin();
        try {
            $no = 'APT-' . date('Ymd', strtotime($date)) . '-' . strtoupper(bin2hex(random_bytes(3)));
            $status = $role === 'patient' ? 'pending' : 'confirmed';
            db_exec('INSERT INTO appointments (appointment_no, patient_id, doctor_id, department_id, session_id, appointment_date, appointment_time, status, reason, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                'siiiiisssi', [$no, $pid, $did, (int)$doc['department_id'] ?: null, $sid ?: null, $date, $time, $status, $reason, currentUserId()]);
            notify((int)$patient['user_id'], 'Appointment ' . $status, 'Your appointment ' . $no . ' on ' . formatDate($date) . ' at ' . formatTime($time) . ' is ' . $status . '.', 'patient/appointments.php');
            notify((int)$doc['user_id'], 'New appointment', $no . ' was booked for ' . formatDate($date) . ' at ' . formatTime($time) . '.', 'doctor/appointments.php');
            logActivity('ai.booking', 'AI booked appointment ' . $no . ' for role ' . $role . '.');
            db_commit();
            return ['ok' => true, 'message' => 'Appointment ' . $no . ' was ' . $status . ' for ' . formatDate($date) . ' at ' . formatTime($time) . '.', 'link' => $role === 'patient' ? 'patient/appointments.php' : 'receptionist/appointments.php'];
        } catch (Throwable $e) {
            db_rollback();
            return ['ok' => false, 'message' => 'Could not book that appointment: ' . $e->getMessage()];
        }
    }

    if ($type === 'create_session') {
        if ($role !== 'doctor') { return ['ok' => false, 'message' => 'Only doctors can create clinic sessions.']; }
        $did = currentDoctorId();
        $title = mb_substr(trim((string)($action['title'] ?? '')), 0, 180);
        $purpose = mb_substr(trim((string)($action['purpose'] ?? '')), 0, 500);
        $date = (string)($action['date'] ?? '');
        $start = (string)($action['time'] ?? '');
        $end = (string)($action['end_time'] ?? '');
        $capacity = max(1, min(50, (int)($action['capacity'] ?? 1)));
        if ($title === '') { return ['ok' => false, 'message' => 'Please tell me the session title.']; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) < strtotime(date('Y-m-d'))) { return ['ok' => false, 'message' => 'Please give a valid session date.']; }
        if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end) || strtotime($end) <= strtotime($start)) { return ['ok' => false, 'message' => 'Please give valid start and end times.']; }
        db_exec('INSERT INTO clinic_sessions (doctor_id, title, purpose, session_date, start_time, end_time, capacity) VALUES (?, ?, ?, ?, ?, ?, ?)',
            'isssssi', [$did, $title, $purpose ?: null, $date, $start, $end, $capacity]);
        logActivity('ai.session', 'AI created clinic session "' . $title . '".');
        return ['ok' => true, 'message' => 'Clinic session "' . $title . '" was created for ' . formatDate($date) . ', ' . formatTime($start) . '–' . formatTime($end) . ' (capacity ' . $capacity . ').', 'link' => 'doctor/sessions.php'];
    }

    if ($type === 'none' || $type === '') { return ['ok' => true, 'message' => '']; }
    return ['ok' => false, 'message' => 'I could not perform that action.'];
}

/** Deterministic fallback when the model describes an action without emitting one. */
function inferActionFromMessage(string $message, string $role): ?array
{
    $lower = mb_strtolower($message);
    $normalizeTime = function (string $t): string {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', trim($t), $m)) {
            return sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
        }
        return '';
    };

    if ($role === 'doctor' && strpos($lower, 'session') !== false && strpos($lower, 'create') !== false) {
        $title = '';
        if (preg_match('/\b(?:titled|title|called|named)\s*(?:is|:|=)?\s*["\']?([A-Za-z0-9][A-Za-z0-9 \-]{1,60}?)(?:\s+(?:with|on|from|purpose|for)\b|["\']|,|$)/i', $message, $m)) {
            $title = trim($m[1]);
        }
        $date = preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $message, $m) ? $m[1] : '';
        $start = ''; $end = '';
        if (preg_match('/\b(\d{1,2}:\d{2})\s*(?:to|-|until|and)\s*(\d{1,2}:\d{2})/i', $message, $m)) {
            $start = $normalizeTime($m[1]);
            $end = $normalizeTime($m[2]);
        }
        $capacity = 1;
        if (preg_match('/capacity\s*(?:is|:|=)?\s*(\d+)/i', $message, $m)) { $capacity = (int)$m[1]; }
        elseif (preg_match('/for\s+(\d+)\s+(?:patients|people|users)/i', $message, $m)) { $capacity = (int)$m[1]; }
        $purpose = preg_match('/purpose\s*(?:is|:|=)?\s*([^,\n]+)/i', $message, $m) ? trim($m[1]) : '';
        if ($title !== '' && $date !== '' && $start !== '' && $end !== '') {
            return ['type' => 'create_session', 'title' => $title, 'purpose' => $purpose, 'date' => $date, 'time' => $start, 'end_time' => $end, 'capacity' => $capacity];
        }
    }

    if (in_array($role, ['patient', 'receptionist', 'doctor'], true) && strpos($lower, 'book') !== false) {
        $date = preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $message, $m) ? $m[1] : '';
        $time = '';
        if (preg_match('/(?:at|around)\s*(\d{1,2}:\d{2})/i', $message, $m)) { $time = $normalizeTime($m[1]); }
        elseif (preg_match('/\b(\d{1,2}:\d{2})\b/', $message, $m)) { $time = $normalizeTime($m[1]); }
        $doctorId = 0;
        if (preg_match('/doctor\s*(?:id)?\s*(?:is|:|=)?\s*(\d+)/i', $message, $m)) { $doctorId = (int)$m[1]; }
        if (!$doctorId && preg_match('/\b(?:with|for)\s+(?:Dr\.?\s*)?([A-Z][a-z]+(?:\s+[A-Z][a-z]+)?)/', $message, $m)) {
            $row = db_one('SELECT d.id FROM doctors d JOIN users u ON u.id=d.user_id WHERE u.name LIKE ? LIMIT 1', 's', ['%' . trim($m[1]) . '%']);
            $doctorId = $row ? (int)$row['id'] : 0;
        }
        if ($date !== '' && $time !== '' && $doctorId) {
            $action = ['type' => 'book_appointment', 'doctor_id' => $doctorId, 'date' => $date, 'time' => $time, 'reason' => mb_substr($message, 0, 180)];
            if ($role !== 'patient') {
                $patientId = 0;
                if (preg_match('/patient\s*(?:id)?\s*(?:is|:|=)?\s*(\d+)/i', $message, $m)) { $patientId = (int)$m[1]; }
                if (!$patientId && preg_match('/\bfor\s+([A-Z][a-z]+(?:\s+[A-Z][a-z]+)?)/', $message, $m)) {
                    $row = db_one('SELECT p.id FROM patients p JOIN users u ON u.id=p.user_id WHERE u.name LIKE ? LIMIT 1', 's', ['%' . trim($m[1]) . '%']);
                    $patientId = $row ? (int)$row['id'] : 0;
                }
                if ($patientId) { $action['patient_id'] = $patientId; }
            }
            return $action;
        }
    }
    return null;
}

/** Persist a chat message. */
function aiSaveMessage(int $conversationId, string $sender, string $message, array $links = []): void
{
    db_exec('INSERT INTO ai_messages (conversation_id, sender, message, links) VALUES (?, ?, ?, ?)',
        'isss', [$conversationId, $sender, $message, $links ? json_encode($links) : null]);
    db_exec('UPDATE ai_conversations SET updated_at = NOW() WHERE id = ?', 'i', [$conversationId]);
}
