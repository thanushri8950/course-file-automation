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

### Real 22AIM43 assessment uploads

Start a run from the **Assessment workspace** for the matching 22AIM43 course offering, then upload one file per card: IA1, IA2, Assignment, OAA, SEE, Course-end survey, and CO–PO/PSO mapping. The supplied raw IA1, IA2, Assignment, and OAA sheets use `OBE_ANALYSIS`: question labels on row 5, maxima on row 6, USNs in column C, and student marks from row 7. Their COs are assigned from the IA/Assignment/Other Assessment tabs in the course workbook. In the mapping card, download and upload the **22AIM43 mapping pack**; it contains the CO-to-PO/PSO matrix and the question-to-CO links, without the full assessment workbook. It also carries only the Lab IA and Lab Performance marks required by this course plan because no separate lab upload cards exist. `matrix_.xlsx` alone has the CO-to-PO/PSO matrix, but it does not say which IA/assignment/OAA questions map to each CO.

The supplied SEE file uses `CIE_QP_REPORT` with question labels on row 4, CLO/CO numbers on row 7, maxima on row 8, USNs in column A, and marks from row 9. The supplied survey uses the `Course End Survey (CES) - Indir` sheet with response counts for ratings 1–5. Blanks and dashes are unattempted; numeric zero is an attempted score.

The current calculation uses each question's share of students scoring at least 60%, converts that rate to levels 0–3 (`<50%=0`, `50–<60%=1`, `60–<70%=2`, `>=70%=3`), and weights question levels by question maxima within each CO. Direct CO attainment is 50% formative plus 50% summative. Survey attainment converts the percentage of ratings 3–5 to the same 0–3 bands. PO/PSO attainment is the weighted average of the mapped CO values. The provided SEE file has no question mapped to CO6: the app will display CO6 summative/direct as unavailable and label the Excel/PDF as a coverage-limited report rather than inventing a value. Ask the course owner whether a CO6 SEE mapping is missing or whether CO6 is intentionally excluded.

The supplied workbooks identify academic year 2025–2026. The screenshot showed the selected course offering as 2026–2027; the year check intentionally blocks that mismatch. Ask the admin/DB teammate to select or create the 22AIM43 2025–2026 offering, then start a fresh run. After all seven uploads, choose **Validate and calculate final report**, then use **Download Excel report** or **Download PDF report**. The report contains aggregate results, not individual student names or raw marks.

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
