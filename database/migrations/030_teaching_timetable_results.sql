-- =====================================================================
-- UniAssist UMS  -  MIGRATION 030: lecturers, venues, timetable, attendance, assessments, results, grading (Phase 3)
-- Only CREATES tables (IF NOT EXISTS) and seeds with INSERT IGNORE. Never drops, empties or alters existing tables. Safe to run twice. Run AFTER 020.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS venues (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code      VARCHAR(16)  NOT NULL,
  name      VARCHAR(120) NOT NULL,
  capacity  INT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_venue_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_lecturers (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  offering_id INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  is_lead     TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_offering_lecturer (offering_id, user_id),
  KEY idx_cl_user (user_id),
  CONSTRAINT fk_cl_offering FOREIGN KEY (offering_id) REFERENCES course_offerings (id) ON DELETE CASCADE,
  CONSTRAINT fk_cl_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS timetable_slots (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  offering_id      INT UNSIGNED NOT NULL,
  venue_id         INT UNSIGNED NOT NULL,
  lecturer_user_id INT UNSIGNED NULL,
  day_of_week      TINYINT UNSIGNED NOT NULL COMMENT '1=Monday ... 7=Sunday',
  start_time       TIME NOT NULL,
  end_time         TIME NOT NULL,
  slot_type        ENUM('lecture','tutorial','practical') NOT NULL DEFAULT 'lecture',
  PRIMARY KEY (id),
  KEY idx_slot_day (day_of_week, start_time),
  KEY idx_slot_offering (offering_id),
  CONSTRAINT fk_slot_offering FOREIGN KEY (offering_id) REFERENCES course_offerings (id) ON DELETE CASCADE,
  CONSTRAINT fk_slot_venue FOREIGN KEY (venue_id) REFERENCES venues (id) ON DELETE RESTRICT,
  CONSTRAINT fk_slot_lecturer FOREIGN KEY (lecturer_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS class_sessions (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  offering_id  INT UNSIGNED NOT NULL,
  session_date DATE NOT NULL,
  topic        VARCHAR(190) NOT NULL DEFAULT '',
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_session_offering (offering_id, session_date),
  CONSTRAINT fk_cs_offering FOREIGN KEY (offering_id) REFERENCES course_offerings (id) ON DELETE CASCADE,
  CONSTRAINT fk_cs_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_records (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  session_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  status     ENUM('present','absent','late','excused') NOT NULL DEFAULT 'present',
  marked_by  INT UNSIGNED NULL,
  marked_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_attendance (session_id, student_id),
  KEY idx_att_student (student_id),
  CONSTRAINT fk_att_session FOREIGN KEY (session_id) REFERENCES class_sessions (id) ON DELETE CASCADE,
  CONSTRAINT fk_att_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
  CONSTRAINT fk_att_user FOREIGN KEY (marked_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assessment_components (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  offering_id INT UNSIGNED NOT NULL,
  name        VARCHAR(80)  NOT NULL,
  weight      DECIMAL(5,2) NOT NULL COMMENT 'percent of the final mark',
  max_mark    DECIMAL(6,2) NOT NULL DEFAULT 100,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_component_name (offering_id, name),
  CONSTRAINT fk_ac_offering FOREIGN KEY (offering_id) REFERENCES course_offerings (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assessment_marks (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  component_id INT UNSIGNED NOT NULL,
  student_id   INT UNSIGNED NOT NULL,
  mark         DECIMAL(6,2) NOT NULL,
  entered_by   INT UNSIGNED NULL,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mark (component_id, student_id),
  CONSTRAINT fk_am_component FOREIGN KEY (component_id) REFERENCES assessment_components (id) ON DELETE CASCADE,
  CONSTRAINT fk_am_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
  CONSTRAINT fk_am_user FOREIGN KEY (entered_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS grade_scale (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  min_mark   DECIMAL(5,2) NOT NULL,
  grade      VARCHAR(4)   NOT NULL,
  points     DECIMAL(3,1) NOT NULL DEFAULT 0,
  is_pass    TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_grade_min (min_mark),
  UNIQUE KEY uq_grade_name (grade)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- one result per registration. status: draft -> submitted (lecturer) -> approved (head of department) -> published (registrar)
CREATE TABLE IF NOT EXISTS course_results (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  registration_id INT UNSIGNED NOT NULL,
  final_mark      DECIMAL(5,1) NOT NULL,
  grade           VARCHAR(4)   NOT NULL,
  grade_points    DECIMAL(3,1) NOT NULL DEFAULT 0,
  is_pass         TINYINT(1)   NOT NULL DEFAULT 0,
  status          ENUM('submitted','approved','published') NOT NULL DEFAULT 'submitted',
  submitted_by    INT UNSIGNED NULL,
  submitted_at    DATETIME NULL,
  approved_by     INT UNSIGNED NULL,
  approved_at     DATETIME NULL,
  published_by    INT UNSIGNED NULL,
  published_at    DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_result_registration (registration_id),
  KEY idx_result_status (status),
  CONSTRAINT fk_cr_registration FOREIGN KEY (registration_id) REFERENCES course_registrations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- every workflow step and every amendment of a result
CREATE TABLE IF NOT EXISTS result_history (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  offering_id INT UNSIGNED NOT NULL,
  registration_id INT UNSIGNED NULL,
  action      VARCHAR(30)  NOT NULL,
  old_mark    DECIMAL(5,1) NULL,
  new_mark    DECIMAL(5,1) NULL,
  old_grade   VARCHAR(4)   NULL,
  new_grade   VARCHAR(4)   NULL,
  note        VARCHAR(500) NOT NULL DEFAULT '',
  changed_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_rh_offering (offering_id),
  KEY idx_rh_registration (registration_id),
  CONSTRAINT fk_rh_offering FOREIGN KEY (offering_id) REFERENCES course_offerings (id) ON DELETE CASCADE,
  CONSTRAINT fk_rh_user FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- permissions
INSERT IGNORE INTO permissions (perm_key, module, description) VALUES
 ('venues.manage',     'timetable',   'Create and edit venues (rooms)'),
 ('teaching.assign',   'timetable',   'Assign lecturers to course offerings'),
 ('timetable.manage',  'timetable',   'Create and edit timetable slots (with clash checks)'),
 ('timetable.view',    'timetable',   'View the timetable of all courses'),
 ('teaching.own',      'teaching',    'Lecturer: own course list, attendance and marks for assigned courses only'),
 ('attendance.view',   'teaching',    'View attendance of any course'),
 ('results.approve',   'results',     'Approve or return submitted results of courses in one''s own department/faculty'),
 ('results.publish',   'results',     'Publish approved results to students and amend published results'),
 ('results.view',      'results',     'View results of any course and any student'),
 ('grades.manage',     'results',     'Edit the grading scale'),
 ('transcripts.view',  'results',     'View and print any student''s transcript'),
 ('results.self',      'results',     'Students: own timetable, attendance, results and transcript');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'super_admin';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'registrar'
  AND p.perm_key IN ('venues.manage','teaching.assign','timetable.manage','timetable.view','attendance.view','results.publish','results.view','grades.manage','transcripts.view');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'hod'
  AND p.perm_key IN ('teaching.assign','timetable.view','attendance.view','results.approve');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'lecturer' AND p.perm_key IN ('teaching.own','timetable.view');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'student' AND p.perm_key = 'results.self';

INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES ('attendance_warning_percent', '75');

-- ---------------------------------------------------------------- sample data (replace in the portal)
INSERT IGNORE INTO grade_scale (min_mark, grade, points, is_pass) VALUES
 (80, 'A', 4.0, 1), (70, 'B', 3.0, 1), (60, 'C', 2.0, 1), (50, 'D', 1.0, 1), (0, 'F', 0.0, 0);
INSERT IGNORE INTO venues (code, name, capacity) VALUES
 ('LT1', 'Lecture Theatre 1 (sample)', 200), ('LT2', 'Lecture Theatre 2 (sample)', 120), ('LAB1', 'Computer Laboratory 1 (sample)', 40), ('R101', 'Room 101 (sample)', 60);
