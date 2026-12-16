-- Clean rebuild schema for the SJEC Course File Automation demo.
CREATE DATABASE IF NOT EXISTS `courseplan_demo` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `courseplan_demo`;
SET FOREIGN_KEY_CHECKS=0;
CREATE TABLE `users` (
  `userid` int(255) NOT NULL AUTO_INCREMENT,
  `username` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(40) NOT NULL,
  `password` varchar(255) CHARACTER SET latin1 COLLATE latin1_general_cs NOT NULL,
  `usertype` varchar(255) NOT NULL,
  `otp` int(11) NOT NULL,
  `reset_time` int(255) NOT NULL,
  PRIMARY KEY (`userid`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

CREATE TABLE `subjects` (
  `sid` int(255) NOT NULL AUTO_INCREMENT,
  `course_code` varchar(32) NOT NULL,
  `fid` int(255) NOT NULL,
  `faculty_name` varchar(255) NOT NULL DEFAULT '',
  `faculty_username` varchar(255) NOT NULL DEFAULT '',
  `faculty_email` varchar(255) NOT NULL DEFAULT '',
  `faculty_phone` varchar(50) NOT NULL DEFAULT '',
  `department` varchar(100) NOT NULL DEFAULT '',
  `branch` varchar(100) NOT NULL DEFAULT '',
  `academic_year` varchar(12) NOT NULL,
  `subject_name` varchar(50) NOT NULL,
  `year` int(10) NOT NULL,
  `semester` int(10) NOT NULL,
  `section` varchar(20) NOT NULL DEFAULT '',
  `progress` int(10) NOT NULL,
  PRIMARY KEY (`sid`),
  UNIQUE KEY `uq_subject_course_year_section` (`course_code`, `academic_year`, `year`, `semester`, `section`),
  KEY `idx_subjects_faculty_year` (`fid`, `academic_year`),
  CONSTRAINT `fk_subjects_faculty` FOREIGN KEY (`fid`) REFERENCES `users` (`userid`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

CREATE TABLE `content_beyond_syllabus` (
  `sid` int(12) NOT NULL,
  `data` text NOT NULL,
  PRIMARY KEY (`sid`),
  CONSTRAINT `fk_content_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `papers` (
  `id` int(255) NOT NULL AUTO_INCREMENT,
  `modified` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `user_id` int(255) NOT NULL,
  `type` varchar(255) NOT NULL,
  `paper` text NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_papers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`userid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

CREATE TABLE `quiz` (
  `id` int(255) NOT NULL AUTO_INCREMENT,
  `sid` int(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `link` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_quiz_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `remedial` (
  `id` int(255) NOT NULL AUTO_INCREMENT,
  `sid` int(255) NOT NULL,
  `date` date NOT NULL,
  `remedial` text NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_remedial_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

CREATE TABLE `review` (
  `id` int(255) NOT NULL AUTO_INCREMENT,
  `from_sid` int(255) NOT NULL,
  `to_sid` int(255) NOT NULL,
  `type` varchar(255) NOT NULL,
  `review` text NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_review_from_course` FOREIGN KEY (`from_sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE,
  CONSTRAINT `fk_review_to_course` FOREIGN KEY (`to_sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `roleplay` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `modified` date NOT NULL,
  `sid` int(12) NOT NULL,
  `name` varchar(255) NOT NULL,
  `data` text NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_roleplay_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `rubrics` (
  `sid` int(255) NOT NULL,
  `assignment` varchar(30) NOT NULL,
  `rubrics` text NOT NULL,
  PRIMARY KEY (`sid`,`assignment`),
  CONSTRAINT `fk_rubrics_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

CREATE TABLE `status` (
  `sid` int(255) NOT NULL,
  `individual_time_table` varchar(255) NOT NULL,
  `class_time_table` varchar(255) NOT NULL,
  `course_plan` varchar(255) NOT NULL,
  `lesson_plan` varchar(255) NOT NULL,
  `assignment` varchar(255) NOT NULL,
  `mid` varchar(255) NOT NULL,
  `remedial` varchar(255) NOT NULL,
  `tutorial` varchar(255) NOT NULL,
  `quiz` varchar(255) NOT NULL,
  `co_po` varchar(255) NOT NULL,
  `notes` varchar(255) NOT NULL,
  PRIMARY KEY (`sid`),
  CONSTRAINT `fk_status_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `tutorial` (
  `sid` int(12) NOT NULL,
  `data` text NOT NULL,
  PRIMARY KEY (`sid`),
  CONSTRAINT `fk_tutorial_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `assessment_files` (
  `id` int NOT NULL AUTO_INCREMENT,
  `sid` int(255) NOT NULL,
  `category` varchar(50) NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `stored_name` varchar(80) NOT NULL,
  `uploaded_by` int(255) NOT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_assessment_files_course_category` (`sid`, `category`),
  CONSTRAINT `fk_assessment_files_course` FOREIGN KEY (`sid`) REFERENCES `subjects` (`sid`) ON DELETE CASCADE,
  CONSTRAINT `fk_assessment_files_uploader` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`userid`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assessment_runs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sid INT NOT NULL,
    source_name VARCHAR(255) NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY run_course_date (sid, created_at),
    CONSTRAINT fk_assessment_run_course FOREIGN KEY (sid) REFERENCES subjects (sid) ON DELETE CASCADE,
    CONSTRAINT fk_assessment_run_creator FOREIGN KEY (created_by) REFERENCES users (userid) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assessment_students (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_usn VARCHAR(80) NOT NULL,
    student_name VARCHAR(255) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY student_usn (student_usn)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assessment_run_students (
    run_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (run_id, student_id),
    UNIQUE KEY run_student_pair (run_id, student_id),
    CONSTRAINT fk_run_students_run FOREIGN KEY (run_id) REFERENCES assessment_runs (id) ON DELETE CASCADE,
    CONSTRAINT fk_run_students_student FOREIGN KEY (student_id) REFERENCES assessment_students (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assessment_outcomes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    run_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(40) NOT NULL,
    kind ENUM('CO', 'PO', 'PSO') NOT NULL,
    description VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    UNIQUE KEY run_outcome_code (run_id, code),
    UNIQUE KEY run_outcome_pair (run_id, id),
    CONSTRAINT fk_assessment_outcomes_run FOREIGN KEY (run_id) REFERENCES assessment_runs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assessment_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    run_id BIGINT UNSIGNED NOT NULL,
    item_code VARCHAR(80) NOT NULL,
    assessment_type ENUM('FORMATIVE', 'SUMMATIVE') NOT NULL,
    category VARCHAR(80) NOT NULL,
    co_id BIGINT UNSIGNED NOT NULL,
    max_marks DECIMAL(8,2) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY run_item_code (run_id, item_code),
    UNIQUE KEY run_item_pair (run_id, id),
    KEY item_co (run_id, co_id),
    CONSTRAINT fk_assessment_items_run FOREIGN KEY (run_id) REFERENCES assessment_runs (id) ON DELETE CASCADE,
    CONSTRAINT fk_assessment_items_co FOREIGN KEY (run_id, co_id) REFERENCES assessment_outcomes (run_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assessment_marks (
    run_id BIGINT UNSIGNED NOT NULL,
    item_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    marks DECIMAL(8,2) NOT NULL,
    PRIMARY KEY (item_id, student_id),
    KEY marks_run_student (run_id, student_id),
    CONSTRAINT fk_assessment_marks_item FOREIGN KEY (run_id, item_id) REFERENCES assessment_items (run_id, id) ON DELETE CASCADE,
    CONSTRAINT fk_assessment_marks_student FOREIGN KEY (run_id, student_id) REFERENCES assessment_run_students (run_id, student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assessment_mappings (
    run_id BIGINT UNSIGNED NOT NULL,
    co_id BIGINT UNSIGNED NOT NULL,
    target_outcome_id BIGINT UNSIGNED NOT NULL,
    weight DECIMAL(4,2) NOT NULL,
    PRIMARY KEY (co_id, target_outcome_id),
    KEY mapping_target (run_id, target_outcome_id),
    CONSTRAINT fk_assessment_mapping_co FOREIGN KEY (run_id, co_id) REFERENCES assessment_outcomes (run_id, id) ON DELETE CASCADE,
    CONSTRAINT fk_assessment_mapping_target FOREIGN KEY (run_id, target_outcome_id) REFERENCES assessment_outcomes (run_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assessment_survey_ratings (
    run_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    co_id BIGINT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (run_id, student_id, co_id),
    CONSTRAINT fk_assessment_survey_student FOREIGN KEY (run_id, student_id) REFERENCES assessment_run_students (run_id, student_id) ON DELETE CASCADE,
    CONSTRAINT fk_assessment_survey_co FOREIGN KEY (run_id, co_id) REFERENCES assessment_outcomes (run_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assessment_survey_aggregates (
    run_id BIGINT UNSIGNED NOT NULL,
    co_id BIGINT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    response_count INT UNSIGNED NOT NULL,
    PRIMARY KEY (run_id, co_id, rating),
    CONSTRAINT fk_assessment_survey_aggregate_run FOREIGN KEY (run_id) REFERENCES assessment_runs (id) ON DELETE CASCADE,
    CONSTRAINT fk_assessment_survey_aggregate_co FOREIGN KEY (run_id, co_id) REFERENCES assessment_outcomes (run_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assessment_results (
    run_id BIGINT UNSIGNED NOT NULL,
    outcome_id BIGINT UNSIGNED NOT NULL,
    measure VARCHAR(32) NOT NULL,
    attainment DECIMAL(8,4) NOT NULL,
    coverage INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (run_id, outcome_id, measure),
    CONSTRAINT fk_assessment_result_outcome FOREIGN KEY (run_id, outcome_id) REFERENCES assessment_outcomes (run_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Draft component uploads are private staging files. Their parsed values are
-- written to the normal assessment tables only after all required inputs pass
-- validation and the run is calculated.
CREATE TABLE IF NOT EXISTS assessment_run_files (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    run_id BIGINT UNSIGNED NOT NULL,
    component_code VARCHAR(32) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(80) NOT NULL,
    sha256 CHAR(64) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL,
    uploaded_by INT NOT NULL,
    uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY run_component (run_id, component_code),
    CONSTRAINT fk_run_files_run FOREIGN KEY (run_id) REFERENCES assessment_runs (id) ON DELETE CASCADE,
    CONSTRAINT fk_run_files_uploader FOREIGN KEY (uploaded_by) REFERENCES users (userid) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assessment_run_state (
    run_id BIGINT UNSIGNED NOT NULL,
    status ENUM('draft', 'complete') NOT NULL DEFAULT 'draft',
    course_code VARCHAR(32) NOT NULL DEFAULT '',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (run_id),
    CONSTRAINT fk_run_state_run FOREIGN KEY (run_id) REFERENCES assessment_runs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS=1;
