<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Activated only by the loopback-only development router; normal hosting is unaffected.
if (defined('SCHOOL_LOCAL_BOOTSTRAP') && SCHOOL_LOCAL_BOOTSTRAP) {
    $config['base_url'] = defined('SCHOOL_LOCAL_BASE_URL') ? SCHOOL_LOCAL_BASE_URL : 'http://localhost:8088/';
    $config['sess_cookie_name'] = 'smart_schools_local_session';
    $config['cookie_prefix'] = 'smart_schools_local_';
    $config['cookie_domain'] = '';
    $config['cookie_secure'] = false;
    if (defined('SCHOOL_QA_ROOT')) {
        $config['cache_path'] = SCHOOL_QA_ROOT . '/cache/';
        $config['log_path'] = SCHOOL_QA_ROOT . '/logs/';
        $config['sess_cookie_name'] = 'smart_schools_qa_session';
        $config['cookie_prefix'] = 'smart_schools_qa_';
    }
}
