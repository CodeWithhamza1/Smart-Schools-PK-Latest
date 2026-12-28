# Mobile chat API

Implemented in the PHP backend for student and staff mobile clients. The app screens must call these endpoints. Existing web chat and mobile chat share `chat_users`, `chat_connections`, and `chat_messages`.

## Deployment

1. Back up the target database and the two modified controllers. The local pre-change copies are in `backup/mobile_chat_20261224_103410/`.
2. Confirm the target has the existing chat tables and `users_authentication`, plus active staff/student accounts. The API must connect to the same school database as the website. Check that the chat tables use InnoDB for transactional conversation creation.
3. For a fresh installation, run [sql/mobile_chat_install.sql](sql/mobile_chat_install.sql). If the original mobile chat migration is already installed, run only [sql/mobile_chat_reliability.sql](sql/mobile_chat_reliability.sql). These add staff sessions, login-attempt storage, and durable send receipts. They do not modify existing messages, users, passwords, or storage engines. The application does not execute migrations automatically. Writes require InnoDB; a missing receipt table or nontransactional chat table produces HTTP 503 until the administrator has reviewed the deployment.
4. Upload these paths, preserving directories:

   ```text
   api/application/controllers/Auth.php
   api/application/controllers/Webservice.php
   api/application/controllers/Chat.php
   api/application/libraries/Mobile_chat_service.php
   api/application/models/Mobile_chat_model.php
   api/application/core/MY_Loader.php
   api/application/core/MY_Exceptions.php
   application/models/Chatuser_model.php
   application/controllers/admin/Chat.php
   application/controllers/user/Chat.php
   ```

5. Retain the target's existing API configuration and `.htaccess`. No rewrite changes are needed for these controller URLs. Test through HTTPS using a student and a staff test account. Verify a mobile message appears in `/admin/chat`, a web reply appears on mobile, and an unrelated account cannot access either conversation.

Base URL for the user's `/erp` deployment: `https://smartschools.pk/erp/api`. Local source and isolated fixtures have been tested; production deployment and the actual mobile application have not been verified.

Read-only deployment checks:

```sql
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('chat_users','chat_connections','chat_messages',
                    'users_authentication','mobile_chat_staff_tokens','mobile_chat_login_attempts',
                    'mobile_chat_message_receipts');
SHOW COLUMNS FROM chat_users;
SHOW COLUMNS FROM chat_connections;
SHOW COLUMNS FROM chat_messages;
```

Rollback: restore the backed-up controllers/models as a matching set and switch the mobile client back before withdrawing the endpoints. Remove the new chat backend files only after reverting their callers. Retain the receipt table: it contains recovery data and retry acknowledgements for already-sent messages. The two authentication tables may also be retained harmlessly. Never drop the existing chat tables; they contain both web and mobile messages. The reliability-change backup is `backup/mobile_chat_reliability_20261224_104413/`.

## Authentication

All requests require the existing `Client-Service` and `Auth-Key` values configured in `api/application/models/Auth_model.php`. Use HTTPS; do not place passwords or tokens in URLs. Responses use HTTP status codes and a numeric `status`, with `Cache-Control: no-store` on chat responses.

Student login remains `POST /auth/login`:

```json
{"username":"STUDENT_LOGIN","password":"PASSWORD","deviceToken":"FCM_DEVICE_TOKEN"}
```

Use the returned top-level `id` as `User-ID` (the **users table ID**, not `record.student_id`) and the returned `token` as `Authorization`. The token is sent directly, without a `Bearer ` prefix. `Chat-Role: student` is optional. The server derives the student ID from the token's account. Existing student logout remains `/webservice/logout`.

Staff login: `POST /auth/stafflogin` with the staff website credentials:

```json
{"email":"teacher@example.com","password":"PASSWORD"}
```

Response includes `id`, `token`, `role: "staff"`, `chat_role: "staff"`, `expires_at` (UTC), and a public `record`. Staff requests must include all three:

```text
User-ID: <returned staff id>
Authorization: <returned staff token>
Chat-Role: staff
```

Staff sessions last 30 days, are stored as digests, and are rejected after account deactivation or password changes. These tokens authorize chat only; they do not authorize other school API modules or create a browser login. `POST /auth/stafflogout` with `{}` and those headers revokes the current staff token. Staff login is throttled per IP and per email/IP for 15 minutes. Parent chat is not enabled.

## Endpoints

Paths below are relative to the API base. Use JSON objects for POST bodies and `Content-Type: application/json`. All read endpoints also accept POST with the same keys in JSON. The explicitly writable endpoints accept POST only.

