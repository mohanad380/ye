CREATE TABLE IF NOT EXISTS `medical_consultations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `doctor_id` int(11) DEFAULT NULL,
  `hospital_id` int(11) DEFAULT NULL,
  `specialty_id` int(11) DEFAULT NULL,
  `subject` varchar(180) NOT NULL,
  `patient_name` varchar(160) NOT NULL,
  `patient_phone` varchar(60) DEFAULT NULL,
  `consultation_type` enum('general','prescription','medicine_order','follow_up') NOT NULL DEFAULT 'general',
  `status` enum('new','under_review','accepted','rejected','in_progress','completed','closed') NOT NULL DEFAULT 'new',
  `priority` enum('normal','high','urgent') NOT NULL DEFAULT 'normal',
  `message` text NOT NULL,
  `rating` tinyint DEFAULT NULL,
  `rating_note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_consultations_user` (`user_id`),
  KEY `idx_consultations_doctor` (`doctor_id`),
  KEY `idx_consultations_hospital` (`hospital_id`),
  KEY `idx_consultations_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `medical_consultation_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `consultation_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `attachment_path` varchar(255) DEFAULT NULL,
  `attachment_type` varchar(40) DEFAULT NULL,
  `is_provider_reply` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `read_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_consultation_messages` (`consultation_id`),
  CONSTRAINT `fk_medical_consultation_messages`
    FOREIGN KEY (`consultation_id`) REFERENCES `medical_consultations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
