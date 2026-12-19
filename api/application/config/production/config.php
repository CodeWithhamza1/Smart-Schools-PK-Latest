<?php
defined('BASEPATH') OR exit('No direct script access allowed');
if (defined('SCHOOL_LOCAL_BOOTSTRAP') && SCHOOL_LOCAL_BOOTSTRAP) {
    $config['base_url'] = defined('SCHOOL_LOCAL_BASE_URL') ? SCHOOL_LOCAL_BASE_URL . 'api/' : 'http://localhost:8088/api/';
}
