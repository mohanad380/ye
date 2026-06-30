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

// Query the absolute MAX(id) of the entire table. This is O(1) and instant.
$real_max = (int)DB::scalar("SELECT MAX(id) FROM activity_logs");
$_SESSION['last_critical_alert_id'] = $real_max;

echo json_encode(['status' => 'success']);
