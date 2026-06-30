<?php
function pharmacy_bootstrap_schema(): void {
    DB::exec("CREATE TABLE IF NOT EXISTS pharmacy_inventory (
        id INT AUTO_INCREMENT PRIMARY KEY,
        pharmacy_id INT NOT NULL,
        medicine_name VARCHAR(180) NOT NULL,
        generic_name VARCHAR(180) NULL,
        form VARCHAR(80) NULL,
        strength VARCHAR(80) NULL,
        sku VARCHAR(80) NULL,
        quantity INT NOT NULL DEFAULT 0,
        unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
        requires_prescription TINYINT(1) NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_pharmacy_inventory_pharmacy (pharmacy_id),
        INDEX idx_pharmacy_inventory_active (is_active),
        INDEX idx_pharmacy_inventory_name (medicine_name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    DB::exec("CREATE TABLE IF NOT EXISTS pharmacy_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        pharmacy_id INT NOT NULL,
        consultation_id INT NULL,
        patient_name VARCHAR(160) NOT NULL,
        patient_phone VARCHAR(60) NOT NULL,
        delivery_address TEXT NOT NULL,
        prescription_path VARCHAR(255) NULL,
        status ENUM('pending','under_review','accepted','rejected','preparing','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending',
        notes TEXT NULL,
        pharmacy_note TEXT NULL,
        tracking_code VARCHAR(120) NULL,
        total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_pharmacy_orders_user (user_id),
        INDEX idx_pharmacy_orders_pharmacy (pharmacy_id),
        INDEX idx_pharmacy_orders_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    DB::exec("CREATE TABLE IF NOT EXISTS pharmacy_order_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        inventory_id INT NULL,
        medicine_name VARCHAR(180) NOT NULL,
        quantity INT NOT NULL DEFAULT 1,
        unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
        availability_status ENUM('pending','available','unavailable','substituted') NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_pharmacy_order_items_order (order_id),
        CONSTRAINT fk_pharmacy_order_items_order
            FOREIGN KEY (order_id) REFERENCES pharmacy_orders(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    DB::exec("CREATE TABLE IF NOT EXISTS pharmacy_order_events (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        user_id INT NULL,
        status VARCHAR(40) NOT NULL,
        note TEXT NULL,
        is_provider_reply TINYINT(1) NOT NULL DEFAULT 0,
        read_at TIMESTAMP NULL DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_pharmacy_order_events_order (order_id),
        CONSTRAINT fk_pharmacy_order_events_order
            FOREIGN KEY (order_id) REFERENCES pharmacy_orders(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function pharmacy_order_event(int $order_id, ?int $user_id, string $status, ?string $note = null, int $is_provider_reply = 0): void {
    DB::exec(
        "INSERT INTO pharmacy_order_events (order_id, user_id, status, note, is_provider_reply) VALUES (?, ?, ?, ?, ?)",
        [$order_id, $user_id, $status, $note, $is_provider_reply]
    );
}

// Ensure columns exist on existing databases
try {
    DB::exec("ALTER TABLE pharmacy_order_events ADD COLUMN is_provider_reply TINYINT(1) NOT NULL DEFAULT 0 AFTER note");
} catch (Throwable $e) {}
try {
    DB::exec("ALTER TABLE pharmacy_order_events ADD COLUMN read_at TIMESTAMP NULL DEFAULT NULL AFTER is_provider_reply");
} catch (Throwable $e) {}
