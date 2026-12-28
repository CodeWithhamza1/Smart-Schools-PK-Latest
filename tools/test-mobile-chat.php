<?php
/** php tools/test-mobile-chat.php
 * Requires an ISOLATED MariaDB on 127.0.0.1:3309 (root / empty password).
 * Resets only the fixed fixture database mobile_chat_api_test; never reads production config/data.
 */
if (PHP_SAPI !== 'cli') exit(1);
$alreadyRunning = @fsockopen('127.0.0.1', 8096, $errno, $error, 0.2);
if ($alreadyRunning) {
    fclose($alreadyRunning);
    throw new RuntimeException('Port 8096 is occupied. Stop that server before running this isolated harness.');
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli('127.0.0.1', 'root', '', '', 3309);
$db->set_charset('utf8mb4');
$db->query('CREATE DATABASE IF NOT EXISTS mobile_chat_api_test CHARACTER SET utf8mb4');
$db->select_db('mobile_chat_api_test');
foreach (array('chat_messages', 'chat_connections', 'chat_users', 'users_authentication', 'users', 'staff', 'students',
    'sch_settings', 'sessions', 'languages', 'classes', 'sections', 'student_session',
    'mobile_chat_staff_tokens', 'mobile_chat_login_attempts', 'mobile_chat_message_receipts') as $table) {
    $db->query('DROP TABLE IF EXISTS `' . $table . '`');
}
$sql = array(
    'CREATE TABLE sch_settings (id INT PRIMARY KEY, timezone VARCHAR(64), session_id INT, lang_id INT,
        class_teacher INT, is_rtl INT, cron_secret_key VARCHAR(20), attendence_type INT, name VARCHAR(100), email VARCHAR(100),
        phone VARCHAR(50), address TEXT, dise_code VARCHAR(30), date_format VARCHAR(30), currency VARCHAR(20), currency_symbol VARCHAR(10),
        start_month INT, start_week INT, lastname INT, middlename INT, fee_due_days INT, image VARCHAR(200), theme VARCHAR(20))',
    'CREATE TABLE sessions (id INT PRIMARY KEY, session VARCHAR(30))',
    'CREATE TABLE languages (id INT PRIMARY KEY, language VARCHAR(30))',
    "INSERT INTO sch_settings (id,timezone,session_id,lang_id) VALUES (1,'Asia/Karachi',1,1)",
    "INSERT INTO sessions VALUES (1,'2026-27')", "INSERT INTO languages VALUES (1,'English')",
    'CREATE TABLE staff (id INT PRIMARY KEY, name VARCHAR(50), surname VARCHAR(50), image VARCHAR(100), email VARCHAR(100), password VARCHAR(255), is_active INT)',
    'CREATE TABLE students (id INT PRIMARY KEY, firstname VARCHAR(50), middlename VARCHAR(50), lastname VARCHAR(50), image VARCHAR(100), is_active VARCHAR(10))',
    'CREATE TABLE users (id INT PRIMARY KEY, user_id INT, username VARCHAR(50), password VARCHAR(100), role VARCHAR(20), is_active VARCHAR(10))',
    'CREATE TABLE users_authentication (id INT AUTO_INCREMENT PRIMARY KEY, users_id INT, token VARCHAR(100), expired_at DATETIME)',
    'CREATE TABLE chat_users (id INT AUTO_INCREMENT PRIMARY KEY, user_type VARCHAR(20), staff_id INT NULL, student_id INT NULL)',
    'CREATE TABLE chat_connections (id INT AUTO_INCREMENT PRIMARY KEY, chat_user_one INT, chat_user_two INT)',
    'CREATE TABLE chat_messages (id INT AUTO_INCREMENT PRIMARY KEY, chat_connection_id INT, chat_user_id INT, message TEXT, is_read INT DEFAULT 0, is_first INT DEFAULT 0, created_at DATETIME)',
    "INSERT INTO students VALUES (101,'Student','','One','','yes'),(102,'Other','','Student','','yes')",
    "INSERT INTO users VALUES (11,101,'student','test','student','yes'),(12,102,'other','test','student','yes'),(13,0,'parent','test','parent','yes')",
    "INSERT INTO users_authentication (users_id,token,expired_at) VALUES (11,'student-token','2099-01-01'),(12,'other-token','2099-01-01'),(13,'parent-token','2099-01-01')",
    "ALTER TABLE students ADD guardian_name VARCHAR(100) DEFAULT '', ADD app_key VARCHAR(255) DEFAULT 'registered-device'",
    'CREATE TABLE classes (id INT PRIMARY KEY, class VARCHAR(30))',
    'CREATE TABLE sections (id INT PRIMARY KEY, section VARCHAR(30))',
    'CREATE TABLE student_session (id INT AUTO_INCREMENT PRIMARY KEY, student_id INT, session_id INT, class_id INT, section_id INT)',
    "INSERT INTO classes VALUES (1,'Class 1')", "INSERT INTO sections VALUES (1,'A')",
    'INSERT INTO student_session (student_id,session_id,class_id,section_id) VALUES (101,1,1,1),(102,1,1,1)'
);
foreach ($sql as $query) $db->query($query);
$hash = $db->real_escape_string(password_hash('Fixture-password-123', PASSWORD_DEFAULT));
$db->query("INSERT INTO staff VALUES (1,'Teacher','One','','teacher@example.test','$hash',1),(2,'Teacher','Two','','other@example.test','$hash',1)");
$migration = file_get_contents(dirname(__DIR__) . '/docs/sql/mobile_chat_install.sql');
$db->multi_query($migration);
do { if ($r = $db->store_result()) $r->free(); } while ($db->more_results() && $db->next_result());
$root = dirname(__DIR__);
$log = sys_get_temp_dir() . '/mobile-chat-http-test.log';
$process = proc_open(array(PHP_BINARY, '-d', 'mysqli.default_port=3309', '-S', '127.0.0.1:8096',
    $root . '/tools/mobile-chat-test-router.php'), array(0 => array('pipe', 'r'), 1 => array('file', $log, 'a'),
    2 => array('file', $log, 'a')), $pipes, $root);
