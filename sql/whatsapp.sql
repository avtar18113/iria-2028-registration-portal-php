-- =============================================================================
-- WhatsApp (Meta API via Webglow Solution) — templates, delegate groups, send log
-- =============================================================================
-- Import into the selected database (iria2028). Safe to run again.
-- Edit rows in phpMyAdmin; no code change is needed to switch a template.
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
