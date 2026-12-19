<?php
// Read-only polling without a CodeIgniter session lock. Tokens are 128 random bits.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
$token = isset($_GET['id']) && is_string($_GET['id']) ? $_GET['id'] : '';
if (!preg_match('/\A[a-f0-9]{32}\z/D', $token)) {
    http_response_code(400);
    echo '{"stage":"unknown"}';
    exit;
}
$directory = sys_get_temp_dir() . '/school-upload-progress-' . substr(hash('sha256', realpath(dirname(__DIR__) . '/application')), 0, 16);
$path = $directory . '/' . $token . '.json';
if (!is_file($path) || filemtime($path) < time() - 3600) {
    echo '{"stage":"processing"}';
    exit;
}
$status = json_decode(file_get_contents($path), true);
$allowed = array('converting', 'shrinking', 'compressing', 'saving');
echo json_encode(array('stage' => isset($status['stage']) && in_array($status['stage'], $allowed, true) ? $status['stage'] : 'processing'));
