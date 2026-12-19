<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require dirname(__DIR__) . '/database.php';
if (defined('SCHOOL_LOCAL_BOOTSTRAP') && SCHOOL_LOCAL_BOOTSTRAP) {
    $db['default']['hostname'] = '127.0.0.1';
    $db['default']['username'] = 'root';
    $db['default']['password'] = '';
    $db['default']['database'] = defined('SCHOOL_LOCAL_DATABASE') ? SCHOOL_LOCAL_DATABASE : 'smart_schools_local';
    $db['default']['db_debug'] = false;
}
