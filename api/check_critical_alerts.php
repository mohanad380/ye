<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

$me = current_user();
if (!$me || !in_array($me['role'], ['admin', 'super_admin'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

// Ensure the user has permission to view notifications
require_once __DIR__ . '/../includes/permissions_middleware.php';
// super_admin always passes rbac_can
if (!rbac_can($me, 'admin.notifications', 'view')) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$critical_actions = ['auth_failure', 'delete_user', 'delete_hospital', 'delete_doctor', 'specialty_delete', 'delete_specialty', 'ai_error', 'api_failure', 'system_clear_logs', 'system_error', 'payment_failed'];
$in_clause = "'" . implode("','", $critical_actions) . "'";

// We keep track of the max alert ID seen by the user in their session
$last_seen_id = (int)($_SESSION['last_critical_alert_id'] ?? 0);

// Only search the last 10,000 activity logs
$max_log_id = (int)DB::scalar("SELECT MAX(id) FROM activity_logs");
$min_log_id = max(0, $max_log_id - 10000);

if ($last_seen_id === 0) {
    // ALWAYS fetch from the last 48 hours for the first time
    $alerts = DB::all("
        SELECT id, action, description, created_at 
        FROM activity_logs 
        WHERE id >= ?
          AND action IN ($in_clause) 
          AND created_at >= DATE_SUB(NOW(), INTERVAL 48 HOUR)
        ORDER BY id DESC LIMIT 5
    ", [$min_log_id]);
} else {
    // Poll for strictly new alerts since the last ID seen
    $search_min = max($min_log_id, $last_seen_id);
    $alerts = DB::all("
        SELECT id, action, description, created_at 
        FROM activity_logs 
        WHERE id > ?
          AND action IN ($in_clause) 
          AND created_at >= DATE_SUB(NOW(), INTERVAL 48 HOUR)
        ORDER BY id DESC LIMIT 5
    ", [$search_min]);
}

// تحديث الـ session حتى لا تظهر نفس التنبيهات كل 30 ثانية
if (!empty($alerts)) {
    $max_fetched_id = max(array_column($alerts, 'id'));
    if ($max_fetched_id > $last_seen_id) {
        $_SESSION['last_critical_alert_id'] = $max_fetched_id;
    }
} elseif ($last_seen_id === 0) {
    // Update high-water mark if empty on first load
    $real_max = (int)DB::scalar("SELECT MAX(id) FROM activity_logs");
    if ($real_max > 0) {
        $_SESSION['last_critical_alert_id'] = $real_max;
    }
}

// We need a helper to format date
require_once __DIR__ . '/../includes/helpers.php';
foreach ($alerts as &$alert) {
    $alert['formatted_date'] = format_date_ar($alert['created_at']);
    $alert['title'] = str_replace('_', ' ', $alert['action']);
    $alert['is_error'] = strpos($alert['action'], 'error') !== false || strpos($alert['action'], 'failure') !== false;
}

$out = json_encode([
    'status' => 'success',
    'alerts' => $alerts
]);

file_put_contents(__DIR__ . '/../test_debug.txt', $out . " | MAX_LOG_ID: $max_log_id | MIN: $min_log_id");

echo $out;
?>
