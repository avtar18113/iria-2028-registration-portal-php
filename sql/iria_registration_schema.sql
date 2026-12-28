-- =============================================================================
-- IRIA registration — full database schema (fresh install)
-- MySQL 5.7+ / MariaDB 10.3+
--
-- phpMyAdmin: create the database (e.g. `iria2028`, collation utf8mb4_unicode_ci),
-- SELECT it on the left, then Import this file. The DB name must match DB_NAME in config.php.
-- =============================================================================

SET NAMES utf8mb4;
SET time_zone = '+05:30';

-- -----------------------------------------------------------------------------
-- 1. registration — one row per delegate
--    Amounts in reg_fee / total / gst / gtotal are INR (the amount charged).
--    International registrations also keep the USD amounts in usd_* columns.
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `registration`;
CREATE TABLE `registration` (
  `srn`                 INT(11)       NOT NULL AUTO_INCREMENT,
  `rid`                 VARCHAR(25)   NOT NULL DEFAULT '0'        COMMENT 'Registration ID (IRIA0001), set after payment',
  `reg_no`              INT(11)       NOT NULL DEFAULT 0          COMMENT 'Running number behind rid',
  `refid`               VARCHAR(100)  NOT NULL                    COMMENT 'Random reference, used in receipt links',

  -- personal
  `title`               VARCHAR(10)   DEFAULT NULL,
  `fname`               VARCHAR(100)  DEFAULT NULL,
  `lname`               VARCHAR(100)  DEFAULT NULL,
  `badgename`           VARCHAR(250)  DEFAULT NULL,
  `gender`              VARCHAR(100)  DEFAULT NULL,
  `age`                 INT(11)       DEFAULT NULL,
  `mobile_code`         VARCHAR(6)    DEFAULT NULL                COMMENT 'Country dial code, e.g. 91',
  `mobile`              VARCHAR(100)  DEFAULT NULL                COMMENT 'Dial code + number, digits only (WhatsApp: wa.me/<mobile>)',
  `email`               VARCHAR(100)  DEFAULT NULL,
  `meal`                VARCHAR(100)  NOT NULL DEFAULT 'na',
  `medical_council_no`  VARCHAR(100)  DEFAULT NULL,
  `designation`         VARCHAR(100)  DEFAULT NULL,
  `institute`           VARCHAR(500)  DEFAULT NULL,
  `address`             TEXT,
  `country`             VARCHAR(100)  DEFAULT NULL,
  `state`               VARCHAR(100)  DEFAULT NULL,
  `city`                VARCHAR(100)  DEFAULT NULL,
  `pincode`             VARCHAR(20)   DEFAULT NULL,

  -- membership
  `api_member`          VARCHAR(10)   DEFAULT NULL                COMMENT 'Yes / No',
  `membership_no`       VARCHAR(50)   DEFAULT NULL,
  `verified_member_id`  INT(11)       DEFAULT NULL                COMMENT '1 = verified by server',
  `member_type`         VARCHAR(20)   DEFAULT NULL                COMMENT 'EM / PLM / MEMBER',

  -- category
  `regTyp`              VARCHAR(70)   DEFAULT NULL                COMMENT 'Indian / International',
  `regCat`              VARCHAR(200)  DEFAULT NULL,
  `reg_slab`            VARCHAR(30)   DEFAULT NULL                COMMENT 'Slab key from slab.php (early, regular ...)',

  -- accompanying persons (max 3)
  `total_accompany`     INT(11)       DEFAULT 0                   COMMENT 'All accompanying persons (incl. added later)',
  `accPerson`           INT(11)       DEFAULT NULL                COMMENT 'Accompanying persons paid with the registration',
  `a1name`              VARCHAR(60)   DEFAULT NULL,
  `a1age`               VARCHAR(4)    DEFAULT NULL,
  `accFee1`             INT(11)       DEFAULT NULL,
  `a2name`              VARCHAR(60)   DEFAULT NULL,
  `a2age`               VARCHAR(4)    DEFAULT NULL,
  `accFee2`             INT(11)       DEFAULT NULL,
  `a3name`              VARCHAR(60)   DEFAULT NULL,
  `a3age`               VARCHAR(4)    DEFAULT NULL,
  `accFee3`             INT(11)       DEFAULT NULL,
  `accompany_fee`       VARCHAR(10)   DEFAULT NULL                COMMENT 'INR per person',
  `accompany_total_fee` VARCHAR(10)   DEFAULT NULL,
  `acc_total`           INT(11)       DEFAULT NULL,

  -- workshops chosen during registration
  `workshop_total`      INT(11)       NOT NULL DEFAULT 0          COMMENT 'INR',
  `usd_workshop_total`  DECIMAL(10,2) DEFAULT NULL,

  -- fees in INR (amount charged)
  `reg_fee`             INT(11)       DEFAULT NULL,
  `total`               INT(11)       DEFAULT NULL                COMMENT 'Subtotal before GST',
  `gst`                 INT(11)       DEFAULT NULL,
  `charges`             INT(11)       DEFAULT NULL,
  `gtotal`              INT(11)       DEFAULT NULL                COMMENT 'Total payable (INR)',

  -- International form (USD)
  `currency`            CHAR(3)       NOT NULL DEFAULT 'INR'      COMMENT 'Currency shown to the delegate',
  `exchange_rate`       DECIMAL(10,4) DEFAULT NULL                COMMENT 'INR per USD used',
  `usd_reg_fee`         DECIMAL(10,2) DEFAULT NULL,
  `usd_acc_fee`         DECIMAL(10,2) DEFAULT NULL                COMMENT 'USD per accompanying person',
  `usd_total`           DECIMAL(10,2) DEFAULT NULL,
  `usd_gst`             DECIMAL(10,2) DEFAULT NULL,
  `usd_gtotal`          DECIMAL(10,2) DEFAULT NULL,

  -- coupon
  `coupon_code`         VARCHAR(50)   DEFAULT NULL,
  `coupon_price`        DECIMAL(10,2) DEFAULT NULL                COMMENT 'Coupon fee in the form currency',
  `offer`               VARCHAR(100)  DEFAULT NULL,

  -- payment
  `p_status`            VARCHAR(20)   DEFAULT NULL                COMMENT 'Pending / success / failed / cancelled',
  `payment_mode`        VARCHAR(30)   DEFAULT 'Payment Gateway',
  `pay_method`          VARCHAR(20)   DEFAULT NULL                COMMENT 'Razorpay / Complimentary',
  `razorpayOrderId`     VARCHAR(100)  DEFAULT NULL,
  `razorpay_payment_id` VARCHAR(150)  DEFAULT NULL,
  `utr_id`              VARCHAR(100)  DEFAULT NULL                COMMENT 'For manual UPI entries',
  `paid_at`             DATETIME      DEFAULT NULL,
  `credit`              VARCHAR(150)  DEFAULT NULL,

  -- misc
  `ref`                 VARCHAR(100)  DEFAULT NULL,
  `reg_mode`            VARCHAR(100)  DEFAULT NULL                COMMENT 'Online / Spot',
  `sendmail`            VARCHAR(10)   DEFAULT '0'                 COMMENT '1 = confirmation email sent',
  `faculty_email`       VARCHAR(255)  DEFAULT NULL,
  `admin_note`          VARCHAR(255)  DEFAULT NULL                COMMENT 'Last admin remark (status change / offline)',
  `del`                 INT(11)       DEFAULT 0                   COMMENT '1 = deleted',
  `dateCreated`         DATETIME      NOT NULL,
  `dateUpdated`         DATETIME      DEFAULT NULL,

  PRIMARY KEY (`srn`),
  KEY `idx_reg_email`      (`email`),
  KEY `idx_reg_membership` (`membership_no`),
  KEY `idx_reg_rid`        (`rid`),
  KEY `idx_reg_regno`      (`reg_no`),
  KEY `idx_reg_order`      (`razorpayOrderId`),
  KEY `idx_reg_status`     (`p_status`, `del`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. member_details — IRIA members used by "Are you a member?" verification
--    membership_no decides the category:
--      contains PLM (e.g. IRIA/PLM/123)  -> Provisional Life Member
--      EM as its own part (EM123, IRIA/EM/5) -> Emeritus Member (complimentary)
--      anything else                      -> IRIA Member
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `member_details`;
CREATE TABLE `member_details` (
  `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `membership_no` VARCHAR(50)   NOT NULL,
  `first_name`    VARCHAR(100)  DEFAULT NULL,
  `last_name`     VARCHAR(100)  DEFAULT NULL,
  `email`         VARCHAR(150)  DEFAULT NULL,
  `mobile`        VARCHAR(20)   DEFAULT NULL                COMMENT 'digits only, with or without 91',
  `country`       VARCHAR(100)  DEFAULT 'India',
  `state`         VARCHAR(100)  DEFAULT NULL,
  `city`          VARCHAR(100)  DEFAULT NULL,
  `pin_code`      VARCHAR(20)   DEFAULT NULL,
  `address`       TEXT,
  `status`        TINYINT(1)    NOT NULL DEFAULT 1           COMMENT '1 = active, 0 = blocked',
  `created_at`    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_membership_no` (`membership_no`),
  KEY `idx_member_email`  (`email`),
  KEY `idx_member_mobile` (`mobile`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. payment_logs — every Razorpay step (order created, callback, webhook, errors)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `payment_logs`;
CREATE TABLE `payment_logs` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `srn`        INT(11)         NOT NULL DEFAULT 0,
  `event`      VARCHAR(50)     NOT NULL,
  `order_id`   VARCHAR(100)    DEFAULT NULL,
  `payment_id` VARCHAR(150)    DEFAULT NULL,
  `payload`    MEDIUMTEXT,
  `created_at` TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_log_srn`   (`srn`),
  KEY `idx_log_order` (`order_id`),
  KEY `idx_log_event` (`event`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. workshops — the workshop list (fees per form currency, seat limit)
--    slot: 'Pre Lunch' / 'Post Lunch' / 'Full Day' — a delegate cannot take two
--    workshops in the same day + slot (Full Day blocks both halves).
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `workshops`;
CREATE TABLE `workshops` (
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
DROP TABLE IF EXISTS `addon_orders`;
CREATE TABLE `addon_orders` (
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

DROP TABLE IF EXISTS `addon_order_items`;
CREATE TABLE `addon_order_items` (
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
DROP TABLE IF EXISTS `workshop_registrations`;
CREATE TABLE `workshop_registrations` (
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
-- complementary_person_allow — people allowed a free registration (Past Presidents)
-- Verified by email on the Indian form. Sample row: sql/complementary_person_allow.sql
-- -----------------------------------------------------------------------------
CREATE TABLE `complementary_person_allow` (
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
-- (registration.reg_slab and admin_note are already in the CREATE TABLE above)
