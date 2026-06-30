-- =====================================================================
-- Migration 04: Advanced Unified Integrated Services Schema
-- =====================================================================
-- ⚠️ ملف إضافي بالكامل (Additive Only)
--    - يضيف جداول جديدة بالكامل للخدمات الإضافية المطلوبة
--    - لا يعدّل ولا يحذف أي بيانات أو هياكل حالية
--    - يستخدم IF NOT EXISTS لتأمين قاعدة البيانات
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1) سجل الإعدادات الموحد للخدمات الخارجية والمفاتيح المشفّرة
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `system_services_config` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `service_key` VARCHAR(100) NOT NULL COMMENT 'مثل: smtp_host, twilio_sid, etc',
  `service_value` TEXT DEFAULT NULL COMMENT 'يمكن أن يكون مشفراً بواسطة AICrypto',
  `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'هل القيمة مشفرة؟',
  `category` VARCHAR(50) NOT NULL DEFAULT 'general' COMMENT 'email, whatsapp, sms, telegram, fcm, payment, oauth',
  `display_name` VARCHAR(150) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_service_key` (`service_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- إدراج تهيئة الإعدادات الافتراضية
INSERT IGNORE INTO `system_services_config` 
(`service_key`, `service_value`, `is_encrypted`, `category`, `display_name`, `description`) 
VALUES
-- البريد الإلكتروني (Email Services)
('email_driver', 'smtp', 0, 'email', 'محدد البريد الافتراضي', 'smtp / sendgrid / brevo / resend / mock'),
('smtp_host', 'smtp.mailtrap.io', 0, 'email', 'خادم SMTP', 'خادم SMTP لإرسال البريد الإلكتروني'),
('smtp_port', '2525', 0, 'email', 'منفذ SMTP', 'مثل 587 أو 465 أو 2525'),
('smtp_user', '', 0, 'email', 'اسم مستخدم SMTP', 'اسم المستخدم لتسجيل الدخول في SMTP'),
('smtp_pass', '', 1, 'email', 'كلمة سر SMTP', 'مشفّرة - كلمة السر للبريد'),
('smtp_secure', 'tls', 0, 'email', 'تشفير البريد', 'tls / ssl / none'),
('from_email', 'noreply@yemen-medical.com', 0, 'email', 'بريد المرسل', 'العنوان الذي يظهر للمستلم'),
('from_name', 'الدليل الطبي اليمني', 0, 'email', 'اسم المرسل', 'الاسم الذي يظهر للمستلم'),
('brevo_api_key', '', 1, 'email', 'مفتاح Brevo API', 'مشفّر - لإرسال بريد brevo مباشرة'),
('resend_api_key', '', 1, 'email', 'مفتاح Resend API', 'مشفّر - لإرسال بريد resend مباشرة'),

-- واتساب (WhatsApp Services)
('whatsapp_driver', 'mock', 0, 'whatsapp', 'محدد واتساب الافتراضي', 'cloud_api / twilio / ultra_msg / mock'),
('whatsapp_cloud_token', '', 1, 'whatsapp', 'مفتاح WhatsApp Cloud Token', 'مشفّر - Meta Developer Token'),
('whatsapp_cloud_phone_id', '', 0, 'whatsapp', 'معرف رقم WhatsApp Cloud', 'Phone Number ID من Meta'),
('whatsapp_cloud_business_id', '', 0, 'whatsapp', 'معرف WhatsApp Business', 'Business Account ID'),
('ultramsg_instance_id', '', 0, 'whatsapp', 'معرف UltraMsg Instance', 'رقم الـ Instance الخاص بـ UltraMsg'),
('ultramsg_token', '', 1, 'whatsapp', 'مفتاح UltraMsg Token', 'مشفّر - UltraMsg API Token'),

-- رسائل الجوال القصيرة (SMS Services)
('sms_driver', 'mock', 0, 'sms', 'محدد SMS الافتراضي', 'twilio / vonage / messagebird / yemen_mobile / mock'),
('sms_twilio_sid', '', 0, 'sms', 'معرف Twilio Account SID', 'Account SID الخاص بـ Twilio'),
('sms_twilio_auth_token', '', 1, 'sms', 'مفتاح Twilio Auth Token', 'مشفّر - Auth Token الخاص بـ Twilio'),
('sms_twilio_number', '', 0, 'sms', 'رقم Twilio المرسل', 'رقم الجوال الذي يرسل منه SMS في Twilio'),
('sms_vonage_key', '', 0, 'sms', 'مفتاح Vonage Key', 'API Key من Vonage (Nexmo)'),
('sms_vonage_secret', '', 1, 'sms', 'سر Vonage Secret', 'مشفّر - API Secret من Vonage'),

-- بوت تيليجرام (Telegram Bot)
('telegram_bot_token', '', 1, 'telegram', 'مفتاح Telegram Bot Token', 'مشفّر - Token المستخرج من BotFather'),
('telegram_bot_username', 'YemenMedicalBot', 0, 'telegram', 'اسم معرف البوت', 'معرف البوت على تيليجرام (بدون @)'),
('telegram_webhook_secret', '', 1, 'telegram', 'سر الويب هوك التليجرام', 'تأمين webhook ضد الاختراقات'),

-- جوجل لتسجيل الدخول (Google Identity / OAuth)
('google_client_id', '', 0, 'oauth', 'معرف عميل Google Client ID', 'مستخرج من Google Developer Console'),
('google_client_secret', '', 1, 'oauth', 'مفتاح Google Client Secret', 'مشفّر - Client Secret الخاص بجوجل'),

-- إشعارات FCM (Firebase Cloud Messaging)
('fcm_project_id', '', 0, 'fcm', 'معرف مشروع Firebase Project ID', 'Project ID الخاص بمشروع Firebase'),
('fcm_server_key', '', 1, 'fcm', 'مفتاح Firebase Server Key', 'مشفّر - Server Key للمشروع القديم أو JSON Key للجديد'),

-- بوابات الدفع الإلكتروني (Payment Gateways)
('stripe_public_key', '', 0, 'payment', 'مفتاح Stripe العام', 'Stripe Publishable Key'),
('stripe_secret_key', '', 1, 'payment', 'مفتاح Stripe السري', 'مشفّر - Stripe Secret Key'),
('stripe_webhook_secret', '', 1, 'payment', 'سر ويب هوك Stripe', 'مشفّر - Stripe Webhook Signature'),
('paypal_client_id', '', 0, 'payment', 'معرف PayPal Client ID', 'PayPal App Client ID'),
('paypal_client_secret', '', 1, 'payment', 'مفتاح PayPal Client Secret', 'مشفّر - PayPal App Client Secret'),
('paypal_mode', 'sandbox', 0, 'payment', 'وضع PayPal', 'sandbox / live'),
('paymob_api_key', '', 1, 'payment', 'مفتاح Paymob API', 'مشفّر - Paymob Integration API Key'),
('paymob_integration_id', '', 0, 'payment', 'معرف تكامل Paymob', 'Integration ID الخاص ببطاقات الائتمان'),
('paddle_vendor_id', '', 0, 'payment', 'معرف Vendor في Paddle', 'Paddle Vendor ID'),
('paddle_api_key', '', 1, 'payment', 'مفتاح Paddle API Key', 'مشفّر - Paddle Auth Key'),

-- بوابات الدفع المحلية اليمنية (Yemeni Local Payments Credentials)
('kuraimi_merchant_id', '', 0, 'payment', 'معرف التاجر الكريمي', 'Kuraimi Bank Merchant ID'),
('kuraimi_secret_key', '', 1, 'payment', 'مفتاح الكريمي السري', 'مشفّر - Kuraimi Secret Encryption Key'),
('onecash_client_id', '', 0, 'payment', 'معرف OneCash Client ID', 'OneCash Client ID'),
('onecash_secret_key', '', 1, 'payment', 'مفتاح OneCash السري', 'مشفّر - OneCash API Secret'),
('floosak_merchant_id', '', 0, 'payment', 'معرف تاجر فلوسك', 'Floosak (M-Yemen) Merchant ID'),
('floosak_secret_key', '', 1, 'payment', 'مفتاح فلوسك السري', 'مشفّر - Floosak Secret Key'),
('jawaly_merchant_id', '', 0, 'payment', 'معرف تاجر جوالي', 'Jawaly Payment Merchant ID'),
('jawaly_secret_key', '', 1, 'payment', 'مفتاح جوالي السري', 'مشفّر - Jawaly Secret API Key'),
('mtncash_merchant_id', '', 0, 'payment', 'معرف تاجر MTN Cash', 'MTN Cash (CashYemen) Merchant ID'),
('mtncash_secret_key', '', 1, 'payment', 'مفتاح MTN Cash السري', 'مشفّر - MTN Cash Secret API Key');

-- ---------------------------------------------------------------------
-- 2) جدول أكواد التحقق المؤقتة OTP (Email / WhatsApp / SMS)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `otp_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT DEFAULT NULL COMMENT 'اختياري في حال كان المستخدم مسجلاً',
  `channel` ENUM('email', 'whatsapp', 'sms') NOT NULL,
  `identifier` VARCHAR(150) NOT NULL COMMENT 'رقم الهاتف أو البريد الإلكتروني المستهدف',
  `code` VARCHAR(10) NOT NULL COMMENT 'كود الـ OTP المكون من 6 أرقام غالباً',
  `is_used` TINYINT(1) NOT NULL DEFAULT 0,
  `attempts` INT NOT NULL DEFAULT 0 COMMENT 'محاولات إدخال الكود الخاطئة',
  `provider` VARCHAR(50) NOT NULL DEFAULT 'mock' COMMENT 'المزود الفعلي الذي أرسل الكود',
  `expires_at` TIMESTAMP NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_identifier_code` (`identifier`, `code`),
  KEY `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3) جدول ربط حساب التليجرام بالمنصة (Telegram Integration Links)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_telegram_links` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `telegram_chat_id` VARCHAR(50) NOT NULL COMMENT 'معرف الدردشة على تليجرام',
  `verification_token` VARCHAR(64) DEFAULT NULL COMMENT 'التوكن العشوائي للتحقق من صحة الربط',
  `is_verified` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'هل تم تأكيد الربط من التليجرام؟',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_telegram_user` (`user_id`),
  UNIQUE KEY `uk_telegram_chat` (`telegram_chat_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4) جدول تتبع الأجهزة وجلسات الدخول (Session & Device Tracking)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_devices` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `session_id` VARCHAR(120) NOT NULL,
  `device_token` VARCHAR(255) DEFAULT NULL COMMENT 'لإرسال إشعارات FCM الخاصة بهذا الجهاز',
  `ip_address` VARCHAR(45) NOT NULL,
  `user_agent` VARCHAR(500) NOT NULL,
  `browser` VARCHAR(100) DEFAULT NULL,
  `os` VARCHAR(100) DEFAULT NULL,
  `device_type` VARCHAR(50) DEFAULT 'Desktop' COMMENT 'Desktop / Mobile / Tablet',
  `location` VARCHAR(255) DEFAULT NULL,
  `is_trusted` TINYINT(1) NOT NULL DEFAULT 1,
  `last_active_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_session` (`user_id`, `session_id`),
  KEY `idx_user_devices` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5) جدول الإشعارات الداخلية للموقع (In-App Notifications)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `inapp_notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT DEFAULT NULL COMMENT 'NULL تعني إرسال إشعار عام لجميع مستخدمي المنصة',
  `target_role` VARCHAR(50) DEFAULT NULL COMMENT 'أرسل لدور محدد: doctor, hospital, user, admin',
  `title` VARCHAR(255) NOT NULL,
  `content` TEXT NOT NULL,
  `link` VARCHAR(255) DEFAULT NULL COMMENT 'الرابط التفاعلي للإشعار لعرض التفاصيل',
  `icon` VARCHAR(50) DEFAULT 'fa-bell' COMMENT 'أيقونة الإشعار',
  `type` VARCHAR(50) NOT NULL DEFAULT 'general' COMMENT 'general, appointment, medical_alert, payment, system',
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_notifications` (`user_id`, `is_read`),
  KEY `idx_role_notifications` (`target_role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6) جدول إشعارات الويب والجوال المجدولة (FCM Scheduled Push Notifications)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `scheduled_notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(255) NOT NULL,
  `content` TEXT NOT NULL,
  `target_type` ENUM('all', 'doctors', 'hospitals', 'users') NOT NULL DEFAULT 'all',
  `scheduled_at` TIMESTAMP NOT NULL,
  `is_sent` TINYINT(1) NOT NULL DEFAULT 0,
  `sent_count` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_scheduled_time` (`scheduled_at`, `is_sent`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7) جدول إدارة إعلانات البنرات الداخلية والمساحات
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `advertisements` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(255) NOT NULL,
  `ad_type` ENUM('banner', 'sidebar', 'popup') NOT NULL DEFAULT 'banner',
  `image_path` VARCHAR(255) NOT NULL COMMENT 'رابط صورة البنر المستضيفة',
  `link_url` VARCHAR(255) NOT NULL COMMENT 'الرابط الذي يتم التحويل إليه عند النقر',
  `doctor_id` INT DEFAULT NULL COMMENT 'ربط الإعلان بطبيب مسجل بالمنصة',
  `hospital_id` INT DEFAULT NULL COMMENT 'ربط الإعلان بمنشأة طبية مسجلة',
  `impressions_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `clicks_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('active', 'pending', 'paused', 'expired') NOT NULL DEFAULT 'pending',
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ad_dates` (`start_date`, `end_date`, `status`),
  CONSTRAINT `fk_ad_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ad_hospital` FOREIGN KEY (`hospital_id`) REFERENCES `hospitals` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 8) تفاصيل تحليلات الإعلانات (Impressions & Clicks Logger)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_analytics` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ad_id` INT UNSIGNED NOT NULL,
  `event_type` ENUM('impression', 'click') NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_analytics_ad` (`ad_id`),
  CONSTRAINT `fk_analytics_ad` FOREIGN KEY (`ad_id`) REFERENCES `advertisements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 9) جدول خطط الاشتراكات المميزة للأطباء والمستشفيات
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `subscription_plans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL COMMENT 'اسم الباقة: فضية، ذهبية، بلاتينية',
  `role` ENUM('doctor', 'hospital', 'user') NOT NULL COMMENT 'من يستفيد من الاشتراك؟',
  `price` DECIMAL(12, 2) NOT NULL DEFAULT '0.00' COMMENT 'سعر الاشتراك بالدولار أو بالريال اليمني',
  `currency` VARCHAR(10) NOT NULL DEFAULT 'USD',
  `duration_days` INT NOT NULL DEFAULT 30 COMMENT 'مدة الباقة بالأيام',
  `features` JSON DEFAULT NULL COMMENT 'المزايا: ["priority_search", "no_ads", "badges"]',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- إدراج باقات افتراضية
INSERT IGNORE INTO `subscription_plans` (`name`, `role`, `price`, `currency`, `duration_days`, `features`) VALUES
('الباقة الذهبية للأطباء 🌟', 'doctor', 25.00, 'USD', 30, '["priority_search", "verification_badge", "post_unlimited_articles", "hide_competitor_ads"]'),
('الباقة البلاتينية للمستشفيات 🏥', 'hospital', 80.00, 'USD', 30, '["featured_header", "verification_badge_platinum", "doctor_linking", "statistics_dashboard"]'),
('باقة التميز الفضية للأطباء 🩺', 'doctor', 12.00, 'USD', 30, '["featured_profile", "verification_badge_silver", "post_articles"]');

-- ---------------------------------------------------------------------
-- 10) جدول اشتراكات المستخدمين الفعلية (User Active Subscriptions)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_subscriptions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `plan_id` INT UNSIGNED NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `status` ENUM('active', 'expired', 'cancelled') NOT NULL DEFAULT 'active',
  `auto_renew` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_sub` (`user_id`, `status`),
  CONSTRAINT `fk_user_sub_plan` FOREIGN KEY (`plan_id`) REFERENCES `subscription_plans` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 11) جدول المحافظ الرقمية للمستخدمين (User Digital Wallets)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_wallets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `balance_yer` DECIMAL(15, 2) NOT NULL DEFAULT '0.00' COMMENT 'الرصيد بالريال اليمني',
  `balance_usd` DECIMAL(15, 2) NOT NULL DEFAULT '0.00' COMMENT 'الرصيد بالدولار الأمريكي',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_wallet_user` (`user_id`),
  CONSTRAINT `fk_wallet_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 12) سجل حركات المحافظ والمدفوعات الإلكترونية الموحد (Payment Transactions)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `transaction_type` ENUM('deposit', 'subscription_payment', 'refund', 'service_charge') NOT NULL,
  `gateway` VARCHAR(50) NOT NULL COMMENT 'stripe / paypal / paymob / kuraimi / onecash / wallet / etc',
  `gateway_ref` VARCHAR(150) DEFAULT NULL COMMENT 'المرجع البنكي أو رقم العملية من المزود',
  `amount` DECIMAL(15, 2) NOT NULL COMMENT 'المبلغ المدفوع بالعملة المذكورة أدناه',
  `currency` VARCHAR(10) NOT NULL COMMENT 'USD / YER / EGP / etc',
  `converted_amount` DECIMAL(15, 2) NOT NULL COMMENT 'المبلغ المكافئ بالعملة المرجعية (YER)',
  `converted_currency` VARCHAR(10) NOT NULL DEFAULT 'YER',
  `status` ENUM('pending', 'completed', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
  `payload` JSON DEFAULT NULL COMMENT 'استجابة الـ Webhook كاملة للأغراض التدقيقية والامنية',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payment_user` (`user_id`),
  KEY `idx_payment_ref` (`gateway`, `gateway_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 13) إدراج الصفحات الجديدة في نظام الصلاحيات المطور RBAC
