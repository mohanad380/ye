CREATE TABLE IF NOT EXISTS `pharmacy_inventory` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pharmacy_id` int(11) NOT NULL,
  `medicine_name` varchar(180) NOT NULL,
  `generic_name` varchar(180) DEFAULT NULL,
  `form` varchar(80) DEFAULT NULL,
  `strength` varchar(80) DEFAULT NULL,
  `sku` varchar(80) DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 0,
  `unit_price` decimal(12,2) NOT NULL DEFAULT 0,
  `requires_prescription` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pharmacy_inventory_pharmacy` (`pharmacy_id`),
  KEY `idx_pharmacy_inventory_active` (`is_active`),
  KEY `idx_pharmacy_inventory_name` (`medicine_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pharmacy_orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `pharmacy_id` int(11) NOT NULL,
  `consultation_id` int(11) DEFAULT NULL,
  `patient_name` varchar(160) NOT NULL,
  `patient_phone` varchar(60) NOT NULL,
  `delivery_address` text NOT NULL,
  `prescription_path` varchar(255) DEFAULT NULL,
  `status` enum('pending','under_review','accepted','rejected','preparing','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `pharmacy_note` text DEFAULT NULL,
  `tracking_code` varchar(120) DEFAULT NULL,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pharmacy_orders_user` (`user_id`),
  KEY `idx_pharmacy_orders_pharmacy` (`pharmacy_id`),
  KEY `idx_pharmacy_orders_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pharmacy_order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `inventory_id` int(11) DEFAULT NULL,
  `medicine_name` varchar(180) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `unit_price` decimal(12,2) NOT NULL DEFAULT 0,
  `availability_status` enum('pending','available','unavailable','substituted') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pharmacy_order_items_order` (`order_id`),
  CONSTRAINT `fk_pharmacy_order_items_order`
    FOREIGN KEY (`order_id`) REFERENCES `pharmacy_orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pharmacy_order_events` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `status` varchar(40) NOT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pharmacy_order_events_order` (`order_id`),
  CONSTRAINT `fk_pharmacy_order_events_order`
    FOREIGN KEY (`order_id`) REFERENCES `pharmacy_orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
