-- Demo-only identities and synthetic course offering. No real student records.
USE `courseplan_demo`;
INSERT INTO `users` (`userid`,`username`,`name`,`email`,`password`,`usertype`,`otp`,`reset_time`) VALUES
(1,'demo.admin','Demo Administrator','demo.admin@sjec.local','$2y$10$1D08qCYys/9nJJsAnPuFyuQdgxRhoFx5coymXpENgftO0vAHrPCam','admin',0,0),
(2,'demo.faculty','Demo Faculty','demo.faculty@sjec.local','$2y$10$1D08qCYys/9nJJsAnPuFyuQdgxRhoFx5coymXpENgftO0vAHrPCam','faculty',0,0);
INSERT INTO `subjects` (`sid`,`course_code`,`fid`,`faculty_name`,`faculty_username`,`faculty_email`,`faculty_phone`,`department`,`branch`,`academic_year`,`subject_name`,`year`,`semester`,`section`,`progress`) VALUES
(1,'22DMO54',2,'Demo Faculty','demo.faculty','demo.faculty@sjec.local','', 'ICBS','AIML','2026-2027','DEMO ONLY - Intro to Computing',3,5,'AIML',0);
INSERT INTO `status` (`sid`,`individual_time_table`,`class_time_table`,`course_plan`,`lesson_plan`,`assignment`,`mid`,`remedial`,`tutorial`,`quiz`,`co_po`,`notes`) VALUES
(1,'','','','','','','','','','','');
