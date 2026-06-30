<?php
/**
 * ============================================================
 * POST /api/ai/chat.php
 * ------------------------------------------------------------
 * استقبال رسالة المستخدم وإرجاع ردّ المساعد الذكي.
 * المفاتيح تبقى Server-side فقط. لا يتم كشفها أبداً.
 *
 * Body JSON:
 *   { "message": "...", "conversation_id": optional<int> }
 *
 * Headers:
 *   X-CSRF-Token: <token>  (للمستخدمين المسجّلين)
 *
 * Response:
 *   { ok:true, reply, conversation_id, model, provider, tokens, rate }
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $body = read_json_body();
    $message = trim((string)($body['message'] ?? ''));
    $convId  = isset($body['conversation_id']) ? (int)$body['conversation_id'] : null;

    if ($message === '') {
        echo json_encode(['ok' => false, 'error' => 'الرسالة فارغة'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // CSRF فقط للمستخدمين المسجلين
    $user = current_user();
    if ($user) {
        if (!csrf_check()) {
            http_response_code(419);
            echo json_encode(['ok' => false, 'error' => 'CSRF token غير صالح'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    $result = AIAssistant::sendMessage($message, $convId);

    echo json_encode([
        'ok'              => true,
        'reply'           => $result['reply'],
        'conversation_id' => $result['conversation_id'],
        'provider'        => $result['provider'],
        'model'           => $result['model'],
        'tokens_in'       => $result['tokens_in'],
        'tokens_out'      => $result['tokens_out'],
        'latency_ms'      => $result['latency_ms'],
        'rate'            => $result['rate'],
    ], JSON_UNESCAPED_UNICODE);

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $e) {
    error_log('AI Chat Error: ' . $e->getMessage());
    $uid = isset($user['id']) ? (int)$user['id'] : 0;
    log_activity($uid, 'ai_error', 'system', 0, 'فشل المساعد الذكي: ' . $e->getMessage());
    
    $error_msg = $e->getMessage();
    if (strpos($error_msg, 'API') !== false || strpos($error_msg, 'مفتاح') !== false || strpos($error_msg, 'Gemini') !== false) {
        $error_msg = 'المساعد الذكي غير متاح حالياً لوجود تحديثات تقنية. يرجى المحاولة لاحقاً.';
    }
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => $error_msg], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    if (APP_DEBUG ?? false) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage(), 'trace' => $e->getTraceAsString()], JSON_UNESCAPED_UNICODE);
    } else {
        error_log('AI Chat Error: ' . $e->getMessage());
        echo json_encode(['ok' => false, 'error' => 'حدث خطأ داخلي، حاول مجدداً.'], JSON_UNESCAPED_UNICODE);
    }
}
