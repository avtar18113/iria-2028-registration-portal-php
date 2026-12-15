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
