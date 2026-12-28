-- Read-only checks. Run in the intended school database; investigate findings before any repair.
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('chat_users','chat_connections','chat_messages','mobile_chat_message_receipts');

-- For power-loss durability, the database administrator should confirm this is 1.
SHOW VARIABLES LIKE 'innodb_flush_log_at_trx_commit';

-- API messages with a missing/changed primary row. The receipt retains the original payload.
SELECT r.message_id, r.chat_connection_id, r.sender_chat_user_id,
       CASE WHEN m.id IS NULL THEN 'missing_message' ELSE 'changed_message' END AS finding
FROM mobile_chat_message_receipts r
LEFT JOIN chat_messages m ON m.id = r.message_id
WHERE m.id IS NULL OR BINARY m.message <> BINARY r.message
   OR m.chat_connection_id <> r.chat_connection_id OR m.chat_user_id <> r.chat_user_id;

-- Historical web messages do not have receipts; absence of a receipt alone is not data loss.
SELECT m.id AS message_id, m.chat_connection_id, 'missing_connection' AS finding
FROM chat_messages m LEFT JOIN chat_connections c ON c.id = m.chat_connection_id
WHERE c.id IS NULL;

SELECT c.id AS connection_id, 'missing_chat_identity' AS finding
FROM chat_connections c
LEFT JOIN chat_users a ON a.id = c.chat_user_one
LEFT JOIN chat_users b ON b.id = c.chat_user_two
WHERE a.id IS NULL OR b.id IS NULL;

-- Report duplicates for review; never merge/delete automatically.
SELECT user_type, staff_id, student_id, COUNT(*) AS identities
FROM chat_users GROUP BY user_type, staff_id, student_id HAVING COUNT(*) > 1;
