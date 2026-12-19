# Shared UI redesign

Implemented 19 December 2026 using the approved white, charcoal and green dashboard direction.

## Coverage

- Admin/staff and student/parent shared layouts: navigation, icons, boxes, forms, tables, report menus, tabs, dialogs, alerts and print chrome.
- Seven authentication/recovery/class-selection templates. Empty notice panels collapse; missing brand images receive a text fallback.
- Thirty-seven standalone report/print templates include `layout/report_styles.php`. Their paper sizes, column widths, calculations, branding settings and signatures remain template-owned.
- Repaired an existing missing closing PHP block in `reports/pdfinvoiceno.php`.

Public CMS website themes and custom certificate/marksheet paper designs retain their own branding and positioning.

## Assets

- `backend/custom/school-ui.css`: shared tokens and components, mobile layouts, keyboard focus and reduced motion.
- `backend/custom/school-ui.js`: missing brand-image fallback for portals and authentication pages.
- `backend/custom/report-print.css`: restrained print colors; inlined by the report partial so PDF rendering does not fetch stylesheet URLs.
- `backend/vendor/lucide/`: locally hosted Lucide Static 0.468.0, license and manifest. 189 icons cover 451 existing Font Awesome, Glyphicon and Ionicon aliases. Brand/unmapped icons retain their existing library. Existing selectors, AJAX fragments and loading spinners continue to work.

Rebuild icons with `python tools/build-ui-icons.py`. No icon CDN or frontend framework is required at runtime. Generated CSS is about 175 KB raw and 16 KB compressed.

## Validation

Tests used the isolated QA database, never the regular local or production database. Temporary portal credentials were restored after testing; external requests/messages were blocked.

- Compared 28 admin routes before/after: rendered table data, dashboard totals, report destinations, form actions/methods and field contracts matched. No new admin JavaScript exceptions.
- Checked six routes as a student and six as a parent, including profile, fees, timetable, lesson plan, syllabus status and homework.
- Checked admin/user sign-in and both recovery pages at desktop/mobile sizes.
- Checked 390, 768 and 1440 pixel layouts, icon masks, keyboard focus, dynamic class selectors, Quick Examination tabs, sidebar states and reduced motion. Representative pages had no page-level horizontal overflow.
- Exported and inspected five browser print reports: fee collection, attendance, class strength, pending annual charges and chart of accounts.
- Linted all 48 affected/new PHP templates and checked JavaScript syntax and patch whitespace.

Historical validation artifacts and restorable templates were archived outside the checkout during cleanup. See `docs/UI_POLISH.md` for the location and follow-up checks.

## Existing limitations

- Bundled mPDF fails to compile on local PHP 8.2 (`mpdf.php:2172`, curly-brace string offsets). Browser printing works. Legacy server-generated PDF routes need a separate runtime/library compatibility update; their final server PDFs could not be verified here.
- The follow-up UI polish fixes the empty ZKTeco attendance DataTables exception.
- Portal checks retain existing chart/element script errors, including a CDN chart dependency blocked in isolated tests. These are recorded separately from UI validation.
- This is shared layout coverage plus representative browser testing, not exhaustive testing of every role, report dataset, browser, printer or RTL language.

The icon source and ISC/MIT terms are documented by [Lucide](https://lucide.dev/guide/static) and retained locally in `backend/vendor/lucide/LICENSE`.
