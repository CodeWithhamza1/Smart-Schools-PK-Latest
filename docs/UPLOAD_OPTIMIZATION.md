# Upload optimization and progress

> Cleanup note (19 December 2026): temporary test scripts and evidence referenced below were archived outside this checkout. These are historical test commands. See `UI_POLISH.md` for the archive location and current verification.


New uploads are processed after existing controller authorization and validation, before the stored filename is derived. Direct uploads use `school_prepare_upload()`. CodeIgniter uploads use `MY_Upload`, including updated `upload->data()` metadata. The separate front CMS bulk media uploader uses the same processor and creates WebP thumbnails. Admin, student/parent and public theme layouts load the shared progress UI.

## Behavior

- JPEG, PNG, BMP, static GIF and supported AVIF inputs become actual WebP files, not renamed originals. Existing WebP is resized when needed. AVIF requires a GD build with an AVIF decoder; HEIC and other unsupported formats retain the original behavior and existing upload restrictions.
- Student, parent, staff and teacher portraits fit within 800 × 800 pixels. Other images fit within 2000 × 2000. Aspect ratio, EXIF orientation and transparency are preserved; small images are never enlarged. WebP quality defaults to 80.
- Animated GIF/WebP/APNG stay unchanged. Large or malformed GIFs are conservatively preserved rather than risking animation loss. Existing configured input limits still apply before processing.
- PDF optimization uses **qpdf**, with lossless stream/object compression. Files below 256 KB or above 50 MB are preserved. Signed/encrypted PDFs and interactive forms bypass rewriting. The output is adopted only when qpdf validates it and it is smaller. No PDF pages are rasterized. Already-compressed scanned PDFs may shrink little; lossy scan downsampling is not enabled.
- DOCX, XLSX, PPTX, ZIP, audio, videos, SVG and unsupported formats retain their existing format and upload validation. Favicons retain their original format.
- Failed or unavailable optimization preserves the input. Pixel/byte/memory guards avoid unsafe decoding. Files are processed sequentially; the request has a 20-second optimization budget, leaving remaining uploads in their original format if the budget is exhausted. This is bounded request processing, not a persistent queue or resumable network upload.
- The browser displays real `Uploading N%`, then the latest server stage: converting, shrinking, compressing, or saving. Processing is indeterminate: no invented percentage or timed phase sequence. Fast phases may finish between polls. Existing AJAX callbacks remain responsible for form validation/success messages.
- Standard same-origin POST forms with selected files use one XHR and render the returned HTML, preserving form fields, submit buttons and redirect URLs. Legacy programmatic `form.submit()` and jQuery submissions are supported. Forms with a custom target or `data-upload-progress-native` opt out. Existing AJAX multipart uploads retain their request/response contracts. No-file submissions are unchanged.
- Progress tokens are 128 random bits. The read-only `backend/upload-progress.php` endpoint returns stages only, without acquiring the application session lock. Status files live in the OS temporary directory, outside the web root, and expire after one hour. Web/API must use the same shared OS temporary directory; multi-host deployments need shared status storage or sticky routing.

## Deployment

1. Deploy the full changed set, including both web/API helpers, `MY_Upload` classes, MIME maps, upload call sites, bulk media renderers, layouts, assets and the progress endpoint. No schema migration or live database modification is part of this change.
2. Confirm the **web PHP runtime**, not just CLI PHP, has GD with WebP decoding/encoding, fileinfo and EXIF. GD must be enabled; optional AVIF requires a supporting build. The code supports the checkout's PHP 7.3 configuration; local execution was tested on PHP 8.2.
3. Install qpdf (11 or newer recommended) on the host. Configure `SCHOOL_QPDF_BINARY` as an absolute executable path, or ensure `qpdf` is on the PHP worker's PATH. Allow `proc_open` and execution of that binary. Restart PHP workers after changing their environment. Without this dependency PDFs are uploaded unchanged and the fallback is logged.
4. Review `application/config/upload_optimization.php` for image dimensions, quality, resource limits, PDF size limits and processing budget. Keep PHP/proxy upload limits compatible with the school's configured allowed sizes; compression happens after the initial transfer.
5. Ensure the PHP OS temporary directory is writable and shared between the application and progress endpoint. Configure the web server to serve `.webp` as `image/webp`. Clear any template/asset cache after deployment.
6. Verify authenticated student create/edit, parent portal, online admission, content/syllabus uploads, CMS bulk media, download links, ID cards/report printing and the mobile client on staging. Confirm the mobile image decoder supports WebP. Local isolated tests do not verify deployed database bindings, permissions, mobile rendering or hosting configuration.

