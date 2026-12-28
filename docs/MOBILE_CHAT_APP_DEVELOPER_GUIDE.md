# Mobile chat: roles, screens and API call order

Prepared for Hamza and the mobile app developer on 28 December 2026.

Base URL: `https://smartschools.pk/erp/api`

## Who is talking to whom?

| Participants | Current support |
|---|---|
| Student and staff | Supported, in both directions |
| Staff and another staff member | Supported |
| Parent and staff | Not supported |
| Parent and student, or parent and parent | Not supported |
| Student and another student | Not supported for contact search/new conversations |

This is one-to-one text chat. A teacher is a staff account. Other active staff accounts can also use the implemented staff chat API. Parent login exists for other school features, but a parent token is rejected by the chat API with HTTP 403. Selecting a child does not turn a parent token into a student token. There is no parent-chat switch in these endpoints; supporting it requires a separate backend/app feature. The parent portal should not show this chat feature as available.

Example: a student signs in, selects a staff contact, and starts a conversation. The student and that staff member can then send/reply in the same thread. The staff member may use the mobile staff screen or `/erp/admin/chat` on the website. They share the existing chat database. The parent's account is not a participant.

## Login and headers

Student: `POST /auth/login`

```json
{"username":"STUDENT_USERNAME","password":"PASSWORD"}
```

Staff: `POST /auth/stafflogin`

```json
{"email":"STAFF_EMAIL","password":"PASSWORD"}
```

Both login requests need `Content-Type: application/json`, `Client-Service`, and `Auth-Key`. Obtain the configured client-header values from the backend administrator.

After login, store the returned top-level `id`, `token`, and `role`. Every chat request uses:

```text
Content-Type: application/json
Client-Service: <configured client value>
Auth-Key: <configured auth key>
User-ID: <top-level login response id>
Authorization: <login token directly, without Bearer>
Chat-Role: student OR staff
```

Use a separate token/environment for each participant. A staff request must use the staff login's id/token and `Chat-Role: staff`. Staff tokens are for chat; do not use them as browser sessions or general school API access.

## Which API belongs to which screen?

Paths below are relative to the base URL. JSON request bodies are used for POST.

| Screen / event | API | What the app does next |
|---|---|---|
| Student login | `POST /auth/login` | Save account id/token/role; open Chats |
| Staff login | `POST /auth/stafflogin` | Save staff id/token/role; open Chats |
| Chats list | `GET /chat/conversations?limit=30&offset=0` | Display `conversations`; load more with offset |
| Badge / unread refresh | `GET /chat/unread` | Show `total_unread` and per-thread counts |
| New chat / contact search | `GET /chat/contacts?search=Ali&limit=30&offset=0` | Display `contacts` and let the user choose one |
| Selected a contact | `POST /chat/start` | Send selected contact's user_type/user_id; save returned conversation_id |
| Open existing/new thread | `GET /chat/messages?conversation_id=<id>&limit=30` | Display newest history, already ordered oldest to newest |
| Scroll to older history | `GET /chat/messages?conversation_id=<id>&before_id=<oldest_id>&limit=30` | Prepend older messages while has_more |
| Tap Send | `POST /chat/send` | Send conversation_id/message/client_message_id; wait for acknowledgement |
| Receive while thread is open | `GET /chat/updates?conversation_id=<id>&after_id=<last_cached_id>&limit=30` | Append/cache new messages; continue while has_more |
| Messages actually displayed | `POST /chat/read` | Send conversation_id and last displayed through_id |
| Send timed out / response lost | `GET /chat/send_status?conversation_id=<id>&client_message_id=<saved_id>` | If acknowledged, use original message; otherwise retry the saved send |
| Reconnect / app resumes | `GET /chat/sync?limit=100` | Scan stable conversation roster; then catch up each thread with /chat/updates |
| Staff logout | `POST /auth/stafflogout` with `{}` | Revoke staff token, stop polling and clear active authentication |
| Student logout | `POST /webservice/logout` with `{"deviceToken":"ACTUAL_DEVICE_TOKEN"}` | Revoke student token and stop polling; this legacy route requires deviceToken |

Read endpoints also accept POST with equivalent JSON keys, but use the methods above consistently. `/chat/conversations` lists conversations; it does not create them. Use `/chat/start` to create/reuse a thread. New clients should use `/chat/*`, not the compatibility routes `/webservice/searchuser` and `/webservice/addChatUser`.

## Exact first-use sequence

1. Student or staff signs in through the matching login endpoint.
2. Call `/chat/conversations`. `/chat/unread` can run alongside it for badges.
3. If the list is empty, show an empty state and a New Chat button. `chat_user_id: null` is normal before the first thread. Do not call messages/send with a guessed conversation ID.
4. On New Chat, call `/chat/contacts`; on search text changes, call it again with `search` (debounce input).
5. On contact selection, call `/chat/start` using that selected contact. Use the contact's `user_type` as the recipient type, not the logged-in role.
6. Save the returned `conversation_id`. Open the thread and call `/chat/messages`. Start/reuse does not send the user's typed message; sending is a separate `/chat/send` request.
7. Display fetched messages, mark incoming ones read with `/chat/read`, and refresh badge/list counts.
8. On Send, persist the pending text and retry ID locally, then POST `/chat/send`.
9. While the thread is visible, poll `/chat/updates` every 2-5 seconds. Serialize polls, cache pages, deduplicate by message ID and continue if `has_more: true`.
10. After new incoming messages are displayed, call `/chat/read` again through the last displayed ID. Stop thread timers when leaving the screen/backgrounding; refresh on resume.

