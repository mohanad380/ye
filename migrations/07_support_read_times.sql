ALTER TABLE `support_tickets` ADD COLUMN `read_at` TIMESTAMP NULL DEFAULT NULL AFTER `created_at`;
ALTER TABLE `support_ticket_replies` ADD COLUMN `read_at` TIMESTAMP NULL DEFAULT NULL AFTER `created_at`;