if (!is_resource($process)) throw new RuntimeException('Cannot start isolated HTTP server.');
$passed = 0;
function check($condition, $label) {
    global $passed;
    if (!$condition) throw new RuntimeException('FAILED: ' . $label);
    $passed++;
    echo "PASS: $label\n";
}
function request($path, $method = 'GET', $data = null, $actor = 'student', $expected = 200, $extraHeaders = array()) {
    global $staffToken;
    $headers = array('Content-Type: application/json', 'Client-Service: admin@admin.com', 'Auth-Key: admin123');
    if ($actor === 'student') $headers = array_merge($headers, array('User-ID: 11', 'Authorization: student-token'));
    if ($actor === 'other') $headers = array_merge($headers, array('User-ID: 12', 'Authorization: other-token'));
    if ($actor === 'parent') $headers = array_merge($headers, array('User-ID: 13', 'Authorization: parent-token'));
    if ($actor === 'staff') $headers = array_merge($headers, array('User-ID: 1', 'Chat-Role: staff', 'Authorization: ' . $staffToken));
    if ($actor === 'staff-as-student') $headers = array_merge($headers, array('User-ID: 1', 'Authorization: ' . $staffToken));
    $headers = array_merge($headers, $extraHeaders);
    $ch = curl_init('http://127.0.0.1:8096/api/' . $path);
    curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 10));
    if ($method !== 'GET') curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($data) ? $data : json_encode($data === null ? new stdClass() : $data));
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode($body, true);
    if ($code !== $expected || !is_array($json)) throw new RuntimeException("$method $path expected $expected, got $code: $body");
    return $json;
}
try {
    for ($i = 0; $i < 30; $i++) {
        $sock = @fsockopen('127.0.0.1', 8096, $errno, $error, 0.1);
        if ($sock) { fclose($sock); break; }
        usleep(100000);
    }
    request('chat/contacts', 'GET', null, 'none', 401); check(true, 'Missing login denied');
    request('chat/conversations', 'GET', null, 'parent', 403); check(true, 'Parent identity denied');
    request('auth/login', 'POST', array('username' => 'student'), 'none', 422);
    request('auth/login', 'POST', '{broken', 'none', 422);
    check(true, 'Existing student login rejects incomplete and malformed requests');
    require __DIR__ . '/student-login-test-cases.php';
    request('chat/send', 'GET', null, 'student', 405); check(true, 'Unsupported method denied');
    request('chat/unknown', 'GET', null, 'student', 404); check(true, 'Unknown action denied');
    request('chat/send', 'POST', '{broken', 'student', 400); check(true, 'Malformed JSON denied');
    request('chat/contacts', 'POST', '[]', 'student', 400); check(true, 'JSON arrays denied');
    $contacts = request('chat/contacts'); check(count($contacts['contacts']) === 2, 'Student sees staff contacts only');
    check(isset($contacts['contacts'][0]['staff_id']) && array_key_exists('student_id', $contacts['contacts'][0]), 'Legacy contact ID fields retained');
    $empty = request('chat/conversations'); check($empty['conversations'] === array(), 'New user has empty conversation list');
    $login = request('auth/stafflogin', 'POST', array('email' => 'teacher@example.test', 'password' => 'Fixture-password-123'), 'none');
    $staffToken = $login['token']; check($login['role'] === 'staff', 'Staff login succeeds');
    $stored = $db->query('SELECT token_hash FROM mobile_chat_staff_tokens')->fetch_assoc();
    check($stored['token_hash'] !== $staffToken && hash('sha256', $staffToken) === $stored['token_hash'], 'Staff session stores a token digest');
    request('chat/conversations', 'GET', null, 'staff-as-student', 401); check(true, 'Staff token cannot impersonate a student');
    $staffContacts = request('chat/contacts', 'GET', null, 'staff'); check(count($staffContacts['contacts']) === 3, 'Staff sees other staff and students');
    $start = request('webservice/addChatUser', 'POST', array('student_id' => 101, 'user_type' => 'Staff', 'user_id' => 1));
    $id = $start['conversation_id'];
    check($start['status'] === '1' && isset($start['chat_records'][0]['chat_user_id']) && count($start['messages']) === 1,
        'Legacy start preserves status and message fields');
    $again = request('chat/start', 'POST', array('user_type' => 'staff', 'user_id' => 1)); check($again['conversation_id'] === $id, 'Repeated start reuses conversation');
    $reverse = request('chat/start', 'POST', array('user_type' => 'student', 'user_id' => 101), 'staff');
    check($reverse['conversation_id'] === $id, 'Reverse participant start reuses conversation');
    request('webservice/searchuser', 'POST', array('student_id' => 102, 'keyword' => ''), 'student', 403); check(true, 'Legacy student identity spoofing denied');
    request('chat/start', 'POST', array('user_type' => 'student', 'user_id' => 102), 'student', 403); check(true, 'Student to student creation denied');
    foreach (array('messages?conversation_id=' . $id, 'updates?conversation_id=' . $id) as $path) request('chat/' . $path, 'GET', null, 'other', 404);
    request('chat/send', 'POST', array('conversation_id' => $id, 'message' => 'forged'), 'other', 404);
    request('chat/read', 'POST', array('conversation_id' => $id, 'through_id' => 1), 'other', 404); check(true, 'Unrelated account cannot read, poll, send or mark read');
    $text = '<script>alert(1)</script> اردو & homework';
    $sent = request('chat/send', 'POST', array('conversation_id' => $id, 'message' => $text, 'chat_to_user' => 999), 'student', 201)['message'];
    check($sent['is_mine'] && $sent['message'] === $text, 'Student sends Unicode plain text with server-derived recipient');
    $raw = $db->query('SELECT message, chat_user_id FROM chat_messages WHERE id = ' . $sent['id'])->fetch_assoc();
    check(strpos($raw['message'], '<script>') === false && (int) $raw['chat_user_id'] === $start['chat_to_user'], 'Stored message is safe for web rendering and targets real participant');
    $history = request('chat/messages?conversation_id=' . $id, 'GET', null, 'staff');
    check(!$history['messages'][1]['is_mine'] && $history['messages'][1]['message'] === $text, 'Staff receives student message');
    $unread = request('chat/unread', 'GET', null, 'staff'); check($unread['total_unread'] === 2, 'Unread count includes existing connection notice');
    $reply = request('chat/send', 'POST', array('conversation_id' => $id, 'message' => 'Staff reply'), 'staff', 201)['message'];
    $updates = request('chat/updates?conversation_id=' . $id . '&after_id=' . $sent['id']);
    check(count($updates['messages']) === 1 && !$updates['messages'][0]['is_mine'], 'Student polls staff reply');
    $read = request('chat/read', 'POST', array('conversation_id' => $id, 'through_id' => $sent['id']), 'staff');
    check($read['marked_read'] === 2, 'Read marks only incoming messages through displayed cursor');
    $ownReply = $db->query('SELECT is_read FROM chat_messages WHERE id = ' . $reply['id'])->fetch_assoc();
    check((int) $ownReply['is_read'] === 0, 'Reading does not mark outgoing messages read');
    $page = request('chat/messages?conversation_id=' . $id . '&limit=1');
    check($page['has_more'] && $page['latest_id'] === $reply['id'], 'History returns newest page with pagination');
    $older = request('chat/messages?conversation_id=' . $id . '&before_id=' . $reply['id'] . '&limit=1');
    check($older['messages'][0]['id'] === $sent['id'], 'History before cursor returns older page');
    request('chat/messages?conversation_id=' . $id . '&limit=101', 'GET', null, 'student', 422);
    request('chat/send', 'POST', array('conversation_id' => $id, 'message' => '   '), 'student', 422);
    request('chat/send', 'POST', array('conversation_id' => $id, 'message' => str_repeat('a', 4001)), 'student', 422);
    check(true, 'Pagination and message length validation enforced');
    $legacy = request('webservice/searchuser', 'POST', array('student_id' => 101, 'keyword' => "' OR 1=1 --"));
    check($legacy['chat_user'] === array(), 'Legacy search safely binds search input');
    $list = request('chat/conversations', 'GET', null, 'staff');
    check($list['conversations'][0]['last_message']['id'] === $reply['id'], 'Conversation list includes last message');
    if (in_array('--stress', $argv, true)) require __DIR__ . '/mobile-chat-stress-cases.php';
    $db->query("UPDATE users_authentication SET expired_at='2000-01-01' WHERE users_id=11");
    request('chat/unread', 'GET', null, 'student', 401); check(true, 'Expired student session denied');
    $db->query("UPDATE users_authentication SET expired_at='2099-01-01' WHERE users_id=11");
    $db->query("UPDATE users SET is_active='no' WHERE id=11");
    request('chat/unread', 'GET', null, 'student', 401); check(true, 'Disabled student login denied');
    $db->query("UPDATE users SET is_active='yes' WHERE id=11");
    $db->query("UPDATE mobile_chat_staff_tokens SET expires_at='2000-01-01'");
    request('chat/unread', 'GET', null, 'staff', 401); check(true, 'Expired staff session denied');
    $db->query("UPDATE mobile_chat_staff_tokens SET expires_at='2099-01-01'");
    $newHash = $db->real_escape_string(password_hash('Changed-password', PASSWORD_DEFAULT));
    $db->query("UPDATE staff SET password='$newHash' WHERE id=1");
    request('chat/unread', 'GET', null, 'staff', 401); check(true, 'Staff password change invalidates session');
    $db->query("UPDATE staff SET password='$hash' WHERE id=1");
    $db->query('UPDATE staff SET is_active=0 WHERE id=1');
    request('chat/unread', 'GET', null, 'staff', 401); check(true, 'Disabled staff session is denied');
    $db->query('UPDATE staff SET is_active=1 WHERE id=1');
    request('auth/stafflogout', 'POST', null, 'staff');
    request('chat/unread', 'GET', null, 'staff', 401); check(true, 'Logout revokes staff token');
    for ($i = 0; $i < 5; $i++) request('auth/stafflogin', 'POST', array('email' => 'teacher@example.test', 'password' => 'wrong'), 'none', 401);
    request('auth/stafflogin', 'POST', array('email' => 'teacher@example.test', 'password' => 'Fixture-password-123'), 'none', 429);
    check(true, 'Staff login rate limit enforced');
    echo "\n$passed integration checks passed on isolated fixture database.\n";
} finally {
    proc_terminate($process);
    proc_close($process);
    if (isset($restart) && is_resource($restart)) {
        // The stress suite owns this restarted fixture daemon; do not leave a child running.
        try { if ($db instanceof mysqli && $db->ping()) $db->query('SHUTDOWN'); } catch (Throwable $ignored) {}
        proc_close($restart);
    }
}