| Method | Path | Parameters / JSON |
|---|---|---|
| GET | `/chat/contacts` | `search` (optional), `limit` (1–100, default 30), `offset` (default 0) |
| GET | `/chat/conversations` | `limit`, `offset` |
| POST | `/chat/start` | `user_type`: `staff` or `student`; `user_id`: contact's staff/student ID |
| GET | `/chat/messages` | `conversation_id`, optional `before_id` or `after_id`, `limit` |
| GET | `/chat/updates` | Same as messages; poll using the last displayed `after_id` |
| POST | `/chat/send` | `conversation_id`, `message` |
| POST | `/chat/read` | `conversation_id`, `through_id`: last displayed message ID |
| GET | `/chat/unread` | No parameters |
| GET | `/chat/send_status` | `conversation_id`, `client_message_id` |
| GET | `/chat/sync` | `limit`, optional `after_connection_id` and `snapshot_id` for continuation |

`chat_connection_id` is accepted as an alias for `conversation_id`. Contact search also accepts `keyword`. `start` accepts `Staff`/`Student` case insensitively. `POST /chat/conversations` lists conversations; creation uses `/chat/start`.

Students can search/start conversations with active staff. Staff can search/start with active students and other staff. Repeated native `start` requests reuse an existing connection, including one created through the website. The API serializes native connection creation; the older web creation code does not participate in that lock and existing duplicate web conversations are not merged.

### Contacts and conversations

Contacts return `contacts` and the legacy alias `chat_user`. Each contact includes `user_id`, `user_type`, `staff_id`, `student_id`, `name`, and `image`. Staff images are stored relative to `/uploads/staff_images/`; student image paths are relative to the website root. Empty images should use an app placeholder.

Conversations return `chat_user_id`, `conversations`, `has_more`, `limit`, and `offset`. Each row contains `conversation_id`, `chat_connection_id`, `contact`, `contact_available`, `chat_to_user`, `last_message`, and `unread_count`. An inactive/deleted contact is represented by `contact: null`, `contact_available: false`; sending to it is refused. Lists are ordered by newest message ID and then connection ID.

### Start a conversation

```json
{"user_type":"staff","user_id":25}
```

Response contains `conversation_id`, `chat_connection_id`, `chat_user_id` (your chat identity), `chat_to_user` (other chat identity), `new_user` (contact), and the latest `messages`. These are different ID namespaces: never use a chat identity as a staff/student ID.

### Send a message

```json
{"conversation_id":42,"message":"Please confirm tomorrow's homework.","client_message_id":"5fa90521-d81b-4b0c-903e-2a78635b1984"}
```

Returns HTTP 201:

```json
{
  "status":201,
  "timezone":"Asia/Karachi",
  "message":{
    "id":501,
    "conversation_id":42,
    "sender_chat_user_id":10,
    "recipient_chat_user_id":15,
    "is_mine":true,
    "is_system":false,
    "is_read":false,
    "message":"Please confirm tomorrow's homework.",
    "created_at":"2026-12-24 10:30:00"
  }
}
```

The sender, recipient, and time are determined by the server. Messages must be valid UTF-8, nonempty after trimming, and at most 4000 bytes. Native messages are escaped in storage for the existing web templates and decoded once in JSON. Emoji use numeric HTML entities in storage so existing utf8mb3 columns do not damage four-byte characters. Render JSON `message` as **plain text**, not HTML. Legacy system notices have `is_system: true` and a null sender. `created_at` follows the returned school's `timezone`, matching existing web timestamps.

The send response also includes `acknowledged`, `duplicate`, `idempotent`, and `client_message_id`. HTTP 201 means a new message and its receipt committed together. HTTP 200 with `duplicate: true` means the same retry ID/body had already committed; the response contains the original message ID. Success is returned only after the commit is confirmed and the saved content passes a round-trip verification. Older callers can omit the retry ID, but those requests return `idempotent: false` and cannot be safely retried automatically.

### Message history, updates and read status

- `/chat/messages?conversation_id=42` returns the newest 30 messages, arranged oldest to newest.
- Fetch older history with `before_id=<oldest_id>`.
- Poll for new messages with `/chat/updates?conversation_id=42&after_id=<latest_id>`.
- For a complete reconnect catch-up, start with `after_id=0`. Unlike the newest-history request, this returns the **oldest** pending page, so conversations longer than one page cannot be skipped.
- Responses contain `messages`, `has_more`, `oldest_id`, `latest_id`. If `has_more` is true while polling, continue from the returned `latest_id` until caught up. An empty result returns null cursors; retain the client's existing cursor.
- Fetching messages does **not** mark them read. Once displayed, POST `/chat/read` with the last displayed `through_id`. Only incoming messages in that conversation through that ID are marked read. Later incoming messages remain unread.
- `/chat/unread` returns `total_unread` and `notifications` containing `chat_connection_id` and `no_of_notification`. Counts include unread connection notices, matching the existing website.
- To refresh read receipts on previously sent messages, refetch the latest history. Incremental updates return new messages only.

