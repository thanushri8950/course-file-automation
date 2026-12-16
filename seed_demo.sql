-- Idempotent demo seed for an existing database after migrations have been applied.
-- Every identity and student record created here is synthetic.
INSERT IGNORE INTO `users` (`username`,`name`,`email`,`password`,`usertype`,`otp`,`reset_time`) VALUES
('demo.admin','Demo Administrator','demo.admin@sjec.local','$2y$10$1D08qCYys/9nJJsAnPuFyuQdgxRhoFx5coymXpENgftO0vAHrPCam','admin',0,0),
('demo.faculty','Demo Faculty','demo.faculty@sjec.local','$2y$10$1D08qCYys/9nJJsAnPuFyuQdgxRhoFx5coymXpENgftO0vAHrPCam','faculty',0,0);
INSERT INTO `subjects` (`course_code`,`fid`,`faculty_name`,`faculty_username`,`faculty_email`,`faculty_phone`,`department`,`branch`,`academic_year`,`subject_name`,`year`,`semester`,`section`,`progress`)
SELECT '22DMO54',u.userid,u.name,u.username,u.email,'','ICBS','AIML','2026-2027','DEMO ONLY - Intro to Computing',3,5,'AIML',0
FROM `users` u WHERE u.username='demo.faculty'
ON DUPLICATE KEY UPDATE `fid`=VALUES(`fid`),`faculty_name`=VALUES(`faculty_name`),`faculty_username`=VALUES(`faculty_username`),`faculty_email`=VALUES(`faculty_email`);
INSERT IGNORE INTO `status` (`sid`,`individual_time_table`,`class_time_table`,`course_plan`,`lesson_plan`,`assignment`,`mid`,`remedial`,`tutorial`,`quiz`,`co_po`,`notes`)
SELECT `sid`,'','','','','','','','','','','' FROM `subjects` WHERE `course_code`='22DMO54' AND `academic_year`='2026-2027';
