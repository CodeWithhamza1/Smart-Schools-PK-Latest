<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Mobile_chat_service
{
    private $ci;

    public function __construct()
    {
        $this->ci = &get_instance();
    }

    public function dispatch($action, $legacy = false)
    {
        try {
            // Loading inside the handler also turns initialization failures into JSON errors.
            $this->ci->load->model('mobile_chat_model');
            $methods = array('contacts' => array('GET', 'POST'), 'conversations' => array('GET', 'POST'),
                'messages' => array('GET', 'POST'), 'updates' => array('GET', 'POST'),
                'send' => array('POST'), 'read' => array('POST'), 'unread' => array('GET', 'POST'),
                'start' => array('POST'), 'staff_login' => array('POST'), 'staff_logout' => array('POST'),
                'send_status' => array('GET', 'POST'), 'sync' => array('GET', 'POST'));
            if (!isset($methods[$action])) $this->fail(404, 'Unknown chat endpoint.');
            $method = strtoupper($this->ci->input->method(true));
            if (!in_array($method, $methods[$action], true)) {
                $this->ci->output->set_header('Allow: ' . implode(', ', $methods[$action]));
                $this->fail(405, 'Method not allowed.');
            }
            $this->check_client();
            $raw = $this->ci->input->raw_input_stream;
            $p = $method === 'GET' ? ($this->ci->input->get() ?: array()) : json_decode($raw, true);
            if (!is_array($p) || ($method !== 'GET' && substr(ltrim($raw), 0, 1) !== '{')) {
                $this->fail(400, 'A JSON object is required.');
            }
            $model = $this->ci->mobile_chat_model;
            if ($action === 'staff_login') {
                $email = $this->text($p, 'email', 254);
                $password = $this->text($p, 'password', 4096, false);
                return $this->respond($model->staff_login($email, $password, $this->ci->input->ip_address()));
            }
            $actor = $model->authenticate(
                $this->ci->input->get_request_header('User-ID', true),
                $this->ci->input->get_request_header('Authorization', true),
                $this->ci->input->get_request_header('Chat-Role', true)
            );
            // Legacy requests may include student_id, but may never select another identity.
            if (isset($p['student_id']) && ($actor['type'] !== 'student' ||
                $this->number($p, 'student_id') !== $actor['id'])) $this->fail(403, 'Student identity does not match login.');
            $limit = $this->number($p, 'limit', 30, 1, 100);
            $offset = $this->number($p, 'offset', 0, 0);
            switch ($action) {
                case 'contacts':
                    $search = isset($p['search']) ? $this->text($p, 'search', 100, true, true) :
                        $this->text($p, 'keyword', 100, true, true);
                    $contacts = $model->contacts($actor, $search, $limit, $offset);
                    return $this->respond(array('contacts' => $contacts, 'chat_user' => $contacts, 'limit' => $limit, 'offset' => $offset));
                case 'conversations':
                    return $this->respond($model->conversations($actor, $limit, $offset));
                case 'sync':
                    return $this->respond($model->sync($actor, $this->number($p, 'after_connection_id', 0, 0),
                        $this->number($p, 'snapshot_id', 0, 0), $limit));
                case 'start':
                    $type = strtolower($this->text($p, 'user_type', 20));
                    $result = $model->start($actor, $type, $this->number($p, 'user_id'));
                    // Preserve old addChatUser response keys, with JSON records instead of HTML.
                    $result['chat_records'] = $result['messages'];
                    $result['user_last_chat'] = empty($result['messages']) ? null : end($result['messages']);
                    if ($legacy) {
                        $result['status'] = '1';
                        $result['error'] = '';
                        $result['message'] = 'Conversation ready.';
                    }
                    return $this->respond($result);
                case 'staff_logout':
                    if ($actor['type'] !== 'staff') $this->fail(403, 'Staff login required.');
                    $model->staff_logout($actor);
                    return $this->respond(array('message' => 'Successfully logged out.'));
                case 'unread':
                    return $this->respond($model->unread($actor));
            }
            $idKey = isset($p['conversation_id']) ? 'conversation_id' : 'chat_connection_id';
            $connection = $model->connection($actor, $this->number($p, $idKey));
            if ($action === 'send') {
                $message = $this->text($p, 'message', 4000);
                $result = $model->send($actor, $connection, $message, $this->client_message_id($p));
                return $this->respond($result, $result['duplicate'] ? 200 : 201);
            }
            if ($action === 'send_status') {
                $key = $this->client_message_id($p);
                if ($key === null) $this->fail(422, 'client_message_id is required.');
                return $this->respond($model->send_status($actor, $connection, $key));
            }
            if ($action === 'read') {
                return $this->respond($model->mark_read($actor, $connection, $this->number($p, 'through_id')));
            }
            $after = $this->number($p, 'after_id', 0, 0);
            $before = $this->number($p, 'before_id', 0, 0);
            if ($after && $before) $this->fail(422, 'Use after_id or before_id, not both.');
            if ($before && ($action === 'updates' || array_key_exists('after_id', $p))) {
                $this->fail(422, 'Use before_id for history, or after_id for updates, not both.');
            }
            return $this->respond($model->messages($actor, $connection, $after, $before, $limit,
                $action === 'updates' || array_key_exists('after_id', $p)));
        } catch (DomainException $e) {
            $code = $e->getCode();
            if ($code === 503) $this->ci->output->set_header('Retry-After: 2');
            return $this->respond(array('message' => $e->getMessage(), 'retryable' => $code === 503), $code);
        } catch (Throwable $e) {
            log_message('error', 'Mobile chat: ' . $e->getMessage());
            if ($e instanceof mysqli_sql_exception) {
                $this->ci->output->set_header('Retry-After: 2');
                return $this->respond(array('message' => 'Chat storage is temporarily unavailable. Keep pending messages and retry with the same client_message_id.',
                    'retryable' => true), 503);
            }
            return $this->respond(array('message' => 'Unable to process chat request.'), 500);
        }
    }

    private function client_message_id($p)
    {
        $header = $this->ci->input->get_request_header('Idempotency-Key', false);
        $key = array_key_exists('client_message_id', $p) ? $p['client_message_id'] : $header;
        if ($key === null || ($key === '' && !array_key_exists('client_message_id', $p))) return null;
        if (!is_string($key) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{15,99}$/D', $key) ||
            ($header !== null && $header !== '' && $header !== $key)) $this->fail(422, 'Invalid client_message_id or Idempotency-Key.');
        return $key;
    }

    private function check_client()
    {
        // Read the existing client configuration without initializing legacy student/session models.
        require_once APPPATH . 'models/Auth_model.php';
        $defaults = (new ReflectionClass('Auth_model'))->getDefaultProperties();
        if ($this->ci->input->get_request_header('Client-Service', true) !== $defaults['client_service'] ||
            $this->ci->input->get_request_header('Auth-Key', true) !== $defaults['auth_key']) $this->fail(401, 'Unauthorized client.');
    }

    private function number($p, $key, $default = null, $min = 1, $max = PHP_INT_MAX)
    {
        if (!isset($p[$key]) && $default !== null) return $default;
        $value = isset($p[$key]) ? $p[$key] : null;
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^\d+$/D', (string) $value) ||
            filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < $min || (int) $value > $max) {
            $this->fail(422, 'Invalid ' . $key . '.');
        }
        return (int) $value;
    }

    private function text($p, $key, $max, $trim = true, $optional = false)
    {
        $value = isset($p[$key]) ? $p[$key] : ($optional ? '' : null);
        if (!is_string($value) || !preg_match('//u', $value)) $this->fail(422, 'Invalid ' . $key . '.');
        if ($trim) $value = trim($value);
        if ((!$optional && $value === '') || strlen($value) > $max) $this->fail(422, 'Invalid ' . $key . '.');
        return $value;
    }

    private function fail($code, $message) { throw new DomainException($message, $code); }

    private function respond($data, $code = 200)
    {
        $this->ci->output->set_header('Cache-Control: no-store');
        return json_output($code, array_merge(array('status' => $code, 'timezone' => date_default_timezone_get()), $data));
    }
}