For an existing conversation, skip contacts/start: use the selected conversation row's `conversation_id`, then messages -> updates/read/send as needed.

## Copyable request examples

Use placeholders populated from actual responses. Sample IDs in older documents (25, 42, 501) were examples, not production IDs.

Start/reuse a conversation:

```json
{"user_type":"{{contact_type}}","user_id":"{{contact_id}}"}
```

Take `contact_type` and `contact_id` from the selected `/chat/contacts` row's `user_type` and `user_id`. Student contacts will be staff. Staff contacts can be staff or students. Save `/chat/start`'s `conversation_id` in `conversation_id`.

Send a message:

```json
{
  "conversation_id":"{{conversation_id}}",
  "message":"Hello, this is a test message.",
  "client_message_id":"{{client_message_id}}"
}
```

Generate a UUID once per new pending message and persist it. In Postman, save a fixed UUID in the environment. Do not use a fresh dynamic UUID on each retry. A new send returns HTTP 201 and `acknowledged: true`. A matching retry returns HTTP 200, `duplicate: true`, and the original server message ID. Changed text/conversation with the same retry ID returns 409.

Mark read:

```json
{"conversation_id":"{{conversation_id}}","through_id":"{{last_displayed_message_id}}"}
```

## Keep these IDs separate

| Field | Meaning / origin |
|---|---|
| Login top-level `id` | Account identity for User-ID; student users-table ID or staff ID according to login route |
| `record.student_id` | Student record ID; not the student User-ID header |
| Contact `user_id` + `user_type` | Recipient staff/student record from `/chat/contacts`; only for `/chat/start` |
| `chat_user_id` / `chat_to_user` | Internal chat identities; do not use them in place of account/contact IDs |
| `conversation_id` | Thread connection returned by start/list; used by messages/send/read/updates |
| Message `id` | Server message ID; use for after_id, before_id and through_id |
| `client_message_id` | Client-generated retry identity, separate from server message ID |

## Incoming messages and UI

`/chat/messages` and `/chat/updates` return `messages`, `has_more`, `oldest_id` and `latest_id`. Each message includes `id`, `message`, `is_mine`, `is_read`, `is_system` and `created_at`. Use `is_mine` for bubble direction. Show system connection notices separately. Render `message` as plain text and interpret timestamps using the response `timezone`.

Fetch history alone does not mark it read. `/chat/read` marks only incoming rows through `through_id`; it is not a delivery receipt for messages the user has not displayed. To refresh read status of older outgoing messages, refetch latest `/chat/messages`; `/chat/updates` returns new rows only.

## Reconnect and safe delivery

- Keep a durable, account-scoped local outbox. Do not lose a pending message when the app closes, the connection fails, or authentication expires. Retain the original client_message_id and text.
- Clear a pending entry only after `acknowledged: true`, after saving its server message ID locally. Use `/chat/send_status` after an uncertain result or repeat `/chat/send` with the exact same payload.
- Initial full message catch-up uses `/chat/updates?conversation_id=<id>&after_id=0`. Later requests use the last durably cached message ID. Continue while has_more. Empty pages return null message cursors; keep the prior cursor.
- `/chat/sync` is a roster recovery scan, not a message feed. Continue while has_more using `after_connection_id=next_after_connection_id` and the same `snapshot_id`. For each returned thread, catch up messages separately. New threads after that roster snapshot appear in a fresh scan.
- Do not delete local history because a request failed or a roster page is empty. On a different account login, use that account's separate token/cache/outbox.

## Test the two participants end to end

1. Create two Postman environments: Student Test and Staff Test. Keep their login IDs/tokens separate.
2. Student: login -> contacts -> choose the intended staff -> start -> send. Save the actual conversation ID.
3. Staff: login -> conversations. Select the matching student thread -> messages. The student's message should have is_mine=false.
4. Staff: read -> send a reply using a new retry ID.
5. Student: updates after the last cached message ID -> display reply -> read. The staff reply should have is_mine=false for the student.
6. Confirm the same thread appears for that staff account on `/erp/admin/chat`. Repeat a send with the same retry ID/body and confirm no duplicate.
7. An unrelated student/staff account must receive 404 for that conversation. Parent chat must receive 403. Do not treat either as a reason to bypass ownership checks.

## Frequent errors and scope

| Result | Meaning / action |
|---|---|
| 200, empty conversations, null chat_user_id | New account; show New Chat and use contacts -> start |
| 401 | Check configured client headers, login account ID and token; re-login if expired |
| 403 | Parent/unsupported role or contact, disabled/inactive account or enrollment issue; inspect message/error_code |
| 404 Conversation not found | ID does not belong to this account or does not exist; get it from start/list under this login |
| 409 | Retry ID reused for another payload, or saved message requires recovery; keep pending data for resolution |
| 400 / 422 | Fix JSON/input; message must be nonempty UTF-8 and at most 4000 bytes; limit 1-100 |
| 429 / 503 | Honor Retry-After and back off; retain pending messages and reuse their retry IDs |

Included: one-to-one text, web/mobile shared history, polling, unread counts, read state and retry safeguards. Not included: parent chat, group chat, attachments, typing indicators, WebSockets or background chat push. Staff login/device registration does not automatically enable chat push.

This guide describes the current backend implementation and the user's /erp deployment location. Match server files/migrations to the implementation before integration. It does not certify every endpoint's current live deployment. Parent support is clarification only; no new parent functionality was added by this hand-off.
