<?php
defined('BASEPATH') or exit('No direct script access allowed');

class MY_Loader extends CI_Loader
{
    public function database($params = '', $return = false, $query_builder = null)
    {
        try {
            return parent::database($params, $return, $query_builder);
        } catch (mysqli_sql_exception $e) {
            // Autoloaded DB connections happen before controller/service error handlers exist.
            $path = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
            if (!preg_match('~/api/(?:index\.php/)?(?:chat(?:/|$)|auth/staff(?:login|logout)(?:/|$)|webservice/(?:searchuser|addChatUser)(?:/|$))~i', $path)) throw $e;
            set_status_header(503);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('Retry-After: 2');
            echo json_encode(array('status' => 503, 'retryable' => true,
                'message' => 'Chat storage is temporarily unavailable. Keep pending messages and retry with the same client_message_id.'));
            exit;
        }
    }
}
