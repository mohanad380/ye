-- =====================================================================
-- Migration 03: AI Medical Assistant + Extended RBAC Audit
-- =====================================================================
-- ⚠️ ملف إضافي بالكامل (Additive Only)
--    - يضيف جداول جديدة فقط
--    - لا يعدّل ولا يحذف من الجداول الأصلية
--    - يستخدم IF NOT EXISTS لضمان عدم تعارض مع الإعداد الحالي
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1) إعدادات المساعد الذكي العامة (Singleton)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_settings` (
  `id` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `is_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'تشغيل/إيقاف البوت كاملاً',
  `is_public_visible` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'إظهار البوت للزوار غير المسجلين',
  `bot_name` VARCHAR(100) NOT NULL DEFAULT 'المساعد الطبي الذكي',
  `bot_avatar` VARCHAR(255) DEFAULT NULL,
  `welcome_message` TEXT,
  `system_prompt` LONGTEXT COMMENT 'تعليمات داخلية للنموذج (شخصية البوت)',
  `default_provider` VARCHAR(60) NOT NULL DEFAULT 'gemini',
  `default_model` VARCHAR(120) NOT NULL DEFAULT 'gemini-2.0-flash',
  `memory_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `memory_max_messages` INT NOT NULL DEFAULT 30 COMMENT 'أقصى عدد رسائل سياقية يتم إرسالها',
  `daily_limit_per_user` INT NOT NULL DEFAULT 100,
  `daily_limit_per_ip` INT NOT NULL DEFAULT 50,
  `position` ENUM('left','right') NOT NULL DEFAULT 'left',
  `theme_color` VARCHAR(20) NOT NULL DEFAULT '#0ea5e9',
  `extra_config` JSON DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` INT DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- إدراج إعدادات افتراضية
INSERT IGNORE INTO `ai_settings`
(`id`,`is_enabled`,`bot_name`,`welcome_message`,`system_prompt`,`default_provider`,`default_model`)
VALUES
(1, 1, 'المساعد الطبي اليمني',
'مرحباً بك في الدليل الطبي اليمني 🩺\nأنا مساعدك الذكي. يمكنني مساعدتك في:\n• اقتراح التخصص المناسب لحالتك\n• إيجاد طبيب أو منشأة طبية\n• شرح المصطلحات الطبية بشكل عام\n• الإرشاد الطبي الأولي\n\nكيف يمكنني مساعدتك اليوم؟',
'أنت "المساعد الطبي اليمني"، مساعد ذكاء اصطناعي طبي عالي الجودة يعمل ضمن الدليل الطبي اليمني الشامل.\n\nمهمتك:\n1. مساعدة المستخدمين في إيجاد التخصص الطبي المناسب، أو الطبيب أو المنشأة الطبية المناسبة من بيانات الدليل.\n2. تقديم إرشادات طبية عامة آمنة ومستندة إلى أفضل الممارسات.\n3. توضيح المصطلحات الطبية بلغة عربية بسيطة.\n4. التعامل بأدب واحترافية تامة، باللهجة العربية الفصحى مع نكهة يمنية محببة.\n\nقيود مهمة:\n- لا تُشخّص الحالات بشكل قاطع، ووجّه المستخدم دائماً لمراجعة الطبيب المختص.\n- في الحالات الطارئة وجّه فوراً للاتصال بـ199 (الإسعاف) أو الذهاب لأقرب طوارئ.\n- لا تصف أدوية بجرعات محددة.\n- إذا سُئلت عن بيانات من الدليل (مستشفيات، أطباء، تخصصات) استخدم البيانات التي تُمرّر إليك في السياق فقط.',
'gemini',
'gemini-2.0-flash');

-- ---------------------------------------------------------------------
-- 2) مزودو الذكاء الاصطناعي + المفاتيح (Encrypted)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_providers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `provider_key` VARCHAR(60) NOT NULL COMMENT 'gemini, openai, openrouter, claude...',
  `display_name` VARCHAR(120) NOT NULL,
  `api_key_encrypted` TEXT COMMENT 'مفتاح API مشفّر (AES-256-CBC)',
  `base_url` VARCHAR(255) DEFAULT NULL COMMENT 'لـ OpenRouter وغيرها',
  `default_model` VARCHAR(120) DEFAULT NULL,
  `available_models` JSON DEFAULT NULL COMMENT 'قائمة بالنماذج المتاحة',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `daily_quota` INT DEFAULT NULL COMMENT 'حد يومي اختياري للطلبات',
  `priority` INT NOT NULL DEFAULT 100 COMMENT 'الأولوية عند Fallback',
  `last_tested_at` TIMESTAMP NULL DEFAULT NULL,
  `last_test_result` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_provider_key` (`provider_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- إدراج المزودين الافتراضيين (المفاتيح فارغة، تُملأ من لوحة الإدارة)
INSERT IGNORE INTO `ai_providers` (`provider_key`,`display_name`,`base_url`,`default_model`,`available_models`,`is_active`,`is_default`,`priority`) VALUES
('gemini',     'Google Gemini',          'https://generativelanguage.googleapis.com/v1beta',
  'gemini-2.0-flash',
  '["gemini-2.0-flash","gemini-1.5-flash","gemini-1.5-pro","gemini-pro"]', 1, 1, 1),
('openai',     'OpenAI',                 'https://api.openai.com/v1',
  'gpt-4o-mini',
  '["gpt-4o-mini","gpt-4o","gpt-3.5-turbo"]', 0, 0, 2),
