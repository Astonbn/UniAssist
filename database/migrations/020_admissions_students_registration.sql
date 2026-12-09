-- =====================================================================
-- UniAssist UMS  -  MIGRATION 020: admissions, student records, courses and course registration (Phase 2)
-- Only CREATES tables (IF NOT EXISTS) and seeds with INSERT IGNORE. Never drops, empties or alters existing tables.
-- Safe to run twice.  Run AFTER 010.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS intakes (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name             VARCHAR(80)  NOT NULL,
  academic_year_id INT UNSIGNED NOT NULL,
  opens_on         DATE NOT NULL,
  closes_on        DATE NOT NULL,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_intake_name (name),
  CONSTRAINT fk_intake_year FOREIGN KEY (academic_year_id) REFERENCES academic_years (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS applicants (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id            INT UNSIGNED NOT NULL,
  date_of_birth      DATE NULL,
  gender             ENUM('female','male','other','undisclosed') NOT NULL DEFAULT 'undisclosed',
  nationality        VARCHAR(60)  NOT NULL DEFAULT '',
  national_id        VARCHAR(40)  NOT NULL DEFAULT '',
  address            VARCHAR(255) NOT NULL DEFAULT '',
  next_of_kin_name   VARCHAR(120) NOT NULL DEFAULT '',
  next_of_kin_phone  VARCHAR(40)  NOT NULL DEFAULT '',
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_applicant_user (user_id),
  CONSTRAINT fk_applicant_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS students (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id            INT UNSIGNED NOT NULL,
  student_number     VARCHAR(30)  NOT NULL,
  programme_id       INT UNSIGNED NOT NULL,
  intake_id          INT UNSIGNED NULL,
  study_mode         ENUM('full_time','part_time','distance') NOT NULL DEFAULT 'full_time',
  year_of_study      TINYINT UNSIGNED NOT NULL DEFAULT 1,
  status             ENUM('active','suspended','deferred','withdrawn','graduated') NOT NULL DEFAULT 'active',
  enrolled_on        DATE NOT NULL,
  date_of_birth      DATE NULL,
  gender             ENUM('female','male','other','undisclosed') NOT NULL DEFAULT 'undisclosed',
  nationality        VARCHAR(60)  NOT NULL DEFAULT '',
  national_id        VARCHAR(40)  NOT NULL DEFAULT '',
  address            VARCHAR(255) NOT NULL DEFAULT '',
  next_of_kin_name   VARCHAR(120) NOT NULL DEFAULT '',
  next_of_kin_phone  VARCHAR(40)  NOT NULL DEFAULT '',
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_student_user (user_id),
  UNIQUE KEY uq_student_number (student_number),
  KEY idx_student_programme (programme_id),
  KEY idx_student_status (status),
  CONSTRAINT fk_student_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_student_programme FOREIGN KEY (programme_id) REFERENCES programmes (id) ON DELETE RESTRICT,
  CONSTRAINT fk_student_intake FOREIGN KEY (intake_id) REFERENCES intakes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_number_sequences (
  seq_year SMALLINT UNSIGNED NOT NULL,
  last_seq INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (seq_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS applications (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_no     VARCHAR(20)  NOT NULL,
  applicant_id       INT UNSIGNED NOT NULL,
  intake_id          INT UNSIGNED NOT NULL,
  programme_id       INT UNSIGNED NOT NULL,
  study_mode         ENUM('full_time','part_time','distance') NOT NULL DEFAULT 'full_time',
  previous_school    VARCHAR(150) NOT NULL DEFAULT '',
  qualification      VARCHAR(150) NOT NULL DEFAULT '',
  results_summary    TEXT NULL,
  personal_statement TEXT NULL,
  status             ENUM('draft','submitted','under_review','info_requested','accepted','rejected','enrolled','withdrawn') NOT NULL DEFAULT 'draft',
  submitted_at       DATETIME NULL,
  decided_at         DATETIME NULL,
  decided_by         INT UNSIGNED NULL,
  decision_note      VARCHAR(500) NOT NULL DEFAULT '',
  student_id         INT UNSIGNED NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_application_no (application_no),
  UNIQUE KEY uq_application_once (applicant_id, intake_id, programme_id),
  KEY idx_app_status (status),
  KEY idx_app_programme (programme_id),
  KEY idx_app_intake (intake_id),
  CONSTRAINT fk_app_applicant FOREIGN KEY (applicant_id) REFERENCES applicants (id) ON DELETE CASCADE,
  CONSTRAINT fk_app_intake FOREIGN KEY (intake_id) REFERENCES intakes (id) ON DELETE RESTRICT,
  CONSTRAINT fk_app_programme FOREIGN KEY (programme_id) REFERENCES programmes (id) ON DELETE RESTRICT,
  CONSTRAINT fk_app_decider FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_app_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS application_documents (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id INT UNSIGNED NOT NULL,
  doc_type       ENUM('national_id','certificate','transcript','photo','other') NOT NULL DEFAULT 'other',
  original_name  VARCHAR(190) NOT NULL,
  stored_name    VARCHAR(80)  NOT NULL,
  mime_type      VARCHAR(80)  NOT NULL,
  file_size      INT UNSIGNED NOT NULL,
  uploaded_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_doc_stored (stored_name),
  KEY idx_doc_app (application_id),
  CONSTRAINT fk_doc_app FOREIGN KEY (application_id) REFERENCES applications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS application_status_history (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id INT UNSIGNED NOT NULL,
  from_status    VARCHAR(20) NOT NULL DEFAULT '',
  to_status      VARCHAR(20) NOT NULL,
  note           VARCHAR(500) NOT NULL DEFAULT '',
  changed_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_hist_app (application_id),
  CONSTRAINT fk_hist_app FOREIGN KEY (application_id) REFERENCES applications (id) ON DELETE CASCADE,
  CONSTRAINT fk_hist_user FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS courses (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code          VARCHAR(16)  NOT NULL,
  title         VARCHAR(180) NOT NULL,
  department_id INT UNSIGNED NOT NULL,
  credits       TINYINT UNSIGNED NOT NULL DEFAULT 3,
  description   VARCHAR(1000) NOT NULL DEFAULT '',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_course_code (code),
  CONSTRAINT fk_course_dept FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS programme_courses (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programme_id  INT UNSIGNED NOT NULL,
  course_id     INT UNSIGNED NOT NULL,
  year_of_study TINYINT UNSIGNED NOT NULL DEFAULT 1,
  semester_no   TINYINT UNSIGNED NOT NULL DEFAULT 1,
  is_core       TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_programme_course (programme_id, course_id),
  CONSTRAINT fk_pc_programme FOREIGN KEY (programme_id) REFERENCES programmes (id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_prerequisites (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  course_id               INT UNSIGNED NOT NULL,
  prerequisite_course_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_prereq (course_id, prerequisite_course_id),
  CONSTRAINT fk_prereq_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE CASCADE,
  CONSTRAINT fk_prereq_pre FOREIGN KEY (prerequisite_course_id) REFERENCES courses (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_offerings (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  course_id   INT UNSIGNED NOT NULL,
  semester_id INT UNSIGNED NOT NULL,
  capacity    INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = no limit',
  is_open     TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_offering (course_id, semester_id),
  CONSTRAINT fk_off_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE CASCADE,
  CONSTRAINT fk_off_semester FOREIGN KEY (semester_id) REFERENCES semesters (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_registrations (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id    INT UNSIGNED NOT NULL,
  offering_id   INT UNSIGNED NOT NULL,
  status        ENUM('registered','dropped') NOT NULL DEFAULT 'registered',
  outcome       ENUM('pending','passed','failed') NOT NULL DEFAULT 'pending' COMMENT 'set by the results module (Phase 3)',
  registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  dropped_at    DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_registration (student_id, offering_id),
  KEY idx_reg_offering (offering_id, status),
  CONSTRAINT fk_reg_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
  CONSTRAINT fk_reg_offering FOREIGN KEY (offering_id) REFERENCES course_offerings (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- permissions
INSERT IGNORE INTO permissions (perm_key, module, description) VALUES
 ('applications.apply',  'admissions',   'Apply online and track own applications (applicants)'),
 ('applications.view',   'admissions',   'View all applications and their documents'),
 ('applications.review', 'admissions',   'Review applications: request information, accept, reject and enrol'),
 ('intakes.manage',      'admissions',   'Create and edit admission intakes'),
 ('students.view',       'students',     'View student records'),
 ('students.manage',     'students',     'Change student status, programme and year of study'),
 ('courses.manage',      'academics',    'Create and edit courses, programme courses and prerequisites'),
 ('offerings.manage',    'academics',    'Open course offerings for a semester and set capacity'),
 ('registration.view',   'registration', 'View course registrations of all students'),
 ('registration.self',   'registration', 'Register for and drop own courses (students)');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'super_admin';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'registrar'
  AND p.perm_key IN ('applications.view','applications.review','intakes.manage','students.view','students.manage','courses.manage','offerings.manage','registration.view');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'hod' AND p.perm_key IN ('students.view','registration.view');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'applicant' AND p.perm_key = 'applications.apply';
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'student' AND p.perm_key = 'registration.self';

INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES ('max_credits_per_semester', '24');

-- ---------------------------------------------------------------- sample data (replace in the portal)
INSERT IGNORE INTO intakes (name, academic_year_id, opens_on, closes_on, is_active)
SELECT '2027 Main Intake (sample)', y.id, '2026-11-01', '2027-01-31', 1 FROM academic_years y WHERE y.name = '2026/2027';

INSERT IGNORE INTO courses (code, title, department_id, credits, description)
SELECT c.code, c.title, d.id, c.cr, 'Sample course - edit in Portal > Courses.' FROM departments d JOIN (
  SELECT 'CSC' dc, 'CSC1101' code, 'Introduction to Programming' title, 4 cr
  UNION ALL SELECT 'CSC','CSC1102','Computer Systems Fundamentals',4
  UNION ALL SELECT 'CSC','CSC1103','Discrete Structures',3
  UNION ALL SELECT 'CSC','CSC1201','Data Structures and Algorithms',4
  UNION ALL SELECT 'CSC','CSC1202','Database Systems',4
  UNION ALL SELECT 'MAT','MAT1101','Calculus I',4
  UNION ALL SELECT 'MAT','MAT1102','Linear Algebra',3
) c ON c.dc = d.code;

INSERT IGNORE INTO programme_courses (programme_id, course_id, year_of_study, semester_no, is_core)
SELECT p.id, c.id, x.yr, x.sem, 1 FROM programmes p JOIN (
  SELECT 'CSC1101' cc, 1 yr, 1 sem UNION ALL SELECT 'CSC1102',1,1 UNION ALL SELECT 'CSC1103',1,1
  UNION ALL SELECT 'MAT1101',1,1 UNION ALL SELECT 'MAT1102',1,2 UNION ALL SELECT 'CSC1201',1,2 UNION ALL SELECT 'CSC1202',1,2
) x JOIN courses c ON c.code = x.cc WHERE p.code = 'BSC-CS';

INSERT IGNORE INTO course_prerequisites (course_id, prerequisite_course_id)
SELECT a.id, b.id FROM courses a JOIN courses b WHERE (a.code, b.code) IN (('CSC1201','CSC1101'),('CSC1202','CSC1101'));

INSERT IGNORE INTO course_offerings (course_id, semester_id, capacity, is_open)
SELECT c.id, s.id, 60, 1 FROM courses c JOIN semesters s JOIN academic_years y ON y.id = s.academic_year_id
WHERE y.name = '2026/2027' AND ((s.name = 'Semester 1' AND c.code IN ('CSC1101','CSC1102','CSC1103','MAT1101'))
   OR (s.name = 'Semester 2' AND c.code IN ('MAT1102','CSC1201','CSC1202')));
