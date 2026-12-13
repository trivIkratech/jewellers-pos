-- ============================================================
-- Least-Privilege Database User Setup
-- Run as MySQL root/administrator during deployment.
-- Replace 'CHANGE_ME_STRONG_PASSWORD' with a strong random password
-- and configure the same credentials in config/env.php.
-- ============================================================

CREATE USER IF NOT EXISTS 'jewellery_app'@'127.0.0.1' IDENTIFIED BY 'CHANGE_ME_STRONG_PASSWORD';
CREATE USER IF NOT EXISTS 'jewellery_app'@'localhost' IDENTIFIED BY 'CHANGE_ME_STRONG_PASSWORD';

GRANT SELECT, INSERT, UPDATE, DELETE ON jewellery_erp.* TO 'jewellery_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON jewellery_erp.* TO 'jewellery_app'@'localhost';

-- Do NOT grant FILE, SUPER, PROCESS, SHUTDOWN, DROP, ALTER, or GRANT OPTION
-- to the runtime web application database user.

FLUSH PRIVILEGES;
