<?php
defined('BASEPATH') or exit('No direct script access allowed');

/** Chat messages retain the legacy convention: chat_user_id is the RECIPIENT. */
class Mobile_chat_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->db->db_debug = false;
        $query = $this->db->select('timezone')->order_by('id', 'ASC')->get('sch_settings', 1);
        if (!$query) $this->deny(503, 'Chat storage is temporarily unavailable.');
        $setting = $query->row_array();
        if ($setting && in_array($setting['timezone'], timezone_identifiers_list(), true)) {
            date_default_timezone_set($setting['timezone']);
        }
    }

    public function authenticate($id, $token, $role)
    {
        if (!is_string($id) || !ctype_digit($id) || (int) $id < 1 || !is_string($token) || $token === '') {
            $this->deny(401, 'Login required.');
        }
        $role = $role === null || $role === '' ? 'student' : strtolower($role);
        if ($role === 'staff') {
            $this->staff_storage();
            $session = $this->db->where('staff_id', (int) $id)->where('token_hash', hash('sha256', $token))
                ->where('expires_at >', gmdate('Y-m-d H:i:s'))->get('mobile_chat_staff_tokens')->row_array();
            $staff = $this->db->where('id', (int) $id)->where('is_active', 1)->get('staff')->row_array();
            if (!$session || !$staff || !hash_equals($session['credential_version'], hash('sha256', $staff['password']))) {
                $this->deny(401, 'Staff session is invalid or expired.');
            }
            return array('type' => 'staff', 'id' => (int) $id, 'token_hash' => $session['token_hash']);
        }
        if ($role !== 'student') $this->deny(403, 'Chat supports student and staff accounts.');
        $session = $this->db->where('users_id', (int) $id)->where('token', $token)
            ->where('expired_at >', date('Y-m-d H:i:s'))->get('users_authentication')->row_array();
        if (!$session) $this->deny(401, 'Student session is invalid or expired.');
        $user = $this->db->where('id', (int) $id)->where('is_active', 'yes')->get('users')->row_array();
        if (!$user) $this->deny(401, 'Account is disabled.');
        if ($user['role'] !== 'student') $this->deny(403, 'Parent chat is not enabled. Use a student account.');
        if (!$this->person('student', (int) $user['user_id'])) $this->deny(401, 'Student account is disabled.');
        return array('type' => 'student', 'id' => (int) $user['user_id']);
    }

    public function staff_login($email, $password, $ip)
    {
        $this->staff_storage();
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $this->deny(422, 'A valid email is required.');
        $ipKey = hash('sha256', $ip);
        $accountKey = hash('sha256', $ip . '|' . $email);
        $since = gmdate('Y-m-d H:i:s', time() - 900);
        $ipFailures = $this->db->where('ip_key', $ipKey)->where('created_at >', $since)->count_all_results('mobile_chat_login_attempts');
        $failures = $this->db->where('account_key', $accountKey)->where('created_at >', $since)->count_all_results('mobile_chat_login_attempts');
        if ($ipFailures >= 30 || $failures >= 5) $this->deny(429, 'Too many login attempts. Try again in 15 minutes.');
        $staff = $this->db->where('email', $email)->where('is_active', 1)->get('staff')->row_array();
        if (!$staff || !password_verify($password, $staff['password'])) {
            $this->db->insert('mobile_chat_login_attempts', array('ip_key' => $ipKey, 'account_key' => $accountKey,
                'created_at' => gmdate('Y-m-d H:i:s')));
            $this->deny(401, 'Invalid email or password.');
        }
        $token = bin2hex(random_bytes(32));
        $expires = gmdate('Y-m-d H:i:s', time() + 30 * 86400);
        if (!$this->db->insert('mobile_chat_staff_tokens', array('staff_id' => (int) $staff['id'],
            'token_hash' => hash('sha256', $token), 'credential_version' => hash('sha256', $staff['password']),
            'created_at' => gmdate('Y-m-d H:i:s'), 'expires_at' => $expires))) $this->deny(500, 'Unable to create staff session.');
        $this->db->where('created_at <', $since)->delete('mobile_chat_login_attempts');
        $this->db->where('expires_at <', gmdate('Y-m-d H:i:s'))->delete('mobile_chat_staff_tokens');
        return array('id' => (int) $staff['id'], 'token' => $token, 'role' => 'staff', 'chat_role' => 'staff',
            'expires_at' => str_replace(' ', 'T', $expires) . 'Z', 'record' => $this->person('staff', (int) $staff['id']));
    }

    public function staff_logout($actor)
    {
        $this->db->where('staff_id', $actor['id'])->where('token_hash', $actor['token_hash'])->delete('mobile_chat_staff_tokens');
    }

    private function staff_storage()
    {
        if (!$this->db->table_exists('mobile_chat_staff_tokens') || !$this->db->table_exists('mobile_chat_login_attempts')) {
            $this->deny(503, 'Mobile chat migration has not been installed.');
        }
    }

    private function person($type, $id)
    {
        if (!in_array($type, array('staff', 'student'), true)) return null;
        $row = $this->db->where('id', $id)->where('is_active', $type === 'staff' ? 1 : 'yes')
            ->get($type === 'staff' ? 'staff' : 'students')->row_array();
        if (!$row) return null;
        $name = $type === 'staff' ? trim($row['name'] . ' ' . $row['surname']) :
            trim($row['firstname'] . ' ' . (isset($row['middlename']) ? $row['middlename'] : '') . ' ' . $row['lastname']);
        return array('user_id' => (int) $row['id'], 'user_type' => $type,
            'staff_id' => $type === 'staff' ? (int) $row['id'] : null,
            'student_id' => $type === 'student' ? (int) $row['id'] : null,
            'name' => $name, 'image' => $row['image']);
    }

    private function identity($actor, $create = false)
    {
        $key = $actor['type'] . '_id';
        $row = $this->db->where($key, $actor['id'])->where('user_type', $actor['type'])
            ->order_by('id', 'ASC')->get('chat_users', 1)->row_array();
        if (!$row && $create) {
            $data = array($key => $actor['id'], 'user_type' => $actor['type']);
            if (!$this->db->insert('chat_users', $data)) $this->deny(500, 'Unable to create chat identity.');
            $row = array_merge($data, array('id' => $this->db->insert_id()));
        }
        return $row ? (int) $row['id'] : 0;
    }

    public function contacts($actor, $search, $limit, $offset)
    {
        // The student's existing contact policy permits staff only.
        $like = '%' . $this->db->escape_like_str($search) . '%';
        $sql = "SELECT id AS user_id, 'staff' AS user_type, TRIM(CONCAT_WS(' ', name, surname)) AS name, image
            FROM staff WHERE is_active = 1 AND (name LIKE ? ESCAPE '!' OR surname LIKE ? ESCAPE '!')";
        $args = array($like, $like);
        if ($actor['type'] === 'staff') {
            $sql .= " AND id <> ? UNION ALL SELECT id AS user_id, 'student' AS user_type,
                TRIM(CONCAT_WS(' ', firstname, middlename, lastname)) AS name, image
                FROM students WHERE is_active = 'yes' AND (firstname LIKE ? ESCAPE '!' OR lastname LIKE ? ESCAPE '!')";
            $args = array_merge($args, array($actor['id'], $like, $like));
        }
        $sql .= ' ORDER BY name, user_type, user_id LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $rows = $this->db->query($sql, $args)->result_array();
        foreach ($rows as &$row) {
            $row['user_id'] = (int) $row['user_id'];
            $row['staff_id'] = $row['user_type'] === 'staff' ? $row['user_id'] : null;
            $row['student_id'] = $row['user_type'] === 'student' ? $row['user_id'] : null;
        }
        unset($row);
        return $rows;
    }

    public function start($actor, $type, $id)
    {
        $this->transactional_storage(array('chat_users', 'chat_connections', 'chat_messages'));
        if (!in_array($type, array('staff', 'student'), true) || ($actor['type'] === 'student' && $type !== 'staff')) {
            $this->deny(403, 'This contact type is not permitted.');
        }
        if ($actor['type'] === $type && $actor['id'] === $id) $this->deny(422, 'Cannot chat with yourself.');
        $person = $this->person($type, $id);
        if (!$person) $this->deny(404, 'Contact is unavailable.');
        // Serialize native API connection creation, including first-time chat identities.
        $lock = 'mobile_chat_' . substr(hash('sha256', $this->db->database), 0, 32);
        $locked = $this->db->query('SELECT GET_LOCK(?, 5) AS acquired', array($lock))->row_array();
        if (!$locked || (int) $locked['acquired'] !== 1) $this->deny(503, 'Please retry starting the conversation.');
        try {
            if (!$this->db->trans_begin()) $this->deny(503, 'Unable to begin conversation transaction.');
            $mine = $this->identity($actor, true);
            $other = $this->identity(array('type' => $type, 'id' => $id), true);
            $connection = $this->db->query('SELECT * FROM chat_connections WHERE
                (chat_user_one = ? AND chat_user_two = ?) OR (chat_user_one = ? AND chat_user_two = ?)
                ORDER BY id ASC LIMIT 1', array($mine, $other, $other, $mine))->row_array();
            if (!$connection) {
                $connection = array('chat_user_one' => $mine, 'chat_user_two' => $other);
                $this->db->insert('chat_connections', $connection);
                $connection['id'] = $this->db->insert_id();
                $this->db->insert('chat_messages', array('chat_connection_id' => $connection['id'],
                    'chat_user_id' => $other, 'message' => 'you are now connected on chat', 'is_first' => 1,
                    'is_read' => 0, 'created_at' => date('Y-m-d H:i:s')));
            }
            if (!$this->db->trans_status()) $this->deny(500, 'Unable to start conversation.');
            if (!$this->db->trans_commit()) $this->deny(503, 'Conversation commit was not confirmed. Please retry.');
        } catch (Throwable $e) {
            try { $this->db->trans_rollback(); } catch (Throwable $ignored) {}
            throw $e;
        } finally {
            $this->db->query('SELECT RELEASE_LOCK(?)', array($lock));
        }
        $person['chat_user_id'] = $other;
        $page = $this->messages($actor, $connection, 0, 0, 30);
        return array('chat_connection_id' => (int) $connection['id'], 'conversation_id' => (int) $connection['id'],
            'chat_user_id' => $mine, 'chat_to_user' => $other, 'new_user' => $person, 'messages' => $page['messages']);
    }

    public function connection($actor, $id)
    {
        $mine = $this->identity($actor);
        $row = $this->db->where('id', $id)->group_start()->where('chat_user_one', $mine)
            ->or_where('chat_user_two', $mine)->group_end()->get('chat_connections')->row_array();
        if (!$mine || !$row) $this->deny(404, 'Conversation not found.');
        return $row;
    }

    private function other($connection, $mine)
    {
        return (int) ((int) $connection['chat_user_one'] === $mine ? $connection['chat_user_two'] : $connection['chat_user_one']);
    }

    private function message_record($row, $mine, $connection)
    {
        $system = (int) $row['is_first'] === 1;
        $recipient = (int) $row['chat_user_id'];
        $sender = $recipient === (int) $connection['chat_user_one'] ? (int) $connection['chat_user_two'] : (int) $connection['chat_user_one'];
        return array('id' => (int) $row['id'], 'conversation_id' => (int) $row['chat_connection_id'],
            'chat_connection_id' => (int) $row['chat_connection_id'], 'chat_user_id' => $recipient,
            'is_first' => $system ? 1 : 0,
            'sender_chat_user_id' => $system ? null : $sender, 'recipient_chat_user_id' => $recipient,
            'is_mine' => !$system && $recipient !== $mine, 'is_system' => $system,
            'is_read' => (bool) $row['is_read'],
            'message' => html_entity_decode($row['message'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'created_at' => $row['created_at']);
    }

    public function messages($actor, $connection, $after, $before, $limit, $forward = false)
    {
        // Readers wait for in-flight API/web sends before advancing a message-ID cursor.
        $lock = $this->conversation_lock($connection['id']);
        try {
            return $this->message_page($actor, $connection, $after, $before, $limit, $forward);
        } finally {
            $this->release_lock($lock);
        }
    }

    private function message_page($actor, $connection, $after, $before, $limit, $forward)
    {
        $mine = $this->identity($actor);
        $forward = $forward || $after > 0;
        $this->db->where('chat_connection_id', $connection['id']);
        if ($after) $this->db->where('id >', $after);
        if ($before) $this->db->where('id <', $before);
        $rows = $this->db->order_by('id', $forward ? 'ASC' : 'DESC')->get('chat_messages', $limit + 1)->result_array();
        $hasMore = count($rows) > $limit;
        if ($hasMore) array_pop($rows);
        if (!$forward) $rows = array_reverse($rows);
        $result = array();
        foreach ($rows as $row) $result[] = $this->message_record($row, $mine, $connection);
        return array('messages' => $result, 'has_more' => $hasMore,
            'oldest_id' => empty($result) ? null : $result[0]['id'],
            'latest_id' => empty($result) ? null : $result[count($result) - 1]['id']);
    }

    public function send($actor, $connection, $message, $clientKey = null)
    {
        $this->transactional_storage(array('chat_messages', 'chat_connections', 'mobile_chat_message_receipts'));
        $mine = $this->identity($actor);
        $keyLock = $clientKey === null ? null : $this->acquire_lock('chat_key_' . substr(hash('sha256',
            $this->db->database . ':' . $mine . ':' . $clientKey), 0, 40));
        $lock = null;
        try {
            $lock = $this->conversation_lock($connection['id']);
            if (!$this->db->trans_begin()) $this->deny(503, 'Unable to begin message transaction.');
            $rowQuery = $this->db->query('SELECT * FROM chat_connections WHERE id = ? FOR UPDATE', array($connection['id']));
            if (!$rowQuery) $this->storage_failure();
            $connection = $rowQuery->row_array();
            if (!$connection || !in_array($mine, array((int) $connection['chat_user_one'], (int) $connection['chat_user_two']), true)) {
                $this->deny(404, 'Conversation not found.');
            }
            $encoded = $this->encode_message($message);
            $receipt = $clientKey === null ? null : $this->receipt($mine, $clientKey);
            if ($receipt) {
                if ((int) $receipt['chat_connection_id'] !== (int) $connection['id'] || $receipt['message'] !== $encoded) {
                    $this->deny(409, 'client_message_id was already used for another message.');
                }
                $stored = $this->verified_receipt_message($receipt);
                if (!$this->db->trans_commit()) $this->deny(503, 'Message acknowledgement could not be confirmed. Retry with the same client_message_id.');
                return array('message' => $this->message_record($stored, $mine, $connection), 'acknowledged' => true,
                    'duplicate' => true, 'idempotent' => true, 'client_message_id' => $clientKey);
            }
            $other = $this->other($connection, $mine);
            $contact = $this->db->where('id', $other)->get('chat_users')->row_array();
            if (!$contact || !$this->person($contact['user_type'], (int) $contact[$contact['user_type'] . '_id'])) {
                $this->deny(403, 'Contact is unavailable.');
            }
            $row = array('chat_connection_id' => (int) $connection['id'], 'chat_user_id' => $other,
                'message' => $encoded, 'is_first' => 0, 'is_read' => 0, 'created_at' => date('Y-m-d H:i:s'));
            if (!$this->db->insert('chat_messages', $row)) $this->storage_failure();
            $row['id'] = (int) $this->db->insert_id();
            // Detect silent truncation/conversion even on servers with permissive SQL mode.
            $saved = $this->db->where('id', $row['id'])->get('chat_messages');
            if (!$saved) $this->storage_failure();
            $saved = $saved->row_array();
            if (!$saved || $saved['message'] !== $encoded || (int) $saved['chat_user_id'] !== $other) {
                $this->deny(503, 'Message storage verification failed. Keep the message pending.');
            }
            $archive = $row;
            unset($archive['id']);
            $archive['message_id'] = $row['id'];
            $archive['sender_chat_user_id'] = $mine;
            $archive['client_message_id'] = $clientKey;
            if (!$this->db->insert('mobile_chat_message_receipts', $archive)) $this->storage_failure();
            if (!$this->db->trans_status() || !$this->db->trans_commit()) {
                $this->deny(503, 'Message commit was not confirmed. Retry with the same client_message_id.');
            }
            return array('message' => $this->message_record($saved, $mine, $connection), 'acknowledged' => true,
                'duplicate' => false, 'idempotent' => $clientKey !== null, 'client_message_id' => $clientKey);
        } catch (Throwable $e) {
            try { $this->db->trans_rollback(); } catch (Throwable $ignored) {}
            throw $e;
        } finally {
            if ($lock !== null) $this->release_lock($lock);
            if ($keyLock !== null) $this->release_lock($keyLock);
        }
    }

    public function send_status($actor, $connection, $key)
    {
        $this->transactional_storage(array('chat_messages', 'mobile_chat_message_receipts'));
        $mine = $this->identity($actor);
        $keyLock = $this->acquire_lock('chat_key_' . substr(hash('sha256', $this->db->database . ':' . $mine . ':' . $key), 0, 40));
        try {
            $receipt = $this->receipt($mine, $key);
            if (!$receipt || (int) $receipt['chat_connection_id'] !== (int) $connection['id']) {
                return array('acknowledged' => false, 'client_message_id' => $key, 'message' => null);
            }
            return array('acknowledged' => true, 'client_message_id' => $key,
                'message' => $this->message_record($this->verified_receipt_message($receipt), $mine, $connection));
        } finally {
            $this->release_lock($keyLock);
        }
    }

    private function receipt($mine, $key)
    {
        $result = $this->db->where('sender_chat_user_id', $mine)->where('client_message_id', $key)->get('mobile_chat_message_receipts');
        if (!$result) $this->storage_failure();
        return $result->row_array();
    }

    private function verified_receipt_message($receipt)
    {
        $query = $this->db->where('id', $receipt['message_id'])->get('chat_messages');
        if (!$query) $this->storage_failure();
        $row = $query->row_array();
        if (!$row || $row['message'] !== $receipt['message'] ||
            (int) $row['chat_connection_id'] !== (int) $receipt['chat_connection_id'] ||
            (int) $row['chat_user_id'] !== (int) $receipt['chat_user_id']) {
            $this->deny(409, 'Saved message requires recovery. Keep the pending copy and contact the school administrator.');
        }
        return $row;
    }

    private function encode_message($message)
    {
        $encoded = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // Numeric entities preserve emoji on existing utf8mb3 chat columns and web templates.
        return preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', function ($match) {
            $code = unpack('N', mb_convert_encoding($match[0], 'UCS-4BE', 'UTF-8'));
            return '&#' . $code[1] . ';';
        }, $encoded);
    }

    private function transactional_storage($tables)
    {
        $query = $this->db->select('TABLE_NAME, ENGINE')->where('TABLE_SCHEMA', $this->db->database)
            ->where_in('TABLE_NAME', $tables)->get('information_schema.TABLES');
        if (!$query) $this->storage_failure();
        $rows = $query->result_array();
        if (count($rows) !== count($tables)) $this->deny(503, 'Install the mobile chat reliability migration before writing messages.');
        foreach ($rows as $row) {
            if (strtolower($row['ENGINE']) !== 'innodb') $this->deny(503, 'Chat writes require InnoDB tables. Ask the administrator to check storage.');
        }
    }

    private function conversation_lock($id)
    {
        return $this->acquire_lock('chat_conv_' . substr(hash('sha256', $this->db->database . ':' . (int) $id), 0, 40));
    }

    private function acquire_lock($name)
    {
        $query = $this->db->query('SELECT GET_LOCK(?, 2) AS acquired', array($name));
        if (!$query) $this->storage_failure();
        $row = $query->row_array();
        if (!$row || (int) $row['acquired'] !== 1) $this->deny(503, 'Chat is busy. Retry with the same client_message_id.');
        return $name;
    }

    private function release_lock($name)
    {
        try { $this->db->query('SELECT RELEASE_LOCK(?)', array($name)); } catch (Throwable $ignored) {}
    }

    private function storage_failure()
    {
        $this->deny(503, 'Chat storage is temporarily unavailable. Keep the pending message and retry with the same client_message_id.');
    }

    public function mark_read($actor, $connection, $through)
    {
        $mine = $this->identity($actor);
        // Require a message actually displayed by this client, preserving later incoming messages.
        $exists = $this->db->where('id', $through)->where('chat_connection_id', $connection['id'])->count_all_results('chat_messages');
        if (!$exists) $this->deny(422, 'through_id must belong to this conversation.');
        $updated = $this->db->where('chat_connection_id', $connection['id'])->where('chat_user_id', $mine)
            ->where('id <=', $through)->where('is_read', 0)->update('chat_messages', array('is_read' => 1));
        if (!$updated) $this->storage_failure();
        return array('marked_read' => $this->db->affected_rows(), 'through_id' => $through);
    }

    public function unread($actor)
    {
        $mine = $this->identity($actor);
        if (!$mine) return array('total_unread' => 0, 'notifications' => array());
        $rows = $this->db->query('SELECT m.chat_connection_id, COUNT(*) AS no_of_notification
            FROM chat_messages m JOIN chat_connections c ON c.id = m.chat_connection_id
            WHERE m.chat_user_id = ? AND m.is_read = 0 AND (c.chat_user_one = ? OR c.chat_user_two = ?)
            GROUP BY m.chat_connection_id ORDER BY m.chat_connection_id', array($mine, $mine, $mine))->result_array();
        $total = 0;
        foreach ($rows as &$row) {
            $row['chat_connection_id'] = (int) $row['chat_connection_id'];
            $row['no_of_notification'] = (int) $row['no_of_notification'];
            $total += $row['no_of_notification'];
        }
        unset($row);
        return array('total_unread' => $total, 'notifications' => $rows);
    }

    public function conversations($actor, $limit, $offset)
    {
        $mine = $this->identity($actor);
        $out = array();
        if ($mine) {
            $rows = $this->db->query('SELECT c.*, (SELECT MAX(id) FROM chat_messages WHERE chat_connection_id = c.id) AS last_id
                FROM chat_connections c WHERE c.chat_user_one = ? OR c.chat_user_two = ?
                ORDER BY last_id DESC, c.id DESC LIMIT ' . (int) ($limit + 1) . ' OFFSET ' . (int) $offset,
                array($mine, $mine))->result_array();
            $more = count($rows) > $limit;
            if ($more) array_pop($rows);
            foreach ($rows as $row) {
                $out[] = $this->conversation_record($row, $mine);
            }
        }
        return array('chat_user_id' => $mine ?: null, 'conversations' => $out, 'has_more' => isset($more) ? $more : false,
            'limit' => $limit, 'offset' => $offset);
    }

    /** Stable roster scan: message activity cannot move a conversation between pages. */
    public function sync($actor, $after, $snapshot, $limit)
    {
        $mine = $this->identity($actor);
        if (!$mine) return array('conversations' => array(), 'snapshot_id' => 0, 'next_after_connection_id' => $after, 'has_more' => false);
        if ($after && !$snapshot) $this->deny(422, 'snapshot_id is required when continuing a sync.');
        if (!$snapshot) {
            $max = $this->db->select_max('id')->group_start()->where('chat_user_one', $mine)
                ->or_where('chat_user_two', $mine)->group_end()->get('chat_connections')->row_array();
            $snapshot = (int) $max['id'];
        }
        $rows = $this->db->where('id >', $after)->where('id <=', $snapshot)->group_start()
            ->where('chat_user_one', $mine)->or_where('chat_user_two', $mine)->group_end()
            ->order_by('id', 'ASC')->get('chat_connections', $limit + 1)->result_array();
        $more = count($rows) > $limit;
        if ($more) array_pop($rows);
        $out = array();
        foreach ($rows as $row) $out[] = $this->conversation_record($row, $mine);
        return array('conversations' => $out, 'snapshot_id' => $snapshot,
            'next_after_connection_id' => empty($rows) ? $after : (int) $rows[count($rows) - 1]['id'], 'has_more' => $more);
    }

    private function conversation_record($row, $mine)
    {
        $other = $this->other($row, $mine);
        $contact = $this->db->where('id', $other)->get('chat_users')->row_array();
        $person = $contact ? $this->person($contact['user_type'], (int) $contact[$contact['user_type'] . '_id']) : null;
        $last = $this->db->where('chat_connection_id', $row['id'])->order_by('id', 'DESC')->get('chat_messages', 1)->row_array();
        $unread = $this->db->where('chat_connection_id', $row['id'])->where('chat_user_id', $mine)
            ->where('is_read', 0)->count_all_results('chat_messages');
        return array('conversation_id' => (int) $row['id'], 'chat_connection_id' => (int) $row['id'],
            'contact' => $person, 'contact_available' => $person !== null, 'chat_to_user' => $other,
            'unread_count' => $unread, 'last_message' => $last ? $this->message_record($last, $mine, $row) : null);
    }

    private function deny($status, $message) { throw new DomainException($message, $status); }
}
