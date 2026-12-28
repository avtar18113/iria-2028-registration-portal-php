-- =============================================================================
-- Admin portal (admin/) — users, activity log, slab column
-- =============================================================================
-- Import into the selected database (iria2028). Safe to run again.
--
-- First login after import:
--   Email:    admin@iria2028.com
--   Password: ChangeMe@2028
-- You must set a new password on first login. Change the email in the table if you like:
--   UPDATE admin_users SET email = 'you@example.com' WHERE id = 1;
-- Lost the admin password? Reset it to ChangeMe@2028 (asks for a new one at login):
--   UPDATE admin_users SET password_hash = '$2y$10$X.CknMAAWFnqV2WnqXKq5.hipVrGd1x5Bujy9FfaGy3FNqhLJR0Xe',
--          must_change_password = 1, failed_attempts = 0, locked_until = NULL WHERE id = 1;
-- =============================================================================

-- -----------------------------------------------------------------------------
-- 1. admin_users — role: admin (everything) / manager (view, export, resend email)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_users` (
  `id`                    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `name`                  VARCHAR(100)  NOT NULL,
  `email`                 VARCHAR(150)  NOT NULL,
  `password_hash`         VARCHAR(255)  NOT NULL,
  `role`                  VARCHAR(10)   NOT NULL DEFAULT 'manager' COMMENT 'admin / manager',
  `is_active`             TINYINT(1)    NOT NULL DEFAULT 1         COMMENT '0 = blocked',
  `must_change_password`  TINYINT(1)    NOT NULL DEFAULT 0,
  `failed_attempts`       INT           NOT NULL DEFAULT 0,
  `locked_until`          DATETIME      DEFAULT NULL,
  `last_login_at`         DATETIME      DEFAULT NULL,
  `last_login_ip`         VARCHAR(45)   DEFAULT NULL,
  `created_by`            INT UNSIGNED  DEFAULT NULL,
  `created_at`            TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`            TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admin_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- First admin (password ChangeMe@2028 — must be changed at first login)
INSERT IGNORE INTO `admin_users` (`id`, `name`, `email`, `password_hash`, `role`, `must_change_password`)
VALUES (1, 'Administrator', 'admin@iria2028.com', '$2y$10$X.CknMAAWFnqV2WnqXKq5.hipVrGd1x5Bujy9FfaGy3FNqhLJR0Xe', 'admin', 1);

-- -----------------------------------------------------------------------------
-- 2. admin_activity_log — who changed what, and when
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_activity_log` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id`    INT UNSIGNED  DEFAULT NULL,
  `admin_name`  VARCHAR(100)  DEFAULT NULL,
  `action`      VARCHAR(50)   NOT NULL     COMMENT 'login, status_change, edit_contact, offline_registration, resend_email ...',
  `srn`         INT           DEFAULT NULL COMMENT 'registration.srn',
  `summary`     VARCHAR(255)  DEFAULT NULL,
  `details`     TEXT          DEFAULT NULL COMMENT 'JSON: before / after values',
  `ip`          VARCHAR(45)   DEFAULT NULL,
  `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aal_srn` (`srn`),
  KEY `idx_aal_admin` (`admin_id`),
  KEY `idx_aal_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. registration.reg_slab — tariff slab the fee was charged at (dashboard, offline)
-- -----------------------------------------------------------------------------
ALTER TABLE `registration`
  ADD COLUMN IF NOT EXISTS `reg_slab` VARCHAR(30) DEFAULT NULL COMMENT 'Slab key from slab.php (early, regular ...)' AFTER `regCat`,
  ADD COLUMN IF NOT EXISTS `admin_note` VARCHAR(255) DEFAULT NULL COMMENT 'Last admin remark (status change / offline)';
