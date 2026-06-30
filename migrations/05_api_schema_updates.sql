 -- Migration: 05_api_schema_updates.sql
-- Purpose: Moved from api/index.php to avoid running on every API request

-- For hospitals table
ALTER TABLE hospitals ADD COLUMN IF NOT EXISTS user_id INT NULL AFTER id;
ALTER TABLE hospitals ADD COLUMN IF NOT EXISTS is_verified TINYINT(1) DEFAULT 0;
ALTER TABLE hospitals MODIFY COLUMN verification_level VARCHAR(20) DEFAULT 'none';

UPDATE hospitals h JOIN users u ON h.user_id = u.id SET h.is_verified = u.is_verified, h.verification_level = u.verification_level WHERE u.is_verified = 1;
UPDATE hospitals h JOIN users u ON h.name_ar = u.fullname SET h.user_id = u.id, h.is_verified = u.is_verified, h.verification_level = u.verification_level WHERE h.user_id IS NULL AND u.role='hospital' AND u.is_verified=1;

-- For doctors table
ALTER TABLE doctors ADD COLUMN IF NOT EXISTS user_id INT NULL AFTER id;
ALTER TABLE doctors ADD COLUMN IF NOT EXISTS is_verified TINYINT(1) DEFAULT 0;
ALTER TABLE doctors MODIFY COLUMN verification_level VARCHAR(20) DEFAULT 'none';

UPDATE doctors d JOIN users u ON d.user_id = u.id SET d.is_verified = u.is_verified, d.verification_level = u.verification_level WHERE u.is_verified = 1;
UPDATE doctors d JOIN users u ON d.fullname_ar = u.fullname SET d.user_id = u.id, d.is_verified = u.is_verified, d.verification_level = u.verification_level WHERE d.user_id IS NULL AND u.role='doctor' AND u.is_verified=1;
