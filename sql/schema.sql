-- =============================================================
-- Parking Management System — Schema
-- MySQL 8.0 | utf8mb4 | InnoDB
-- =============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO';

DROP TABLE IF EXISTS activity_log;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS subscriptions;
DROP TABLE IF EXISTS sessions;
DROP TABLE IF EXISTS client_vehicles;
DROP TABLE IF EXISTS subscribers;
DROP TABLE IF EXISTS pricing;
DROP TABLE IF EXISTS spots;
DROP TABLE IF EXISTS levels;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS reminders;
DROP TABLE IF EXISTS settings;

-- ─────────────────────────────────────────
-- 1. users
-- ─────────────────────────────────────────
CREATE TABLE users (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(120) NOT NULL,
    email       VARCHAR(180) NOT NULL UNIQUE,
    password    VARCHAR(255) NOT NULL,
    role        ENUM('admin','agent','subscriber') NOT NULL DEFAULT 'subscriber',
    status      ENUM('active','inactive') NOT NULL DEFAULT 'active',
    last_login  DATETIME NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
-- 2. levels
-- ─────────────────────────────────────────
CREATE TABLE levels (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(80) NOT NULL,
    capacity    SMALLINT UNSIGNED NOT NULL DEFAULT 50,
    description TEXT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
-- 3. spots
-- ─────────────────────────────────────────
CREATE TABLE spots (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    level_id      INT UNSIGNED NOT NULL,
    code          VARCHAR(20) NOT NULL UNIQUE,
    type          ENUM('standard','handicap','vip') NOT NULL DEFAULT 'standard',
    status        ENUM('free','occupied','reserved') NOT NULL DEFAULT 'free',
    vehicle_plate VARCHAR(30) NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_spots_level FOREIGN KEY (level_id) REFERENCES levels(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
-- 4. subscribers
-- ─────────────────────────────────────────
CREATE TABLE subscribers (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NULL,
    full_name     VARCHAR(120) NOT NULL,
    email         VARCHAR(180) NOT NULL UNIQUE,
    phone         VARCHAR(30) NOT NULL,
    vehicle_plate VARCHAR(30) NOT NULL,
    address       TEXT NULL,
    notes         TEXT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_subscribers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
-- 4b. client_vehicles
-- ─────────────────────────────────────────
CREATE TABLE client_vehicles (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT UNSIGNED NOT NULL,
    plate_number  VARCHAR(30) NOT NULL,
    make_model    VARCHAR(120) NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cv_plate_sub (subscriber_id, plate_number),
    CONSTRAINT fk_cv_subscriber FOREIGN KEY (subscriber_id) REFERENCES subscribers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
-- 5. pricing
-- ─────────────────────────────────────────
CREATE TABLE pricing (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subscription_type ENUM('monthly','quarterly','annual') NOT NULL UNIQUE,
    price             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
-- 6. subscriptions
-- ─────────────────────────────────────────
CREATE TABLE subscriptions (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT UNSIGNED NOT NULL,
    spot_id       INT UNSIGNED NOT NULL,
    type          ENUM('monthly','quarterly','annual') NOT NULL,
    price         DECIMAL(10,2) NOT NULL,
    start_date    DATE NOT NULL,
    end_date      DATE NOT NULL,
    status        ENUM('active','expired','cancelled','pending') NOT NULL DEFAULT 'active',
    created_by    INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_sub_subscriber FOREIGN KEY (subscriber_id) REFERENCES subscribers(id) ON DELETE CASCADE,
    CONSTRAINT fk_sub_spot       FOREIGN KEY (spot_id)       REFERENCES spots(id)       ON DELETE CASCADE,
    CONSTRAINT fk_sub_created_by FOREIGN KEY (created_by)    REFERENCES users(id)       ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
-- 7. payments
-- ─────────────────────────────────────────
CREATE TABLE payments (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subscription_id  INT UNSIGNED NOT NULL,
    amount           DECIMAL(10,2) NOT NULL,
    method           ENUM('cash','card','transfer') NOT NULL DEFAULT 'cash',
    status           ENUM('paid','pending','failed') NOT NULL DEFAULT 'pending',
    invoice_number   VARCHAR(20) NULL UNIQUE,
    paid_at          DATETIME NULL,
    recorded_by      INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pay_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE,
    CONSTRAINT fk_pay_recorded_by  FOREIGN KEY (recorded_by)      REFERENCES users(id)         ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
-- 8. sessions (hourly parking)
-- ─────────────────────────────────────────
CREATE TABLE sessions (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    spot_id          INT UNSIGNED NOT NULL,
    vehicle_plate    VARCHAR(30) NOT NULL,
    entry_time       DATETIME NOT NULL,
    exit_time        DATETIME NULL,
    duration_minutes SMALLINT UNSIGNED NULL,
    amount_charged   DECIMAL(10,2) NULL,
    paid             TINYINT(1) NOT NULL DEFAULT 0,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_session_spot FOREIGN KEY (spot_id) REFERENCES spots(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
-- 9. activity_log
-- ─────────────────────────────────────────
CREATE TABLE activity_log (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NULL,
    action       VARCHAR(100) NOT NULL,
    target_table VARCHAR(60) NULL,
    target_id    INT UNSIGNED NULL,
    details      TEXT NULL,
    ip_address   VARCHAR(45) NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
-- 10. reminders (for cron dedup)
-- ─────────────────────────────────────────
CREATE TABLE reminders (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subscription_id INT UNSIGNED NOT NULL,
    sent_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status          ENUM('sent','failed') NOT NULL DEFAULT 'sent',
    CONSTRAINT fk_reminder_sub FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
-- 11. settings (key-value store)
-- ─────────────────────────────────────────
CREATE TABLE settings (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key   VARCHAR(60) NOT NULL UNIQUE,
    setting_value TEXT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
-- 12. password_resets (forgot-password tokens)
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS password_resets (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    token      VARCHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used       TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
