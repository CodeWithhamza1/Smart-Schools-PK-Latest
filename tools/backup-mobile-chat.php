<?php
/** CLI only. Consistent chat export to an external folder; never reads application credentials. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$options = getopt('', array('host:', 'port:', 'user:', 'database:', 'password-env:', 'output:', 'verify:'));

function verify_chat_backup($file)
{
    $handle = fopen($file, 'rb');
    if (!$handle) throw new RuntimeException('Cannot open backup.');
    $hash = hash_init('sha256');
    $counts = array();
    $header = false;
    $footer = null;
    try {
        while (($line = fgets($handle)) !== false) {
            $record = json_decode($line, true);
            if (!is_array($record)) throw new RuntimeException('Invalid or truncated backup record.');
            if ($footer !== null) throw new RuntimeException('Unexpected data after backup footer.');
            if (isset($record['type']) && $record['type'] === 'footer') { $footer = $record; continue; }
            hash_update($hash, $line);
            if (!$header) {
                if (!isset($record['format']) || $record['format'] !== 'school-chat-backup-v1') throw new RuntimeException('Invalid backup header.');
                $header = true;
            } else {
                if (!isset($record['table'], $record['row']) || !is_array($record['row'])) throw new RuntimeException('Invalid row.');
                $table = $record['table'];
                $counts[$table] = isset($counts[$table]) ? $counts[$table] + 1 : 1;
            }
        }
        if (!$header || !$footer || !isset($footer['sha256'], $footer['counts'])) throw new RuntimeException('Backup is incomplete.');
        if (!hash_equals($footer['sha256'], hash_final($hash))) throw new RuntimeException('Backup checksum mismatch.');
        foreach ($footer['counts'] as $table => $expected) {
            if ((isset($counts[$table]) ? $counts[$table] : 0) !== $expected) throw new RuntimeException('Backup row count mismatch.');
            unset($counts[$table]);
        }
        if ($counts) throw new RuntimeException('Backup contains unexpected tables.');
        return $footer['counts'];
    } finally { fclose($handle); }
}

try {
    if (isset($options['verify'])) {
        echo json_encode(array('verified' => true, 'counts' => verify_chat_backup($options['verify']))) . PHP_EOL;
        exit(0);
    }
    foreach (array('host', 'port', 'user', 'database', 'output') as $key) {
        if (!isset($options[$key]) || $options[$key] === '') throw new RuntimeException('Required option: --' . $key);
    }
    $parent = realpath(dirname($options['output']));
    if (!$parent) throw new RuntimeException('Output directory must already exist.');
    $root = strtolower(str_replace('\\', '/', realpath(dirname(__DIR__))));
    $normalized = strtolower(str_replace('\\', '/', $parent));
    if ($normalized === $root || strpos($normalized . '/', $root . '/') === 0) {
        throw new RuntimeException('Keep private chat backups outside the website directory.');
    }
    $target = $parent . DIRECTORY_SEPARATOR . basename($options['output']);
    if (file_exists($target) || file_exists($target . '.partial')) throw new RuntimeException('Output already exists; use a new backup filename.');
    $password = isset($options['password-env']) ? getenv($options['password-env']) : '';
    if ($password === false) throw new RuntimeException('Password environment variable is not set.');
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli($options['host'], $options['user'], $password, $options['database'], (int) $options['port']);
    $db->set_charset('utf8mb4');
    $tables = array('chat_users', 'chat_connections', 'chat_messages', 'mobile_chat_message_receipts');
    $schema = array();
    foreach ($tables as $table) {
        $result = $db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table'")->fetch_assoc();
        if (!$result || strtolower($result['ENGINE']) !== 'innodb') throw new RuntimeException('All four chat tables must exist and use InnoDB for a consistent backup.');
        $create = $db->query('SHOW CREATE TABLE `' . $table . '`')->fetch_row();
        $schema[$table] = $create[1];
    }
    $file = fopen($target . '.partial', 'xb');
    if (!$file) throw new RuntimeException('Cannot create partial backup.');
    @chmod($target . '.partial', 0600);
    $hash = hash_init('sha256');
    $write = function ($record, $hashed = true) use ($file, $hash) {
        $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        if (fwrite($file, $line) !== strlen($line)) throw new RuntimeException('Backup disk write failed.');
        if ($hashed) hash_update($hash, $line);
    };
    try {
        $db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->query('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        $write(array('format' => 'school-chat-backup-v1', 'created_at_utc' => gmdate('c'), 'schema' => $schema));
        $counts = array();
        foreach ($tables as $table) {
            $counts[$table] = 0;
            $rows = $db->query('SELECT * FROM `' . $table . '` ORDER BY id', MYSQLI_USE_RESULT);
            while ($row = $rows->fetch_assoc()) {
                $write(array('table' => $table, 'row' => $row));
                $counts[$table]++;
            }
            $rows->free();
        }
        if (!$db->commit()) throw new RuntimeException('Backup snapshot could not be completed.');
        $write(array('type' => 'footer', 'counts' => $counts, 'sha256' => hash_final($hash)), false);
        if (!fflush($file)) throw new RuntimeException('Could not flush backup.');
        if (function_exists('fsync') && !fsync($file)) throw new RuntimeException('Could not sync backup to disk.');
        fclose($file);
        $file = null;
        verify_chat_backup($target . '.partial');
        if (!rename($target . '.partial', $target)) throw new RuntimeException('Could not finalize backup.');
        echo json_encode(array('saved' => $target, 'counts' => $counts)) . PHP_EOL;
    } catch (Throwable $e) {
        try { $db->rollback(); } catch (Throwable $ignored) {}
        if (is_resource($file)) fclose($file);
        // Retain an incomplete .partial for diagnosis; never report it as a valid backup.
        throw $e;
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
