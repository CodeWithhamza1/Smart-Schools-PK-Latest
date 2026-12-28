<?php
/** Actual web chat model exercised against the fixed isolated fixture database only. */
if (PHP_SAPI !== 'cli' || count($argv) !== 3 || !ctype_digit($argv[1]) || !ctype_digit($argv[2])) exit(1);
$root = dirname(__DIR__);
define('BASEPATH', $root . '/api/system/');
define('APPPATH', $root . '/api/application/');
define('ENVIRONMENT', 'production');
require BASEPATH . 'core/Common.php';
require BASEPATH . 'core/Model.php';
require BASEPATH . 'database/DB.php';
$fixtureCI = new stdClass();
function &get_instance() { global $fixtureCI; return $fixtureCI; }
$fixtureCI->db = DB(array('dsn' => '', 'hostname' => '127.0.0.1', 'username' => 'root', 'password' => '',
    'database' => 'mobile_chat_api_test', 'port' => 3309, 'dbdriver' => 'mysqli', 'dbprefix' => '', 'pconnect' => false,
    'db_debug' => false, 'cache_on' => false, 'char_set' => 'utf8', 'dbcollat' => 'utf8_general_ci', 'save_queries' => true), true);
$fixtureCI->setting_model = new class { public function getCurrentSession() { return 1; } };
require $root . '/application/models/Chatuser_model.php';
$model = new Chatuser_model();
$id = $model->addMessage(array('chat_connection_id' => (int) $argv[1], 'chat_user_id' => (int) $argv[2],
    'message' => 'Actual web writer test', 'is_read' => 0, 'is_first' => 0, 'created_at' => date('Y-m-d H:i:s')));
echo json_encode(array('id' => $id, 'success' => (bool) $id)) . PHP_EOL;
exit($id ? 0 : 1);
