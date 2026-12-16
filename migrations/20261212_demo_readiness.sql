-- Preserve unlinked legacy rows before the foreign keys are installed.
CREATE TABLE IF NOT EXISTS `legacy_orphan_status_20261212` LIKE `status`;
INSERT IGNORE INTO `legacy_orphan_status_20261212` SELECT st.* FROM `status` st LEFT JOIN `subjects` s ON s.sid=st.sid WHERE s.sid IS NULL;
DELETE st FROM `status` st LEFT JOIN `subjects` s ON s.sid=st.sid WHERE s.sid IS NULL;

CREATE TABLE IF NOT EXISTS `legacy_orphan_rubrics_20261212` LIKE `rubrics`;
INSERT IGNORE INTO `legacy_orphan_rubrics_20261212` SELECT r.* FROM `rubrics` r LEFT JOIN `subjects` s ON s.sid=CASE WHEN r.sid REGEXP '^[0-9]+$' THEN CAST(r.sid AS UNSIGNED) ELSE -1 END WHERE s.sid IS NULL;
DELETE r FROM `rubrics` r LEFT JOIN `subjects` s ON s.sid=CASE WHEN r.sid REGEXP '^[0-9]+$' THEN CAST(r.sid AS UNSIGNED) ELSE -1 END WHERE s.sid IS NULL;

-- Existing-install migration. Take a verified backup and inspect orphan rows first.
-- Run once after applying the assessment migration.
ALTER TABLE `subjects` ADD COLUMN `course_code` varchar(32) NULL AFTER `sid`;
ALTER TABLE `subjects` ADD UNIQUE KEY `uq_subject_course_year_section` (`course_code`,`academic_year`,`year`,`semester`,`section`);
ALTER TABLE `quiz` MODIFY `sid` int(255) NOT NULL;
ALTER TABLE `rubrics` MODIFY `sid` int(255) NOT NULL;
ALTER TABLE `subjects` ADD CONSTRAINT `fk_subjects_faculty` FOREIGN KEY (`fid`) REFERENCES `users` (`userid`) ON DELETE RESTRICT;
ALTER TABLE `content_beyond_syllabus` ADD CONSTRAINT `fk_content_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE;
ALTER TABLE `papers` ADD CONSTRAINT `fk_papers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`userid`) ON DELETE CASCADE;
ALTER TABLE `quiz` ADD CONSTRAINT `fk_quiz_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE;
ALTER TABLE `remedial` ADD CONSTRAINT `fk_remedial_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE;
ALTER TABLE `review` MODIFY `from_sid` int(255) NOT NULL, MODIFY `to_sid` int(255) NOT NULL, ADD CONSTRAINT `fk_review_from_course` FOREIGN KEY (`from_sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE, ADD CONSTRAINT `fk_review_to_course` FOREIGN KEY (`to_sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE;
ALTER TABLE `roleplay` ADD CONSTRAINT `fk_roleplay_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE;
ALTER TABLE `rubrics` ADD CONSTRAINT `fk_rubrics_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE;
ALTER TABLE `status` ADD CONSTRAINT `fk_status_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE;
ALTER TABLE `tutorial` ADD CONSTRAINT `fk_tutorial_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE;
ALTER TABLE `assessment_files` ADD CONSTRAINT `fk_assessment_files_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE, ADD CONSTRAINT `fk_assessment_files_uploader` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`userid`) ON DELETE RESTRICT;
