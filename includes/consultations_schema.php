<?php
function consultations_bootstrap_schema(): void {
    DB::exec("CREATE TABLE IF NOT EXISTS medical_consultations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        doctor_id INT NULL,
        hospital_id INT NULL,
        specialty_id INT NULL,
        subject VARCHAR(180) NOT NULL,
        patient_name VARCHAR(160) NOT NULL,
        patient_phone VARCHAR(60) NULL,
        consultation_type ENUM('general','prescription','medicine_order','follow_up') NOT NULL DEFAULT 'general',
        status ENUM('new','under_review','accepted','rejected','in_progress','completed','closed') NOT NULL DEFAULT 'new',
        priority ENUM('normal','high','urgent') NOT NULL DEFAULT 'normal',
        message TEXT NOT NULL,
        rating TINYINT NULL,
        rating_note TEXT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_consultations_user (user_id),
        INDEX idx_consultations_doctor (doctor_id),
        INDEX idx_consultations_hospital (hospital_id),
        INDEX idx_consultations_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    DB::exec("CREATE TABLE IF NOT EXISTS medical_consultation_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        consultation_id INT NOT NULL,
        user_id INT NOT NULL,
        message TEXT NOT NULL,
        attachment_path VARCHAR(255) NULL,
        attachment_type VARCHAR(40) NULL,
        is_provider_reply TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        read_at TIMESTAMP NULL,
        INDEX idx_consultation_messages (consultation_id),
        CONSTRAINT fk_medical_consultation_messages
            FOREIGN KEY (consultation_id) REFERENCES medical_consultations(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
