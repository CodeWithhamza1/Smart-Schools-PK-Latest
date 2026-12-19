<?php
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$root = dirname(__DIR__);
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (preg_match('~(?:^|/)(?:\.|application(?:/|$)|system(?:/|$)|backup(?:/|$)|tools(?:/|$)|tests(?:/|$))~i', $path)) {
    http_response_code(403); exit('Forbidden');
}
$file = realpath($root . $path);
if ($file && strpos($file, $root . DIRECTORY_SEPARATOR) === 0 && is_file($file)) {
    if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'php' || $path === '/backend/upload-progress.php') {
        return false;
    }
    if ($path !== '/index.php' && $path !== '/api/index.php') { http_response_code(403); exit('Forbidden'); }
}
define('SCHOOL_LOCAL_BOOTSTRAP', true);
$api = strpos($path, '/api/') === 0 || $path === '/api';
$directory = $api ? $root . '/api' : $root;
chdir($directory);
$_SERVER['SCRIPT_NAME'] = $api ? '/api/index.php' : '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $directory . '/index.php';
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
require $directory . '/index.php';
