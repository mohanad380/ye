-- إضافة حقول الإحداثيات الجغرافية لجدول المستخدمين
ALTER TABLE `users`
ADD COLUMN `latitude` DECIMAL(10, 8) DEFAULT NULL AFTER `updated_at`,
ADD COLUMN `longitude` DECIMAL(11, 8) DEFAULT NULL AFTER `latitude`;

-- إضافة حقول الإحداثيات الجغرافية لجدول الأطباء
ALTER TABLE `doctors`
ADD COLUMN `latitude` DECIMAL(10, 8) DEFAULT NULL AFTER `updated_at`,
ADD COLUMN `longitude` DECIMAL(11, 8) DEFAULT NULL AFTER `latitude`;

-- جدول hospitals يحتوي مسبقاً على latitude و longitude
