<?php
/**
 * ============================================================
 * API Router - الموجه الرئيسي لـ API
 * ============================================================
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/middleware.php';

// CORS preflight handled in middleware
cors_middleware();

// تحديد المسار
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#/api/(.*)$#', $uri, $matches)) {
    $path = $matches[1];
} else {
    $path = preg_replace('#^/api/?#', '', $uri);
}
$method = $_SERVER['REQUEST_METHOD'];

// مطابقة بسيطة للمسارات
function route_match($pattern, $path, &$params) {
    $regex = preg_replace('#:([a-zA-Z_]+)#', '([^/]+)', $pattern);
    $regex = '#^' . $regex . '$#';
    if (preg_match($regex, $path, $m)) {
        array_shift($m);
        preg_match_all('#:([a-zA-Z_]+)#', $pattern, $names);
        $params = [];
        foreach ($names[1] as $i => $name) {
            $params[$name] = $m[$i] ?? null;
        }
        return true;
    }
    return false;
}

try {
    require __DIR__ . '/controllers/core_api.php';
    require __DIR__ . '/controllers/hospitals_api.php';
    require __DIR__ . '/controllers/doctors_api.php';
    require __DIR__ . '/controllers/auth_api.php';
    require __DIR__ . '/controllers/user_api.php';
    require __DIR__ . '/controllers/admin_api.php';

    // مسار غير معروف
    json_response(['error'=>'API endpoint not found','path'=>$path,'method'=>$method], 404);

} catch (Throwable $e) {
    json_response(['error'=>'خطأ داخلي: '.$e->getMessage()], 500);
}
