-- =============================================================================
-- Upgrade an existing `registration` table to the latest columns.
-- Safe to run more than once (MariaDB / XAMPP: ADD COLUMN IF NOT EXISTS).
-- phpMyAdmin: select your database (e.g. iria2028) > SQL tab > paste > Go.
-- (A fresh install does not need this — use iria_registration_schema.sql.)
-- =============================================================================

ALTER TABLE `registration`
  ADD COLUMN IF NOT EXISTS `mobile_code`   VARCHAR(6)    DEFAULT NULL COMMENT 'Country dial code, e.g. 91' AFTER `age`,
  ADD COLUMN IF NOT EXISTS `member_type`   VARCHAR(20)   DEFAULT NULL COMMENT 'EM / PLM / MEMBER',
  ADD COLUMN IF NOT EXISTS `currency`      CHAR(3)       NOT NULL DEFAULT 'INR',
  ADD COLUMN IF NOT EXISTS `exchange_rate` DECIMAL(10,4) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `usd_reg_fee`   DECIMAL(10,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `usd_acc_fee`   DECIMAL(10,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `usd_total`     DECIMAL(10,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `usd_gst`       DECIMAL(10,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `usd_gtotal`    DECIMAL(10,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `coupon_code`   VARCHAR(50)   DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `coupon_price`  DECIMAL(10,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `utr_id`        VARCHAR(100)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `paid_at`       DATETIME      DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `workshop_total` INT(11)      NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `usd_workshop_total` DECIMAL(10,2) DEFAULT NULL;

-- New tables (workshops, add-on payments). Created only if missing.
-- If they already exist this part changes nothing.


-- -----------------------------------------------------------------------------
-- 4. workshops — the workshop list (fees per form currency, seat limit)
--    slot: 'Pre Lunch' / 'Post Lunch' / 'Full Day' — a delegate cannot take two
--    workshops in the same day + slot (Full Day blocks both halves).
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `workshops` (
  `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `workshop_name` VARCHAR(255)  NOT NULL,
  `description`   VARCHAR(500)  DEFAULT NULL,
  `day_no`        TINYINT UNSIGNED NOT NULL,
  `workshop_date` DATE          NOT NULL,
  `slot`          ENUM('Pre Lunch','Post Lunch','Full Day') NOT NULL,
  `fee_inr`       DECIMAL(10,2) NOT NULL DEFAULT 0          COMMENT 'Indian form fee (INR, + GST)',
  `fee_usd`       DECIMAL(10,2) NOT NULL DEFAULT 0          COMMENT 'International form fee (USD, + GST)',
  `seat_limit`    INT UNSIGNED  NOT NULL DEFAULT 50,
  `is_active`     TINYINT(1)    NOT NULL DEFAULT 1,
  `sort_order`    INT           NOT NULL DEFAULT 0,
  `created_at`    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ws_day_slot` (`day_no`, `slot`),
  KEY `idx_ws_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. addon_orders — payments made AFTER registration
--    (extra accompanying persons and/or workshops)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `addon_orders` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_no`            VARCHAR(40)   NOT NULL                 COMMENT 'e.g. IRIA28-AD-7F3A91C2',
  `ref_token`           VARCHAR(40)   NOT NULL                 COMMENT 'random, used in receipt links',
  `srn`                 INT(11)       NOT NULL                 COMMENT 'registration.srn',
  `currency`            CHAR(3)       NOT NULL DEFAULT 'INR',
  `exchange_rate`       DECIMAL(10,4) DEFAULT NULL,
  `base_inr`            INT(11)       NOT NULL DEFAULT 0,
  `gst_inr`             INT(11)       NOT NULL DEFAULT 0,
  `total_inr`           INT(11)       NOT NULL DEFAULT 0       COMMENT 'amount charged',
  `usd_base`            DECIMAL(10,2) DEFAULT NULL,
  `usd_gst`             DECIMAL(10,2) DEFAULT NULL,
  `usd_total`           DECIMAL(10,2) DEFAULT NULL,
  `payment_status`      ENUM('pending','paid','failed','cancelled') NOT NULL DEFAULT 'pending',
  `razorpay_order_id`   VARCHAR(100)  DEFAULT NULL,
  `razorpay_payment_id` VARCHAR(150)  DEFAULT NULL,
  `hold_expires_at`     DATETIME      DEFAULT NULL           COMMENT 'workshop seats held until',
  `paid_at`             DATETIME      DEFAULT NULL,
  `email_sent`          TINYINT(1)    NOT NULL DEFAULT 0,
  `created_at`          TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_addon_order_no` (`order_no`),
  KEY `idx_addon_srn` (`srn`),
  KEY `idx_addon_rzp` (`razorpay_order_id`),
  KEY `idx_addon_status` (`payment_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `addon_order_items` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`    BIGINT UNSIGNED NOT NULL,
  `item_type`   ENUM('accompany','workshop') NOT NULL,
  `workshop_id` INT UNSIGNED  DEFAULT NULL,
  `label`       VARCHAR(255)  NOT NULL                 COMMENT 'workshop name or "Accompanying Person"',
  `person_name` VARCHAR(60)   DEFAULT NULL,
  `person_age`  VARCHAR(4)    DEFAULT NULL,
  `fee_inr`     INT(11)       NOT NULL DEFAULT 0      COMMENT 'before GST',
  `fee_usd`     DECIMAL(10,2) DEFAULT NULL,
  `created_at`  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_item_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 6. workshop_registrations — every workshop seat (during or after registration)
--    Seats used = paid rows + pending rows whose hold has not expired.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `workshop_registrations` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `srn`             INT(11)       NOT NULL,
  `workshop_id`     INT UNSIGNED  NOT NULL,
  `source`          ENUM('registration','addon') NOT NULL,
  `addon_order_id`  BIGINT UNSIGNED DEFAULT NULL,
  `status`          ENUM('pending','paid','cancelled') NOT NULL DEFAULT 'pending',
  `fee_inr`         INT(11)       NOT NULL DEFAULT 0,
  `fee_usd`         DECIMAL(10,2) DEFAULT NULL,
  `hold_expires_at` DATETIME      DEFAULT NULL,
  `paid_at`         DATETIME      DEFAULT NULL,
  `created_at`      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wr_srn` (`srn`),
  KEY `idx_wr_workshop_status` (`workshop_id`, `status`),
  KEY `idx_wr_order` (`addon_order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 7. complementary_person_allow — Past Presidents and other complimentary delegates
--    (sample row: sql/complementary_person_allow.sql)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `complementary_person_allow` (
  `id`              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `year`            SMALLINT UNSIGNED NOT NULL                COMMENT 'Conference year, e.g. 2028',
  `folio_no`        VARCHAR(50)   DEFAULT NULL                COMMENT 'IRIA membership / folio number',
  `title`           VARCHAR(10)   DEFAULT NULL                COMMENT 'Dr. / Prof. / Mr. / Ms.',
  `name`            VARCHAR(150)  NOT NULL,
  `email`           VARCHAR(150)  NOT NULL                    COMMENT 'Used to verify on the registration form',
  `mobile`          VARCHAR(20)   DEFAULT NULL,
  `category`        VARCHAR(30)   NOT NULL DEFAULT 'past_president' COMMENT 'Category key in slab.php',
  `designation`     VARCHAR(150)  DEFAULT NULL                COMMENT 'e.g. Past President 2019',
  `city`            VARCHAR(80)   DEFAULT NULL,
  `state`           VARCHAR(80)   DEFAULT NULL,
  `remarks`         VARCHAR(255)  DEFAULT NULL,
  `is_active`       TINYINT(1)    NOT NULL DEFAULT 1          COMMENT '1 = allowed, 0 = blocked',
  `registered_srn`  INT UNSIGNED  DEFAULT NULL                COMMENT 'registration.srn once confirmed',
  `registered_at`   DATETIME      DEFAULT NULL,
  `created_at`      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_comp_year_email` (`year`, `email`),
  KEY `idx_comp_category` (`category`),
  KEY `idx_comp_folio` (`folio_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- WhatsApp: templates, delegate groups, send log (same as sql/whatsapp.sql)
-- =============================================================================
-- -----------------------------------------------------------------------------
-- 1. whatsapp_templates — one row per message type (event_key)
-- -----------------------------------------------------------------------------
-- event_key       when the message is sent (used by the code, do not rename):
--                   reg_confirmed   right after a registration is confirmed (paid / complimentary)
--                   addon_confirmed after an add-on payment (accompanying / workshops)
--                   payment_pending reminder every few days while a registration is unpaid
--                   slab_ending     2 days and 1 day before the current tariff slab ends
-- template_name   the approved Meta template name (sent as "name")
-- language        template language code (sent as "language"), e.g. en, en_US
-- body_params     JSON list of variables {{1}}, {{2}} ... in order (sent as "bodyParams").
--                 Tokens filled in by the code:
--                   {name} {first_name} {title_name} {conference} {conference_dates} {venue}
--                   {rid} {category} {amount} {currency_amount} {email} {mobile}
--                   {receipt_url} {status_url} {register_url} {group_link} {group_name}
--                   {slab_name} {slab_end} {next_slab_name} {current_fee} {next_fee}
--                   {days_left} {helpdesk_email} {helpdesk_phone}
--                 Plain text without braces is sent as it is.
-- header_type     none / image / video / document  (template with a media header)
-- header_media    image/file path or full URL. A path like assets/img/wa_header.jpg is
--                 turned into $regPath/assets/img/wa_header.jpg (must be public https).
-- button_params   JSON list for a dynamic URL button (optional), same tokens.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `whatsapp_templates` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `event_key`      VARCHAR(40)   NOT NULL,
  `template_name`  VARCHAR(120)  NOT NULL                 COMMENT 'Approved Meta template name',
  `language`       VARCHAR(15)   NOT NULL DEFAULT 'en',
  `category`       VARCHAR(20)   NOT NULL DEFAULT 'UTILITY' COMMENT 'UTILITY / MARKETING (for reference)',
  `header_type`    VARCHAR(10)   NOT NULL DEFAULT 'none'  COMMENT 'none / image / video / document',
  `header_media`   VARCHAR(500)  DEFAULT NULL             COMMENT 'Image path or URL for the header',
  `body_params`    TEXT          NOT NULL                 COMMENT 'JSON array of tokens, in {{1}} {{2}} order',
  `button_params`  TEXT          DEFAULT NULL             COMMENT 'JSON array for a dynamic URL button',
  `body_preview`   TEXT          DEFAULT NULL             COMMENT 'Approved template text, for reference',
  `is_active`      TINYINT(1)    NOT NULL DEFAULT 1,
  `created_at`     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_wa_event` (`event_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `whatsapp_templates`
  (`event_key`, `template_name`, `language`, `category`, `header_type`, `header_media`, `body_params`, `body_preview`, `is_active`)
VALUES
  ('reg_confirmed', 'reg_confermation', 'en', 'UTILITY', 'none', NULL,
   '["{name}", "{conference}", "{rid}", "{receipt_url}", "{conference}"]',
   'Dear {{1}}, your registration for {{2}} is confirmed. Registration ID: {{3}}. View your registration: {{4}}. Team {{5}}', 1),

  ('addon_confirmed', 'addon_confirmation', 'en', 'UTILITY', 'none', NULL,
   '["{name}", "{conference}", "{rid}", "{status_url}"]',
   'Dear {{1}}, your add-on payment for {{2}} (Registration ID {{3}}) is received. Details: {{4}}', 0),

  ('payment_pending', 'reg_payment_pending', 'en', 'MARKETING', 'none', NULL,
   '["{name}", "{conference}", "{register_url}", "{helpdesk_phone}"]',
   'Dear {{1}}, your registration for {{2}} is not complete yet. Complete it here: {{3}}. Need help? {{4}}', 0),

  ('slab_ending', 'reg_slab_ending', 'en', 'MARKETING', 'none', NULL,
   '["{name}", "{slab_name}", "{conference}", "{slab_end}", "{register_url}"]',
   'Dear {{1}}, the {{2}} tariff for {{3}} ends on {{4}}. Register now: {{5}}', 0);

-- -----------------------------------------------------------------------------
-- 2. whatsapp_groups — delegate WhatsApp groups, filled in order
-- -----------------------------------------------------------------------------
-- Confirmed delegates are spread by Registration number (reg_no):
--   group 1 = reg no 1 to capacity (800), group 2 = the next 800, and so on (by sort_order).
-- The link goes in the confirmation email, the WhatsApp message ({group_link})
-- and the delegate's status page. Add a new row before the last group fills up.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `whatsapp_groups` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `group_name`   VARCHAR(100)  NOT NULL,
  `invite_link`  VARCHAR(255)  NOT NULL                 COMMENT 'https://chat.whatsapp.com/...',
  `capacity`     INT UNSIGNED  NOT NULL DEFAULT 800     COMMENT 'Delegates sent to this group',
  `sort_order`   INT           NOT NULL DEFAULT 1,
  `is_active`    TINYINT(1)    NOT NULL DEFAULT 1,
  `created_at`   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wag_order` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Replace the links with your real group invite links:
-- INSERT INTO whatsapp_groups (group_name, invite_link, capacity, sort_order) VALUES
--   ('IRIA 2028 Delegates 1', 'https://chat.whatsapp.com/XXXXXXXX1', 800, 1),
--   ('IRIA 2028 Delegates 2', 'https://chat.whatsapp.com/XXXXXXXX2', 800, 2),
--   ('IRIA 2028 Delegates 3', 'https://chat.whatsapp.com/XXXXXXXX3', 800, 3);

-- -----------------------------------------------------------------------------
-- 3. whatsapp_logs — every message sent (or failed / skipped)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `whatsapp_logs` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `srn`            INT           DEFAULT NULL           COMMENT 'registration.srn',
  `mobile`         VARCHAR(20)   NOT NULL,
  `event_key`      VARCHAR(40)   NOT NULL,
  `event_ref`      VARCHAR(120)  DEFAULT NULL           COMMENT 'Stops the same message being sent twice',
  `template_name`  VARCHAR(120)  DEFAULT NULL,
  `request_json`   TEXT          DEFAULT NULL,
  `http_code`      INT           DEFAULT NULL,
  `response`       TEXT          DEFAULT NULL,
  `status`         VARCHAR(10)   NOT NULL               COMMENT 'sent / failed / skipped',
  `error`          VARCHAR(255)  DEFAULT NULL,
  `created_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wal_mobile_event` (`mobile`, `event_key`, `status`),
  KEY `idx_wal_ref` (`event_ref`),
  KEY `idx_wal_srn` (`srn`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- Admin portal: users, activity log, registration.reg_slab (same as sql/admin.sql)
-- First login: admin@iria2028.com / ChangeMe@2028 (must be changed)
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
