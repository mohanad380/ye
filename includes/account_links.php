<?php

require_once __DIR__ . '/db.php';

function account_default_dashboard_url(array $user): string {
    $role = $user['role'] ?? 'user';
    if (in_array($role, ['admin', 'super_admin', 'moderator'], true)) {
        return SITE_ROOT . '/admin/index.php';
    }
    return SITE_ROOT . '/dashboard.php';
}

function normalize_facility_type(?string $type): string {
    $map = [
        'government_hospital' => 'hospital_gov',
        'private_hospital' => 'hospital_private',
        'physiotherapy' => 'physio',
        'other' => 'medical_center',
    ];
    $type = $map[$type ?? ''] ?? ($type ?: 'medical_center');
    $valid = ['hospital_gov','hospital_private','medical_center','clinic','lab','radiology','pharmacy','physio','dental','emergency'];
    return in_array($type, $valid, true) ? $type : 'medical_center';
}

function account_sync_entity(int $user_id): void {
    $user = DB::row("SELECT id, fullname, email, phone, role, status, is_verified, verification_level FROM users WHERE id=?", [$user_id]);
    if (!$user) return;

    if ($user['role'] === 'doctor') {
        $doctor = DB::row("SELECT id FROM doctors WHERE user_id=? LIMIT 1", [$user_id]);
        if ($doctor) {
            DB::exec(
                "UPDATE doctors SET fullname_ar=COALESCE(NULLIF(fullname_ar,''), ?), email=COALESCE(NULLIF(email,''), ?), phone=COALESCE(NULLIF(phone,''), ?), status=?, is_verified=?, verification_level=? WHERE user_id=?",
                [$user['fullname'], $user['email'], $user['phone'], $user['status'], (int)$user['is_verified'], $user['verification_level'] ?: 'none', $user_id]
            );
        } else {
            $specialty_id = (int)DB::scalar("SELECT id FROM specialties ORDER BY id LIMIT 1") ?: 1;
            DB::exec(
                "INSERT INTO doctors (user_id, fullname_ar, specialty_id, phone, email, status, is_verified, verification_level) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$user_id, $user['fullname'], $specialty_id, $user['phone'], $user['email'], $user['status'], (int)$user['is_verified'], $user['verification_level'] ?: 'none']
            );
        }
    }

    if ($user['role'] === 'hospital') {
        $hospital = DB::row("SELECT id FROM hospitals WHERE owner_id=? OR user_id=? LIMIT 1", [$user_id, $user_id]);
        if ($hospital) {
            DB::exec(
                "UPDATE hospitals SET owner_id=?, user_id=?, name_ar=COALESCE(NULLIF(name_ar,''), ?), email=COALESCE(NULLIF(email,''), ?), phone=COALESCE(NULLIF(phone,''), ?), status=?, is_verified=?, verification_level=? WHERE id=?",
                [$user_id, $user_id, $user['fullname'], $user['email'], $user['phone'], $user['status'], (int)$user['is_verified'], $user['verification_level'] ?: 'none', $hospital['id']]
            );
        } else {
            DB::exec(
                "INSERT INTO hospitals (owner_id, user_id, name_ar, type, governorate_id, phone, email, status, is_verified, verification_level) VALUES (?, ?, ?, 'medical_center', 1, ?, ?, ?, ?, ?)",
                [$user_id, $user_id, $user['fullname'], $user['phone'], $user['email'], $user['status'], (int)$user['is_verified'], $user['verification_level'] ?: 'none']
            );
        }
    }
}

function account_notify_status_change(int $user_id, string $status): void {
    if (!class_exists('NotificationService')) return;
    if ($status === 'active') {
        NotificationService::sendInApp($user_id, 'تمت الموافقة على حسابك', 'تم تفعيل حسابك ويمكنك الآن استخدام لوحة التحكم الخاصة بك.', '/dashboard.php', 'fa-circle-check', 'account');
    } elseif ($status === 'suspended') {
        NotificationService::sendInApp($user_id, 'تم إيقاف حسابك', 'تم إيقاف حسابك مؤقتا. يرجى التواصل مع الإدارة لمزيد من التفاصيل.', '/support.php', 'fa-ban', 'account');
    }
}
