# SJEC Course File Automation

PHP/MySQL course-file and assessment reporting app for St Joseph Engineering College. This repository contains legacy course-file pages plus an assessment workflow for validated component workbooks.

## Quick setup

1. Install MySQL and PHP 8.2 with `mysqli`, `zip`, `xml`, and `mbstring` enabled. Install the locked spreadsheet package with `composer install`.
2. For a clean demo database, run `mysql -u root -p < schema.sql` and `mysql -u root -p courseplan_demo < seed.sql`. This keeps the clean demo database separate from any existing `courseplan` database. This creates demo-only admin/faculty accounts and one assigned synthetic course.
3. Set DB connection variables in the shell that will run PHP. For a default local XAMPP setup:

   ```sh
   export COURSEPLAN_DB_HOST=127.0.0.1
   export COURSEPLAN_DB_PORT=3306
   export COURSEPLAN_DB_NAME=courseplan_demo
   export COURSEPLAN_DB_USER=root
   export COURSEPLAN_DB_PASSWORD=''
   ```

   Use your local MySQL account instead of these demo defaults when needed. Do not commit real credentials.
4. Start the app from the repository root:

   ```sh
   /Applications/XAMPP/xamppfiles/bin/php -S 127.0.0.1:8000
   ```

5. Open `http://127.0.0.1:8000/` and sign in as `demo.admin` or `demo.faculty`. Both use `DemoPass!23` in the demo seed. `demo.faculty` is assigned to the `2026-2027` demo course.

The clean schema creates a separate `courseplan_demo` database and includes all legacy course-file and assessment tables. For an existing database, set `COURSEPLAN_DB_NAME` to its database name (often `courseplan`), make a backup, install assessment storage once with `/Applications/XAMPP/xamppfiles/bin/php scripts/setup_assessment_schema.php`, and run `mysql -u root -p courseplan < migrations/preflight_legacy.sql` to perform the read-only checks. The migration archives unlinked `status` and `rubrics` rows in dated `legacy_orphan_*_20261212` tables before adding constraints. If the preflight shows orphans in any other relationship, stop and resolve those first. Then apply `mysql -u root -p courseplan < migrations/20261212_demo_readiness.sql` once to add the course-code key and core foreign keys. Finally, run `mysql -u root -p courseplan < seed_demo.sql` to add the demo account and course. The migration converts legacy `quiz`, `rubrics`, and review course IDs from numeric text to integer keys; verify the preflight reports no non-numeric values. Existing course codes are left NULL until confirmed; do not invent codes for official courses. If a preflight query finds orphan rows, resolve them before applying the foreign keys.

## Happy path and synthetic data

Admin adds a faculty account, assigns the course code and academic year, faculty opens the assigned course, uploads the seven component files, validates the run, then downloads Excel and PDF. `admin/adduser.php` reports `username taken`, `email taken`, or `database error`; new passwords use `password_hash`. Legacy plaintext sample passwords are upgraded to hashes on successful login.

`demo-data/` contains five assessment workbooks, a survey, and a mapping matrix for `22DMO54`, titled `DEMO ONLY - Intro to Computing`. Every ID, mark, survey response, and result is invented. Regenerate and validate them with:

```sh
/Applications/XAMPP/xamppfiles/bin/php scripts/generate_demo_bundle.php
```

Do not use this bundle for official academic reporting. The README received with the project reports that IA1 for real course `22AIM54` has three over-maximum cells and that its matching SEE, survey, and mapping files were unavailable. The owner must confirm corrections to those real marks, and the department must provide or approve the official missing inputs. No official marks were changed here.

For the assessment component format, each IA/assignment/OAA/SEE workbook needs an `OBE_ANALYSIS` worksheet: question labels in row 7, CO mappings in row 9, maxima in row 10, USNs in column A, and student marks from row 11. Survey and mapping templates can be downloaded in the workflow. Finalization rejects missing or inconsistent data; a draft is not downloadable as a final report.

## Database and backups

`schema.sql` and `seed.sql` rebuild a clean demo database. `docs/database-schema.md` lists every table, primary/unique key, and relationship. `courseplan.sql` remains the historical imported dump. Assessment schema creation is an explicit setup command, not a page-load action.

Make a backup before migrations or using real student records:

```sh
mysqldump -h "$COURSEPLAN_DB_HOST" -P "$COURSEPLAN_DB_PORT" -u "$COURSEPLAN_DB_USER" -p "$COURSEPLAN_DB_NAME" > /private/tmp/courseplan-backup.sql
```

Restore into a stopped/empty target database after checking the target name:

```sh
mysql -h "$COURSEPLAN_DB_HOST" -P "$COURSEPLAN_DB_PORT" -u "$COURSEPLAN_DB_USER" -p "$COURSEPLAN_DB_NAME" < /private/tmp/courseplan-backup.sql
```

Draft workbook files live outside the public web root by default. Set `SJEC_ASSESSMENT_STORAGE` to a private, persistent writable directory for deployment.

## Rehearsal and limits

Follow [DEMO_SCRIPT.md](DEMO_SCRIPT.md) for the three-minute presentation. The supplied screen recording should remain available as a fallback. The database rebuild and seven synthetic inputs are reproducible, but installing migrations into an existing MySQL instance requires a running local database and a verified backup. The legacy app still has older pages outside the demo path that use string-built SQL; review those before production deployment. Use HTTPS, rotate demo credentials, and agree on student-data retention before real deployment.
