<?php
defined('BASEPATH') or exit('No direct script access allowed');

/** Native mobile chat. Authentication and ownership are enforced by the service. */
class Chat extends CI_Controller
{
    public function _remap($method, $params = array())
    {
        $this->load->library('mobile_chat_service');
        if (!empty($params)) {
            return json_output(404, array('status' => 404, 'message' => 'Unknown chat endpoint.'));
        }
        $this->mobile_chat_service->dispatch($method);
    }
}
