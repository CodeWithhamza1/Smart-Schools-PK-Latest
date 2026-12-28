<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Auth extends CI_Controller
{

    public function __construct()
    {
        parent::__construct();
        if (!in_array(strtolower($this->router->fetch_method()), array('stafflogin', 'stafflogout'), true)) {
            $this->load->model('auth_model');
        }
    }

    public function login()
    {
        $method = $this->input->server('REQUEST_METHOD');

        if ($method != 'POST') {
            json_output(400, array('status' => 400, 'message' => 'Bad request.'));
        } else {
            $check_auth_client = $this->auth_model->check_auth_client();
            if ($check_auth_client == true) {
                $params   = json_decode(file_get_contents('php://input'), true);
                if (!is_array($params) || !isset($params['username'], $params['password']) ||
                    !is_string($params['username']) || !is_string($params['password']) ||
                    trim($params['username']) === '' || $params['password'] === '' ||
                    strlen($params['username']) > 254 || strlen($params['password']) > 4096 ||
                    (isset($params['deviceToken']) && (!is_string($params['deviceToken']) || strlen($params['deviceToken']) > 4096))) {
                    return json_output(422, array('status' => 422, 'message' => 'Valid username and password are required.'));
                }
                $username = trim($params['username']);
                $password = $params['password'];
                // Postman/login clients may omit this; preserve the registered push token.
                $app_key  = isset($params['deviceToken']) ? $params['deviceToken'] : null;
                $response = $this->auth_model->login($username, $password, $app_key);
                if (!is_array($response) || !isset($response['status'])) {
                    $response = array('status' => 401, 'message' => 'Account is unavailable.');
                }
                json_output($response['status'], $response);
            }
        }
    }

    public function stafflogin()
    {
        $this->load->library('mobile_chat_service');
        $this->mobile_chat_service->dispatch('staff_login');
    }

    public function stafflogout()
    {
        $this->load->library('mobile_chat_service');
        $this->mobile_chat_service->dispatch('staff_logout');
    }

}
