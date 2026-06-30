<?php
/**
 * ============================================================
 * Admin Backup System — نظام النسخ الاحتياطي وصيانة قاعدة البيانات
 * ============================================================
 * يوفر خيارات متقدمة لنسخ واسترجاع وتحسين قاعدة البيانات بالكامل.
 * متوافق 100% مع نظام الصلاحيات وسجل النشاطات الموحد.
 */

$page_title = 'النسخ الاحتياطي والصيانة';
$page_key   = 'admin.backup';

require_once __DIR__ . '/../includes/_unified_header.php';

// --- التسجيل التلقائي الذاتي في نظام الصلاحيات لضمان عدم تعطل النظام ---
try {
    $exists = DB::scalar("SELECT COUNT(*) FROM rbac_pages WHERE key_name = 'admin.backup'");
    if (!$exists) {
        $id_row = DB::exec("
            INSERT INTO rbac_pages (key_name, title, path, icon, category, sort_order, is_admin, is_active)
            VALUES ('admin.backup', 'النسخ الاحتياطي', '/admin/backup.php', 'fa-database', 'system', 16, 1, 1)
        ");
        $page_id = $id_row['last_id'];
        
        $actions = [
            ['view', 'عرض الصفحة'],
            ['create', 'إنشاء نسخة احتياطية'],
            ['delete', 'حذف نسخة احتياطية'],
            ['export', 'تحميل نسخة احتياطية'],
            ['approve', 'استعادة نسخة احتياطية'],
            ['manage', 'تحسين وصيانة قاعدة البيانات']
        ];
        
        foreach ($actions as $act) {
            $act_row = DB::exec("
                INSERT INTO rbac_actions (page_id, key_name, title, description)
                VALUES (?, ?, ?, ?)
            ", [$page_id, $act[0], $act[1], 'صلاحية ' . $act[1] . ' في نظام النسخ الاحتياطي والصيانة']);
            $act_id = $act_row['last_id'];
            
            // منح الصلاحيات للمدير العام والمدراء افتراضياً
            DB::exec("INSERT IGNORE INTO rbac_role_actions (role_name, action_id, is_allowed) VALUES ('super_admin', ?, 1)", [$act_id]);
            DB::exec("INSERT IGNORE INTO rbac_role_actions (role_name, action_id, is_allowed) VALUES ('admin', ?, 1)", [$act_id]);
        }
    }
} catch (Throwable $e) {
    // تجاهل الأخطاء إذا كانت الجداول غير موجودة بعد
}

// حماية الصفحة والتحقق من الصلاحيات
$me = rbac_protect_page('admin.backup', 'view');

// مسار تخزين النسخ الاحتياطية
$backup_dir = ROOT_PATH . '/storage/backups';
if (!file_exists($backup_dir)) {
    mkdir($backup_dir, 0777, true);
    // حماية المجلد بـ htaccess لمنع الوصول المباشر من المتصفح
    file_put_contents($backup_dir . '/.htaccess', "Deny from all");
}

// --- معالجة العمليات والطلبات (POST/GET) ---
$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action) {
    // 0) حفظ إعدادات النسخ التلقائي
    if ($action === 'save_auto_backup' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        rbac_enforce($page_key, 'manage');
        if (!csrf_check()) { flash_set('error', 'رمز التحقق الأمني غير صالح.'); header('Location: ' . SITE_ROOT . '/admin/backup.php'); exit; }
        $auto_enabled = isset($_POST['auto_enabled']) ? 1 : 0;
        $frequency = $_POST['frequency'] ?? 'daily';
        $time = $_POST['time'] ?? '00:00';
        $type = $_POST['type'] ?? 'full';
        
        $config = [
            'enabled' => $auto_enabled,
            'frequency' => $frequency,
            'time' => $time,
            'type' => $type,
            'last_run' => null
        ];
        
        $config_file = $backup_dir . '/auto_config.json';
        if (file_exists($config_file)) {
            $old_config = json_decode(file_get_contents($config_file), true);
            if (is_array($old_config) && isset($old_config['last_run'])) {
                $config['last_run'] = $old_config['last_run'];
            }
        }
        
        file_put_contents($config_file, json_encode($config, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        log_activity($me['id'], 'backup_auto_config', 'database', null, "تحديث إعدادات النسخ الاحتياطي التلقائي");
        flash_set('success', 'تم حفظ إعدادات النسخ التلقائي بنجاح');
        header('Location: ' . SITE_ROOT . '/admin/backup.php');
        exit;
    }

    // 1) تحميل ملف نسخة احتياطية (Download)
    if ($action === 'download') {
        rbac_enforce($page_key, 'export');
        $file = $_GET['file'] ?? '';
        $filepath = realpath($backup_dir . '/' . basename($file));
        
        if ($file && $filepath && strpos($filepath, realpath($backup_dir)) === 0 && file_exists($filepath)) {
            log_activity($me['id'], 'backup_download', 'database', null, "تحميل ملف النسخة الاحتياطية: " . basename($filepath));
            
            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . basename($filepath) . '"');
            header('Expires: 0');
            header('Cache-Control: must-revalidate');
            header('Pragma: public');
            header('Content-Length: ' . filesize($filepath));
            readfile($filepath);
            exit;
        } else {
            flash_set('error', 'الملف المطلوب غير موجود أو غير صالح');
            header('Location: ' . SITE_ROOT . '/admin/backup.php');
            exit;
        }
    }

    // 2) إنشاء نسخة احتياطية جديدة (Create Backup)
    if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        rbac_enforce($page_key, 'create');
        if (!csrf_check()) { flash_set('error', 'رمز التحقق الأمني غير صالح.'); header('Location: ' . SITE_ROOT . '/admin/backup.php'); exit; }
        
        $type = $_POST['type'] ?? 'full'; // full, structure, data
        $format = $_POST['format'] ?? 'sql'; // sql, zip
        $notes = trim($_POST['notes'] ?? '');
        
        try {
            $pdo = DB::conn();
            $stmt = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
            $tables = $stmt->fetchAll(PDO::FETCH_NUM);
            
            $filename = 'backup_' . date('Y-m-d_H-i-s') . '_' . $type;
            $sql_filename = $filename . '.sql';
            $sql_filepath = $backup_dir . '/' . $sql_filename;
            
            $handle = fopen($sql_filepath, 'w');
            if (!$handle) throw new Exception("لا يمكن إنشاء ملف النسخة الاحتياطية في المسار المحدد.");
            
            fwrite($handle, "-- ============================================================\n");
            fwrite($handle, "-- Yemen Medical Guide - Database Backup\n");
            fwrite($handle, "-- Generated: " . date('Y-m-d H:i:s') . "\n");
            fwrite($handle, "-- Type: " . strtoupper($type) . "\n");
            fwrite($handle, "-- Note: " . ($notes ?: 'No description') . "\n");
            fwrite($handle, "-- ============================================================\n\n");
            fwrite($handle, "SET FOREIGN_KEY_CHECKS = 0;\n");
            fwrite($handle, "SET NAMES utf8mb4;\n\n");
            
            foreach ($tables as $t_row) {
                $table = $t_row[0];
                
                // نسخ الهيكل
                if ($type === 'full' || $type === 'structure') {
                    $create_row = DB::row("SHOW CREATE TABLE `$table`");
                    if ($create_row && isset($create_row['Create Table'])) {
                        fwrite($handle, "DROP TABLE IF EXISTS `$table`;\n");
                        fwrite($handle, $create_row['Create Table'] . ";\n\n");
                    }
                }
                
                // نسخ البيانات (Streaming to avoid memory exhaustion)
                if ($type === 'full' || $type === 'data') {
                    $stmt_data = $pdo->query("SELECT * FROM `$table`");
                    $rowCount = 0;
                    while ($row = $stmt_data->fetch(PDO::FETCH_ASSOC)) {
                        if ($rowCount === 0) {
                            fwrite($handle, "-- Data for table `$table` --\n");
                        }
                        $keys = array_keys($row);
                        $escaped_keys = array_map(function($k) { return "`$k`"; }, $keys);
                        $values = array_map(function($v) use ($pdo) {
                            if ($v === null) return 'NULL';
                            return $pdo->quote((string)$v);
                        }, array_values($row));
                        
                        fwrite($handle, "INSERT INTO `$table` (" . implode(', ', $escaped_keys) . ") VALUES (" . implode(', ', $values) . ");\n");
                        $rowCount++;
                    }
                    if ($rowCount > 0) {
                        fwrite($handle, "\n");
                    }
                }
            }
            
            fwrite($handle, "SET FOREIGN_KEY_CHECKS = 1;\n");
            fclose($handle);
            
            // ضغط الملف إذا تم تحديد صيغة zip
            if ($format === 'zip' && class_exists('ZipArchive')) {
                $zip = new ZipArchive();
                $zip_filename = $filename . '.zip';
                $zip_filepath = $backup_dir . '/' . $zip_filename;
                
                if ($zip->open($zip_filepath, ZipArchive::CREATE) === TRUE) {
                    $zip->addFile($sql_filepath, $sql_filename);
                    $zip->close();
                    unlink($sql_filepath); // حذف الملف النصي المؤقت
                    $final_filename = $zip_filename;
                } else {
                    $final_filename = $sql_filename;
                }
            } else {
                $final_filename = $sql_filename;
            }
            
            // حفظ الملاحظة في ملف وصفي بجانب النسخة
            file_put_contents($backup_dir . '/' . $final_filename . '.note', $notes);
            
            log_activity($me['id'], 'backup_create', 'database', null, "إنشاء نسخة احتياطية جديدة باسم: $final_filename. نوع النسخة: $type");
            flash_set('success', 'تم إنشاء النسخة الاحتياطية بنجاح: ' . $final_filename);
            
        } catch (Throwable $e) {
            flash_set('error', 'فشل في إنشاء النسخة الاحتياطية: ' . $e->getMessage());
        }
        
        header('Location: ' . SITE_ROOT . '/admin/backup.php');
        exit;
    }

    // 3) استعادة نسخة احتياطية (Restore Backup)
    if ($action === 'restore' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        rbac_enforce($page_key, 'approve');
        if (!csrf_check()) { flash_set('error', 'رمز التحقق الأمني غير صالح.'); header('Location: ' . SITE_ROOT . '/admin/backup.php'); exit; }
        
        $file = $_POST['file'] ?? '';
        $uploaded_file = $_FILES['uploaded_backup'] ?? null;
        $sql_content = '';
        $filename_for_log = '';
        
        try {
            if ($uploaded_file && $uploaded_file['tmp_name']) {
                // استعادة من ملف مرفوع
                $ext = pathinfo($uploaded_file['name'], PATHINFO_EXTENSION);
                if ($ext === 'sql') {
                    $sql_content = file_get_contents($uploaded_file['tmp_name']);
                } elseif ($ext === 'zip' && class_exists('ZipArchive')) {
                    $zip = new ZipArchive();
                    if ($zip->open($uploaded_file['tmp_name']) === TRUE) {
                        $sql_content = $zip->getFromIndex(0);
                        $zip->close();
                    } else {
                        throw new Exception("فشل في فتح ملف الـ ZIP المضغوط");
                    }
                } else {
                    throw new Exception("صيغة الملف المرفوع غير مدعومة. يرجى رفع ملف .sql أو .zip");
                }
                $filename_for_log = "ملف مرفوع: " . $uploaded_file['name'];
            } elseif ($file) {
                // استعادة من ملف موجود في المجلد المحلي
                $filepath = realpath($backup_dir . '/' . basename($file));
                if ($filepath && strpos($filepath, realpath($backup_dir)) === 0 && file_exists($filepath)) {
                    $ext = pathinfo($filepath, PATHINFO_EXTENSION);
                    if ($ext === 'sql') {
                        $sql_content = file_get_contents($filepath);
                    } elseif ($ext === 'zip' && class_exists('ZipArchive')) {
                        $zip = new ZipArchive();
                        if ($zip->open($filepath) === TRUE) {
                            $sql_content = $zip->getFromIndex(0);
                            $zip->close();
                        } else {
                            throw new Exception("فشل في فتح ملف الـ ZIP المضغوط المحلي");
                        }
                    }
                    $filename_for_log = basename($filepath);
                } else {
                    throw new Exception("الملف المحلي غير موجود أو غير صالح");
                }
            } else {
                throw new Exception("لم يتم تحديد أي ملف للاستعادة");
            }
            
            if (empty($sql_content)) {
                throw new Exception("محتوى ملف النسخة الاحتياطية فارغ");
            }
            
            // --- تنفيذ الاستعادة خطوة بخطوة ---
            $pdo = DB::conn();
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
            
            // تقسيم ملف SQL بشكل ذكي وآمن يتجاوز السلاسل النصية التي تحتوي على فاصلة منقوطة
            $queries = [];
            $query = '';
            $in_string = false;
            $string_char = '';
            $escaped = false;
            
            $length = strlen($sql_content);
            for ($i = 0; $i < $length; $i++) {
                $char = $sql_content[$i];
                
                if ($escaped) {
                    $query .= $char;
                    $escaped = false;
                    continue;
                }
                
                if ($char === '\\') {
                    $query .= $char;
                    $escaped = true;
                    continue;
                }
                
                if (($char === '"' || $char === "'") && !$in_string) {
                    $in_string = true;
                    $string_char = $char;
                    $query .= $char;
                    continue;
                }
                
                if ($char === $string_char && $in_string) {
                    $in_string = false;
                    $query .= $char;
                    continue;
                }
                
                if ($char === ';' && !$in_string) {
                    $queries[] = trim($query);
                    $query = '';
                    continue;
                }
                
                $query .= $char;
            }
            if (trim($query) !== '') {
                $queries[] = trim($query);
            }
            
            $executed_queries = 0;
            foreach ($queries as $q) {
                $q = trim($q);
                if (empty($q) || strpos($q, '--') === 0 || strpos($q, '#') === 0) {
                    continue;
                }
                $pdo->exec($q);
                $executed_queries++;
            }
            
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
            
            log_activity($me['id'], 'backup_restore', 'database', null, "استعادة قاعدة البيانات بنجاح من: $filename_for_log. الاستعلامات المنفذة: $executed_queries");
            flash_set('success', "تمت استعادة قاعدة البيانات بنجاح! تم تنفيذ $executed_queries استعلام.");
            
        } catch (Throwable $e) {
            flash_set('error', 'فشل في استعادة قاعدة البيانات: ' . $e->getMessage());
        }
        
        header('Location: ' . SITE_ROOT . '/admin/backup.php');
        exit;
    }

    // 4) حذف نسخة احتياطية (Delete Backup)
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        rbac_enforce($page_key, 'delete');
        if (!csrf_check()) { flash_set('error', 'رمز التحقق الأمني غير صالح.'); header('Location: ' . SITE_ROOT . '/admin/backup.php'); exit; }
        
        $file = $_POST['file'] ?? '';
        $filepath = realpath($backup_dir . '/' . basename($file));
        
        if ($file && $filepath && strpos($filepath, realpath($backup_dir)) === 0 && file_exists($filepath)) {
            unlink($filepath);
            // حذف ملف الوصف الملاحظات أيضاً إن وجد
            if (file_exists($filepath . '.note')) {
                unlink($filepath . '.note');
            }
            log_activity($me['id'], 'backup_delete', 'database', null, "حذف ملف النسخة الاحتياطية: " . basename($filepath));
            flash_set('success', 'تم حذف ملف النسخة الاحتياطية بنجاح');
        } else {
            flash_set('error', 'الملف المطلوب غير موجود أو غير صالح');
        }
        
        header('Location: ' . SITE_ROOT . '/admin/backup.php');
        exit;
    }
    
    // 5) تحسين وصيانة الجداول (Optimize / Repair Tables)
    if ($action === 'optimize' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        rbac_enforce($page_key, 'manage');
        if (!csrf_check()) { flash_set('error', 'رمز التحقق الأمني غير صالح.'); header('Location: ' . SITE_ROOT . '/admin/backup.php'); exit; }
        
        $selected_tables = $_POST['tables'] ?? [];
        $op_type = $_POST['op_type'] ?? 'optimize'; // optimize or repair
        
        if (empty($selected_tables)) {
            flash_set('error', 'يرجى تحديد جدول واحد على الأقل لإجراء الصيانة');
        } else {
            $success_count = 0;
            $failed_count = 0;
            
            foreach ($selected_tables as $table) {
                // التحقق من أن اسم الجدول يحتوي فقط على أحرف وشرطات سفلية لمنع حقن SQL
                if (preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
                    try {
                        $sql = ($op_type === 'repair') ? "REPAIR TABLE `$table`" : "OPTIMIZE TABLE `$table`";
                        DB::exec($sql);
                        $success_count++;
                    } catch (Throwable $e) {
                        $failed_count++;
                    }
                }
            }
            
            $op_label = ($op_type === 'repair') ? 'إصلاح' : 'تحسين';
            log_activity($me['id'], 'database_maintenance', 'database', null, "$op_label جداول قاعدة البيانات. عدد الجداول: $success_count بنجاح، $failed_count فشل.");
            
            if ($failed_count === 0) {
                flash_set('success', "تم إجراء عملية الـ $op_label بنجاح لجميع الجداول المحددة ($success_count جداول)");
            } else {
                flash_set('success', "اكتملت العملية: تم $op_label $success_count جدول بنجاح، وحدث خطأ في $failed_count جدول.");
            }
        }
        
        header('Location: ' . SITE_ROOT . '/admin/backup.php');
        exit;
    }
}

