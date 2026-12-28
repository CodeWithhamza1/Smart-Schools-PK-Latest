<?php
/** Included only by the isolated test harness with --stress. */
if (PHP_SAPI !== 'cli' || !isset($db, $process, $id, $staffToken)) exit(1);
$workers = array();
$workerPorts = array(8097, 8098, 8099, 8100);
function concurrent_chat_requests($items)
{
    global $workerPorts, $staffToken;
    $multi = curl_multi_init();
    $handles = array();
    foreach ($items as $index => $item) {
        $actor = isset($item['actor']) ? $item['actor'] : 'student';
        $headers = array('Content-Type: application/json', 'Client-Service: admin@admin.com', 'Auth-Key: admin123',
            $actor === 'staff' ? 'User-ID: 1' : 'User-ID: 11',
            'Authorization: ' . ($actor === 'staff' ? $staffToken : 'student-token'));
        if ($actor === 'staff') $headers[] = 'Chat-Role: staff';
        $port = $workerPorts[$index % count($workerPorts)];
        $handle = curl_init('http://127.0.0.1:' . $port . '/api/' . $item['path']);
        curl_setopt_array($handle, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $headers));
        if (isset($item['body'])) curl_setopt_array($handle, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($item['body'])));
        curl_multi_add_handle($multi, $handle);
        $handles[] = $handle;
    }
    do {
        $status = curl_multi_exec($multi, $active);
        if ($active) curl_multi_select($multi, 0.05);
    } while ($active && $status === CURLM_OK);
    $results = array();
    foreach ($handles as $handle) {
        $body = curl_multi_getcontent($handle);
        $json = json_decode($body, true);
        if (!is_array($json)) throw new RuntimeException('Concurrent request did not return JSON: ' . $body);
        $results[] = array('code' => curl_getinfo($handle, CURLINFO_HTTP_CODE), 'json' => $json);
        curl_multi_remove_handle($multi, $handle);
        curl_close($handle);
    }
    curl_multi_close($multi);
    return $results;
}
function count_chat_messages()
{
    global $db;
    return (int) $db->query('SELECT COUNT(*) AS n FROM chat_messages')->fetch_assoc()['n'];
}
try {
    foreach ($workerPorts as $port) {
        $sock = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
        if ($sock) { fclose($sock); throw new RuntimeException('Stress worker port is occupied: ' . $port); }
        $worker = proc_open(array(PHP_BINARY, '-d', 'mysqli.default_port=3309', '-S', '127.0.0.1:' . $port,
            $root . '/tools/mobile-chat-test-router.php'), array(0 => array('pipe', 'r'),
            1 => array('file', $log, 'a'), 2 => array('file', $log, 'a')), $workerPipes, $root);
        if (!is_resource($worker)) throw new RuntimeException('Cannot start concurrent worker.');
        $workers[] = $worker;
        for ($i = 0; $i < 30; $i++) {
            $sock = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
            if ($sock) { fclose($sock); break; }
            usleep(100000);
        }
    }
    $payload = array('conversation_id' => $id, 'message' => 'Reliable send', 'client_message_id' => 'retry-key-00000001');
    $one = request('chat/send', 'POST', $payload, 'student', 201);
    $two = request('chat/send', 'POST', $payload, 'student', 200);
    check($one['acknowledged'] && !$one['duplicate'] && $two['duplicate'] && $one['message']['id'] === $two['message']['id'], 'Same retry ID returns one committed message');
    request('chat/send', 'POST', array_merge($payload, array('message' => 'Changed text')), 'student', 409);
    check(true, 'Retry key reuse with different content is rejected');
    $status = request('chat/send_status?conversation_id=' . $id . '&client_message_id=' . $payload['client_message_id']);
    check($status['acknowledged'] && $status['message']['id'] === $one['message']['id'], 'Saved acknowledgement can be queried after reconnect');
    $status = request('chat/send_status?conversation_id=' . $id . '&client_message_id=unknown-key-000001');
    check(!$status['acknowledged'] && $status['message'] === null, 'Unknown retry ID is never falsely acknowledged');
    $staffSame = request('chat/send', 'POST', $payload, 'staff', 201);
    check($staffSame['message']['id'] !== $one['message']['id'], 'Retry IDs are scoped to the sender');
    $before = count_chat_messages();
    $batch = array();
    for ($i = 0; $i < 40; $i++) $batch[] = array('path' => 'chat/send', 'body' => array_merge($payload, array('client_message_id' => 'parallel-retry-000001')));
    $results = concurrent_chat_requests($batch);
    $messageIds = array();
    $allAcknowledged = true;
    foreach ($results as $result) {
        $allAcknowledged = $allAcknowledged && in_array($result['code'], array(200, 201), true) && $result['json']['acknowledged'];
        $messageIds[] = $result['json']['message']['id'];
    }
    check($allAcknowledged && count(array_unique($messageIds)) === 1 && count_chat_messages() === $before + 1, '40 simultaneous retries create exactly one committed message');
    $before = count_chat_messages();
    $batch = array();
    for ($i = 0; $i < 80; $i++) $batch[] = array('path' => 'chat/send', 'actor' => $i % 2 ? 'staff' : 'student',
        'body' => array('conversation_id' => $id, 'message' => 'Concurrent distinct ' . $i, 'client_message_id' => 'distinct-message-' . str_pad($i, 4, '0', STR_PAD_LEFT)));
    $results = concurrent_chat_requests($batch);
    $success = true;
    $messageIds = array();
    foreach ($results as $result) {
        $success = $success && $result['code'] === 201 && $result['json']['acknowledged'];
        $messageIds[] = $result['json']['message']['id'];
    }
    check($success && count(array_unique($messageIds)) === 80 && count_chat_messages() === $before + 80, '80 concurrent distinct sends from both participants lose no messages');
    $batch = array();
    for ($i = 0; $i < 24; $i++) $batch[] = array('path' => 'chat/start', 'body' => array('user_type' => 'staff', 'user_id' => 2));
    $results = concurrent_chat_requests($batch);
    $connections = array();
    foreach ($results as $result) $connections[] = $result['json']['conversation_id'];
    check(count(array_unique($connections)) === 1, '24 simultaneous conversation starts reuse one connection');
    $second = $connections[0];
    request('chat/send', 'POST', array_merge($payload, array('conversation_id' => $second)), 'student', 409);
    check(true, 'Retry key cannot silently move a message into another conversation');
    $db->query('ALTER TABLE chat_messages CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci');
    $unicode = "Emoji \u{1F600}\u{1F680}, Urdu \u{0627}\u{0631}\u{062F}\u{0648}, entity &#128512; & <b>text</b>";
    $emoji = request('chat/send', 'POST', array('conversation_id' => $id, 'message' => $unicode, 'client_message_id' => 'emoji-retry-000001'), 'student', 201);
    $emojiRetry = request('chat/send', 'POST', array('conversation_id' => $id, 'message' => $unicode, 'client_message_id' => 'emoji-retry-000001'), 'student', 200);
    check($emoji['message']['message'] === $unicode && $emojiRetry['message']['message'] === $unicode, 'Emoji, Urdu and literal HTML entities round-trip through legacy utf8mb3 storage');
    $before = count_chat_messages();
    $db->query("CREATE TRIGGER fail_chat_receipt BEFORE INSERT ON mobile_chat_message_receipts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Injected receipt failure'");
    $failed = request('chat/send', 'POST', array_merge($payload, array('client_message_id' => 'journal-failure-0001')), 'student', 503);
    check($failed['retryable'] && count_chat_messages() === $before, 'Receipt failure rolls back message and never reports success');
    $db->query('DROP TRIGGER fail_chat_receipt');
    $recovered = request('chat/send', 'POST', array_merge($payload, array('client_message_id' => 'journal-failure-0001')), 'student', 201);
    check($recovered['acknowledged'] && count_chat_messages() === $before + 1, 'Retry succeeds once after storage failure clears');
    $before = count_chat_messages();
    $db->query("CREATE TRIGGER truncate_chat_message BEFORE INSERT ON chat_messages FOR EACH ROW SET NEW.message = LEFT(NEW.message, 3)");
    request('chat/send', 'POST', array_merge($payload, array('client_message_id' => 'truncation-fail-0001')), 'student', 503);
    check(count_chat_messages() === $before, 'Silent storage truncation is detected and rolled back');
    $db->query('DROP TRIGGER truncate_chat_message');
    $db->query('ALTER TABLE chat_messages ENGINE=MyISAM');
    request('chat/send', 'POST', array_merge($payload, array('client_message_id' => 'nontransactional-01')), 'student', 503);
    check(count_chat_messages() === $before, 'Nontransactional storage is refused without partial writes');
    $db->query('ALTER TABLE chat_messages ENGINE=InnoDB');
    $before = count_chat_messages();
    $heldLock = 'chat_conv_' . substr(hash('sha256', 'mobile_chat_api_test:' . $id), 0, 40);
    $db->query("SELECT GET_LOCK('$heldLock',0)");
    try {
        request('chat/send', 'POST', array_merge($payload, array('client_message_id' => 'held-lock-retry-001')), 'student', 503);
        request('chat/updates?conversation_id=' . $id . '&after_id=1', 'GET', null, 'student', 503);
        check(count_chat_messages() === $before, 'Lock contention returns a retryable error instead of false success or an empty history');
    } finally { $db->query("SELECT RELEASE_LOCK('$heldLock')"); }
    // Drop a real database connection after its message INSERT but before receipt/COMMIT.
    $db->query('CREATE TRIGGER kill_chat_receipt BEFORE INSERT ON mobile_chat_message_receipts FOR EACH ROW DO SLEEP(3)');
    $killPayload = array_merge($payload, array('client_message_id' => 'killed-connection-01'));
    $handle = curl_init('http://127.0.0.1:8097/api/chat/send');
    curl_setopt_array($handle, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($killPayload),
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => array('Content-Type: application/json',
            'Client-Service: admin@admin.com', 'Auth-Key: admin123', 'User-ID: 11', 'Authorization: student-token')));
    $multi = curl_multi_init(); curl_multi_add_handle($multi, $handle);
    $killed = false;
    for ($i = 0; $i < 60; $i++) {
        curl_multi_exec($multi, $active);
        $threads = $db->query('SHOW FULL PROCESSLIST');
        while ($thread = $threads->fetch_assoc()) {
            if ($thread['db'] === 'mobile_chat_api_test' &&
                (strpos((string) $thread['Info'], 'INSERT INTO `mobile_chat_message_receipts`') === 0 ||
                 stripos((string) $thread['Info'], 'SLEEP(3)') !== false)) {
                $db->kill((int) $thread['Id']); $killed = true; break;
            }
        }
        if ($killed) break;
        usleep(50000);
    }
    do { curl_multi_exec($multi, $active); if ($active) curl_multi_select($multi, 0.05); } while ($active);
    $killedResponse = json_decode(curl_multi_getcontent($handle), true);
    $killedCode = curl_getinfo($handle, CURLINFO_HTTP_CODE);
    curl_multi_remove_handle($multi, $handle); curl_close($handle); curl_multi_close($multi);
    $db->query('DROP TRIGGER kill_chat_receipt');
    check($killed && $killedCode === 503 && $killedResponse['retryable'] && count_chat_messages() === $before,
        'Connection loss between INSERT and COMMIT rolls back unacknowledged data (killed=' . (int) $killed . ', HTTP=' . $killedCode . ')');
    $killRetry = request('chat/send', 'POST', $killPayload, 'student', 201);
    check($killRetry['acknowledged'] && count_chat_messages() === $before + 1, 'Same retry ID succeeds exactly once after a killed transaction');
    // A dropped HTTP response after a committed send must not cause a second write.
    $lostBody = json_encode(array_merge($payload, array('client_message_id' => 'lost-response-000001')));
    $sock = fsockopen('127.0.0.1', 8097);
    $wire = "POST /api/chat/send HTTP/1.1\r\nHost: 127.0.0.1\r\nContent-Type: application/json\r\nClient-Service: admin@admin.com\r\nAuth-Key: admin123\r\nUser-ID: 11\r\nAuthorization: student-token\r\nContent-Length: " . strlen($lostBody) . "\r\nConnection: close\r\n\r\n" . $lostBody;
    fwrite($sock, $wire);
    fclose($sock);
    usleep(200000);
    $status = request('chat/send_status?conversation_id=' . $id . '&client_message_id=lost-response-000001');
    $retry = request('chat/send', 'POST', array_merge($payload, array('client_message_id' => 'lost-response-000001')), 'student', 200);
    check($status['acknowledged'] && $retry['message']['id'] === $status['message']['id'], 'Lost HTTP response is recoverable without duplicate delivery');
    // Keep a transaction open while a different HTTP process polls the same conversation.
    $db->query('CREATE TRIGGER slow_chat_receipt BEFORE INSERT ON mobile_chat_message_receipts FOR EACH ROW DO SLEEP(0.5)');
    $last = (int) $db->query('SELECT MAX(id) AS n FROM chat_messages')->fetch_assoc()['n'];
    $batch = array(array('path' => 'chat/send', 'body' => array_merge($payload, array('client_message_id' => 'slow-commit-000001'))),
        array('path' => 'chat/updates?conversation_id=' . $id . '&after_id=' . $last));
    $results = concurrent_chat_requests($batch);
    $db->query('DROP TRIGGER slow_chat_receipt');
    // Poll may win the lock before the send begins; a subsequent poll must include the send.
    $updates = request('chat/updates?conversation_id=' . $id . '&after_id=' . $last);
    check($results[0]['code'] === 201 && count($updates['messages']) === 1 && $updates['messages'][0]['id'] === $results[0]['json']['message']['id'], 'Polling around an in-flight transaction retains the committed message');
    $beforeWeb = (int) $db->query('SELECT MAX(id) AS n FROM chat_messages')->fetch_assoc()['n'];
    $beforeWebCount = count_chat_messages();
    $db->query("SELECT GET_LOCK('$heldLock',0)");
    $webWriter = proc_open(array(PHP_BINARY, $root . '/tools/mobile-chat-web-writer.php', (string) $id, (string) $start['chat_to_user']),
        array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $webPipes, $root);
    usleep(300000);
    $webWaited = proc_get_status($webWriter)['running'] && count_chat_messages() === $beforeWebCount;
    $db->query("SELECT RELEASE_LOCK('$heldLock')");
    $webResult = json_decode(stream_get_contents($webPipes[1]), true);
    $webError = stream_get_contents($webPipes[2]);
    if (proc_close($webWriter) !== 0) throw new RuntimeException('Web writer fixture failed: ' . $webError);
    $webUpdates = request('chat/updates?conversation_id=' . $id . '&after_id=' . $beforeWeb, 'GET', null, 'staff');
    check($webWaited && $webResult['success'] && count($webUpdates['messages']) === 1 && $webUpdates['messages'][0]['id'] === (int) $webResult['id'],
        'Actual website chat writer respects the mobile lock and its messages appear in the mobile API');
    $all = array();
    $cursor = 0;
    do {
        $page = request('chat/updates?conversation_id=' . $id . '&after_id=' . $cursor . '&limit=7');
        foreach ($page['messages'] as $message) $all[] = $message['id'];
        if ($page['latest_id'] !== null) $cursor = $page['latest_id'];
    } while ($page['has_more']);
    $expected = array();
    $rows = $db->query('SELECT id FROM chat_messages WHERE chat_connection_id=' . $id . ' ORDER BY id');
    while ($row = $rows->fetch_assoc()) $expected[] = (int) $row['id'];
    check($all === $expected, 'Small-page reconnect catch-up returns every message exactly once');
    $manifest = request('chat/sync?limit=1');
    $manifest2 = request('chat/sync?limit=1&after_connection_id=' . $manifest['next_after_connection_id'] . '&snapshot_id=' . $manifest['snapshot_id']);
    check($manifest['has_more'] && !$manifest2['has_more'] && $manifest['conversations'][0]['conversation_id'] !== $manifest2['conversations'][0]['conversation_id'], 'Reconnect roster scan uses stable connection IDs');
    // Damaged primary data must never be acknowledged as delivered merely because a receipt exists.
    $savedId = $one['message']['id'];
    $db->query('DELETE FROM chat_messages WHERE id=' . $savedId);
    request('chat/send', 'POST', $payload, 'student', 409);
    request('chat/send_status?conversation_id=' . $id . '&client_message_id=' . $payload['client_message_id'], 'GET', null, 'student', 409);
    $archived = $db->query('SELECT * FROM mobile_chat_message_receipts WHERE message_id=' . $savedId)->fetch_assoc();
    check($archived['message'] === 'Reliable send', 'Missing primary message is flagged while its recovery receipt remains intact');
    // Restore only this deliberate fixture deletion, preserving its original ID and owner.
    $db->query("INSERT INTO chat_messages (id,chat_connection_id,chat_user_id,message,is_read,is_first,created_at) VALUES ($savedId," .
        (int) $archived['chat_connection_id'] . ',' . (int) $archived['chat_user_id'] . ", 'Reliable send',0,0,'" . $db->real_escape_string($archived['created_at']) . "')");
    $backup = sys_get_temp_dir() . '/school-chat-stress-' . bin2hex(random_bytes(5)) . '.ndjson';
    $command = array(PHP_BINARY, $root . '/tools/backup-mobile-chat.php', '--host=127.0.0.1', '--port=3309', '--user=root',
        '--database=mobile_chat_api_test', '--output=' . $backup);
    $proc = proc_open($command, array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $backupPipes, $root);
    $output = stream_get_contents($backupPipes[1]);
    $error = stream_get_contents($backupPipes[2]);
    $exit = proc_close($proc);
    if ($exit !== 0) throw new RuntimeException('Backup failed: ' . $error);
    $backupReport = json_decode($output, true);
    check($backupReport['counts']['chat_messages'] === count_chat_messages(), 'Consistent backup includes every committed message');
    $verify = proc_open(array(PHP_BINARY, $root . '/tools/backup-mobile-chat.php', '--verify=' . $backup),
        array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $verifyPipes, $root);
    $verified = json_decode(stream_get_contents($verifyPipes[1]), true);
    stream_get_contents($verifyPipes[2]);
    check(proc_close($verify) === 0 && $verified['verified'], 'Backup checksum and per-table row counts verify');
    $damaged = $backup . '.corrupt';
    file_put_contents($damaged, substr(file_get_contents($backup), 0, -80));
    $verify = proc_open(array(PHP_BINARY, $root . '/tools/backup-mobile-chat.php', '--verify=' . $damaged),
        array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $verifyPipes, $root);
    stream_get_contents($verifyPipes[1]); stream_get_contents($verifyPipes[2]);
    check(proc_close($verify) !== 0, 'Truncated backup is rejected');
    // Restore the verified fixture snapshot into a DIFFERENT disposable database and compare rows.
    $db->query('CREATE DATABASE IF NOT EXISTS mobile_chat_restore_test CHARACTER SET utf8mb4');
    $restore = new mysqli('127.0.0.1', 'root', '', 'mobile_chat_restore_test', 3309);
    $restore->set_charset('utf8mb4');
    $backupFile = fopen($backup, 'rb');
    $header = json_decode(fgets($backupFile), true);
    foreach ($header['schema'] as $table => $ddl) {
        $restore->query('DROP TABLE IF EXISTS `' . $table . '`');
        $restore->query($ddl);
    }
    $restoredRows = 0;
    while (($line = fgets($backupFile)) !== false) {
        $record = json_decode($line, true);
        if (isset($record['type'])) break;
        $columns = array(); $values = array();
        foreach ($record['row'] as $column => $value) {
            $columns[] = '`' . $column . '`';
            $values[] = $value === null ? 'NULL' : "'" . $restore->real_escape_string($value) . "'";
        }
        $restore->query('INSERT INTO `' . $record['table'] . '` (' . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ')');
        $restoredRows++;
    }
    fclose($backupFile);
    $same = true;
    foreach (array_keys($header['schema']) as $table) {
        $sourceRows = $db->query('SELECT * FROM `' . $table . '` ORDER BY id')->fetch_all(MYSQLI_ASSOC);
        $restoredData = $restore->query('SELECT * FROM `' . $table . '` ORDER BY id')->fetch_all(MYSQLI_ASSOC);
        $same = $same && $sourceRows === $restoredData;
    }
    check($same && $restoredRows === array_sum($backupReport['counts']), 'Backup restore rehearsal reproduces all four chat tables exactly');
    $restore->close();
    // Restart only the dedicated 3309 fixture server; exercise unavailable-storage responses too.
    $port = (int) $db->query('SELECT @@port AS port')->fetch_assoc()['port'];
    if ($port !== 3309) throw new RuntimeException('Refusing restart outside the isolated test server.');
    $messageCount = count_chat_messages();
    $db->query('SHUTDOWN');
    $db->close();
    usleep(200000);
    $outage = request('chat/unread', 'GET', null, 'student', 503);
    check($outage['retryable'], 'Complete database outage returns JSON 503 instead of HTML or false success');
    $mysqlBinary = 'C:/xampp/mysql/bin/mysqld.exe';
    if (!is_file($mysqlBinary)) throw new RuntimeException('This Windows stress restart requires the documented XAMPP test binary.');
    $restart = proc_open(array($mysqlBinary, '--defaults-file=' . $root . '/.local-runtime/mobile-chat-mysql/my.ini',
        '--bind-address=127.0.0.1', '--port=3309'), array(0 => array('pipe','r'), 1 => array('file',$log,'a'), 2 => array('file',$log,'a')),
        $restartPipes, $root);
    for ($i = 0; $i < 50; $i++) {
        try { $db = new mysqli('127.0.0.1', 'root', '', 'mobile_chat_api_test', 3309); $db->set_charset('utf8mb4'); break; }
        catch (Throwable $e) { usleep(100000); }
    }
    if (!($db instanceof mysqli) || !$db->ping()) throw new RuntimeException('Isolated database did not restart.');
    check(count_chat_messages() === $messageCount, 'Database restart preserves every committed message');
    $afterRestart = request('chat/send', 'POST', $killPayload, 'student', 200);
    check($afterRestart['duplicate'] && $afterRestart['message']['id'] === $killRetry['message']['id'], 'Retry deduplication survives a database restart');
    echo 'Verified private fixture backup: ' . $backup . "\n";
} finally {
    foreach (array('fail_chat_receipt', 'truncate_chat_message', 'slow_chat_receipt', 'kill_chat_receipt') as $trigger) {
        try { $db->query('DROP TRIGGER IF EXISTS ' . $trigger); } catch (Throwable $ignored) {}
    }
    foreach ($workers as $worker) { proc_terminate($worker); proc_close($worker); }
}
