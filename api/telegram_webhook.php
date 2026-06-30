<?php
/**
 * ============================================================
 * مستقبل Telegram Webhook — ربط الحسابات والإشعارات الفورية
 * ============================================================
 */

define('APP_RUNNING', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/services_loader.php';

// 1) التأكد من وجود جدول ربط التليجرام أوتوماتيكياً
try {
    DB::exec("
        CREATE TABLE IF NOT EXISTS telegram_bindings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            telegram_chat_id VARCHAR(50) NOT NULL UNIQUE,
            username VARCHAR(100) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
} catch (Throwable $e) {
    error_log("Telegram Bindings Schema Auto-Create Failed: " . $e->getMessage());
}

// 2) قراءة طلب التليجرام المرسل بصيغة JSON
$raw_body = file_get_contents('php://input');
$update = json_decode($raw_body, true);

if (!$update || empty($update['message'])) {
    // إشعار تليجرام أن السيرفر يعمل ومستعد
    echo "Telegram Webhook is ready and listening.";
    exit;
}

$message = $update['message'];
$chat_id = (string)$message['chat']['id'];
$text = trim($message['text'] ?? '');
$username = $message['chat']['username'] ?? null;
$first_name = $message['chat']['first_name'] ?? 'مستخدمنا الكريم';

// جلب مفاتيح الإعدادات
$bot_token = ConfigService::get('telegram_bot_token');

// دالة إرسال رد تليجرام
function sendTelegramReply(string $chat_id, string $text, ?string $bot_token): void {
    if (empty($bot_token)) {
        // محاكاة إرسال الرسائل محلياً
        $log_dir = __DIR__ . '/../storage/logs/';
        if (!is_dir($log_dir)) mkdir($log_dir, 0777, true);
        
        $log_msg = "[" . date('Y-m-d H:i:s') . "] TELEGRAM SIMULATION TO CHAT $chat_id: $text\n";
        file_put_contents($log_dir . 'telegram-simulation.log', $log_msg, FILE_APPEND);
        return;
    }

    $url = "https://api.telegram.org/bot" . $bot_token . "/sendMessage";
    $payload = [
        'chat_id' => $chat_id,
        'text' => $text,
        'parse_mode' => 'Markdown'
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_exec($ch);
    curl_close($ch);
}

// 3) معالجة رسائل الأوامر
if (strpos($text, '/start') === 0) {
    // فحص هل يحتوي على كود الربط للمستخدم مثل: /start USR_12
    $parts = explode(' ', $text);
    
    if (count($parts) > 1 && strpos($parts[1], 'USR_') === 0) {
        $user_id = (int)str_replace('USR_', '', $parts[1]);
        
        // التحقق من صحة المستخدم في قاعدة البيانات
        $user = DB::row("SELECT id, fullname FROM users WHERE id = ?", [$user_id]);
        
        if ($user) {
            try {
                // حفظ أو تحديث بيانات الربط
                DB::exec("DELETE FROM telegram_bindings WHERE telegram_chat_id = ?", [$chat_id]);
                DB::exec(
                    "INSERT INTO telegram_bindings (user_id, telegram_chat_id, username) VALUES (?, ?, ?)",
                    [$user_id, $chat_id, $username]
                );

                // إرسال رد بالتأكيد على تليجرام
                $reply = "مرحباً يا *{$first_name}*! 🎉\n\n";
                $reply .= "تم ربط حساب التليجرام الخاص بك بنجاح بحسابك في *الدليل الطبي اليمني* (الاسم: {$user['fullname']}).\n\n";
                $reply .= "🚀 من الآن فصاعداً، ستتلقى التنبيهات الطبية، الإشعارات المالية، وتقارير النظام مباشرة هنا فور حدوثها.";
                
                sendTelegramReply($chat_id, $reply, $bot_token);

                // إرسال إشعار داخلي في الموقع للمستخدم بنجاح الربط
                NotificationService::sendInApp(
                    $user_id,
                    "🤖 تم ربط حساب Telegram بنجاح!",
                    "تم تفعيل الإشعارات الفورية لتيليجرام على حسابك. ستتلقى التنبيهات مباشرة على تطبيق التليجرام الخاص بك.",
                    '/dashboard.php',
                    'fa-robot',
                    'system'
                );

                log_activity($user_id, 'telegram_binding_success', 'system', null, "ربط حساب التليجرام بنجاح للمستخدم: {$user['fullname']}");

            } catch (Throwable $e) {
                error_log("Telegram Webhook binding insertion failure: " . $e->getMessage());
                sendTelegramReply($chat_id, "⚠️ عذراً، واجهنا خطأ أثناء ربط الحساب. يرجى إعادة المحاولة لاحقاً.", $bot_token);
            }
        } else {
            sendTelegramReply($chat_id, "⚠️ كود ربط المستخدم غير صحيح أو غير مفعل لدينا.", $bot_token);
        }
    } else {
        // رسالة ترحيبية عامة
        $welcome = "مرحباً بك في بوت *الدليل الطبي اليمني* 🏥\n\n";
        $welcome .= "لربط حسابك وتلقي الإشعارات الطبية الفورية، يرجى الضغط على زر 'ربط تيليجرام' المتوفر في صفحة حسابك الشخصي بالموقع.";
        sendTelegramReply($chat_id, $welcome, $bot_token);
    }
    exit;
}

if ($text === '/stop') {
    // إلغاء الربط
    try {
        DB::exec("DELETE FROM telegram_bindings WHERE telegram_chat_id = ?", [$chat_id]);
        sendTelegramReply($chat_id, "🚫 تم إلغاء ربط الحساب بنجاح وإيقاف تلقي الإشعارات الفورية هنا.", $bot_token);
    } catch (Throwable $e) {
        error_log("Telegram Webhook delete bindings failure: " . $e->getMessage());
    }
    exit;
}

// رد افتراضي في حال إرسال أي نص آخر
$default_response = "مرحباً بك! أنا البوت الخاص بـ *الدليل الطبي اليمني*. مهمتي هي إرسال الإشعارات التنبيهية لك بشكل فوري. لا يمكنني الرد على الرسائل المباشرة حالياً.";
sendTelegramReply($chat_id, $default_response, $bot_token);

// إرسال إشارة استلام ناجحة للتليجرام
http_response_code(200);
echo "OK";