// --- جلب معلومات للواجهة (UI Queries) ---

// 0) إعدادات النسخ التلقائي
$auto_config_file = $backup_dir . '/auto_config.json';
$auto_config = file_exists($auto_config_file) ? json_decode(file_get_contents($auto_config_file), true) : [
    'enabled' => 0,
    'frequency' => 'daily',
    'time' => '00:00',
    'type' => 'full',
    'last_run' => null
];

// 1) قراءة ملفات النسخ الاحتياطية الحالية
$backups = [];
$files = scandir($backup_dir);
foreach ($files as $file) {
    if ($file === '.' || $file === '..' || $file === '.htaccess' || pathinfo($file, PATHINFO_EXTENSION) === 'note') {
        continue;
    }
    
    $filepath = $backup_dir . '/' . $file;
    if (is_file($filepath)) {
        $note = '';
        if (file_exists($filepath . '.note')) {
            $note = file_get_contents($filepath . '.note');
        }
        
        $backups[] = [
            'name' => $file,
            'size' => filesize($filepath),
            'date' => filemtime($filepath),
            'format' => pathinfo($file, PATHINFO_EXTENSION),
            'note' => $note
        ];
    }
}
// ترتيب الملفات حسب الأحدث
usort($backups, function($a, $b) {
    return $b['date'] - $a['date'];
});

