-- ============================================================
-- Security Hardening Migration (Non-Destructive)
-- Jewellery ERP Management System
-- Run this on existing databases to apply security schema updates
-- without modifying or deleting existing business records.
-- ============================================================

-- 1. Upgrade users table for Super Admin role and forced password rotation
ALTER TABLE users
    MODIFY COLUMN role ENUM('super_admin', 'admin', 'employee') NOT NULL DEFAULT 'employee',
    ADD COLUMN IF NOT EXISTS force_password_change TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active;

-- 2. Flag any accounts still using legacy default demo passwords for mandatory rotation
-- (Handled safely; admins can also flag users via User Management)

-- 3. Login rate-limiting & temporary account lockout table
CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45) NOT NULL,
    username VARCHAR(100) NOT NULL DEFAULT '',
    attempts INT NOT NULL DEFAULT 0,
    locked_until DATETIME DEFAULT NULL,
    last_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_ip_user (ip_address, username),
    INDEX idx_locked_until (locked_until)
) ENGINE=InnoDB;
