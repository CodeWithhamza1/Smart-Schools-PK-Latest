# Local application

URL: http://localhost:8088/ (staff login: http://localhost:8088/site/login).

Run `./tools/start-local.ps1` from PowerShell in this checkout. The launcher starts a hidden PHP development server bound to `127.0.0.1:8088`. XAMPP MySQL must be running. Repeated startup detects the existing server instead of launching a duplicate.

The dedicated `smart_schools_local` database was copied from the existing local `smart_nursing_school` database, whose configured school name is Smart Schools PK. This is a local snapshot, not a verified current production backup. Existing database accounts/passwords were copied; no login password was reset. The original database was not changed.

The web and API environment overrides activate only when `tools/local-router.php` defines `SCHOOL_LOCAL_BOOTSTRAP`. Normal hosted requests retain their original database and URL configuration. Local sessions use a distinct cookie. The router denies access to configuration, system, backup, tools and test directories.

Local logs and server PID are under ignored `.local-runtime/server/`. The local qpdf binary lives under `.local-runtime/qpdf/` when installed. QA output and seed snapshots are not kept in the repository. For permanent local installation, install qpdf and set `SCHOOL_QPDF_BINARY` before launching.

Verified: public landing page and staff login returned HTTP 200 with the Smart Schools PK title; shared upload assets returned HTTP 200; configuration-file access returned HTTP 403. Authenticated actions and live production synchronization are not part of localhost startup.