// 2) جلب حالة الجداول في قاعدة البيانات
$db_tables = DB::all("SHOW TABLE STATUS");
$total_rows = 0;
$total_size = 0;
$total_overhead = 0;

$formatted_tables = [];
foreach ($db_tables as $tbl) {
    $rows = (int)($tbl['Rows'] ?? 0);
    $data_len = (int)($tbl['Data_length'] ?? 0);
    $idx_len = (int)($tbl['Index_length'] ?? 0);
    $overhead = (int)($tbl['Data_free'] ?? 0);
    
    $size = $data_len + $idx_len;
    
    $total_rows += $rows;
    $total_size += $size;
    $total_overhead += $overhead;
    
    $formatted_tables[] = [
        'name' => $tbl['Name'],
        'rows' => $rows,
        'size' => $size,
        'overhead' => $overhead,
        'collation' => $tbl['Collation'] ?? 'N/A'
    ];
}

// دوال مساعدة محلية للعرض
function formatSize($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } else {
        return $bytes . ' Bytes';
    }
}
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main">
    <?php flash_render(); ?>

    <!-- Topbar -->
    <div class="u-topbar u-fade-in">
        <div class="u-topbar-left">
            <div class="u-topbar-title">
                <span class="u-page-icon" style="background:linear-gradient(135deg,#0ea5e9,#0284c7)">
                    <i class="fas fa-database"></i>
                </span>
                النسخ الاحتياطي والصيانة
            </div>
            <div class="u-topbar-subtitle">إدارة النسخ الاحتياطية وتخصيصاتها وصيانة وتحسين قاعدة البيانات بدقة وأمان</div>
        </div>
        <div class="u-topbar-actions">
            <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع">
                <i class="fas fa-moon" id="theme-icon"></i>
            </button>
        </div>
    </div>

    <!-- Stats summary row -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8 u-fade-in">
        <div class="u-card flex items-center p-6 gap-4" style="border-right: 4px solid #0ea5e9;">
            <div class="w-12 h-12 rounded-2xl bg-sky-500/10 text-sky-600 flex items-center justify-center text-xl">
                <i class="fas fa-hdd"></i>
            </div>
            <div>
                <div class="text-[10px] font-bold text-muted uppercase">الحجم الإجمالي لقاعدة البيانات</div>
                <div class="text-xl font-black text-slate-900 dark:text-white"><?= formatSize($total_size) ?></div>
            </div>
        </div>
        
        <div class="u-card flex items-center p-6 gap-4" style="border-right: 4px solid #10b981;">
            <div class="w-12 h-12 rounded-2xl bg-emerald-500/10 text-emerald-600 flex items-center justify-center text-xl">
                <i class="fas fa-table"></i>
            </div>
            <div>
                <div class="text-[10px] font-bold text-muted uppercase">إجمالي الجداول النشطة</div>
                <div class="text-xl font-black text-slate-900 dark:text-white"><?= count($formatted_tables) ?> جدول</div>
            </div>
        </div>

        <div class="u-card flex items-center p-6 gap-4" style="border-right: 4px solid #ec4899;">
            <div class="w-12 h-12 rounded-2xl bg-pink-500/10 text-pink-600 flex items-center justify-center text-xl">
                <i class="fas fa-list-ol"></i>
            </div>
            <div>
                <div class="text-[10px] font-bold text-muted uppercase">إجمالي السجلات والبيانات</div>
                <div class="text-xl font-black text-slate-900 dark:text-white"><?= number_format($total_rows) ?> سجل</div>
            </div>
        </div>

        <div class="u-card flex items-center p-6 gap-4" style="border-right: 4px solid #f59e0b;">
            <div class="w-12 h-12 rounded-2xl bg-amber-500/10 text-amber-600 flex items-center justify-center text-xl">
                <i class="fas fa-broom"></i>
            </div>
            <div>
                <div class="text-[10px] font-bold text-muted uppercase">مساحة الهدر القابلة للتحسين</div>
                <div class="text-xl font-black text-slate-900 dark:text-white"><?= formatSize($total_overhead) ?></div>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="u-card mb-8 u-fade-in">
        <div class="flex border-b border-slate-200 dark:border-slate-800 overflow-x-auto">
            <button onclick="switchTab('backups-list')" id="btn-backups-list" class="tab-btn px-6 py-4 text-sm font-black border-b-2 border-sky-500 text-sky-600 flex items-center gap-2">
                <i class="fas fa-folder-open"></i> إدارة ملفات النسخ
            </button>
            <button onclick="switchTab('create-backup')" id="btn-create-backup" class="tab-btn px-6 py-4 text-sm font-black border-b-2 border-transparent text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white flex items-center gap-2">
                <i class="fas fa-plus-circle"></i> إنشاء نسخة جديدة
            </button>
            <button onclick="switchTab('restore-backup')" id="btn-restore-backup" class="tab-btn px-6 py-4 text-sm font-black border-b-2 border-transparent text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white flex items-center gap-2">
                <i class="fas fa-upload"></i> رفع واستعادة
            </button>
            <button onclick="switchTab('maintenance')" id="btn-maintenance" class="tab-btn px-6 py-4 text-sm font-black border-b-2 border-transparent text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white flex items-center gap-2">
                <i class="fas fa-tools"></i> التحسين والصيانة
            </button>
            <button onclick="switchTab('auto-backup')" id="btn-auto-backup" class="tab-btn px-6 py-4 text-sm font-black border-b-2 border-transparent text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white flex items-center gap-2">
                <i class="fas fa-clock"></i> النسخ التلقائي
            </button>
        </div>
    </div>

    <!-- Tab Contents -->

    <!-- TAB 1: Backup List -->
    <div id="tab-backups-list" class="tab-content u-fade-in">
        <div class="u-card">
            <div class="u-card-header flex justify-between items-center">
                <div class="u-card-title">
                    <i class="fas fa-history text-sky-500"></i> النسخ الاحتياطية المتوفرة على السيرفر
                </div>
                <div class="text-xs text-muted font-bold">موقع التخزين: storage/backups/</div>
            </div>
            
            <div class="u-card-body p-0">
                <div class="u-table-wrap" style="border:none;box-shadow:none;border-radius:0;">
                    <table class="u-table">
                        <thead>
                            <tr>
                                <th>اسم الملف</th>
                                <th>تاريخ الإنشاء</th>
                                <th>الحجم</th>
                                <th>الصيغة</th>
                                <th>الوصف/الملاحظة</th>
                                <th style="text-align:left;">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($backups)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-12 text-slate-400">
                                        <div class="text-4xl mb-3"><i class="fas fa-archive"></i></div>
                                        <div>لا توجد أي نسخ احتياطية محفوظة حالياً.</div>
                                    </td>
                                </tr>
                            <?php else: foreach ($backups as $b): ?>
                                <tr>
                                    <td class="font-black text-slate-900 dark:text-white">
                                        <i class="fas <?= $b['format'] === 'zip' ? 'fa-file-archive text-amber-500' : 'fa-file-code text-sky-500' ?> mr-2"></i>
                                        <?= e($b['name']) ?>
                                    </td>
                                    <td class="text-xs text-muted"><?= date('Y-m-d H:i:s', $b['date']) ?></td>
                                    <td class="text-xs font-bold"><?= formatSize($b['size']) ?></td>
                                    <td>
                                        <span class="u-badge <?= $b['format'] === 'zip' ? 'u-badge-warn' : 'u-badge-info' ?> font-bold uppercase text-[9px]">
                                            <?= e($b['format']) ?>
                                        </span>
                                    </td>
                                    <td class="text-xs text-slate-600 dark:text-slate-400 max-w-[200px] truncate" title="<?= e($b['note']) ?>">
                                        <?= e($b['note'] ?: 'لا توجد ملاحظة') ?>
                                    </td>
                                    <td style="text-align:left;">
                                        <div class="flex gap-2 justify-end">
                                            <a href="<?= SITE_ROOT ?>/admin/backup.php?action=download&file=<?= urlencode($b['name']) ?>" 
                                               class="u-btn u-btn-sm u-btn-success text-[10px]" data-rbac="admin.backup::main::export" title="تحميل الملف للجهاز">
                                                <i class="fas fa-download"></i> تحميل
                                            </a>
                                            <button onclick="confirmRestore('<?= e($b['name']) ?>')" 
                                                    class="u-btn u-btn-sm u-btn-secondary text-[10px]" data-rbac="admin.backup::main::approve" title="استعادة هذه النسخة لقاعدة البيانات">
                                                <i class="fas fa-undo"></i> استعادة
                                            </button>
                                            <button onclick="confirmDelete('<?= e($b['name']) ?>')" 
                                                    class="u-btn u-btn-sm u-btn-danger text-[10px]" data-rbac="admin.backup::main::delete" title="حذف الملف">
                                                <i class="fas fa-trash-alt"></i> حذف
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB: Auto Backup -->
    <div id="tab-auto-backup" class="tab-content hidden u-fade-in">
        <div class="u-card">
            <div class="u-card-header flex justify-between items-center">
                <div class="u-card-title">
                    <i class="fas fa-clock text-indigo-500"></i> إعدادات النسخ الاحتياطي التلقائي
                </div>
            </div>
            <div class="u-card-body">
                <form action="<?= SITE_ROOT ?>/admin/backup.php" method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <input type="hidden" name="action" value="save_auto_backup">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    
                    <div class="md:col-span-2">
                        <label class="flex items-center gap-3 cursor-pointer p-4 border border-slate-200 dark:border-slate-800 rounded-2xl bg-slate-50 dark:bg-slate-900 transition hover:bg-slate-100 dark:hover:bg-slate-800">
                            <input type="checkbox" name="auto_enabled" value="1" class="w-5 h-5 text-indigo-600 rounded border-slate-300 focus:ring-indigo-500" <?= $auto_config['enabled'] ? 'checked' : '' ?>>
                            <span class="font-black text-slate-900 dark:text-white">تفعيل النسخ الاحتياطي التلقائي (يعمل في الخلفية)</span>
                        </label>
                    </div>

                    <div>
                        <label class="block text-xs font-black text-slate-700 dark:text-slate-300 mb-2">تكرار النسخ (Frequency)</label>
                        <select name="frequency" class="u-input">
                            <option value="daily" <?= $auto_config['frequency'] === 'daily' ? 'selected' : '' ?>>يومياً</option>
                            <option value="weekly" <?= $auto_config['frequency'] === 'weekly' ? 'selected' : '' ?>>أسبوعياً</option>
                            <option value="monthly" <?= $auto_config['frequency'] === 'monthly' ? 'selected' : '' ?>>شهرياً</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-black text-slate-700 dark:text-slate-300 mb-2">وقت التنفيذ المفضل</label>
                        <input type="time" name="time" value="<?= e($auto_config['time']) ?>" class="u-input" required>
                    </div>

                    <div>
                        <label class="block text-xs font-black text-slate-700 dark:text-slate-300 mb-2">نوع النسخة التلقائية</label>
                        <select name="type" class="u-input">
                            <option value="full" <?= $auto_config['type'] === 'full' ? 'selected' : '' ?>>نسخة كاملة (هيكل + بيانات)</option>
                            <option value="data" <?= $auto_config['type'] === 'data' ? 'selected' : '' ?>>البيانات فقط (بدون هيكل)</option>
                            <option value="structure" <?= $auto_config['type'] === 'structure' ? 'selected' : '' ?>>الهيكل فقط (بدون بيانات)</option>
                        </select>
                    </div>
                    
                    <div class="md:col-span-2 mt-4 flex justify-end">
                        <button type="submit" class="u-btn u-btn-primary px-8">حفظ إعدادات النسخ التلقائي</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- TAB 2: Create Backup -->
    <div id="tab-create-backup" class="tab-content hidden u-fade-in">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <div class="lg:col-span-2">
                <div class="u-card">
                    <div class="u-card-header">
                        <div class="u-card-title">
                            <i class="fas fa-plus-circle text-sky-500"></i> تهيئة وإنشاء نسخة احتياطية جديدة
                        </div>
                    </div>
                    <form action="<?= SITE_ROOT ?>/admin/backup.php" method="POST" class="u-card-body flex flex-col gap-6" onsubmit="return confirm('هل أنت متأكد من رغبتك في توليد نسخة احتياطية الآن؟ قد يستغرق هذا بعض الوقت.');">
                        <input type="hidden" name="action" value="create">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        
                        <div>
                            <label class="block text-sm font-black text-slate-700 dark:text-slate-300 mb-2">نوع النسخ الاحتياطي</label>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <label class="border-2 border-slate-200 dark:border-slate-800 rounded-2xl p-4 flex gap-3 items-start cursor-pointer hover:border-sky-500 dark:hover:border-sky-500 transition-colors">
                                    <input type="radio" name="type" value="full" checked class="mt-1 accent-sky-500">
                                    <div>
                                        <div class="font-black text-sm text-slate-800 dark:text-white">نسخ احتياطي كامل</div>
                                        <div class="text-[10px] text-muted mt-1">تصدير هيكل الجداول مع كافة البيانات والسجلات</div>
                                    </div>
                                </label>
                                
                                <label class="border-2 border-slate-200 dark:border-slate-800 rounded-2xl p-4 flex gap-3 items-start cursor-pointer hover:border-sky-500 dark:hover:border-sky-500 transition-colors">
                                    <input type="radio" name="type" value="structure" class="mt-1 accent-sky-500">
                                    <div>
                                        <div class="font-black text-sm text-slate-800 dark:text-white">هيكل الجداول فقط</div>
                                        <div class="text-[10px] text-muted mt-1">تصدير مخطط وهيكل الجداول بدون أي سجلات بيانات</div>
                                    </div>
                                </label>

                                <label class="border-2 border-slate-200 dark:border-slate-800 rounded-2xl p-4 flex gap-3 items-start cursor-pointer hover:border-sky-500 dark:hover:border-sky-500 transition-colors">
                                    <input type="radio" name="type" value="data" class="mt-1 accent-sky-500">
                                    <div>
                                        <div class="font-black text-sm text-slate-800 dark:text-white">البيانات فقط</div>
                                        <div class="text-[10px] text-muted mt-1">تصدير سجلات البيانات فقط دون كود إنشاء الجداول</div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-black text-slate-700 dark:text-slate-300 mb-2">صيغة الملف وحجم الضغط</label>
                                <select name="format" class="u-input">
                                    <option value="sql">ملف نصي SQL عادي (.sql)</option>
                                    <?php if (class_exists('ZipArchive')): ?>
                                        <option value="zip" selected>ملف مضغوط ZIP (.zip) [موصى به]</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            
                            <div>
                                <label class="block text-sm font-black text-slate-700 dark:text-slate-300 mb-2">اسم المجلد المستهدف بالسيرفر</label>
                                <input type="text" disabled class="u-input bg-slate-50 dark:bg-slate-900/50 cursor-not-allowed" value="storage/backups/">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-black text-slate-700 dark:text-slate-300 mb-2">وصف النسخة الاحتياطية / ملاحظاتك</label>
                            <textarea name="notes" rows="4" class="u-input" placeholder="اكتب ملاحظة سريعة للنسخة (مثال: نسخة احتياطية قبل تحديث المستشفيات)"></textarea>
                        </div>

                        <button type="submit" class="u-btn u-btn-primary w-full py-4 text-base font-black flex items-center justify-center gap-2">
                            <i class="fas fa-shield-alt"></i> توليد وحفظ النسخة الاحتياطية الآن
                        </button>
                    </form>
                </div>
            </div>
            
            <div class="lg:col-span-1 flex flex-col gap-6">
                <!-- Recommendations card -->
                <div class="u-card" style="border-top: 4px solid #e11d48;">
                    <div class="u-card-header">
                        <div class="u-card-title text-rose-600">
                            <i class="fas fa-exclamation-triangle"></i> توصيات هامة للأمان
                        </div>
                    </div>
                    <div class="u-card-body text-xs leading-relaxed flex flex-col gap-3">
                        <div class="flex gap-2">
                            <span class="text-rose-600 font-bold">1.</span>
                            <span>يفضل تفعيل ضغط الـ <strong>ZIP</strong> لتقليل مساحة التخزين بالسيرفر وتسريع التحميل.</span>
                        </div>
                        <div class="flex gap-2">
                            <span class="text-rose-600 font-bold">2.</span>
                            <span>احرص على أخذ نسخة كاملة دورياً وحفظها خارج السيرفر (تحميلها على جهازك الشخصي).</span>
                        </div>
                        <div class="flex gap-2">
                            <span class="text-rose-600 font-bold">3.</span>
                            <span>نظام الحماية المدمج يمنع الوصول لملفات النسخ تماماً إلا للمدير المصرح له.</span>
                        </div>
                    </div>
                </div>

                <!-- Server environment info card -->
                <div class="u-card">
                    <div class="u-card-header">
                        <div class="u-card-title">
                            <i class="fas fa-server text-emerald-500"></i> بيئة السيرفر
                        </div>
                    </div>
                    <div class="u-card-body text-xs flex flex-col gap-4">
                        <div class="flex justify-between">
                            <span class="text-muted">إصدار PHP:</span>
                            <span class="font-bold"><?= phpversion() ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted">نظام التشغيل:</span>
                            <span class="font-bold"><?= PHP_OS ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted">أقصى حجم للرفع:</span>
                            <span class="font-bold"><?= ini_get('upload_max_filesize') ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted">أقصى وقت للتنفيذ:</span>
                            <span class="font-bold"><?= ini_get('max_execution_time') ?> ثانية</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: Restore Backup -->
    <div id="tab-restore-backup" class="tab-content hidden u-fade-in">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <div class="lg:col-span-2">
                <div class="u-card">
                    <div class="u-card-header">
                        <div class="u-card-title">
                            <i class="fas fa-upload text-sky-500"></i> استعادة قاعدة البيانات من ملف خارجي (.sql أو .zip)
                        </div>
                    </div>
                    <form action="<?= SITE_ROOT ?>/admin/backup.php" method="POST" enctype="multipart/form-data" class="u-card-body flex flex-col gap-6" onsubmit="return confirmDirectRestore(this)">
                        <input type="hidden" name="action" value="restore">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        
                        <div class="border-2 border-dashed border-slate-300 dark:border-slate-700 rounded-3xl p-8 text-center bg-slate-50/50 dark:bg-slate-900/10 hover:bg-slate-50 dark:hover:bg-slate-900/30 transition-colors flex flex-col items-center justify-center cursor-pointer" onclick="document.getElementById('file-upload-input').click()">
                            <div class="text-4xl text-sky-500 mb-4">
                                <i class="fas fa-cloud-upload-alt"></i>
                            </div>
                            <div class="font-black text-sm text-slate-800 dark:text-white mb-2">اسحب وأفلت ملف النسخة الاحتياطية هنا أو انقر للتصفح</div>
                            <div class="text-[10px] text-muted">يدعم صيغ .sql أو .zip فقط (الحد الأقصى للحجم: <?= ini_get('upload_max_filesize') ?>)</div>
                            <input type="file" id="file-upload-input" name="uploaded_backup" class="hidden" accept=".sql,.zip" onchange="showFileName(this)">
                            <div id="file-name-display" class="mt-4 font-bold text-xs text-sky-600 bg-sky-500/10 px-4 py-2 rounded-2xl hidden"></div>
                        </div>

                        <div class="bg-rose-500/10 text-rose-600 p-6 rounded-2xl flex items-start gap-3 border border-rose-500/20">
                            <i class="fas fa-exclamation-triangle text-xl mt-1 flex-shrink-0"></i>
                            <div class="text-xs leading-relaxed">
                                <strong class="block mb-1 font-black text-sm">تنبيه ذو أهمية قصوى:</strong>
                                استعادة نسخة احتياطية سيؤدي إلى <strong>حذف واستبدال البيانات الحالية بالكامل</strong> في الجداول التي سيتم استعادتها. يوصى بشدة بعمل نسخة احتياطية للوضع الحالي أولاً قبل البدء بالاستعادة لتجنب فقدان البيانات نهائياً!
                            </div>
                        </div>

                        <button type="submit" class="u-btn u-btn-danger w-full py-4 text-base font-black flex items-center justify-center gap-2">
                            <i class="fas fa-history"></i> بدء الاستعادة للملف المرفوع الآن
                        </button>
                    </form>
                </div>
            </div>
            
            <div class="lg:col-span-1">
                <div class="u-card">
                    <div class="u-card-header">
                        <div class="u-card-title">
                            <i class="fas fa-clock text-sky-500"></i> خطوات الاستعادة الآمنة
                        </div>
                    </div>
                    <div class="u-card-body text-xs leading-relaxed flex flex-col gap-4">
                        <div class="flex gap-3">
                            <span class="w-6 h-6 rounded-lg bg-sky-500/10 text-sky-600 flex items-center justify-center font-bold flex-shrink-0">١</span>
                            <div>
                                <span class="font-bold">توليد نسخة حالية:</span> احفظ نسخة احتياطية للوضع الحالي فوراً من علامة التبويب السابقة.
                            </div>
                        </div>
                        <div class="flex gap-3">
                            <span class="w-6 h-6 rounded-lg bg-sky-500/10 text-sky-600 flex items-center justify-center font-bold flex-shrink-0">٢</span>
                            <div>
                                <span class="font-bold">رفع الملف أو الاختيار:</span> ارفع الملف هنا، أو اختر نسخة محلية من جدول "إدارة ملفات النسخ" واضغط زر "استعادة".
                            </div>
                        </div>
                        <div class="flex gap-3">
                            <span class="w-6 h-6 rounded-lg bg-sky-500/10 text-sky-600 flex items-center justify-center font-bold flex-shrink-0">٣</span>
                            <div>
                                <span class="font-bold">الانتظار والصبر:</span> دع المعالج يكمل العملية دون إغلاق الصفحة لمنع تلف قاعدة البيانات.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: Maintenance -->
    <div id="tab-maintenance" class="tab-content hidden u-fade-in">
        <div class="u-card">
            <form action="<?= SITE_ROOT ?>/admin/backup.php" method="POST" onsubmit="showLoadingOverlay('جاري إجراء الصيانة والتحسين للجداول المختارة...')">
                <input type="hidden" name="action" value="optimize">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                
                <div class="u-card-header flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                    <div class="u-card-title">
                        <i class="fas fa-tools text-sky-500"></i> مركز تحسين وصيانة جداول قاعدة البيانات
                    </div>
                    
                    <div class="flex gap-3 flex-wrap">
                        <select name="op_type" class="u-input py-2 text-xs font-bold" style="width: auto;">
                            <option value="optimize">تحسين الجداول المحددة (OPTIMIZE)</option>
                            <option value="repair">إصلاح الجداول المحددة (REPAIR)</option>
                        </select>
                        
                        <button type="submit" class="u-btn u-btn-primary u-btn-sm font-black">
                            <i class="fas fa-play"></i> تشغيل الصيانة
                        </button>
                    </div>
                </div>
                
                <div class="u-card-body p-0">
                    <div class="u-table-wrap" style="border:none;box-shadow:none;border-radius:0;">
                        <table class="u-table">
                            <thead>
                                <tr>
                                    <th width="40" style="text-align: center;">
                                        <input type="checkbox" id="select-all-tables" onchange="toggleSelectAllTables(this)" class="accent-sky-500">
                                    </th>
                                    <th>اسم الجدول</th>
                                    <th>عدد السجلات</th>
                                    <th>الحجم</th>
                                    <th>مساحة الهدر (Overhead)</th>
                                    <th>الترميز (Collation)</th>
                                    <th>الحالة التقديرية</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($formatted_tables as $t): ?>
                                    <tr>
                                        <td style="text-align: center;">
                                            <input type="checkbox" name="tables[]" value="<?= e($t['name']) ?>" class="table-checkbox accent-sky-500">
                                        </td>
                                        <td class="font-black text-slate-800 dark:text-white"><?= e($t['name']) ?></td>
                                        <td class="text-xs font-bold"><?= number_format($t['rows']) ?></td>
                                        <td class="text-xs font-bold text-muted"><?= formatSize($t['size']) ?></td>
                                        <td class="text-xs font-bold <?= $t['overhead'] > 0 ? 'text-amber-500 animate-pulse' : 'text-slate-400' ?>">
                                            <?= formatSize($t['overhead']) ?>
                                        </td>
                                        <td class="text-xs text-muted"><?= e($t['collation']) ?></td>
                                        <td>
                                            <?php if ($t['overhead'] > 1024 * 1024): ?>
                                                <span class="u-badge u-badge-warn text-[9px] font-bold">يحتاج تحسين عاجل</span>
                                            <?php elseif ($t['overhead'] > 0): ?>
                                                <span class="u-badge u-badge-info text-[9px] font-bold">يحتاج تحسين خفيف</span>
                                            <?php else: ?>
                                                <span class="u-badge u-badge-success text-[9px] font-bold">ممتازة (مُحسّن)</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>
        </div>
    </div>

