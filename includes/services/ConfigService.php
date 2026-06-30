<?php
/**
 * ============================================================
 * ConfigService — سجل الإعدادات المركزي المشفّر
 * ============================================================
 */

defined('APP_RUNNING') or define('APP_RUNNING', true);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../ai/Crypto.php';

class ConfigService {
    private static $cache = null;

    /**
     * تحميل جميع الإعدادات في الذاكرة لتجنب الاستعلامات المتكررة
     */
    private static function init(): void {
        if (self::$cache !== null) return;
        self::$cache = [];
        try {
            $rows = DB::all("SELECT service_key, service_value, is_encrypted FROM system_services_config");
            foreach ($rows as $r) {
                self::$cache[$r['service_key']] = [
                    'value' => $r['service_value'],
                    'encrypted' => (bool)$r['is_encrypted']
                ];
            }
        } catch (Throwable $e) {
            error_log("ConfigService Init Error: " . $e->getMessage());
        }
    }

    /**
     * الحصول على قيمة الإعداد
     */
    public static function get(string $key, $default = null) {
        self::init();
        if (!isset(self::$cache[$key])) {
            return $default;
        }

        $item = self::$cache[$key];
        if ($item['encrypted'] && !empty($item['value'])) {
            return AICrypto::decrypt($item['value']) ?: $default;
        }

        return $item['value'] !== null && $item['value'] !== '' ? $item['value'] : $default;
    }

    /**
     * حفظ قيمة الإعداد
     */
    public static function set(string $key, $value, bool $encrypt = false): bool {
        self::init();
        $db_value = $value;
        if ($encrypt && $value !== null && $value !== '') {
            $db_value = AICrypto::encrypt($value);
        }

        try {
            $res = DB::exec(
                "INSERT INTO system_services_config (service_key, service_value, is_encrypted, display_name) 
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE service_value = VALUES(service_value), is_encrypted = VALUES(is_encrypted)",
                [$key, $db_value, $encrypt ? 1 : 0, str_replace('_', ' ', $key)]
            );
            
            // تحديث الكاش
            self::$cache[$key] = [
                'value' => $db_value,
                'encrypted' => $encrypt
            ];
            
            return $res['rowCount'] > 0;
        } catch (Throwable $e) {
            error_log("ConfigService Set Error ($key): " . $e->getMessage());
            return false;
        }
    }

    /**
     * الحصول على جميع الإعدادات حسب التصنيف
     */
    public static function getByCategory(string $category): array {
        try {
            return DB::all(
                "SELECT service_key, service_value, is_encrypted, category, display_name, description 
                 FROM system_services_config WHERE category = ? ORDER BY id",
                [$category]
            );
        } catch (Throwable $e) {
            error_log("ConfigService getByCategory Error ($category): " . $e->getMessage());
            return [];
        }
    }
}
