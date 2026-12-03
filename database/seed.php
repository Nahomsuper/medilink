<?php
/**
 * MediLink demo data seeding script.
 * Run once in a browser: http://localhost/medilink/database/seed.php
 * or from CLI: php database/seed.php
 * All passwords are hashed with password_hash() - no plaintext is stored.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$cli = (PHP_SAPI === 'cli');
$force = isset($_GET['force'])
    || ($cli && (in_array('--force', $_SERVER['argv'] ?? [], true) || in_array('force=1', $_SERVER['argv'] ?? [], true)));
if (!$cli) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html><head><meta charset="utf-8"><title>MediLink Seeder</title>'
        . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>'
        . '<body class="bg-light"><div class="container py-5"><div class="card shadow-sm"><div class="card-body">';
}

try {
    if (db_count('SELECT COUNT(*) FROM users') > 0 && !$force) {
        throw new RuntimeException('Database already contains users. Nothing was changed. Add ?force=1 to insert demo data again (duplicates may occur).');
    }

    db_begin();
    $transactionStarted = true;

    $hash = function (string $plain): string {
        return password_hash($plain, PASSWORD_BCRYPT, ['cost' => 11]);
    };
    $addUser = function (string $name, string $email, string $plain, string $role, string $phone) use ($hash): int {
        db_exec(
            'INSERT INTO users (name, email, password, role, phone, status) VALUES (?, ?, ?, ?, ?, "active")',
            'sssss',
            [$name, strtolower($email), $hash($plain), $role, $phone]
        );
        return (int) db_one('SELECT id FROM users WHERE email = ?', 's', [strtolower($email)])['id'];
    };

    // Departments
    $departments = [
        ['Cardiology', 'CAR', 'Heart and cardiovascular care.'],
        ['General Medicine', 'GEN', 'Primary care and general consultations.'],
        ['Pediatrics', 'PED', 'Medical care for infants, children and adolescents.'],
        ['Dermatology', 'DER', 'Skin, hair and nail conditions.'],
        ['Orthopedics', 'ORT', 'Bones, joints and musculoskeletal care.'],
        ['Neurology', 'NEU', 'Disorders of the brain and nervous system.'],
    ];
    $depIds = [];
    foreach ($departments as [$name, $code, $desc]) {
        db_exec('INSERT INTO departments (name, code, description) VALUES (?, ?, ?)', 'sss', [$name, $code, $desc]);
        $depIds[$name] = (int) db_one('SELECT id FROM departments WHERE code = ?', 's', [$code])['id'];
    }

    // Users
    $adminId = $addUser('Alex Morgan', 'admin@medilink.com', 'Admin@123', 'admin', '+1 555 010 1000');

    $doctorData = [
        ['Dr. Sarah Chen', 'doctor@medilink.com', 'Cardiology', 'Cardiologist', 'MD, FACC', 12, 120.00],
        ['Dr. James Wilson', 'james@medilink.com', 'General Medicine', 'General Physician', 'MBBS, MD', 9, 70.00],
        ['Dr. Emily Patel', 'emily@medilink.com', 'Pediatrics', 'Pediatrician', 'MBBS, DCH', 8, 85.00],
    ];
    $doctorIds = [];
    foreach ($doctorData as [$name, $email, $dep, $spec, $qual, $exp, $fee]) {
        $uid = $addUser($name, $email, 'Doctor@123', 'doctor', '+1 555 010 2000');
        db_exec(
            'INSERT INTO doctors (user_id, department_id, specialization, qualification, experience_years, consultation_fee, bio) VALUES (?, ?, ?, ?, ?, ?, ?)',
            'iissids',
            [$uid, $depIds[$dep], $spec, $qual, $exp, $fee, 'Dedicated to providing compassionate, evidence-based patient care.']
        );
        $doctorIds[$email] = (int) db_one('SELECT id FROM doctors WHERE user_id = ?', 'i', [$uid])['id'];
    }

    foreach ([['Maya Rodriguez', 'reception@medilink.com'], ['Lily Nguyen', 'lily@medilink.com']] as [$name, $email]) {
        $uid = $addUser($name, $email, 'Reception@123', 'receptionist', '+1 555 010 3000');
        db_exec('INSERT INTO receptionists (user_id, shift) VALUES (?, ?)', 'is', [$uid, '08:00 – 16:00']);
    }

    $patientData = [
        ['John Carter', 'patient@medilink.com', '1988-04-12', 'male', 'O+'],
        ['Anna Thompson', 'anna@medilink.com', '1992-09-23', 'female', 'A+'],
        ['Ben Davidson', 'ben@medilink.com', '1975-01-08', 'male', 'B-'],
        ['Carla Rivera', 'carla@medilink.com', '2001-11-30', 'female', 'AB+'],
    ];
    $patientIds = [];
    foreach ($patientData as [$name, $email, $dob, $gender, $blood]) {
        $uid = $addUser($name, $email, 'Patient@123', 'patient', '+1 555 010 4000');
        $medicalId = 'ML-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
        db_exec(
            'INSERT INTO patients (user_id, medical_id, date_of_birth, gender, address, blood_group, emergency_contact_name, emergency_contact_phone) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            'isssssss',
            [$uid, $medicalId, $dob, $gender, '24 Maple Street, Springfield', $blood, 'Emergency Contact', '+1 555 010 9000']
        );
        $patientIds[$email] = (int) db_one('SELECT id FROM patients WHERE user_id = ?', 'i', [$uid])['id'];
    }

    // Weekly schedules for all doctors, Monday–Friday 09:00–17:00
    foreach ($doctorIds as $did) {
        for ($day = 1; $day <= 5; $day++) {
            db_exec(
                'INSERT INTO doctor_schedules (doctor_id, day_of_week, start_time, end_time, is_active) VALUES (?, ?, "09:00:00", "17:00:00", 1)',
                'ii',
                [$did, $day]
            );
        }
    }

    // Appointments: two completed in the past, today's pending/confirmed, two upcoming.
    $appointmentRows = [
        ['patient@medilink.com', 'doctor@medilink.com', 'Cardiology', date('Y-m-d', strtotime('-12 days')), '10:00:00', 'completed', 'Chest discomfort'],
        ['anna@medilink.com', 'james@medilink.com', 'General Medicine', date('Y-m-d', strtotime('-5 days')), '11:30:00', 'completed', 'Routine check-up'],
        ['ben@medilink.com', 'doctor@medilink.com', 'Cardiology', date('Y-m-d'), '09:30:00', 'confirmed', 'Follow-up consultation'],
        ['carla@medilink.com', 'emily@medilink.com', 'Pediatrics', date('Y-m-d'), '14:00:00', 'pending', 'Fever and cough'],
        ['patient@medilink.com', 'james@medilink.com', 'General Medicine', date('Y-m-d', strtotime('+2 days')), '10:30:00', 'confirmed', 'Annual physical exam'],
        ['anna@medilink.com', 'emily@medilink.com', 'Pediatrics', date('Y-m-d', strtotime('+4 days')), '13:00:00', 'confirmed', 'Child wellness visit'],
    ];
    $appointmentIds = [];
    foreach ($appointmentRows as $i => [$pEmail, $dEmail, $dep, $date, $time, $status, $reason]) {
        $appointmentNo = 'APT-' . date('Ymd', strtotime($date)) . '-' . strtoupper(bin2hex(random_bytes(2)));
        db_exec(
            'INSERT INTO appointments (appointment_no, patient_id, doctor_id, department_id, appointment_date, appointment_time, status, reason, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'siiissssi',
            [$appointmentNo, $patientIds[$pEmail], $doctorIds[$dEmail], $depIds[$dep], $date, $time, $status, $reason, $adminId]
        );
        $appointmentIds[] = (int) db_one('SELECT id FROM appointments WHERE appointment_no = ?', 's', [$appointmentNo])['id'];
    }

    // Medical records, diagnoses and prescriptions for completed consultations.
    foreach ([0, 1] as $idx) {
        $aptId = $appointmentIds[$idx];
        $apt = db_one('SELECT * FROM appointments WHERE id = ?', 'i', [$aptId]);
        db_exec(
            'INSERT INTO medical_records (patient_id, doctor_id, appointment_id, record_date, symptoms, examination, notes) VALUES (?, ?, ?, ?, ?, ?, ?)',
            'iiissss',
            [$apt['patient_id'], $apt['doctor_id'], $aptId, $apt['appointment_date'], 'Mild discomfort reported by patient.', 'Vitals stable. General examination unremarkable.', 'Patient advised rest and follow-up.']
        );
        db_exec(
            'INSERT INTO diagnoses (appointment_id, patient_id, doctor_id, diagnosis, notes) VALUES (?, ?, ?, ?, ?)',
            'iiiss',
            [$aptId, $apt['patient_id'], $apt['doctor_id'], $idx === 0 ? 'Mild angina' : 'Seasonal fatigue', 'Condition is manageable with medication and lifestyle changes.']
        );
        $presNo = 'PRE-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        db_exec(
            'INSERT INTO prescriptions (prescription_no, appointment_id, patient_id, doctor_id, prescription_date, notes) VALUES (?, ?, ?, ?, ?, ?)',
            'siiiss',
            [$presNo, $aptId, $apt['patient_id'], $apt['doctor_id'], $apt['appointment_date'], 'Take medicines after meals.']
        );
        $presId = (int) db_one('SELECT id FROM prescriptions WHERE prescription_no = ?', 's', [$presNo])['id'];
        db_exec('INSERT INTO prescription_items (prescription_id, medicine, dosage, frequency, duration, instructions) VALUES (?, ?, ?, ?, ?, ?)', 'isssss', [$presId, 'Paracetamol 500mg', '1 tablet', 'Twice daily', '5 days', 'After meals']);
        db_exec('INSERT INTO prescription_items (prescription_id, medicine, dosage, frequency, duration, instructions) VALUES (?, ?, ?, ?, ?, ?)', 'isssss', [$presId, 'Vitamin C', '1 capsule', 'Once daily', '14 days', 'With breakfast']);
    }

    // Sample notifications and audit entries
    notify($adminId, 'System ready', 'MediLink demo data has been seeded successfully.', 'admin/dashboard.php');
    notify($patientIds['patient@medilink.com'], 'Appointment confirmed', 'Your follow-up consultation is confirmed.', 'patient/appointments.php');
    db_exec('INSERT INTO activity_logs (user_id, action, description) VALUES (?, ?, ?)', 'iss', [$adminId, 'system_seed', 'Demo data seeded.']);
    db_exec('INSERT INTO activity_logs (user_id, action, description) VALUES (?, ?, ?)', 'iss', [$adminId, 'login', 'Signed in successfully.']);

    db_commit();

    $message = 'MediLink demo data seeded successfully.<br><br>'
        . '<strong>Administrator:</strong> admin@medilink.com / Admin@123<br>'
        . '<strong>Doctor:</strong> doctor@medilink.com / Doctor@123<br>'
        . '<strong>Receptionist:</strong> reception@medilink.com / Reception@123<br>'
        . '<strong>Patient:</strong> patient@medilink.com / Patient@123<br><br>'
        . '<a class="btn btn-primary" href="' . e(url('login.php')) . '">Go to login</a>';
} catch (Throwable $e) {
    if (isset($transactionStarted)) {
        db_rollback();
    }
    $message = '<div class="alert alert-danger mb-0"><strong>Seeding failed:</strong> ' . e($e->getMessage()) . '</div>';
}

if ($cli) {
    echo strip_tags(str_replace('<br>', PHP_EOL, $message)) . PHP_EOL;
} else {
    echo $message . '</div></div></div></body></html>';
}