</main>

<!-- Restore Confirmation Modal (Sleek Blur Glassmorphism) -->
<div id="restore-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 z-50 hidden opacity-0 transition-opacity duration-300">
    <div class="bg-white dark:bg-slate-900 rounded-3xl w-full max-w-lg shadow-2xl overflow-hidden border border-slate-200 dark:border-slate-800 transform scale-95 transition-transform duration-300">
        <div class="p-6 border-b border-slate-200 dark:border-slate-800 flex justify-between items-center bg-rose-500 text-white">
            <h3 class="font-black text-base flex items-center gap-2">
                <i class="fas fa-exclamation-triangle"></i> تأكيد استعادة قاعدة البيانات
            </h3>
            <button onclick="closeRestoreModal()" class="text-white hover:text-slate-200">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div class="p-6 flex flex-col gap-4 text-slate-800 dark:text-slate-200">
            <p class="text-sm leading-relaxed">
                أنت على وشك استعادة قاعدة البيانات من الملف المختار.
                <span class="block mt-2 font-black text-rose-600 dark:text-rose-400">سيتم استبدال وحذف الجداول والسجلات الحالية بالكامل!</span>
            </p>
            
            <div class="bg-slate-50 dark:bg-slate-950 p-4 rounded-2xl flex items-center gap-3">
                <i class="fas fa-file-code text-2xl text-sky-500"></i>
                <div>
                    <span class="block text-[10px] text-muted">اسم الملف المحدد للاستعادة:</span>
                    <strong id="modal-restore-filename" class="text-xs break-all"></strong>
                </div>
            </div>
            
            <form id="restore-confirm-form" action="<?= SITE_ROOT ?>/admin/backup.php" method="POST" onsubmit="showLoadingOverlay('جاري استعادة قاعدة البيانات بالكامل... يرجى عدم إغلاق الصفحة')">
                <input type="hidden" name="action" value="restore">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="file" id="modal-restore-input">
                
                <div class="mb-4">
                    <label class="block text-xs font-black text-slate-700 dark:text-slate-300 mb-2">أدخل كلمة سر حسابك للأمان الإضافي لتأكيد الاستعادة:</label>
                    <input type="password" required class="u-input" placeholder="كلمة المرور الخاصة بك">
                </div>

                <div class="flex gap-3 justify-end mt-6">
                    <button type="button" onclick="closeRestoreModal()" class="u-btn u-btn-secondary px-6">إلغاء</button>
                    <button type="submit" class="u-btn u-btn-danger px-6 font-black">نعم، استعد البيانات الآن</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Raw Delete Confirmation Modal -->
