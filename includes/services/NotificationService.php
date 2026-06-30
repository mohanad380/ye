<?php
/**
 * ============================================================
 * NotificationService — نظام الإشعارات المتكامل (In-App & FCM Push)
 * ============================================================
 */

defined('APP_RUNNING') or define('APP_RUNNING', true);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/ConfigService.php';

class NotificationService {

    /* ====================================================================
     *  أولاً: الإشعارات الداخلية في الموقع (In-App Notifications)
     * ==================================================================== */

    /**
     * إرسال إشعار داخلي
     */
    public static function sendInApp(
        ?int $user_id,
        string $title,
        string $content,
        ?string $link = null,
        string $icon = 'fa-bell',
        string $type = 'general',
        ?string $target_role = null
    ): bool {
        try {
            $res = DB::exec(
                "INSERT INTO inapp_notifications (user_id, target_role, title, content, link, icon, type, is_read) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, 0)",
                [$user_id, $target_role, $title, $content, $link, $icon, $type]
            );

            // إرسال عبر Telegram تلقائياً إن وجد ربط حساب نشط
            if ($res['rowCount'] > 0 && $user_id > 0) {
                try {
                    $binding = DB::row("SELECT telegram_chat_id FROM telegram_bindings WHERE user_id = ?", [$user_id]);
                    if ($binding && !empty($binding['telegram_chat_id'])) {
                        $bot_token = ConfigService::get('telegram_bot_token');
                        $tg_text = "🔔 *{$title}*\n\n{$content}";
                        if ($link) {
                            $tg_text .= "\n\n🔗 [انتقال للتفاصيل](" . BASE_URL . $link . ")";
                        }
                        
                        if (empty($bot_token)) {
                            // محاكاة الإرسال محلياً في ملف logs
                            $log_path = STORAGE_PATH . '/logs/telegram-simulation.log';
                            $dir = dirname($log_path);
                            if (!is_dir($dir)) mkdir($dir, 0777, true);
                            $sim_entry = "[" . date('Y-m-d H:i:s') . "] TELEGRAM PUSH to chat ({$binding['telegram_chat_id']}) Text: [{$tg_text}]\n";
                            file_put_contents($log_path, $sim_entry, FILE_APPEND);
                        } else {
                            $url = "https://api.telegram.org/bot" . $bot_token . "/sendMessage";
                            $payload = [
                                'chat_id' => $binding['telegram_chat_id'],
                                'text' => $tg_text,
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
                    }
                } catch (Throwable $tgEx) {
                    error_log("Telegram Forward Notification Failed: " . $tgEx->getMessage());
                }
            }

            return $res['rowCount'] > 0;
        } catch (Throwable $e) {
            error_log("Send In-App Notification Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * جلب عدد الإشعارات غير المقروءة لمستخدم محدد
     */
    public static function getUnreadCount(int $user_id, ?string $role = null): int {
        try {
            $query = "SELECT COUNT(*) FROM inapp_notifications 
                      WHERE is_read = 0 
                      AND (user_id = ? OR (user_id IS NULL AND target_role IS NULL)";
            $params = [$user_id];
            
            if ($role) {
                $query .= " OR (user_id IS NULL AND target_role = ?)";
                $params[] = $role;
            }
            $query .= ")";
            
            return (int)DB::scalar($query, $params);
        } catch (Throwable $e) {
            error_log("Get Unread Notification Count Error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * جلب قائمة الإشعارات لمستخدم محدد
     */
    public static function getInAppList(int $user_id, ?string $role = null, int $limit = 20): array {
        try {
            $query = "SELECT * FROM inapp_notifications 
                      WHERE user_id = ? OR (user_id IS NULL AND target_role IS NULL)";
            $params = [$user_id];

            if ($role) {
                $query .= " OR (user_id IS NULL AND target_role = ?)";
                $params[] = $role;
            }

            $query .= " ORDER BY created_at DESC LIMIT " . (int)$limit;
            return DB::all($query, $params);
        } catch (Throwable $e) {
            error_log("Get In-App Notifications List Error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * تحديد إشعار كمقروء
     */
    public static function markAsRead(int $notification_id, int $user_id): bool {
        try {
            $res = DB::exec(
                "UPDATE inapp_notifications SET is_read = 1 WHERE id = ? AND (user_id = ? OR user_id IS NULL)",
                [$notification_id, $user_id]
            );
            return $res['rowCount'] > 0;
        } catch (Throwable $e) {
            error_log("Mark Notification As Read Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * قراءة كافة الإشعارات دفعة واحدة للمستخدم
     */
    public static function markAllAsRead(int $user_id, ?string $role = null): bool {
        try {
            $query = "UPDATE inapp_notifications SET is_read = 1 
                      WHERE is_read = 0 AND (user_id = ? OR (user_id IS NULL AND target_role IS NULL)";
            $params = [$user_id];
            
            if ($role) {
                $query .= " OR (user_id IS NULL AND target_role = ?)";
                $params[] = $role;
            }
            $query .= ")";

            $res = DB::exec($query, $params);
            return $res['rowCount'] >= 0;
        } catch (Throwable $e) {
            error_log("Mark All Notifications As Read Error: " . $e->getMessage());
            return false;
        }
    }

    /* ====================================================================
     *  ثانياً: إشعارات المتصفح الفورية (Firebase Push Notifications)
     * ==================================================================== */

    /**
     * إرسال إشعار ويب فوري لجهاز محدد عبر FCM
     */
    public static function sendWebPush(
        string $device_token,
        string $title,
        string $body,
        ?string $click_action = null,
        ?string $icon = null
    ): bool {
        $project_id = ConfigService::get('fcm_project_id');
        $server_key = ConfigService::get('fcm_server_key');

        if (!$server_key) {
            // محاكاة الإرسال محلياً
            $log_path = STORAGE_PATH . '/logs/push-simulation.log';
            $dir = dirname($log_path);
            if (!is_dir($dir)) mkdir($dir, 0777, true);
            $sim_entry = "[" . date('Y-m-d H:i:s') . "] FCM Push Sent to token ($device_token) Title: [$title] Body: [$body] Action: [$click_action]\n";
            file_put_contents($log_path, $sim_entry, FILE_APPEND);
            return true;
        }

        // واجهة FCM القديمة Legacy API
        $url = 'https://fcm.googleapis.com/fcm/send';
        $payload = [
            'to' => $device_token,
            'notification' => [
                'title' => $title,
                'body' => $body,
                'icon' => $icon ?: ASSETS_URL . '/favicon.svg',
                'click_action' => $click_action ?: BASE_URL . '/'
            ]
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: key=' . $server_key,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $res = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $res !== false && $status === 200;
    }

    /**
     * جدولة إشعار دفع مستقبلي
     */
    public static function schedulePush(string $title, string $content, string $target_type = 'all', string $scheduled_at = ''): bool {
        try {
            if (empty($scheduled_at)) {
                $scheduled_at = date('Y-m-d H:i:s');
            }
            $res = DB::exec(
                "INSERT INTO scheduled_notifications (title, content, target_type, scheduled_at, is_sent) 
                 VALUES (?, ?, ?, ?, 0)",
                [$title, $content, $target_type, $scheduled_at]
            );
            return $res['rowCount'] > 0;
        } catch (Throwable $e) {
            error_log("Schedule Push Notification Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * تشغيل الجدولة عبر Cron Job لإرسال الحملات
     */
    public static function sendScheduledCron(): int {
        try {
            $now = date('Y-m-d H:i:s');
            // جلب الإشعارات المستحقة
            $pending = DB::all(
                "SELECT * FROM scheduled_notifications WHERE is_sent = 0 AND scheduled_at <= ?",
                [$now]
            );

            $sent_count = 0;
            foreach ($pending as $n) {
                // جلب رموز الأجهزة المستهدفة حسب نوع المستخدم
                $query = "SELECT DISTINCT device_token FROM user_devices ud 
                          JOIN users u ON ud.user_id = u.id 
                          WHERE ud.device_token IS NOT NULL";
                $params = [];
                
                if ($n['target_type'] === 'doctors') {
                    $query .= " AND u.role = 'doctor'";
                } elseif ($n['target_type'] === 'hospitals') {
                    $query .= " AND u.role = 'hospital'";
                } elseif ($n['target_type'] === 'users') {
                    $query .= " AND u.role = 'user'";
                }

                $tokens = DB::all($query, $params);
                $single_sent = 0;
                
                foreach ($tokens as $t) {
                    if (self::sendWebPush($t['device_token'], $n['title'], $n['content'])) {
                        $single_sent++;
                    }
                }

                // تحديث حالة الإشعار المجدول
                DB::exec(
                    "UPDATE scheduled_notifications SET is_sent = 1, sent_count = ? WHERE id = ?",
                    [$single_sent, $n['id']]
                );
                
                // إرسال الإشعار داخلياً أيضاً
                $role = ($n['target_type'] === 'all') ? null : rtrim($n['target_type'], 's');
                self::sendInApp(null, $n['title'], $n['content'], null, 'fa-bullhorn', 'system', $role);

                $sent_count++;
            }

            return $sent_count;
        } catch (Throwable $e) {
            error_log("FCM Cron Send Error: " . $e->getMessage());
            return 0;
        }
    }
}
