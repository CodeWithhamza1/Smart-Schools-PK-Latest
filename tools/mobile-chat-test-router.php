<?php
// Only for the isolated CLI HTTP integration harness; never a production entry point.
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
define('SCHOOL_LOCAL_BOOTSTRAP', true);
define('SCHOOL_LOCAL_DATABASE', 'mobile_chat_api_test');
define('SCHOOL_LOCAL_BASE_URL', 'http://127.0.0.1:8096/');
$root = dirname(__DIR__);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (strpos($path, '/api/') !== 0) { http_response_code(404); exit; }
chdir($root . '/api');
$_SERVER['SCRIPT_NAME'] = '/api/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/api/index.php';
$_SERVER['PHP_SELF'] = '/api/index.php';
require $root . '/api/index.php';