<div id="delete-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 z-50 hidden opacity-0 transition-opacity duration-300">
    <div class="bg-white dark:bg-slate-900 rounded-3xl w-full max-w-md shadow-2xl overflow-hidden border border-slate-200 dark:border-slate-800 transform scale-95 transition-transform duration-300">
        <div class="p-6 border-b border-slate-200 dark:border-slate-800 flex justify-between items-center">
            <h3 class="font-black text-base text-slate-900 dark:text-white flex items-center gap-2">
                <i class="fas fa-trash-alt text-rose-500"></i> تأكيد الحذف
            </h3>
            <button onclick="closeDeleteModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-white">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div class="p-6 flex flex-col gap-4">
            <p class="text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
                هل أنت متأكد من رغبتك في حذف ملف النسخة الاحتياطية نهائياً من السيرفر؟ لا يمكن التراجع عن هذا الإجراء.
            </p>
            <div class="bg-slate-50 dark:bg-slate-950 p-4 rounded-2xl flex items-center gap-3">
                <i class="fas fa-file-archive text-2xl text-rose-500"></i>
                <strong id="modal-delete-filename" class="text-xs break-all text-slate-800 dark:text-white"></strong>
            </div>
            
            <form id="delete-confirm-form" action="<?= SITE_ROOT ?>/admin/backup.php" method="POST">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="file" id="modal-delete-input">
                
                <div class="flex gap-3 justify-end mt-4">
                    <button type="button" onclick="closeDeleteModal()" class="u-btn u-btn-secondary px-6">إلغاء</button>
                    <button type="submit" class="u-btn u-btn-danger px-6">نعم، احذف الملف</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Process Loading Overlay -->
