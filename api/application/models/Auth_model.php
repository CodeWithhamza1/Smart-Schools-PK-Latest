<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Auth_model extends CI_Model
{

    public $client_service = "admin@admin.com";
    public $auth_key       = "admin123";
	public $security_authentication_flag = 1;
	
    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('user_model', 'setting_model', 'student_model'));
    }

    public function check_auth_client()
    {

        $client_service = $this->input->get_request_header('Client-Service', true);
        $auth_key       = $this->input->get_request_header('Auth-Key', true);
        if ($client_service == $this->client_service && $auth_key == $this->auth_key) {
            return true;
        } else {
            return json_output(401, array('status' => 401, 'message' => 'Unauthorized.'));
        }
    }

    public function login($username, $password, $app_key)
    {

        $this->db->select('id, user_id, username, password,role,is_active');
        $this->db->from('users');
        $this->db->where('username', $username);
        $this->db->where('password', $password);
        $this->db->limit(1);
        $q = $this->db->get();

        if ($q->num_rows() == 0) {
            return array('status' => 401, 'message' => 'Invalid Username or Password');
        } else {
            $q = $q->row();

            if ($q->is_active == "yes") {
                if ($q->role == "student") {

                    $setting_result = $this->setting_model->get();
                    // Authentication uses the school's configured session, not a stale
                    // academic-year selection stored in the browser/Postman session cookie.
                    $configured_session = isset($setting_result[0]['current_session']['session_id'])
                        ? $setting_result[0]['current_session']['session_id'] : null;
                    if (!$configured_session) {
                        return array('status' => 503, 'error_code' => 'SCHOOL_SESSION_UNAVAILABLE',
                            'message' => 'The school current academic session is not configured.');
                    }
                    $result = $this->user_model->read_user_information($q->id, $configured_session);
                    if ($result == false) {
                        return $this->student_login_issue($q->user_id, $configured_session);
                    }
                    if ($result != false) {

                        if ($result->role == "student") {

                            $last_login = date('Y-m-d H:i:s');
                            $token      = $this->getToken();
                            $expired_at = date("Y-m-d H:i:s", strtotime('+8760 hours'));
                            $this->db->trans_start();
                            $this->db->insert('users_authentication', array('users_id' => $q->id, 'token' => $token, 'expired_at' => $expired_at));

                            if ($app_key !== null) {
                                $this->db->where('id', $result->user_id);
                                $this->db->update('students', array('app_key' => $app_key));
                            }
                            $fullname     = getFullName($result->firstname, $result->middlename, $result->lastname, $setting_result[0]['middlename'], $setting_result[0]['lastname']);
                            $session_data = array(
                                'id'              => $result->id,
                                'student_id'      => $result->user_id,
                                'role'            => $result->role,
                                'username'        => $fullname,
                                'class'           => $result->class,
                                'section'         => $result->section,
                                'date_format'     => $setting_result[0]['date_format'],
                                'currency_symbol' => $setting_result[0]['currency_symbol'],
                                'timezone'        => $setting_result[0]['timezone'],
                                'sch_name'        => $setting_result[0]['name'],
                                'language'        => array('lang_id' => $setting_result[0]['lang_id'], 'language' => $setting_result[0]['language']),
                                'is_rtl'          => $setting_result[0]['is_rtl'],
                                'theme'           => $setting_result[0]['theme'],
                                'image'           => $result->image,
                                'start_week'      => $setting_result[0]['start_week'],
                            );
                            $this->session->set_userdata('student', $session_data);
                            if ($this->db->trans_status() === false) {
                                $this->db->trans_rollback();

                                return array('status' => 500, 'message' => 'Internal server error.');
                            } else {
                                $this->db->trans_commit();
                                return array('status' => 200, 'message' => 'Successfully login.', 'id' => $q->id, 'token' => $token, 'role' => $q->role, 'record' => $session_data);
                            }
                        }
                    }
                } else if ($q->role == "parent") {
                    $login_post = array(
                        'username' => $username,
                        'password' => $password,
                    );

                    $result         = $this->user_model->checkLoginParent($login_post);
                    $setting_result = $this->setting_model->get();
                    if (empty($result)) {
                        return array('status' => 403, 'error_code' => 'PARENT_STUDENT_LINK_MISSING',
                            'message' => 'This parent account is not linked to a student.');
                    }
                    if ($result[0]->role == "parent") {

                        $last_login = date('Y-m-d H:i:s');
                        $token      = $this->getToken();
                        $expired_at = date("Y-m-d H:i:s", strtotime('+8760 hours'));

                        $this->db->insert('users_authentication', array('users_id' => $q->id, 'token' => $token, 'expired_at' => $expired_at));

                        if ($result[0]->guardian_relation == "Father") {
                            $image = $result[0]->father_pic;
                        } else if ($result[0]->guardian_relation == "Mother") {
                            $image = $result[0]->mother_pic;
                        } else {
                            $image = $result[0]->guardian_pic;
                        }

                        $session_data = array(
                            'id'              => $result[0]->id,
                            'role'            => $result[0]->role,
                            'username'        => $result[0]->guardian_name,
                            'date_format'     => $setting_result[0]['date_format'],
                            'timezone'        => $setting_result[0]['timezone'],
                            'sch_name'        => $setting_result[0]['name'],
                            'currency_symbol' => $setting_result[0]['currency_symbol'],
                            'language'        => array('lang_id' => $setting_result[0]['lang_id'], 'language' => $setting_result[0]['language']),
                            'is_rtl'          => $setting_result[0]['is_rtl'],
                            'theme'           => $setting_result[0]['theme'],
                            'image'           => $image,
                            'start_week'      => $setting_result[0]['start_week'],
                        );

                        $user_id        = ($result[0]->id);
                        $students_array = $this->student_model->read_siblings_students($user_id);
                        $child_student  = array();
                        $update_student = array();
                        foreach ($students_array as $std_key => $std_val) {
                            $child = array(
                                'student_id' => $std_val->id,
                                'class'      => $std_val->class,
                                'section'    => $std_val->section,
                                'class_id'   => $std_val->class_id,
                                'section_id' => $std_val->section_id,
                                'name'       => $std_val->firstname . " " . $std_val->lastname,
                                'image'      => $std_val->image,
                            );
                            $child_student[] = $child;
                            $stds            = array(
                                'id'             => $std_val->id,
                                'parent_app_key' => $app_key,
                            );
                            $update_student[] = $stds;
                        }
                        if ($app_key !== null && !empty($update_student)) {
                            $this->db->update_batch('students', $update_student, 'id');
                        }

                        $session_data['parent_childs'] = $child_student;
                        $this->session->set_userdata('student', $session_data);

                        return array('status' => 200, 'message' => 'Successfully login.', 'id' => $q->id, 'token' => $token, 'role' => $q->role, 'record' => $session_data);
                    }
                }
            } else {
                return array('status' => 401, 'error_code' => 'ACCOUNT_DISABLED',
                    'message' => 'Your account is disabled. Please contact the school administrator.');
            }
        }
        return array('status' => 403, 'error_code' => 'ACCOUNT_ROLE_UNSUPPORTED',
            'message' => 'This endpoint supports student and parent accounts. Staff must use /auth/stafflogin.');
    }

    /** Called only after successful credential matching; never changes enrollment data. */
    private function student_login_issue($student_id, $session_id)
    {
        $student = $this->db->select('id, is_active')->where('id', $student_id)->get('students')->row();
        if (!$student) {
            return array('status' => 403, 'error_code' => 'STUDENT_RECORD_MISSING',
                'message' => 'This login account is not linked to an existing student record.');
        }
        if ($student->is_active !== 'yes') {
            return array('status' => 403, 'error_code' => 'STUDENT_INACTIVE',
                'message' => 'The linked student record is inactive. Contact the school administrator.');
        }
        $enrollments = $this->db->select('student_session.id, classes.id AS class_id, sections.id AS section_id')
            ->from('student_session')->join('classes', 'classes.id = student_session.class_id', 'left')
            ->join('sections', 'sections.id = student_session.section_id', 'left')
            ->where('student_session.student_id', $student_id)->where('student_session.session_id', $session_id)
            ->get()->result();
        if (empty($enrollments)) {
            return array('status' => 403, 'error_code' => 'CURRENT_SESSION_ENROLLMENT_MISSING',
                'message' => 'This student has no enrollment in the school current academic session.',
                'session_id' => (int) $session_id);
        }
        foreach ($enrollments as $enrollment) {
            if (!$enrollment->class_id) {
                return array('status' => 403, 'error_code' => 'ENROLLMENT_CLASS_MISSING',
                    'message' => 'The student enrollment points to a missing class. Contact the school administrator.');
            }
            if (!$enrollment->section_id) {
                return array('status' => 403, 'error_code' => 'ENROLLMENT_SECTION_MISSING',
                    'message' => 'The student enrollment points to a missing section. Contact the school administrator.');
            }
        }
        return array('status' => 403, 'error_code' => 'STUDENT_PROFILE_UNAVAILABLE',
            'message' => 'Student profile could not be loaded. Ask the administrator to run the student login diagnostic SQL.');
    }

    public function getToken($randomIdLength = 10)
    {
        $token = '';
        do {
            $bytes = rand(1, $randomIdLength);
            $token .= str_replace(
                ['.', '/', '='], '', base64_encode($bytes)
            );
        } while (strlen($token) < $randomIdLength);
        return $token;
    }

    public function logout($deviceToken)
    {
        $users_id = $this->input->get_request_header('User-ID', true);
        $token    = $this->input->get_request_header('Authorization', true);
        $this->session->unset_userdata('student');
        $this->session->sess_destroy();
        $this->db->where('app_key', $deviceToken)->update('students', array('app_key' => null));
        $this->db->where('users_id', $users_id)->where('token', $token)->delete('users_authentication');
        return array('status' => 200, 'message' => 'Successfully logout.');
    }

    public function auth()
    {	
		if ($this->security_authentication_flag) {
			$users_id = $this->input->get_request_header('User-ID', true);
			$token    = $this->input->get_request_header('Authorization', true);
			$q        = $this->db->select('expired_at')->from('users_authentication')->where('users_id', $users_id)->where('token', $token)->get()->row();
			if ($q == "") {
				return json_output(401, array('status' => 401, 'message' => 'Unauthorized.'));
			} else {
				if ($q->expired_at < date('Y-m-d H:i:s')) {
					return json_output(401, array('status' => 401, 'message' => 'Your session has been expired.'));
				} else {
					$updated_at = date('Y-m-d H:i:s');
					$expired_at = date("Y-m-d H:i:s", strtotime('+8760 hours'));
					$this->db->where('users_id', $users_id)->where('token', $token)->update('users_authentication', array('expired_at' => $expired_at, 'updated_at' => $updated_at));
					return array('status' => 200, 'message' => 'Authorized.');
				}
			}
		} else {
            return array('status' => 200, 'message' => 'Authorized.');
        }
    }

}
