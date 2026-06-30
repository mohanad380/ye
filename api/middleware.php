<?php
// api/middleware.php

function cors_middleware() {
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        $allowed_origins = [
            'https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'),
            'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'),
            'capacitor://localhost',
            'http://localhost',
        ];
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if (in_array($origin, $allowed_origins, true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
        }
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token');
        http_response_code(204);
        exit;
    }
}

function rate_limit_middleware(string $action, int $limit, int $time_window_seconds = 60) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!check_rate_limit($action, $ip, $limit, $time_window_seconds)) {
        json_response(['error' => 'Too many requests. Please try again later.'], 429);
    }
}

function admin_middleware() {
    $u = current_user();
    if (!$u || !in_array($u['role'], ['admin','super_admin'], true)) {
        json_response(['error'=>'صلاحية مطلوبة'], 403);
    }
    return $u;
}
