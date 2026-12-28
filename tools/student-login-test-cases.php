<?php
// Real student-login HTTP requests, included by the isolated fixture harness only.
if (PHP_SAPI !== 'cli' || !isset($db, $process)) exit(1);
$studentCredentials = array('username' => 'student', 'password' => 'test');
$loginResponse = request('auth/login', 'POST', $studentCredentials, 'none');
check($loginResponse['id'] === '11' || $loginResponse['id'] === 11, 'Actual student login returns a token and account ID');
check(!empty($loginResponse['token']) && (int) $loginResponse['record']['student_id'] === 101,
    'Student login preserves its existing successful response contract');
$push = $db->query('SELECT app_key FROM students WHERE id=101')->fetch_assoc();
check($push['app_key'] === 'registered-device', 'Login without deviceToken preserves the registered push token');
$withDevice = request('auth/login', 'POST', array_merge($studentCredentials, array('deviceToken' => 'new-fixture-device')), 'none');
$push = $db->query('SELECT app_key FROM students WHERE id=101')->fetch_assoc();
check($push['app_key'] === 'new-fixture-device' && !empty($withDevice['token']), 'Explicit deviceToken updates the student device');

$cookieId = bin2hex(random_bytes(16));
$sessionFile = sys_get_temp_dir() . '/ci_session' . $cookieId;
file_put_contents($sessionFile, '__ci_last_regenerate|i:' . time() . ';session_array|' . serialize(array('session_id' => 2, 'session' => 'Older session')));
try {
    $staleCookie = request('auth/login', 'POST', $studentCredentials, 'none', 200, array('Cookie: ci_session=' . $cookieId));
    check(!empty($staleCookie['token']) && $staleCookie['record']['class'] === 'Class 1',
        'Stale academic-session cookie cannot prevent a valid current-session student login');
} finally { if (is_file($sessionFile)) unlink($sessionFile); }

$failureCases = array(
    array("UPDATE users SET user_id=999 WHERE id=11", 'STUDENT_RECORD_MISSING', "UPDATE users SET user_id=101 WHERE id=11", 403),
    array("UPDATE students SET is_active='no' WHERE id=101", 'STUDENT_INACTIVE', "UPDATE students SET is_active='yes' WHERE id=101", 403),
    array('UPDATE student_session SET session_id=2 WHERE student_id=101', 'CURRENT_SESSION_ENROLLMENT_MISSING',
        'UPDATE student_session SET session_id=1 WHERE student_id=101', 403),
    array('UPDATE student_session SET class_id=999 WHERE student_id=101', 'ENROLLMENT_CLASS_MISSING',
        'UPDATE student_session SET class_id=1 WHERE student_id=101', 403),
    array('UPDATE student_session SET section_id=999 WHERE student_id=101', 'ENROLLMENT_SECTION_MISSING',
        'UPDATE student_session SET section_id=1 WHERE student_id=101', 403),
    array("UPDATE users SET is_active='no' WHERE id=11", 'ACCOUNT_DISABLED', "UPDATE users SET is_active='yes' WHERE id=11", 401),
    array("UPDATE users SET role='staff' WHERE id=11", 'ACCOUNT_ROLE_UNSUPPORTED', "UPDATE users SET role='student' WHERE id=11", 403)
);
foreach ($failureCases as $case) {
    $before = (int) $db->query('SELECT COUNT(*) AS n FROM users_authentication')->fetch_assoc()['n'];
    $db->query($case[0]);
    try {
        $failed = request('auth/login', 'POST', $studentCredentials, 'none', $case[3]);
        $after = (int) $db->query('SELECT COUNT(*) AS n FROM users_authentication')->fetch_assoc()['n'];
        check(isset($failed['error_code']) && $failed['error_code'] === $case[1] && $before === $after,
            'Student login explains ' . $case[1] . ' without issuing a token');
    } finally { $db->query($case[2]); }
}
$invalid = request('auth/login', 'POST', array('username' => 'student', 'password' => 'wrong'), 'none', 401);
check($invalid['message'] === 'Invalid Username or Password' && !isset($invalid['error_code']),
    'Incorrect passwords do not expose account/enrollment diagnostics');

$sql = file_get_contents(dirname(__DIR__) . '/docs/sql/student_api_login_diagnostic.sql');
$sql = str_replace("u.username = 'std19'", "u.username = 'student'", $sql);
$db->multi_query($sql);
$diagnosticOk = false;
do {
    if ($result = $db->store_result()) {
        while ($row = $result->fetch_assoc()) {
            if (isset($row['finding']) && $row['finding'] === 'CURRENT_SESSION_PROFILE_OK') $diagnosticOk = true;
        }
        $result->free();
    }
} while ($db->more_results() && $db->next_result());
check($diagnosticOk, 'Read-only live diagnostic SQL correctly identifies a healthy student profile');
