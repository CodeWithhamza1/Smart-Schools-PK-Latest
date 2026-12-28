<?php
defined('BASEPATH') or exit('No direct script access allowed');

class MY_Exceptions extends CI_Exceptions
{
    public function show_exception($exception)
    {
        $path = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
        if ($exception instanceof mysqli_sql_exception && preg_match('~/api/(?:index\.php/)?(?:chat(?:/|$)|auth/staff(?:login|logout)(?:/|$)|webservice/(?:searchuser|addChatUser)(?:/|$))~i', $path)) {
            set_status_header(503);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('Retry-After: 2');
            echo json_encode(array('status' => 503, 'retryable' => true,
                'message' => 'Chat storage is temporarily unavailable. Keep pending messages and retry with the same client_message_id.'));
            return;
        }
        parent::show_exception($exception);
    }

    public function show_error($heading, $message, $template = 'error_general', $status_code = 500)
    {
        $path = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
        $chatRequest = preg_match('~/api/(?:index\.php/)?(?:chat(?:/|$)|auth/staff(?:login|logout)(?:/|$)|webservice/(?:searchuser|addChatUser)(?:/|$))~i', $path);
        if ($chatRequest && strpos($template, 'error_db') !== false) {
            set_status_header(503);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('Retry-After: 2');
            return json_encode(array('status' => 503, 'retryable' => true,
                'message' => 'Chat storage is temporarily unavailable. Keep pending messages and retry with the same client_message_id.'));
        }
        return parent::show_error($heading, $message, $template, $status_code);
    }
}
