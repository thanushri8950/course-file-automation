-- Read-only checks to run before migrations/20261212_demo_readiness.sql.
SELECT 'subjects without faculty' AS issue, COUNT(*) AS row_count FROM subjects s LEFT JOIN users u ON u.userid=s.fid WHERE u.userid IS NULL;
SELECT 'content without course' AS issue, COUNT(*) AS row_count FROM content_beyond_syllabus x LEFT JOIN subjects s ON s.sid=x.sid WHERE s.sid IS NULL;
SELECT 'papers without user' AS issue, COUNT(*) AS row_count FROM papers x LEFT JOIN users u ON u.userid=x.user_id WHERE u.userid IS NULL;
SELECT 'quiz without course' AS issue, COUNT(*) AS row_count FROM quiz x LEFT JOIN subjects s ON s.sid=x.sid WHERE s.sid IS NULL;
SELECT 'remedial without course' AS issue, COUNT(*) AS row_count FROM remedial x LEFT JOIN subjects s ON s.sid=x.sid WHERE s.sid IS NULL;
SELECT 'review without source course' AS issue, COUNT(*) AS row_count FROM review x LEFT JOIN subjects s ON s.sid=x.from_sid WHERE s.sid IS NULL;
SELECT 'review without target course' AS issue, COUNT(*) AS row_count FROM review x LEFT JOIN subjects s ON s.sid=x.to_sid WHERE s.sid IS NULL;
SELECT 'roleplay without course' AS issue, COUNT(*) AS row_count FROM roleplay x LEFT JOIN subjects s ON s.sid=x.sid WHERE s.sid IS NULL;
SELECT 'rubrics without course' AS issue, COUNT(*) AS row_count FROM rubrics x LEFT JOIN subjects s ON s.sid=x.sid WHERE s.sid IS NULL;
SELECT 'status without course' AS issue, COUNT(*) AS row_count FROM status x LEFT JOIN subjects s ON s.sid=x.sid WHERE s.sid IS NULL;
SELECT 'tutorial without course' AS issue, COUNT(*) AS row_count FROM tutorial x LEFT JOIN subjects s ON s.sid=x.sid WHERE s.sid IS NULL;
-- Review repeated offerings in the same section before assigning course codes:
SELECT academic_year, year, semester, section, COUNT(*) AS row_count FROM subjects GROUP BY academic_year, year, semester, section HAVING COUNT(*) > 1;

SELECT 'review has non-numeric course IDs' AS issue, COUNT(*) AS row_count FROM review WHERE from_sid NOT REGEXP '^[0-9]+$' OR to_sid NOT REGEXP '^[0-9]+$';
SELECT 'assessment upload without course or uploader' AS issue, COUNT(*) AS row_count FROM assessment_files f LEFT JOIN subjects s ON s.sid=f.sid LEFT JOIN users u ON u.userid=f.uploaded_by WHERE s.sid IS NULL OR u.userid IS NULL;
SELECT 'quiz has non-numeric course IDs' AS issue, COUNT(*) AS row_count FROM quiz WHERE sid NOT REGEXP '^[0-9]+$';
SELECT 'rubrics has non-numeric course IDs' AS issue, COUNT(*) AS row_count FROM rubrics WHERE sid NOT REGEXP '^[0-9]+$';
