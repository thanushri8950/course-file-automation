# SJEC Course File Automation

PHP and MySQL application for St Joseph Engineering College course files and course assessment reporting.

## Run locally

1. Start **MySQL Database** in XAMPP. The application connects to the existing `courseplan` database through `db.php` (default host `127.0.0.1`, port `3306`, user `root`, blank password). Set `COURSEPLAN_DB_*` environment variables if your local setup differs.
2. From the repository root, install the locked PHP spreadsheet dependency:

   ```sh
   composer install
   ```

3. Start the PHP development server:

   ```sh
   /Applications/XAMPP/xamppfiles/bin/php -S 127.0.0.1:8000
   ```

4. Open `http://127.0.0.1:8000/`, sign in with an existing account, open the assigned course and choose **Open assessment workflow**.

The assessment tables are created by `assessment/migration_workflow.sql` when the workspace opens. Existing course tables are not replaced. Back up the database before using real student records.

Draft workbooks are stored outside the public web root. For a persistent deployment, set `SJEC_ASSESSMENT_STORAGE` to a private writable directory on persistent storage; the local default uses the operating system temporary directory.

## AIML component workflow

Start a new assessment run for a course offering, then upload these validated Excel components. The application accepts `.xls` and `.xlsx` files up to 20 MB each. Selecting or dropping a file uploads it immediately; a file can be replaced while the run is still a draft.

| Workspace input | Component/category | Type |
| --- | --- | --- |
| IA 1 | IA1 | Formative |
| IA 2 | IA2 | Formative |
| Assignment | AGMT | Formative |
| Other assessment | OAA | Formative |
| Summative assessment / SEE | SEE | Summative |
| Course-end survey | SURVEY | Indirect attainment |
| CO–PO / PSO mapping | MAPPING | Mapping |

Assessment workbooks need an `OBE_ANALYSIS` sheet with question labels in row 7, CO mapping in row 9, maximum marks in row 10, student USNs in column A, and student marks starting at row 11. The importer retains attempted numeric marks, including zero; blank and dash cells are treated as unattempted. A question mapped to multiple COs contributes its marks and maximum to each mapped CO.

The current confirmed direct attainment rules are: each question's threshold is 60% of its maximum; the percentage of attempted students reaching that threshold maps to levels 0 (`<50%`), 1 (`50–<60%`), 2 (`60–<70%`), or 3 (`70%+`); question attainment is weighted by question maximum to calculate CO attainment; formative and summative CO attainment are combined 50/50. Mapping weights must be whole values 1–3.

Files must identify the same course code, and an assessment course title must match the selected course. The finalization step refuses incomplete or inconsistent runs, including marks above a question's maximum, duplicate student/item marks, empty attempted-question columns, missing CO attainment, absent survey data, and unmapped COs. Draft previews are not downloadable as final reports. Complete runs produce Excel and PDF reports with aggregate CO and PO/PSO results, item-level checks, and mapping details; individual student marks and names are not included in those reports.

## Current uploaded AIML data and outstanding inputs

The provided `IA1.xls`, `IA2.xls`, `AGMT.xls`, and `OAA.xls` contain course code `22AIM54` (Theory of Computation). IA2, AGMT, and OAA parse successfully. IA1 is intentionally rejected because its marks exceed the listed maxima: row 19 question `3-2a` has 6/4; row 46 question `1-5` has 8/2; row 46 question `2-1a` has 8/4. Correct those source cells with the course owner before uploading IA1; the importer does not clamp or silently discard those marks.

A matching 22AIM54 summative/SEE workbook, AIML course-end survey, and AIML CO–PO/PSO mapping workbook were not among the validated inputs. The separate 22CSE54 CSE workbooks are not substituted for AIML. Until the three matching AIML inputs and corrected IA1 are supplied, the application keeps the run in draft and does not claim final direct/indirect/PO/PSO results.

The indirect attainment rule must be checked against the AIML survey format and the HOD's approved computation before official use. This implementation currently counts survey ratings of 3 or above and applies the same four attainment bands; the survey file adapter accepts either student-level `Survey` rows (`USN`, `CO`, `Rating`) or a `Sheet1` CO-by-rating count table.

## Implementation notes

- `assessment/lib/ComponentWorkbook.php` parses the component workbooks and validates course, CO, mark, survey, and mapping data.
- `assessment/lib/Calculator.php` contains the attainment calculations.
- `assessment/lib/ComponentWorkflow.php` defines required upload slots and keeps staged workbooks outside the public web root.
- `assessment/migration_workflow.sql` creates the structured assessment tables while retaining each import run.
- `assessment/workflow.php` provides the faculty/admin upload, draft, validation, calculation, and preview flow.
- `assessment/report.php` creates final Excel and PDF outputs and blocks draft downloads.

The project is a prototype, not a production deployment. Before real college deployment, configure secrets outside source control, use HTTPS, review every legacy access route, establish role-based access and audit policies, and agree on student-data retention and backups. Preserve the upstream project's license and attribution when distributing this adaptation.
