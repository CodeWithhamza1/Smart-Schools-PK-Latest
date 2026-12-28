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
