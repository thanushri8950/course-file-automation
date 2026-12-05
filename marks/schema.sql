-- Marks storage for the existing `courseplan` database (keyed to subjects.sid).
-- marks/index.php also creates these automatically if missing.
CREATE TABLE IF NOT EXISTS marks_student (
  id INT NOT NULL AUTO_INCREMENT,
  sid INT(255) NOT NULL,
  usn VARCHAR(30) NOT NULL,
  name VARCHAR(255) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY course_usn (sid, usn),
  CONSTRAINT fk_marks_student_course FOREIGN KEY (sid) REFERENCES subjects (sid) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS marks_assessment (
  id INT NOT NULL AUTO_INCREMENT,
  sid INT(255) NOT NULL,
  name VARCHAR(100) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY course_name (sid, name),
  CONSTRAINT fk_marks_assessment_course FOREIGN KEY (sid) REFERENCES subjects (sid) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS marks_question (
  id INT NOT NULL AUTO_INCREMENT,
  assessment_id INT NOT NULL,
  q_no VARCHAR(10) NOT NULL,
  max_marks DECIMAL(6,2) NOT NULL,
  co_no TINYINT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY assessment_q (assessment_id, q_no),
  CONSTRAINT fk_marks_question_assessment FOREIGN KEY (assessment_id) REFERENCES marks_assessment (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS marks_entry (
  student_id INT NOT NULL,
  question_id INT NOT NULL,
  marks DECIMAL(6,2) NOT NULL,
  PRIMARY KEY (student_id, question_id),
  CONSTRAINT fk_marks_entry_student FOREIGN KEY (student_id) REFERENCES marks_student (id) ON DELETE CASCADE,
  CONSTRAINT fk_marks_entry_question FOREIGN KEY (question_id) REFERENCES marks_question (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
