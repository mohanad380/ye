<?php
/**
 * ============================================================
 * GET  /api/ai/conversations.php           → قائمة المحادثات
 * GET  /api/ai/conversations.php?id=N      → رسائل محادثة
 * POST /api/ai/conversations.php           → action=delete | action=new
 * ============================================================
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

try {
    $user = current_user();
    $userId = $user['id'] ?? null;
    $sessionToken = AIAssistant::ensureSessionToken();

    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($id > 0) {
            // التحقق من ملكية المحادثة
            $where = "id=? AND is_deleted=0";
            $params = [$id];
            if ($userId) {
                $where .= " AND (user_id=? OR session_token=?)";
                $params[] = $userId;
                $params[] = $sessionToken;
            } else {
                $where .= " AND session_token=?";
                $params[] = $sessionToken;
            }
            $conv = DB::row("SELECT id, title, created_at FROM ai_conversations WHERE $where", $params);
            if (!$conv) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'المحادثة غير موجودة'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $messages = AIAssistant::getMessages($id, 200);
            echo json_encode(['ok' => true, 'conversation' => $conv, 'messages' => $messages], JSON_UNESCAPED_UNICODE);
            exit;
        }
        // قائمة المحادثات
        $list = AIAssistant::listConversations($userId, $sessionToken, 30);
        echo json_encode(['ok' => true, 'conversations' => $list], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST') {
        // CSRF للمستخدمين المسجلين
        if ($userId && !csrf_check()) {
            http_response_code(419);
            echo json_encode(['ok' => false, 'error' => 'CSRF token غير صالح'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $body = read_json_body();
        $action = $body['action'] ?? 'new';

        if ($action === 'delete') {
            $id = (int)($body['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['ok' => false, 'error' => 'معرف غير صالح'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $ok = AIAssistant::deleteConversation($id, $userId, $sessionToken);
            echo json_encode(['ok' => $ok], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'new') {
            $conv = AIAssistant::getOrCreateConversation($userId, $sessionToken, null);
            echo json_encode(['ok' => true, 'conversation' => $conv], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'إجراء غير معروف'], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    error_log('AI Conv Error: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'error' => 'خطأ داخلي'], JSON_UNESCAPED_UNICODE);
}
