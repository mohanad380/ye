-- =====================================================================
-- Migration 02: Granular Permissions System (RBAC + ACL Hybrid)
-- =====================================================================
-- ⚠️ هذا الملف يضيف جداول جديدة فقط، لا يعدّل ولا يحذف من الجداول الأصلية
-- يستخدم IF NOT EXISTS لضمان عدم تعارض مع الإعداد الحالي
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1) جدول الصفحات: كل صفحة في النظام يكون لها سجل هنا
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rbac_pages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `key_name` VARCHAR(80) NOT NULL COMMENT 'معرف الصفحة البرمجي مثل: admin.users',
  `title` VARCHAR(150) NOT NULL COMMENT 'العنوان العربي للعرض',
  `path` VARCHAR(255) NOT NULL COMMENT 'المسار النسبي للملف مثل: /admin/users.php',
  `icon` VARCHAR(50) DEFAULT 'fa-file' COMMENT 'أيقونة FontAwesome',
  `category` VARCHAR(60) DEFAULT 'general' COMMENT 'تصنيف: data/operations/admin/public',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_admin` TINYINT(1) NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_page_key` (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2) أقسام الصفحة (Sections) — أجزاء داخل صفحة واحدة
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rbac_page_sections` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `page_id` INT UNSIGNED NOT NULL,
  `key_name` VARCHAR(80) NOT NULL COMMENT 'معرف القسم مثل: stats_cards, users_table',
  `title` VARCHAR(150) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_page_section` (`page_id`, `key_name`),
  CONSTRAINT `fk_section_page` FOREIGN KEY (`page_id`)
      REFERENCES `rbac_pages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3) العمليات داخل الصفحة (Actions) — CRUD وأكثر
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rbac_actions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `page_id` INT UNSIGNED NOT NULL,
  `section_id` INT UNSIGNED DEFAULT NULL COMMENT 'إن كانت العملية ضمن قسم محدد',
  `key_name` VARCHAR(80) NOT NULL COMMENT 'view/create/edit/delete/export/share/approve...',
  `title` VARCHAR(150) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_action` (`page_id`, `section_id`, `key_name`),
  KEY `idx_action_page` (`page_id`),
  CONSTRAINT `fk_action_page` FOREIGN KEY (`page_id`)
      REFERENCES `rbac_pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_action_section` FOREIGN KEY (`section_id`)
      REFERENCES `rbac_page_sections` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4) صلاحيات الأدوار (Role-Action) — ربط الأدوار الموجودة بالعمليات
--    ملاحظة: نستخدم users.role (enum) كاسم الدور لتفادي تعديل الجداول
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rbac_role_actions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_name` VARCHAR(50) NOT NULL COMMENT 'super_admin/admin/moderator/doctor/hospital/user',
  `action_id` INT UNSIGNED NOT NULL,
  `is_allowed` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_role_action` (`role_name`, `action_id`),
  CONSTRAINT `fk_ra_action` FOREIGN KEY (`action_id`)
      REFERENCES `rbac_actions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5) صلاحيات المستخدم الفردية (User-Action overrides)
--    تتغلب على صلاحيات الدور — تسمح بمنح/سحب صلاحية لمستخدم بعينه
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rbac_user_actions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `action_id` INT UNSIGNED NOT NULL,
  `is_allowed` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1=منح صريح، 0=سحب صريح',
  `granted_by` INT DEFAULT NULL COMMENT 'الأدمن الذي منح/سحب الصلاحية',
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_action` (`user_id`, `action_id`),
  KEY `idx_user` (`user_id`),
  CONSTRAINT `fk_ua_action` FOREIGN KEY (`action_id`)
      REFERENCES `rbac_actions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6) سجل تدقيق الصلاحيات
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rbac_audit_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_id` INT DEFAULT NULL COMMENT 'منفذ التغيير',
  `target_user_id` INT DEFAULT NULL,
  `target_role` VARCHAR(50) DEFAULT NULL,
  `action_id` INT UNSIGNED DEFAULT NULL,
  `change_type` ENUM('grant','revoke','reset','role_update') NOT NULL,
  `old_value` TINYINT(1) DEFAULT NULL,
  `new_value` TINYINT(1) DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_actor` (`actor_id`),
  KEY `idx_target` (`target_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- البيانات التأسيسية: الصفحات والعمليات الافتراضية
-- =====================================================================

-- 1) الصفحات
INSERT IGNORE INTO `rbac_pages` (`key_name`, `title`, `path`, `icon`, `category`, `sort_order`, `is_admin`) VALUES
('admin.dashboard',     'لوحة التحكم',         '/admin/dashboard.php',         'fa-chart-pie',       'admin', 1, 1),
('admin.hospitals',     'المستشفيات',          '/admin/hospitals.php',         'fa-hospital',        'data',  2, 1),
('admin.doctors',       'الأطباء',              '/admin/doctors.php',           'fa-user-md',         'data',  3, 1),
('admin.users',         'المستخدمون',          '/admin/users.php',             'fa-users',           'data',  4, 1),
('admin.articles',      'المقالات',             '/admin/articles.php',          'fa-newspaper',       'data',  5, 1),
('admin.appointments',  'المواعيد',             '/admin/appointments.php',      'fa-calendar-check',  'operations', 6, 1),
('admin.reviews',       'التقييمات',            '/admin/reviews.php',           'fa-star',            'operations', 7, 1),
('admin.reports',       'التقارير',             '/admin/reports.php',           'fa-chart-line',      'operations', 8, 1),
('admin.activity_log',  'سجل النشاطات',         '/admin/activity_log.php',      'fa-history',         'operations', 9, 1),
('admin.specialties',   'التخصصات',             '/admin/specialties.php',       'fa-stethoscope',     'data',  10, 1),
('admin.profile',       'الملف الشخصي للأدمن',  '/admin/profile.php',           'fa-user-circle',     'admin', 11, 1),
('admin.permissions',   'إدارة الصلاحيات',      '/admin/manage_permissions.php','fa-shield-halved',   'admin', 12, 1),
('admin.user_perms',    'صلاحيات مستخدم',      '/admin/user_permissions.php',  'fa-key',             'admin', 13, 1),
('admin.export',        'تصدير البيانات',       '/admin/export.php',            'fa-file-export',     'operations', 14, 1),
('admin.share',         'مشاركة مؤقتة',        '/admin/share_temp.php',        'fa-share-alt',       'operations', 15, 1);

