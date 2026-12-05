# SJEC Course File Automation

A PHP and MySQL application for faculty course files and course assessment reporting at St Joseph Engineering College, Mangaluru.

## Main assessment workflow

The assessment workspace follows the five stages used in the project brief:

1. **Input Excel** — download the blank SJEC workbook template, use the synthetic demo workbook to learn the flow, or upload the recognized SJEC DBMS multi-tab workbook.
2. **Database** — each accepted upload creates a new assessment run. Student membership, outcomes, assessment items, marks, mappings, survey ratings/counts, and results are stored in MySQL. The original uploaded workbook is not retained.
3. **Calculation** — input values are validated before a database transaction. The calculation engine applies the stated thresholds and produces attainment values.
4. **CO / PO / PSO mapping** — results show direct and indirect CO attainment and weighted PO/PSO attainment. Mapping weights must be 1–3.
5. **Final report** — download the run as an Excel workbook or PDF. Reports contain aggregate outcome results and item checks, not student names or individual marks.

From a faculty account, open an assigned course and choose **Open assessment workflow**. Admins can open **Course Assessment Sheet**, select a course, and follow the same workflow. Course document uploads remain available under **Course documents**.

## Supported input workbook

This version does not infer the meaning of arbitrary Excel layouts. It accepts the SJEC template (`Students`, `Items`, `Marks`, `Mappings`, and `Survey`) and has an explicit adapter for the DBMS workbook family. The upload accepts one `.xlsx` file (up to 20 MB); selecting it submits it automatically. The importer checks required fields, duplicate entries, valid student/item references, marks within the maximum, survey ratings from 1–5, mapping weights, and (for the DBMS workbook) the calculated totals against its summary.

The original DBMS workbook is recognized, but validation found misformatted CO mapping cells and several marks beyond their question maximum. The importer reports worksheet cells and refuses to save the workbook until those source values are corrected. It also requires the selected course and academic year to match the workbook (which says 2024–25); it must not be loaded into a 2026–27 course instance. A workbook with a different layout needs a one-time import mapping/adapter; accepting any workbook without that mapping would risk storing incorrect student marks or producing misleading results.

## Calculation rules and review items

- A student meets an item threshold at 60% of its maximum marks.
- The percentage of students meeting the threshold maps to levels 0 for `<50%`, 1 for `50–<60%`, 2 for `60–<70%`, and 3 for `70%+`.
- Summative item attainment is weighted by each item's maximum marks, matching the source workbook formula.
- Formative CO attainment also uses maximum-marks weighting in this prototype; the source did not show a definitive formative aggregation formula.
- Direct CO attainment currently follows the visible source formula: 50% formative + 50% summative. The workbook note separately says 20% + 80%; this contradiction must be resolved with the HOD before official results are used.
- Indirect CO attainment uses the percentage of survey ratings at least 3, converted through the same attainment bands.
- PO/PSO direct and indirect results are weighted averages of mapped COs.

These calculation rules are visible on the workflow results page. Treat the current calculation engine as a reviewable project implementation, not as institution-approved policy until the HOD signs off on the conflicting weights and formative rule.

## Local run

1. Start **MySQL Database** in XAMPP and confirm it shows **Running**.
2. Start the PHP server from the project root, or serve the repository through Apache. With XAMPP's PHP binary, run:

   ```sh
   /Applications/XAMPP/xamppfiles/bin/php -S 127.0.0.1:8000
   ```

3. Open `http://127.0.0.1:8000/` and sign in with an existing local account.
4. Open an assigned course, then select **Open assessment workflow**.

Database connection settings are in `db.php`. The application uses the existing `courseplan` database; the assessment tables are created from `assessment/migration_workflow.sql` when the workflow is opened. Back up the database before importing real records.

## Database today and recommended target

The current assessment feature has ten tables: `assessment_runs`, `assessment_students`, `assessment_run_students`, `assessment_outcomes`, `assessment_items`, `assessment_marks`, `assessment_mappings`, `assessment_survey_ratings`, `assessment_survey_aggregates`, and `assessment_results`. The legacy app supplies faculty accounts and course assignments from `users` and `subjects`.

For a cleaner long-term design, use these 11 core entities:

1. **User** — faculty, HOD, and administrator accounts with roles.
2. **Department** — department ownership and labels.
3. **AcademicYear** — year, such as 2026–2027.
4. **CourseOffering** — course code/name plus academic year, semester, section, department, and assigned faculty. This represents the course instance taught in a term.
5. **Student** — a student identity and USN.
6. **Enrollment** — students registered in a course offering.
7. **AssessmentItem** — IA, assignment, lab, exam item, or course-end survey prompt, with type, maximum/range, and linked CO where applicable.
8. **StudentAssessment** — one student's score or survey response for an assessment item.
9. **Outcome** — CO, PO, or PSO code and description.
10. **OutcomeMapping** — weighted CO-to-PO/PSO links for a course offering.
11. **AttainmentResult** — computed item/CO/PO/PSO result, calculation version, and review status.

The old `subjects` table already combines course catalogue data with its academic offering; split that only as part of a planned migration. Keep `AssessmentRun` as an audit/import batch (a useful operational table), not as a duplicate of course offerings. The current model also has separate student enrollment and survey tables; these can be represented by `Enrollment` and `StudentAssessment` in the target design. Do not remove old tables until migration and report checks are complete.

## Recommended implementation sequence

1. Confirm the direct CO weighting conflict and formative aggregation rule with the HOD.
2. Correct the specific mapping/mark validation errors reported by the legacy workbook adapter, then confirm a matching Database Management System course offering for academic year 2024–25 exists before importing it.
3. Agree on the 11 core entities, identifiers, unique rules, and delete/update behavior; document an ER diagram and migration from `users`/`subjects`.
4. Create migration scripts and backups; import a synthetic workbook first, then a small anonymized sample.
5. Add an import preview with row counts and validation errors before final save; keep each import transactional and preserve prior runs.
6. Cross-check computed outputs against approved Excel examples, then add HOD review/approval and audit history.
7. Deploy only after access controls, HTTPS, secure secrets, backups, upload limits, and privacy retention are configured.

## Important security and deployment note

This repository began as an existing course-file system and contains legacy modules. Do not expose a local/demo deployment publicly. Before real deployment, review every legacy route and upload handler, enforce role-based access for each course and report, move database credentials outside source control, use HTTPS, and establish student-data access/retention rules. Use synthetic data for demonstrations until those controls and the HOD-approved formulas are in place.

## Technology and project status

PHP, MySQL, HTML, CSS, and JavaScript. This is an in-development college project. Preserve the source project's license and attribution obligations when distributing the adapted repository.