## Existing chat endpoints repaired

`POST /webservice/searchuser` now delegates to the authenticated contact search; `POST /webservice/addChatUser` delegates to conversation creation. The undefined `chat_records` response is fixed; `chat_records` is now a JSON message array. Existing response keys `chat_user`, `new_user`, `chat_connection_id`, and `user_last_chat` are retained. Successful legacy `addChatUser` responses retain `status: "1"`; native endpoints use numeric HTTP-aligned `status`. Message objects also retain recipient `chat_user_id`, `chat_connection_id`, and `is_first` aliases.

Legacy clients may continue sending `student_id`, but it must match the authenticated student's ID; another student's ID returns 403. Omit it in new clients. Existing clients should refresh contact search after starting a connection; connected contacts can now remain visible because starting a connection reuses it.

Student login now validates missing/malformed fields and permits an omitted `deviceToken` without undefined-index notices. Its existing successful login contract remains unchanged.

Student-login troubleshooting update: an omitted `deviceToken` preserves the previously registered device token. Login resolves enrollment against the school's configured current session, independently of a stale academic-session cookie. Invalid passwords still return only the credential error. Once credentials match, missing/inactive student records, missing enrollment/class/section, disabled accounts and unsupported roles return specific `error_code` values rather than the generic `Account is unavailable` fallback. Missing enrollment is still denied; the API does not invent or change enrollment data.

For a live failure, select the same database used by both `/erp` and `/erp/api`, then run [sql/student_api_login_diagnostic.sql](sql/student_api_login_diagnostic.sql). Its default account is `std19`; change that filter for another student. It returns only account/link/session/class/section status, without passwords or tokens. Compare the configured session against every enrollment session. A login-only deployment update consists of `api/application/controllers/Auth.php`, `api/application/models/Auth_model.php`, and `api/application/models/User_model.php`. Preserve live client-header configuration if it differs. The pre-change copies are in `backup/student_api_login_20261228_140159/`.

## Errors and mobile behavior

| HTTP | Meaning |
|---|---|
| 400 | Invalid JSON object |
| 401 | Missing/expired token, invalid client headers, invalid credentials, or disabled account |
| 403 | Unsupported role/contact or mismatched student identity |
| 404 | Unknown endpoint/contact or conversation unavailable to this user |
| 405 | Wrong HTTP method; see `Allow` header |
| 409 | Retry ID was reused with different content/conversation, or a saved message requires recovery |
| 422 | Missing/invalid fields, empty/oversized message, invalid cursor or pagination |
| 429 | Staff login temporarily throttled |
| 503 | Missing migration, unsupported storage engine, storage failure/outage, or write lock busy. Keep messages pending and honor `Retry-After` |

Use two mobile screens: conversation list and message thread. Poll an open thread every 2–5 seconds while foregrounded; poll unread counts less frequently. Stop timers in the background and refresh on resume. Avoid overlapping polls and deduplicate messages by server ID. Use the outbox/reconnect protocol below for timeouts and app restarts.

Text chat, foreground polling, and read state are included. Mobile UI, attachments, group chat, typing indicators, WebSockets, and background push notifications are not part of this backend change. Existing general school notifications do not automatically provide chat pushes.

## Isolated validation

`php tools/test-mobile-chat.php` requires a separate MariaDB instance on `127.0.0.1:3309` with root/empty password. It resets only the fixed `mobile_chat_api_test` fixture database and runs HTTP calls through a temporary PHP server at `127.0.0.1:8096`. It never uses production connection details. Do not run another server on that test port. The fixture covers authentication, unauthorized access, legacy compatibility, contact permissions, messaging, web-safe storage, read state, pagination, expired/disabled sessions, logout and staff login throttling. Syntax checks and `git diff --check` are also required before deployment.

`php tools/test-mobile-chat.php --stress` additionally uses four independent HTTP workers on ports 8097–8100, resets the separate `mobile_chat_restore_test` fixture, and deliberately shuts down/restarts only the dedicated MariaDB fixture server on port 3309. It requires the XAMPP test binary and the existing `.local-runtime/mobile-chat-mysql/my.ini`. Never point this harness at a shared/deployed database. It exercises 40 simultaneous retries, 80 distinct concurrent messages, 24 concurrent conversation starts, transaction failures, killed connections, lock contention, lost HTTP responses, legacy utf8mb3 emoji, reconnect pagination, the actual web model's lock/write behavior, backup corruption, exact restore rehearsal, outage responses, and restart persistence. The latest run passed 69 checks. These are functional fault/concurrency checks, not production throughput or physical power-loss certification.

