<?php
/**
 * GET /api/ai/config.php
 * يُعيد الإعدادات العامة الآمنة للواجهة (بدون مفاتيح API).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/ai/Assistant.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$s = AIAssistant::settings();
$user = current_user();

echo json_encode([
    'ok' => true,
    'enabled'           => (bool)$s['is_enabled'],
    'public_visible'    => (bool)$s['is_public_visible'],
    'bot_name'          => $s['bot_name'],
    'bot_avatar'        => $s['bot_avatar'] ?? null,
    'welcome_message'   => $s['welcome_message'],
    'position'          => $s['position'],
    'theme_color'       => $s['theme_color'],
    'memory_enabled'    => (bool)$s['memory_enabled'],
    'is_logged_in'      => (bool)$user,
    'csrf'              => csrf_token(),
    'session_token'     => AIAssistant::ensureSessionToken(),
], JSON_UNESCAPED_UNICODE);
