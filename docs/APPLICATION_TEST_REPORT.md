# Local application test report — 18 December 2026

> Cleanup note (19 December 2026): temporary test scripts and evidence referenced below were archived outside this checkout. These are historical test commands. See `UI_POLISH.md` for the archive location and current verification.


The application is functional in the exercised core flows, but the tests found defects. This is an authenticated functional smoke test and focused upload regression run, not exhaustive certification of the entire school system.

## Confirmed defects

| Priority | Finding | Evidence and affected code |
| --- | --- | --- |
| High | Quick Examination accepts marks outside the paper's range. | For a 100-mark draft, `savemarks` returned success for `101` and `-1`. Database checks confirmed those submitted values were stored. `application/controllers/admin/Quickexam.php`, `savemarks()` and `buildMarkRows()`, does not enforce numeric/range checks. Drafts stayed unpublished. |
| Medium | The empty ZKTeco attendance table raises an uncaught JavaScript exception. | Opening `/admin/attendance` with no attendance records produced `Cannot set properties of undefined (setting '_DT_CellIndex')`. Its placeholder row spans eight columns while DataTables is initialized over it. See `application/views/admin/attendance/index.php:292` and `:598`. |
| Medium | Several normal pages produce PHP warnings. | Undefined `$count` in student admission (`student/studentCreate.php:68`), student attendance (`admin/stuattendence/attendenceList.php:124`) and expenses (`admin/expense/expenseList.php:48`); undefined `$data` in income's data response (`controllers/admin/Income.php:305`); missing notification creator/name and `visible_teacher` in Notice Board (`controllers/admin/Notification.php:42`, `views/admin/notification/notificationList.php:95`). Pages render because error display is suppressed. |
| Low | Some language labels are missing. | Logs include keys such as `not_generated`, `details_fors`, `student1`, `file`, `upload_documents1`, `academic` and `drag`. These are separate from save/encoding failures. |

These business-validation and existing page defects were recorded rather than changing unrelated workflows during testing. Fixing the Quick Examination mark validation is the highest priority.

## Upload regression found and fixed during testing

The original normal-form progress handler renders the server's returned HTML. Legacy `backend/datepicker/date.js` extends the built-in `Date` prototype. Re-executing it after a student save recursively wrapped `Date.toString`, causing `Maximum call stack size exceeded` even though the student and photos had saved.

The handler now preserves the already-loaded Date extension when rendering the response, and the progress asset version was increased to `v=2`. Regression checks exercise Date formatting after the first and subsequent native uploads. The real student admission flow was rerun and saved student/parent WebP images without that browser exception. Existing PHP counter warnings remain listed above.

## Passed checks

- Unauthenticated staff access redirects to login; authenticated admin login works.
- 27 authenticated page routes rendered, including dashboard, staff directory/create, student search/admission, class-teacher assignment, class timetables, Quick Examination, exam groups/results, content/syllabus, student/staff/ZKTeco attendance, fee collection, income, expenses, inventory stock, Notice Board, finance/student/staff reports, general/file-type settings and trial balance. Rendering success does not establish calculation accuracy; the attendance browser exception and PHP warnings above are still defects.
- Staff creation with PNG saved one record and an actual WebP file; the profile decoded the photo at 800 pixels wide. Staff edit with JPEG also saved WebP.
- A new teacher appeared in the assignment choices and was saved against a valid class/section in the QA database. Historical orphaned class-section rows were excluded from test fixture selection; they were not changed.
- Student admission with a PNG photo and a parent JPEG saved both WebP paths and files. The test used the real date picker, automatic admission number and calculated read-only final-fee field.
- A syllabus PDF uploaded through the real content form, became smaller, and could be fetched as a valid PDF.
- Quick Examination created an unpublished draft, displayed the marks grid, and saved/reloaded valid marks (`65`). Range-rejection tests intentionally failed as described above; no exam was published and no notification button was used.
- 46 optimizer checks passed; web and API active-autoload checks passed; 43 real multipart HTTP checks passed; 18 upload-progress browser checks passed, including the added legacy date-library regression cases.
- JavaScript syntax checks, relevant PHP syntax checks and `git diff --check` passed.

## Isolation and evidence

The normal application remained at `http://localhost:8088/`. Save tests used a separate server at `http://localhost:8089/`, a separate `smart_schools_qa_*` database copied from the local database, and uploads beneath `tmp/application-qa/site/uploads/`. QA caches and logs were also separate. Email, SMS, WhatsApp and push notification flags were disabled in the QA copy; browser requests to non-local hosts were blocked. No message-send or publication action was tested.

Read-only checks of `smart_schools_local` found zero QA staff, student or content records. No existing local or production student/staff records were updated by the save tests. The separate QA database and evidence are retained for review; test servers can be stopped independently of the user's application.

Raw evidence is under ignored `tmp/application-qa/`: `initial-browser-results.json` (page smoke tests), `confirmed-writes-results.json`, `student-before-date-fix.json`, `student-after-date-fix.json`, `browser-results.json` (latest run), upload test results, logs, and screenshots including `dashboard-authenticated.png`, `staff-profile-webp.png` and `quickexam-draft.png`.

## Repeat the application tests

Keep the regular app on port 8088. With XAMPP MySQL running:

```powershell
python tests/prepare_application_qa.py
$env:SCHOOL_QA_RUN = '1'
$env:SCHOOL_QA_DATABASE = (Get-Content tmp/application-qa/state.json | ConvertFrom-Json).database
$env:SCHOOL_QPDF_BINARY = (Resolve-Path tmp/upload-optimization/qpdf-12.4.3-mingw64/bin/qpdf.exe).Path
php -d upload_max_filesize=128M -d post_max_size=128M -S 127.0.0.1:8089 -t tmp/application-qa/site tests/application_qa_router.php
# In a second shell:
$env:PLAYWRIGHT_MODULE = (Resolve-Path tmp/upload-optimization/node_modules/playwright).Path
node tests/application_browser_smoke.cjs
```

Generate upload fixtures first using the commands in `UPLOAD_OPTIMIZATION.md`. The QA preparation script creates a new dedicated database and replaces its dummy admin password only inside that database; it never resets the user's localhost admin account. Retained QA databases are not automatically deleted. Negative validation checks remain expected failures until the associated application defects are fixed.

Not covered: every role/permission combination, all report totals, production hosting/mobile rendering, physical attendance devices, payment gateways, external delivery services, large concurrent loads or every possible upload format.