-- 2) العمليات الأساسية لكل صفحة (view, create, edit, delete, export, share)
-- نستخدم استعلام للحصول على page_id لكل صفحة ثم إدراج العمليات
INSERT IGNORE INTO `rbac_actions` (`page_id`, `key_name`, `title`)
SELECT p.id, a.key_name, a.title
FROM `rbac_pages` p
CROSS JOIN (
    SELECT 'view'   AS key_name, 'عرض الصفحة'      AS title UNION ALL
    SELECT 'create',                'إضافة جديد'       UNION ALL
    SELECT 'edit',                  'تعديل'             UNION ALL
    SELECT 'delete',                'حذف'               UNION ALL
    SELECT 'export',                'تصدير'             UNION ALL
    SELECT 'share',                 'مشاركة'            UNION ALL
    SELECT 'approve',               'اعتماد/رفض'        UNION ALL
    SELECT 'manage',                'إدارة كاملة'
) a
WHERE p.is_admin = 1;

-- 3) الأقسام الافتراضية لبعض الصفحات (مثال)
INSERT IGNORE INTO `rbac_page_sections` (`page_id`, `key_name`, `title`, `sort_order`)
SELECT p.id, s.key_name, s.title, s.sort_order
FROM `rbac_pages` p
CROSS JOIN (
    SELECT 'stats_cards'  AS key_name, 'بطاقات الإحصائيات' AS title, 1 AS sort_order UNION ALL
    SELECT 'data_table',                'جدول البيانات',                   2 UNION ALL
    SELECT 'filters',                   'أدوات الفلترة',                   3 UNION ALL
    SELECT 'export_bar',                'شريط التصدير',                    4 UNION ALL
    SELECT 'side_panel',                'اللوحة الجانبية',                 5
) s
WHERE p.key_name IN ('admin.dashboard','admin.users','admin.hospitals','admin.doctors','admin.articles','admin.activity_log');

-- 4) الصلاحيات الافتراضية: super_admin يحصل على كل شيء
INSERT IGNORE INTO `rbac_role_actions` (`role_name`, `action_id`, `is_allowed`)
SELECT 'super_admin', id, 1 FROM `rbac_actions`;

-- admin يحصل على كل شيء عدا إدارة الصلاحيات (يمكن تخصيصها لاحقاً)
INSERT IGNORE INTO `rbac_role_actions` (`role_name`, `action_id`, `is_allowed`)
SELECT 'admin', a.id, 1
FROM `rbac_actions` a
JOIN `rbac_pages` p ON p.id = a.page_id
WHERE p.key_name NOT IN ('admin.permissions');

-- moderator يحصل على عرض فقط في الصفحات الإدارية + إدارة المحتوى
INSERT IGNORE INTO `rbac_role_actions` (`role_name`, `action_id`, `is_allowed`)
SELECT 'moderator', a.id, 1
FROM `rbac_actions` a
JOIN `rbac_pages` p ON p.id = a.page_id
WHERE a.key_name IN ('view','edit','approve','export')
  AND p.key_name IN ('admin.dashboard','admin.hospitals','admin.doctors','admin.articles','admin.appointments','admin.reviews','admin.reports','admin.activity_log');

-- doctor: لوحة التحكم وملفه الشخصي فقط
INSERT IGNORE INTO `rbac_role_actions` (`role_name`, `action_id`, `is_allowed`)
SELECT 'doctor', a.id, 1
FROM `rbac_actions` a
JOIN `rbac_pages` p ON p.id = a.page_id
WHERE a.key_name = 'view' AND p.key_name IN ('admin.dashboard','admin.profile','admin.appointments');

-- hospital: مثل doctor + إدارة أطبائه
INSERT IGNORE INTO `rbac_role_actions` (`role_name`, `action_id`, `is_allowed`)
SELECT 'hospital', a.id, 1
FROM `rbac_actions` a
JOIN `rbac_pages` p ON p.id = a.page_id
WHERE a.key_name IN ('view','edit') AND p.key_name IN ('admin.dashboard','admin.profile','admin.doctors','admin.appointments');

-- user: لا صلاحيات إدارية، فقط view على dashboard العام (إن وجد)
-- (لا حاجة لإدراج شيء — سيُرفض افتراضياً)

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- نهاية Migration 02
-- لتطبيقها: قم بتنفيذ هذا الملف في phpMyAdmin بعد استيراد schema.sql الأصلي
-- mysql -u root yemen_medical_directory < migrations/02_permissions_schema.sql
-- =====================================================================
