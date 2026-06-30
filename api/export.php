<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_admin();

$type = $_GET['type'] ?? ''; // users, hospitals, doctors, appointments, reviews
$format = $_GET['format'] ?? 'csv'; // csv, excel

if (!$type) die('Invalid request');

$data = [];
$filename = "export_{$type}_" . date('Ymd_His');

switch ($type) {
    case 'users':
        $data = DB::all("SELECT id,fullname,email,phone,role,status,created_at FROM users");
        $headers = ['ID', 'Full Name', 'Email', 'Phone', 'Role', 'Status', 'Registered At'];
        break;
    case 'hospitals':
        $data = DB::all("SELECT h.id,h.name_ar,h.type,h.phone,h.status,g.name_ar as gov,h.rating FROM hospitals h LEFT JOIN governorates g ON h.governorate_id=g.id");
        $headers = ['ID', 'Name', 'Type', 'Phone', 'Status', 'Governorate', 'Rating'];
        break;
    case 'doctors':
        $data = DB::all("SELECT d.id,d.fullname_ar,s.name_ar as spec,h.name_ar as hosp,d.status,d.rating FROM doctors d LEFT JOIN specialties s ON d.specialty_id=s.id LEFT JOIN hospitals h ON d.hospital_id=h.id");
        $headers = ['ID', 'Name', 'Specialty', 'Hospital', 'Status', 'Rating'];
        break;
    case 'appointments':
        $data = DB::all("SELECT a.id,a.patient_name,a.patient_phone,d.fullname_ar as doctor,a.appointment_date,a.status FROM appointments a JOIN doctors d ON a.doctor_id=d.id");
        $headers = ['ID', 'Patient', 'Phone', 'Doctor', 'Date', 'Status'];
        break;
    case 'reviews':
        $data = DB::all("SELECT r.id,u.fullname,r.rating,r.comment,r.status,r.created_at FROM reviews r LEFT JOIN users u ON r.reviewer_id=u.id");
        $headers = ['ID', 'Reviewer', 'Rating', 'Comment', 'Status', 'Date'];
        break;
}

if ($format === 'csv' || $format === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$filename.'.csv"');
    
    $output = fopen('php://output', 'w');
    // Add UTF-8 BOM for Excel compatibility with Arabic
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    fputcsv($output, $headers);
    foreach ($data as $row) {
        fputcsv($output, $row);
    }
    log_activity($user['id'], 'system_export', $type, null, "تصدير بيانات {$type} بصيغة {$format} (العدد: " . count($data) . ")", null, null, null, [
        'export_details' => [
            'format' => $format,
            'filename' => $filename,
            'record_count' => count($data),
            'status' => 'success'
        ]
    ]);
    exit;
}