## Loss-prevention protocol for the mobile developer

The backend safeguards require a durable mobile outbox. The mobile application's source is not in this checkout, so persistent device storage must be integrated there:

1. Before the first network send, save the text, conversation, account identity, and a randomly generated UUID `client_message_id` into a local transactional database (for example, the app's existing SQLite store). Mark it pending. Scope this store to the school/account; never replay one account's pending messages after switching accounts.
2. POST the saved text and ID to `/chat/send`. Retain exactly the same ID and text across timeouts, offline periods, process death, token refresh, and app restarts. IDs accept 16–100 ASCII letters/digits plus `.`, `_`, `:`, `-`. An identical `Idempotency-Key` header can replace the body field; conflicting header/body keys are rejected.
3. Only after a response with `acknowledged: true`, atomically persist the server message ID and mark/remove the outbox entry. A timeout or HTTP 503 must leave it pending. Use bounded exponential backoff with jitter, honor `Retry-After`, and retry after authentication is restored. A 409 needs user/admin resolution, not a new ID or silent discard.
4. If a response was lost, query `/chat/send_status?conversation_id=42&client_message_id=<saved-id>`. An acknowledged result contains the original message. Otherwise retry `/chat/send` with the same saved ID and body. Concurrent/repeated sends with that ID store one message. Reusing it for different text or another conversation returns 409.
5. Reconnect with `/chat/sync?limit=100`. Scan the roster in ascending immutable connection ID order; continue with `after_connection_id=<next_after_connection_id>&snapshot_id=<snapshot_id>` while `has_more`. Message activity cannot reorder this scan. New connections beyond the initial snapshot are picked up on the next scan. Do not delete cached history because a roster page is empty or a request fails.
6. For each conversation, request `/chat/updates` from the last durably cached ID (`0` on first sync). Cache each page before advancing the cursor. Continue while `has_more`, and retain the existing cursor on empty/error responses. Mark read only after messages were displayed.

Server messages and receipts commit atomically in InnoDB. A second stored copy of each API message remains in `mobile_chat_message_receipts`; replay/status checks flag missing or changed primary rows instead of falsely acknowledging delivery. This table is not automatically purged. It is in the same database, so it does not replace independent backups. Existing historical/web messages have no receipts. Native send/read locks and the updated web writer share a lock to prevent a mobile cursor from passing a still-uncommitted send. Deploy both sides together.

## Backups and integrity checks

Run the read-only [sql/mobile_chat_integrity_check.sql](sql/mobile_chat_integrity_check.sql) to inspect storage engines, database commit durability, missing/changed receipt-backed messages, orphaned records, and duplicate identities. Findings are for review; this change does not automatically merge, delete, or overwrite chat history. For host/power-failure durability, the database administrator must confirm `innodb_flush_log_at_trx_commit=1`, reliable storage, and their normal school database backup/recovery setup.

The CLI backup tool creates a consistent, read-only snapshot of all four chat tables, including their table definitions. It writes to a new `.partial` file, checks disk writes, verifies row counts and a checksum, then renames it to the final filename. It refuses to overwrite files or save private transcripts inside the website folder. Interrupted/corrupt snapshots are never presented as valid backups.

Example PowerShell commands, using your actual database connection and an existing private folder outside the website:

```powershell
# Supply the password through CHAT_BACKUP_DB_PASSWORD using your secret-management process.
php tools/backup-mobile-chat.php --host=127.0.0.1 --port=3306 --user=BACKUP_USER --database=SCHOOL_DATABASE --password-env=CHAT_BACKUP_DB_PASSWORD --output="D:\PrivateSchoolBackups\chat-20261224.ndjson"
php tools/backup-mobile-chat.php --verify="D:\PrivateSchoolBackups\chat-20261224.ndjson"
```

Backups contain private plaintext transcripts. Protect the destination with appropriate account permissions/encryption and copy completed snapshots to separate storage with retention. Run them through the school's existing scheduler if recurring backups are desired; this change does not create a schedule. Keep normal full-school database backups as well, since these snapshots do not include staff/student account tables or authentication tokens.

Before recovery, verify the snapshot, preserve the damaged database, restore into an isolated database, and compare counts/ownership/content before any reviewed production restore. The stress harness performs this exact-copy restore rehearsal in `mobile_chat_restore_test`. Receipts can help investigate a specific missing API message; do not automatically overwrite a primary row that conflicts with its receipt.