To disable optimization, set `enabled` to false. Previously saved WebP paths remain valid. Remove the progress asset includes if disabling the progress UI separately.

## Existing stored files

New-upload processing does not modify old files. The CLI preparation tool is deliberately additive and never changes database references or deletes originals:

```powershell
php tools/optimize_existing_uploads.php --directory=uploads/student_images --manifest=tmp/photo-inventory.jsonl --profile=photo --limit=25
php tools/optimize_existing_uploads.php --directory=uploads/student_images --manifest=tmp/photo-prepared.jsonl --profile=photo --limit=25 --write
```

The first command inventories only. The second creates separate optimized files and records their original/new paths and sizes in a new manifest. It refuses directories outside this checkout's uploads folder and refuses to overwrite manifests. Review the manifest, back up the database, identify all references, and prepare/apply a target-specific reference migration before deleting anything. The tool does **not** switch the application to prepared files; automatic reference migration remains a separate deployment step. Running against an already prepared batch reports those files rather than overwriting them.

## Repeatable isolated tests

All fixture uploads stay under `tmp/upload-optimization`; these tests do not boot the school application or connect to its database. Install test-only Playwright in that directory and use an installed Chrome/Edge executable. Python HTTP checks require `pypdf`.

```powershell
$env:SCHOOL_QPDF_BINARY = 'C:\path\to\qpdf.exe'
php tests/upload_autoload_test.php
php tests/upload_autoload_test.php api
php tests/upload_optimization_test.php
$env:SCHOOL_UPLOAD_TEST = '1'
php -S 127.0.0.1:8765 -t tmp/upload-optimization tests/upload_optimization_router.php
# Run the following in another shell, while the test server remains active:
python tests/upload_optimization_http_test.py
$env:PLAYWRIGHT_MODULE = (Resolve-Path tmp/upload-optimization/node_modules/playwright).Path
node tests/upload_progress_browser_test.cjs
```

The router refuses normal web execution and requires `SCHOOL_UPLOAD_TEST=1`. The browser suite uses a local proxy for concurrent polling because the Windows PHP development server has one worker. Test fixtures are synthetic and their compression ratios are not promised for actual school documents.

### Local validation completed

- 46 optimizer checks: JPG/PNG/BMP/WebP/static GIF, all eight EXIF orientations, transparency, no upscaling, corrupt input, byte/pixel/memory limits, missing PDF tools, protected PDF bypass, real PDF compression, subprocess timeout and temporary-file cleanup.
- 43 real HTTP checks: upload provenance after atomic temporary replacement, consistent stored paths/MIME/sizes, web and API CodeIgniter uploaders, invalid input rejection, bulk media/thumbnail output, PDF page/text preservation, plain and compressed interactive form protection, unchanged unsupported/animated files, progress polling and invalid-token rejection.
- 16 headless Chrome checks: visible network percentages, AJAX handler preservation, no duplicate submission, normal form/CSRF/submitter preservation, response URLs, WebP rendering, repeat upload after HTML response, legacy jQuery submission, validation/HTTP errors, cancellation, timeout, navigation-state cleanup, print hiding and no browser exceptions.
- 71 changed/added PHP files passed syntax validation. JavaScript syntax and `git diff --check` passed. Existing-file preparation additionally passed read-only inventory, batch-limit, manifest overwrite rejection and out-of-scope directory checks.
- Example synthetic photo: 472,082 to 4,744 bytes. Example uncompressed text PDF: 420,610 to 1,561 bytes.

Remaining deployment checks: authenticated school database writes, every live role/route, real school scan readability, mobile decoding, server MIME configuration and production resource limits. The test harness intentionally does not exercise live student records. Existing database references have not been migrated.

The autoload regression checks evaluate the active web/API configuration and use the real CodeIgniter helper loader. Multipart tests also load the helper through the active autoload list; they must not manually include it and hide a missing bootstrap registration. Staff document images use the content profile to preserve readable dimensions.