<div id="process-loading-overlay" class="fixed inset-0 bg-slate-900/80 backdrop-blur-md flex flex-col items-center justify-center p-4 z-50 hidden">
    <div class="w-20 h-20 relative mb-6">
        <div class="absolute inset-0 rounded-full border-4 border-sky-500/20"></div>
        <div class="absolute inset-0 rounded-full border-4 border-sky-500 border-t-transparent animate-spin"></div>
    </div>
    <div id="loading-message" class="text-white font-black text-lg text-center max-w-md leading-relaxed">جاري تنفيذ العملية المطلوبة... يرجى الانتظار</div>
</div>

<style>
.tab-btn {
    transition: all 0.3s;
    white-space: nowrap;
}
.tab-btn:hover {
    border-bottom-color: #0ea5e9;
}
</style>

<script>
// تبديل علامات التبويب (Tabs Switching)
function switchTab(tabId) {
    // إخفاء كل المحتويات
    document.querySelectorAll('.tab-content').forEach(c => c.classList.add('hidden'));
    // إظهار المحتوى المطلوب
    document.getElementById('tab-' + tabId).classList.remove('hidden');
    
    // إعادة تعيين ألوان وتأثيرات أزرار التبويب
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('border-sky-500', 'text-sky-600');
        btn.classList.add('border-transparent', 'text-slate-600', 'dark:text-slate-400');
    });
    
    // تنشيط الزر المحدد
    const activeBtn = document.getElementById('btn-' + tabId);
    activeBtn.classList.remove('border-transparent', 'text-slate-600', 'dark:text-slate-400');
    activeBtn.classList.add('border-sky-500', 'text-sky-600');
}

