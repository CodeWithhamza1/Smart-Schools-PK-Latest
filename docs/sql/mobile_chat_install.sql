-- Run manually in the target school's database after taking a backup.
-- Existing chat tables and student authentication are reused without alteration.
CREATE TABLE IF NOT EXISTS `mobile_chat_staff_tokens` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `staff_id` INT NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `credential_version` CHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mobile_chat_token` (`token_hash`),
  KEY `idx_mobile_chat_staff` (`staff_id`),
  KEY `idx_mobile_chat_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `mobile_chat_login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_key` CHAR(64) NOT NULL,
  `account_key` CHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mobile_chat_login_ip` (`ip_key`, `created_at`),
  KEY `idx_mobile_chat_login_account` (`account_key`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Upgrade existing mobile chat installations. Back up the target database first.
-- This does not alter or delete existing chat rows or convert their storage engines.
CREATE TABLE IF NOT EXISTS `mobile_chat_message_receipts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `message_id` INT NOT NULL,
  `sender_chat_user_id` INT NOT NULL,
  `client_message_id` VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `chat_connection_id` INT NOT NULL,
  `chat_user_id` INT NOT NULL,
  `message` TEXT NOT NULL,
  `is_first` TINYINT NOT NULL DEFAULT 0,
  `is_read` TINYINT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_chat_receipt_message` (`message_id`),
  UNIQUE KEY `uq_chat_sender_client_message` (`sender_chat_user_id`, `client_message_id`),
  KEY `idx_chat_receipt_connection` (`chat_connection_id`, `message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
