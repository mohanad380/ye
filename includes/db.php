<?php
/**
 * ============================================================
 * طبقة الاتصال بقاعدة البيانات (PDO)
 * ============================================================
 */
require_once __DIR__ . '/config.php';

class DB {
    private static $pdo = null;

    public static function conn(): PDO {
        if (self::$pdo === null) {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $opts = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            ];
            try {
                self::$pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
            } catch (PDOException $e) {
                $errorMsg = (APP_ENV === 'production') ? 'حدث خطأ داخلي. يرجى المحاولة لاحقاً.' : 'فشل الاتصال بقاعدة البيانات: ' . $e->getMessage();
                die("<div style='background:#ffebee;color:#c62828;padding:20px;margin:20px;border-radius:8px;font-family:sans-serif;direction:rtl;'><h3>خطأ في قاعدة البيانات</h3><p>{$errorMsg}</p></div>");
            }
        }
        return self::$pdo;
    }

    /** تنفيذ استعلام مع معاملات وإرجاع كل الصفوف */
    public static function all(string $sql, array $params = []): array {
        $stmt = self::conn()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** إرجاع صف واحد */
    public static function first(string $sql, array $params = []) {
        $stmt = self::conn()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function row(string $sql, array $params = []) {
        return self::first($sql, $params);
    }

    /** تنفيذ INSERT/UPDATE/DELETE وإرجاع آخر معرف أو عدد الصفوف */
    public static function exec(string $sql, array $params = []): array {
        $stmt = self::conn()->prepare($sql);
        $stmt->execute($params);
        return [
            'last_id'  => self::conn()->lastInsertId(),
            'rowCount' => $stmt->rowCount(),
        ];
    }

    /** قيمة عددية واحدة (count etc) */
    public static function scalar(string $sql, array $params = []) {
        $stmt = self::conn()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_NUM);
        return $row[0] ?? 0;
    }

    public static function lastInsertId() {
        return self::conn()->lastInsertId();
    }
}