-- ---------------------------------------------------------------------
INSERT IGNORE INTO `rbac_pages` (`key_name`, `title`, `path`, `icon`, `category`, `sort_order`, `is_admin`) VALUES
('admin.services',        'الخدمات وبوابات الربط', '/admin/services.php',        'fa-plug',      'system',     30, 1),
('admin.subscriptions',   'الاشتراكات والخطط',    '/admin/subscriptions.php',   'fa-award',     'operations', 31, 1),
('admin.advertisements',  'إدارة مساحات الإعلان',   '/admin/advertisements.php',  'fa-rectangle-ad','operations', 32, 1),
('admin.payments',        'المدفوعات والمحافظ',    '/admin/payments.php',        'fa-wallet',    'operations', 33, 1);

-- إدراج العمليات المسموحة لكل صفحة جديدة
INSERT IGNORE INTO `rbac_actions` (`page_id`, `key_name`, `title`)
SELECT p.id, a.key_name, a.title
FROM `rbac_pages` p
CROSS JOIN (
    SELECT 'view'   AS key_name, 'عرض الصفحة'      AS title UNION ALL
    SELECT 'create',                'إضافة جديد'       UNION ALL
    SELECT 'edit',                  'تعديل'             UNION ALL
    SELECT 'delete',                'حذف'               UNION ALL
    SELECT 'export',                'تصدير'             UNION ALL
    SELECT 'approve',               'اعتماد/مراجعة'     UNION ALL
    SELECT 'manage',                'إدارة كاملة'
) a
WHERE p.key_name IN ('admin.services','admin.subscriptions','admin.advertisements','admin.payments');

-- إعطاء الأدوار الإدارية super_admin و admin كامل الصلاحيات تلقائياً
INSERT IGNORE INTO `rbac_role_actions` (`role_name`, `action_id`, `is_allowed`)
SELECT 'super_admin', a.id, 1
FROM `rbac_actions` a
JOIN `rbac_pages` p ON p.id = a.page_id
WHERE p.key_name IN ('admin.services','admin.subscriptions','admin.advertisements','admin.payments');

INSERT IGNORE INTO `rbac_role_actions` (`role_name`, `action_id`, `is_allowed`)
SELECT 'admin', a.id, 1
FROM `rbac_actions` a
JOIN `rbac_pages` p ON p.id = a.page_id
WHERE p.key_name IN ('admin.services','admin.subscriptions','admin.advertisements','admin.payments');

SET FOREIGN_KEY_CHECKS = 1;