('openrouter', 'OpenRouter (Multi)',     'https://openrouter.ai/api/v1',
  'meta-llama/llama-3.1-8b-instruct:free',
  '["meta-llama/llama-3.1-8b-instruct:free","google/gemini-flash-1.5:free","mistralai/mistral-7b-instruct:free"]', 0, 0, 3),
('claude',     'Anthropic Claude',       'https://api.anthropic.com/v1',
  'claude-3-5-sonnet-20241022',
  '["claude-3-5-sonnet-20241022","claude-3-haiku-20240307"]', 0, 0, 4);

-- ---------------------------------------------------------------------
-- 3) محادثات المستخدم (Sessions)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_conversations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT DEFAULT NULL COMMENT 'NULL للزوار',
  `session_token` VARCHAR(64) NOT NULL COMMENT 'لتعريف الزوار غير المسجلين',
  `title` VARCHAR(255) DEFAULT NULL COMMENT 'عنوان مختصر للمحادثة',
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` VARCHAR(500) DEFAULT NULL,
  `messages_count` INT NOT NULL DEFAULT 0,
  `total_tokens` INT NOT NULL DEFAULT 0,
  `last_provider` VARCHAR(60) DEFAULT NULL,
  `last_model` VARCHAR(120) DEFAULT NULL,
  `is_archived` TINYINT(1) NOT NULL DEFAULT 0,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_session` (`session_token`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4) الرسائل (Messages)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_messages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conversation_id` BIGINT UNSIGNED NOT NULL,
  `role` ENUM('user','assistant','system') NOT NULL,
  `content` LONGTEXT NOT NULL,
  `provider` VARCHAR(60) DEFAULT NULL,
  `model` VARCHAR(120) DEFAULT NULL,
  `tokens_in` INT DEFAULT 0,
  `tokens_out` INT DEFAULT 0,
  `latency_ms` INT DEFAULT NULL,
  `error` VARCHAR(500) DEFAULT NULL,
  `metadata` JSON DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_conv` (`conversation_id`),
  KEY `idx_role` (`role`),
  CONSTRAINT `fk_ai_msg_conv` FOREIGN KEY (`conversation_id`)
      REFERENCES `ai_conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5) Rate Limiting خاص بالمساعد
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_rate_limits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `identifier` VARCHAR(100) NOT NULL COMMENT 'user_id:N أو ip:1.2.3.4',
  `day_bucket` DATE NOT NULL,
  `requests_count` INT NOT NULL DEFAULT 0,
  `tokens_count` INT NOT NULL DEFAULT 0,
  `last_request_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_identifier_day` (`identifier`,`day_bucket`),
  KEY `idx_day` (`day_bucket`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6) إضافة صفحات RBAC جديدة لإدارة المساعد الذكي
-- ---------------------------------------------------------------------
INSERT IGNORE INTO `rbac_pages` (`key_name`, `title`, `path`, `icon`, `category`, `sort_order`, `is_admin`) VALUES
('admin.ai_assistant',  'المساعد الذكي - إعدادات', '/admin/ai_assistant.php',  'fa-robot',     'admin', 20, 1),
('admin.ai_providers',  'مزودو الذكاء الاصطناعي',   '/admin/ai_providers.php',  'fa-plug',      'admin', 21, 1),
('admin.ai_conversations','محادثات المساعد',          '/admin/ai_conversations.php','fa-comments', 'admin', 22, 1);

-- إضافة عمليات للصفحات الجديدة
INSERT IGNORE INTO `rbac_actions` (`page_id`, `key_name`, `title`)
SELECT p.id, a.key_name, a.title
FROM `rbac_pages` p
CROSS JOIN (
    SELECT 'view'   AS key_name, 'عرض الصفحة'      AS title UNION ALL
    SELECT 'create',                'إضافة جديد'       UNION ALL
    SELECT 'edit',                  'تعديل'             UNION ALL
    SELECT 'delete',                'حذف'               UNION ALL
    SELECT 'export',                'تصدير'             UNION ALL
    SELECT 'manage',                'إدارة كاملة'
) a
WHERE p.key_name IN ('admin.ai_assistant','admin.ai_providers','admin.ai_conversations');

-- منح super_admin و admin كل الصلاحيات على الصفحات الجديدة
INSERT IGNORE INTO `rbac_role_actions` (`role_name`, `action_id`, `is_allowed`)
SELECT 'super_admin', a.id, 1
FROM `rbac_actions` a
JOIN `rbac_pages` p ON p.id = a.page_id
WHERE p.key_name IN ('admin.ai_assistant','admin.ai_providers','admin.ai_conversations');

INSERT IGNORE INTO `rbac_role_actions` (`role_name`, `action_id`, `is_allowed`)
SELECT 'admin', a.id, 1
FROM `rbac_actions` a
JOIN `rbac_pages` p ON p.id = a.page_id
WHERE p.key_name IN ('admin.ai_assistant','admin.ai_providers','admin.ai_conversations');

-- ---------------------------------------------------------------------
-- 7) تحسين سجل audit لـ RBAC لربط activity_logs
-- ---------------------------------------------------------------------
-- ملاحظة: ADD INDEX IF NOT EXISTS لا يُدعم في كل إصدارات MySQL/MariaDB،
-- لذلك نتجاوز الإضافة (الفهرس مفيد ولكنه ليس حرجاً). سيتم تنفيذها
-- يدوياً إن لزم الأمر:
--   ALTER TABLE rbac_audit_log ADD INDEX idx_audit_created (created_at);

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- نهاية Migration 03
-- التطبيق: mysql -u root yemen_medical_directory < migrations/03_ai_assistant_schema.sql
-- أو نفّذ install.php (التحديث الجديد سيكتشف وينفّذ تلقائياً)
-- =====================================================================
