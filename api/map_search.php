<?php
/**
 * ============================================================
 * API: البحث في الخريطة عن المستشفيات والأطباء القريبين
 * ============================================================
 */

define('APP_RUNNING', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

// إخفاء أخطاء PHP لمنع إفساد JSON
error_reporting(0);
ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');

try {
    $lat = param('latitude');
    $lng = param('longitude');
    $radius = (int)param('radius');
    $type = param('type', 'all');

    if (!$radius) {
        $radius = 10;
    }

    if ($lat === null || $lng === null || !is_numeric($lat) || !is_numeric($lng)) {
        echo json_encode(['status' => false, 'error' => 'الرجاء توفير إحداثيات صحيحة للبحث.']);
        exit;
    }

    $lat = (float)$lat;
    $lng = (float)$lng;

    $results = [
        'doctors' => [],
        'hospitals' => []
    ];

    // ── المستشفيات ──────────────────────────────────────────
    if ($type === 'all' || $type === 'hospitals') {
        $haversine_h = "(6371 * acos(LEAST(1.0, GREATEST(-1.0, 
            cos(radians({$lat})) * cos(radians(latitude)) * cos(radians(longitude) - radians({$lng})) 
            + sin(radians({$lat})) * sin(radians(latitude))
        ))))";

        $sql = "
            SELECT id, name_ar AS name, type, address, latitude, longitude, logo AS image, rating, reviews_count,
            {$haversine_h} AS distance
            FROM hospitals
            WHERE status = 'active' AND latitude IS NOT NULL AND longitude IS NOT NULL
            AND {$haversine_h} <= {$radius}
            ORDER BY distance ASC
            LIMIT 50
        ";
        $hospitals = DB::all($sql);
        foreach ($hospitals as &$h) {
            $h['entity_type'] = 'hospital';
            $h['url'] = SITE_ROOT . "/hospital.php?id=" . $h['id'];
            $h['image'] = $h['image'] ? upload_url($h['image']) : SITE_ROOT . '/assets/images/default-hospital.png';
        }
        $results['hospitals'] = $hospitals;
    }

    // ── الأطباء ──────────────────────────────────────────────
    if ($type === 'all' || $type === 'doctors') {
        $haversine_d = "(6371 * acos(LEAST(1.0, GREATEST(-1.0, 
            cos(radians({$lat})) * cos(radians(d.latitude)) * cos(radians(d.longitude) - radians({$lng})) 
            + sin(radians({$lat})) * sin(radians(d.latitude))
        ))))";

        $sql = "
            SELECT d.id, d.fullname_ar AS name, s.name_ar AS specialty, d.clinic_address AS address, 
            d.latitude, d.longitude, d.image, d.rating, d.reviews_count,
            {$haversine_d} AS distance
            FROM doctors d
            LEFT JOIN specialties s ON d.specialty_id = s.id
            WHERE d.status = 'active' AND d.latitude IS NOT NULL AND d.longitude IS NOT NULL
            AND {$haversine_d} <= {$radius}
            ORDER BY distance ASC
            LIMIT 50
        ";
        $doctors = DB::all($sql);
        foreach ($doctors as &$d) {
            $d['entity_type'] = 'doctor';
            $d['url'] = SITE_ROOT . "/doctor.php?id=" . $d['id'];
            $d['image'] = $d['image'] ? upload_url($d['image']) : SITE_ROOT . '/assets/images/default-doctor.png';
        }
        $results['doctors'] = $doctors;
    }

    echo json_encode(['status' => true, 'data' => $results], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    echo json_encode(['status' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
