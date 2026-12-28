-- Read-only. Select the SAME database used by /erp/ and /erp/api/ in phpMyAdmin first.
-- Change std19 below if diagnosing a different account. No passwords/tokens are selected.
SELECT DATABASE() AS selected_database;

SELECT sc.id AS school_setting_id, sc.session_id AS configured_session_id,
       se.session AS configured_session_name
FROM sch_settings sc LEFT JOIN sessions se ON se.id = sc.session_id
ORDER BY sc.id;

SELECT u.id AS login_account_id, u.username, u.role, u.is_active AS login_active,
       u.user_id AS linked_student_id, s.id AS existing_student_id,
       s.is_active AS student_active, ss.id AS enrollment_id,
       ss.session_id AS enrollment_session_id, se.session AS enrollment_session_name,
       ss.class_id AS enrollment_class_id, c.id AS existing_class_id,
       ss.section_id AS enrollment_section_id, sec.id AS existing_section_id,
       CASE
           WHEN u.role <> 'student' THEN 'ACCOUNT_ROLE_UNSUPPORTED'
           WHEN u.is_active <> 'yes' THEN 'ACCOUNT_DISABLED'
           WHEN s.id IS NULL THEN 'STUDENT_RECORD_MISSING'
           WHEN s.is_active <> 'yes' THEN 'STUDENT_INACTIVE'
           WHEN ss.id IS NULL THEN 'NO_ENROLLMENTS'
           WHEN c.id IS NULL THEN 'ENROLLMENT_CLASS_MISSING'
           WHEN sec.id IS NULL THEN 'ENROLLMENT_SECTION_MISSING'
           WHEN ss.session_id <> (SELECT session_id FROM sch_settings ORDER BY id LIMIT 1)
               THEN 'ENROLLMENT_IN_DIFFERENT_SESSION'
           ELSE 'CURRENT_SESSION_PROFILE_OK'
       END AS finding
FROM users u
LEFT JOIN students s ON s.id = u.user_id
LEFT JOIN student_session ss ON ss.student_id = s.id
LEFT JOIN sessions se ON se.id = ss.session_id
LEFT JOIN classes c ON c.id = ss.class_id
LEFT JOIN sections sec ON sec.id = ss.section_id
WHERE u.username = 'std19'
ORDER BY ss.session_id DESC, ss.id DESC;

-- No account rows means this username is absent from the selected database.
-- Compare configured_session_id above with all enrollment_session_id values.
