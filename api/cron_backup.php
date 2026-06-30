<?php
/**
 * Automated Backup Cron Script
 * يتم تشغيله عبر خادم Cron أو بطريقة متزامنة مع تصفح لوحة التحكم
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$backup_dir = ROOT_PATH . '/storage/backups';
$config_file = $backup_dir . '/auto_config.json';

if (!file_exists($config_file)) {
    exit('Auto Backup Not Configured.');
}

$config = json_decode(file_get_contents($config_file), true);

if (!$config || empty($config['enabled'])) {
    exit('Auto Backup Disabled.');
}

// تحديد الوقت الحالي 
$now = time();
$last_run = $config['last_run'] ? (int)$config['last_run'] : 0;
$freq = $config['frequency'];

// حساب المهلة بناءً على الدورة
$interval = 0;
switch ($freq) {
    case 'daily':
        $interval = 86400; // 24 hours
        break;
    case 'weekly':
        $interval = 604800; // 7 days
        break;
    case 'monthly':
        $interval = 2592000; // 30 days
        break;
}

// هل حان وقت النسخ؟
if (($now - $last_run) < $interval) {
    exit('Not time yet.');
}

// فحص الوقت المفضل في اليوم (Time Check)
$current_hm = date('H:i');
$pref_time = $config['time']; // ex: '02:00'

// نعطي نافذة سماح لمدة ساعتين لضمان تشغيله إذا كان Pseudo-cron
$pref_timestamp = strtotime(date('Y-m-d') . ' ' . $pref_time);
$window_end = $pref_timestamp + (2 * 3600); 

if ($now < $pref_timestamp || $now > $window_end) {
    // إذا مر موعد النسخ بأكثر من نافذة السماح (ولم يعمل النسخ)، نفعّله فوراً
    if (($now - $last_run) < ($interval + 43200)) { 
        exit('Waiting for preferred time window.');
    }
}

// تنفيذ النسخ الاحتياطي
$type = $config['type'] ?? 'full';

try {
    $pdo = DB::conn();
    $stmt = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
    $tables = $stmt->fetchAll(PDO::FETCH_NUM);
    
    $filename = 'auto_backup_' . date('Y-m-d_H-i-s') . '_' . $type;
    $sql_filename = $filename . '.sql';
    $sql_filepath = $backup_dir . '/' . $sql_filename;
    
    $handle = fopen($sql_filepath, 'w');
    if (!$handle) throw new Exception("Cannot create file");
    
    fwrite($handle, "-- Auto Backup Generated: " . date('Y-m-d H:i:s') . "\n");
    fwrite($handle, "SET FOREIGN_KEY_CHECKS = 0;\n");
    fwrite($handle, "SET NAMES utf8mb4;\n\n");
    
    foreach ($tables as $t_row) {
        $table = $t_row[0];
        
        if ($type === 'full' || $type === 'structure') {
            $create_row = DB::row("SHOW CREATE TABLE `$table`");
            if ($create_row && isset($create_row['Create Table'])) {
                fwrite($handle, "DROP TABLE IF EXISTS `$table`;\n");
                fwrite($handle, $create_row['Create Table'] . ";\n\n");
            }
        }
        
        if ($type === 'full' || $type === 'data') {
            $stmt_data = $pdo->query("SELECT * FROM `$table`");
            while ($row = $stmt_data->fetch(PDO::FETCH_ASSOC)) {
                $keys = array_keys($row);
                $escaped_keys = array_map(function($k) { return "`$k`"; }, $keys);
                $values = array_map(function($v) use ($pdo) {
                    if ($v === null) return 'NULL';
                    return $pdo->quote((string)$v);
                }, array_values($row));
                fwrite($handle, "INSERT INTO `$table` (" . implode(', ', $escaped_keys) . ") VALUES (" . implode(', ', $values) . ");\n");
            }
        }
    }
    
    fwrite($handle, "SET FOREIGN_KEY_CHECKS = 1;\n");
    fclose($handle);
    
    // تحديث ملف الإعدادات بآخر موعد تشغيل
    $config['last_run'] = $now;
    file_put_contents($config_file, json_encode($config, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    
    if (function_exists('log_activity')) {
        log_activity(null, 'backup_auto', 'database', null, "تم إنشاء النسخة التلقائية: $sql_filename");
    }
    
    echo "Auto backup completed successfully: $sql_filename";
    
} catch (Throwable $e) {
    error_log("Auto Backup Failed: " . $e->getMessage());
    echo "Failed.";
}
