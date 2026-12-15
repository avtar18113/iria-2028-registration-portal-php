-- =============================================================================
-- complementary_person_allow — people allowed a COMPLIMENTARY (free) registration
-- =============================================================================
-- Import into the selected database (iria2028). Safe to run again.
--
-- How it works
--   * The delegate picks "Past President" on the Indian registration form and
--     verifies with their email. The email must match an ACTIVE row here for the
--     current conference year (taken from CONF_NAME, e.g. "IRIA 2028" -> 2028).
--   * `category` is the category key in slab.php ($REG_CATEGORIES['india']),
--     e.g. 'past_president'. Only that category unlocks for the person.
--   * The registration fee is 0. Accompanying persons and workshops are still paid.
--   * When the registration is confirmed, registered_srn / registered_at are filled
--     in, and the same row cannot be used for a second registration.
--
-- Add people:
--   INSERT INTO complementary_person_allow (year, folio_no, title, name, email, mobile, category, designation)
--   VALUES (2028, 'IRIA/1234', 'Dr.', 'Full Name', 'name@example.com', '9811111111', 'past_president', 'Past President 2019');
-- Block someone: UPDATE complementary_person_allow SET is_active = 0 WHERE id = ?;
-- Let someone register again (after cancelling the old registration):
--   UPDATE complementary_person_allow SET registered_srn = NULL, registered_at = NULL WHERE id = ?;
-- =============================================================================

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

-- Test rows (remove or replace with the real list before going live)
INSERT IGNORE INTO `complementary_person_allow`
  (`year`, `folio_no`, `title`, `name`, `email`, `mobile`, `category`, `designation`, `city`, `state`)
VALUES
  (2028, 'IRIA/PP/0001', 'Dr.', 'Test Past President', 'pastpresident@example.com', '9811111199', 'past_president', 'Past President (test)', 'Bhopal', 'Madhya Pradesh');