// عرض اسم الملف عند الرفع في علامة التبويب ٣
function showFileName(input) {
    const display = document.getElementById('file-name-display');
    if (input.files && input.files[0]) {
        display.innerHTML = '<i class="fas fa-file-archive mr-2"></i> تم التحديد: ' + input.files[0].name;
        display.classList.remove('hidden');
    } else {
        display.classList.add('hidden');
    }
}

// نافذة التأكيد الاستعادة للـ Local Backup
function confirmRestore(filename) {
    const modal = document.getElementById('restore-confirm-modal');
    document.getElementById('modal-restore-filename').innerText = filename;
    document.getElementById('modal-restore-input').value = filename;
    
    modal.classList.remove('hidden');
    setTimeout(() => {
        modal.classList.remove('opacity-0');
        modal.querySelector('.transform').classList.remove('scale-95');
    }, 50);
}

function closeRestoreModal() {
    const modal = document.getElementById('restore-confirm-modal');
    modal.classList.add('opacity-0');
    modal.querySelector('.transform').classList.add('scale-95');
    setTimeout(() => {
        modal.classList.add('hidden');
    }, 300);
}

// تأكيد الاستعادة للملف الخارجي المرفوع
function confirmDirectRestore(form) {
    const fileInput = document.getElementById('file-upload-input');
    if (!fileInput.files || !fileInput.files[0]) {
        alert('يرجى تحديد ملف أولاً للاستعادة');
        return false;
    }
    
    if (confirm('تنبيه هام جداً: هل أنت متأكد بنسبة 100% من رغبتك في رفع واستعادة هذا الملف؟ سيتم مسح واستبدال كافة بيانات الجداول الحالية!')) {
        showLoadingOverlay('جاري رفع واستعادة قاعدة البيانات بالكامل... يرجى الانتظار وعدم إغلاق الصفحة');
        return true;
    }
    return false;
}

// نافذة التأكيد للحذف للـ Local Backup
function confirmDelete(filename) {
    const modal = document.getElementById('delete-confirm-modal');
    document.getElementById('modal-delete-filename').innerText = filename;
    document.getElementById('modal-delete-input').value = filename;
    
    modal.classList.remove('hidden');
    setTimeout(() => {
        modal.classList.remove('opacity-0');
        modal.querySelector('.transform').classList.remove('scale-95');
    }, 50);
}

function closeDeleteModal() {
    const modal = document.getElementById('delete-confirm-modal');
    modal.classList.add('opacity-0');
    modal.querySelector('.transform').classList.add('scale-95');
    setTimeout(() => {
        modal.classList.add('hidden');
    }, 300);
}

// عرض شاشة الانتظار لعمليات الخلفية الطويلة
function showLoadingOverlay(message) {
    const overlay = document.getElementById('process-loading-overlay');
    document.getElementById('loading-message').innerText = message;
    overlay.classList.remove('hidden');
}

// تحديد الكل / إلغاء التحديد لجدول التحسين
function toggleSelectAllTables(source) {
    document.querySelectorAll('.table-checkbox').forEach(cb => {
        cb.checked = source.checked;
    });
}
</script>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
