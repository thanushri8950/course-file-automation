# Database tables and keys

`schema.sql` is the clean rebuild schema; it creates the separate `courseplan_demo` database. `courseplan.sql` is retained as the original historical dump. `migrations/20261212_demo_readiness.sql` is for an existing installation after a backup and a successful preflight.

| Table | Primary key | Unique keys | Foreign keys |
|---|---|---|---|
| `users` | `userid` | `username`, `email` | — |
| `subjects` | `sid` | course code + academic year + year + semester + section | `fid` → users |
| `status` | `sid` | — | `sid` → subjects |
| `content_beyond_syllabus` | `sid` | — | `sid` → subjects |
| `papers` | `id` | — | `user_id` → users |
| `quiz` | `id` | — | `sid` → subjects |
| `remedial` | `id` | — | `sid` → subjects |
| `review` | `id` | — | `from_sid`, `to_sid` → subjects |
| `roleplay` | `id` | — | `sid` → subjects |
| `rubrics` | (`sid`, `assignment`) | — | `sid` → subjects |
| `tutorial` | `sid` | — | `sid` → subjects |
| `assessment_files` | `id` | — | `sid` → subjects; `uploaded_by` → users |
| `assessment_runs` | `id` | — | `sid` → subjects; `created_by` → users |
| `assessment_students` | `id` | `student_usn` | — |
| `assessment_run_students` | (`run_id`, `student_id`) | same pair (redundant guard retained) | `run_id` → assessment_runs; `student_id` → assessment_students |
| `assessment_outcomes` | `id` | (`run_id`, `code`); (`run_id`, `id`) | `run_id` → assessment_runs |
| `assessment_items` | `id` | (`run_id`, `item_code`); (`run_id`, `id`) | `run_id` → assessment_runs; (`run_id`, `co_id`) → assessment_outcomes |
| `assessment_marks` | (`item_id`, `student_id`) | — | (`run_id`, `item_id`) → assessment_items; (`run_id`, `student_id`) → assessment_run_students |
| `assessment_mappings` | (`co_id`, `target_outcome_id`) | — | both outcome references include `run_id` |
| `assessment_survey_ratings` | (`run_id`, `student_id`, `co_id`) | — | run student pair; run outcome pair |
| `assessment_survey_aggregates` | (`run_id`, `co_id`, `rating`) | — | `run_id` → assessment_runs; run outcome pair |
| `assessment_results` | (`run_id`, `outcome_id`, `measure`) | — | run outcome pair |
| `assessment_run_files` | `id` | (`run_id`, `component_code`) | `run_id` → assessment_runs; `uploaded_by` → users |
| `assessment_run_state` | `run_id` | — | `run_id` → assessment_runs |

The assessment tables retain raw uploads separately from final calculation rows. The legacy `quiz.sid`, `rubrics.sid`, and `review` course ID fields were text in the old dump. The clean schema uses integers; the existing-install migration converts those values after preflight confirms they are numeric. All foreign keys and unique indexes are declared in the schema/migration SQL; the application also uses prepared statements for the demo login, user creation, course assignment, and assessment workflow.


The existing-install migration also creates `legacy_orphan_status_20261212` (primary key `sid`) and `legacy_orphan_rubrics_20261212` (composite primary key `sid, assignment`). It copies unlinked legacy rows there before removing them from the active tables, so the new foreign keys can be enforced without losing those records. These archive tables are only needed for the existing database, not the clean demo schema.
