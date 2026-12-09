-- =====================================================================
-- UniAssist UMS  -  MIGRATION 010: foundation (identity, security, university structure)
-- Database: uniassist_ums.  Only CREATES tables (IF NOT EXISTS) and seeds starter rows with INSERT IGNORE:
-- it never drops, empties or alters chatbot tables, and it is safe to run twice.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username             VARCHAR(50)  NOT NULL,
  email                VARCHAR(150) NOT NULL,
  password_hash        VARCHAR(255) NOT NULL,
  full_name            VARCHAR(150) NOT NULL,
  phone                VARCHAR(40)  NOT NULL DEFAULT '',
  status               ENUM('active','disabled','pending') NOT NULL DEFAULT 'active',
  must_change_password TINYINT(1)   NOT NULL DEFAULT 0,
  last_login           DATETIME     NULL DEFAULT NULL,
  created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS roles (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_key    VARCHAR(40)  NOT NULL,
  role_name   VARCHAR(80)  NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  sort_order  INT          NOT NULL DEFAULT 100,
  is_system   TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_roles_key (role_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permissions (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  perm_key    VARCHAR(60)  NOT NULL,
  module      VARCHAR(40)  NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  UNIQUE KEY uq_permissions_key (perm_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
  role_id       INT UNSIGNED NOT NULL,
  permission_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_roles (
  user_id INT UNSIGNED NOT NULL,
  role_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, role_id),
  CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  identifier VARCHAR(190) NOT NULL,
  ip_address VARCHAR(45)  NOT NULL DEFAULT '',
  success    TINYINT(1)   NOT NULL DEFAULT 0,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_la_ident_time (identifier, created_at),
  KEY idx_la_ip_time (ip_address, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_resets (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  token_hash CHAR(64)     NOT NULL,
  expires_at DATETIME     NOT NULL,
  used_at    DATETIME     NULL DEFAULT NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pr_token (token_hash),
  KEY idx_pr_user (user_id),
  CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NULL DEFAULT NULL,
  action     VARCHAR(80)  NOT NULL,
  entity     VARCHAR(60)  NOT NULL DEFAULT '',
  entity_id  VARCHAR(40)  NOT NULL DEFAULT '',
  details    VARCHAR(1000) NOT NULL DEFAULT '',
  ip_address VARCHAR(45)  NOT NULL DEFAULT '',
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_time (created_at),
  KEY idx_audit_user (user_id),
  KEY idx_audit_action (action),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS system_settings (
  setting_key   VARCHAR(60) NOT NULL,
  setting_value TEXT        NOT NULL,
  updated_at    DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS faculties (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(12)  NOT NULL,
  name        VARCHAR(150) NOT NULL,
  description VARCHAR(1000) NOT NULL DEFAULT '',
  dean_user_id INT UNSIGNED NULL DEFAULT NULL,
  is_active   TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_faculty_code (code),
  UNIQUE KEY uq_faculty_name (name),
  CONSTRAINT fk_faculty_dean FOREIGN KEY (dean_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS departments (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  faculty_id   INT UNSIGNED NOT NULL,
  code         VARCHAR(12)  NOT NULL,
  name         VARCHAR(150) NOT NULL,
  head_user_id INT UNSIGNED NULL DEFAULT NULL,
  is_active    TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_department_code (code),
  UNIQUE KEY uq_department_name (faculty_id, name),
  CONSTRAINT fk_department_faculty FOREIGN KEY (faculty_id) REFERENCES faculties (id) ON DELETE RESTRICT,
  CONSTRAINT fk_department_head FOREIGN KEY (head_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS programmes (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  department_id       INT UNSIGNED NOT NULL,
  code                VARCHAR(16)  NOT NULL,
  name                VARCHAR(180) NOT NULL,
  level               ENUM('certificate','diploma','bachelor','postgraduate_diploma','masters','doctorate') NOT NULL DEFAULT 'bachelor',
  duration_years      DECIMAL(3,1) NOT NULL DEFAULT 4.0,
  study_modes         SET('full_time','part_time','distance') NOT NULL DEFAULT 'full_time',
  total_credits       INT UNSIGNED NOT NULL DEFAULT 0,
  entry_requirements  VARCHAR(1500) NOT NULL DEFAULT '',
  description         VARCHAR(1500) NOT NULL DEFAULT '',
  is_active           TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_programme_code (code),
  KEY idx_programme_department (department_id),
  CONSTRAINT fk_programme_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_years (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(20)  NOT NULL,
  start_date DATE         NOT NULL,
  end_date   DATE         NOT NULL,
  is_current TINYINT(1)   NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_academic_year_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS semesters (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  academic_year_id    INT UNSIGNED NOT NULL,
  name                VARCHAR(40)  NOT NULL,
  start_date          DATE         NOT NULL,
  end_date            DATE         NOT NULL,
  registration_opens  DATE         NULL DEFAULT NULL,
  registration_closes DATE         NULL DEFAULT NULL,
  is_current          TINYINT(1)   NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_semester (academic_year_id, name),
  CONSTRAINT fk_semester_year FOREIGN KEY (academic_year_id) REFERENCES academic_years (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS announcements (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title         VARCHAR(200) NOT NULL,
  body          TEXT         NOT NULL,
  category      ENUM('news','announcement','examination','registration','fees','admission') NOT NULL DEFAULT 'news',
  audience      ENUM('all','students','staff','faculty','department','programme') NOT NULL DEFAULT 'all',
  faculty_id    INT UNSIGNED NULL DEFAULT NULL,
  department_id INT UNSIGNED NULL DEFAULT NULL,
  programme_id  INT UNSIGNED NULL DEFAULT NULL,
  is_public     TINYINT(1)   NOT NULL DEFAULT 0,
  is_published  TINYINT(1)   NOT NULL DEFAULT 1,
  published_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at    DATETIME     NULL DEFAULT NULL,
  created_by    INT UNSIGNED NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_ann_pub (is_published, published_at),
  CONSTRAINT fk_ann_faculty FOREIGN KEY (faculty_id) REFERENCES faculties (id) ON DELETE SET NULL,
  CONSTRAINT fk_ann_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL,
  CONSTRAINT fk_ann_programme FOREIGN KEY (programme_id) REFERENCES programmes (id) ON DELETE SET NULL,
  CONSTRAINT fk_ann_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- roles
INSERT IGNORE INTO roles (role_key, role_name, description, sort_order) VALUES
 ('super_admin',          'Super Administrator',        'Full access to the entire platform', 10),
 ('registrar',            'Registrar / Admissions Officer', 'Applications, student records and registration', 20),
 ('finance_officer',      'Finance Officer',            'Fees, invoices, payments and financial reports', 30),
 ('hod',                  'Head of Department / Dean',  'Department and faculty records, approvals and reports', 40),
 ('lecturer',             'Lecturer',                   'Assigned courses, attendance, assessments and marks', 50),
 ('accommodation_officer','Accommodation Officer',      'Hostels, rooms and allocations', 60),
 ('librarian',            'Librarian',                  'Books, loans, returns and fines', 70),
 ('hr_officer',           'Human Resources Officer',    'Staff records and leave', 80),
 ('student',              'Student',                    'Own profile, registration, fees, results and requests', 90),
 ('applicant',            'Applicant',                  'Online application and application tracking', 95);

-- ---------------------------------------------------------------- permissions (Phase 1)
INSERT IGNORE INTO permissions (perm_key, module, description) VALUES
 ('portal.access',     'portal',    'Open the staff portal dashboard'),
 ('users.manage',      'admin',     'Create, edit, disable users and reset their passwords'),
 ('roles.manage',      'admin',     'Assign roles to users and change what each role may do'),
 ('settings.manage',   'admin',     'Change system settings'),
 ('audit.view',        'admin',     'View the audit log'),
 ('chatbot.manage',    'chatbot',   'Open the chatbot administration (rules, options, training, ML)'),
 ('structure.view',    'academics', 'View faculties, departments, programmes and academic years'),
 ('structure.manage',  'academics', 'Create and edit faculties, departments, programmes, academic years and semesters'),
 ('calendar.manage',   'academics', 'Edit the academic calendar and department contacts shown to students and in the chatbot'),
 ('announcements.manage','communication','Publish and edit announcements and news');

-- super administrator: every permission
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'super_admin';

-- other staff roles
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.role_key IN ('registrar','finance_officer','hod','lecturer','accommodation_officer','librarian','hr_officer')
  AND p.perm_key IN ('portal.access','structure.view');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.role_key = 'registrar' AND p.perm_key IN ('structure.manage','calendar.manage','announcements.manage');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.role_key = 'hod' AND p.perm_key IN ('announcements.manage');

-- ---------------------------------------------------------------- development administrator
-- username: admin   e-mail: admin@uniassist.local   password: Admin@12345   (must be changed at first login)
INSERT IGNORE INTO users (username, email, password_hash, full_name, status, must_change_password)
VALUES ('admin', 'admin@uniassist.local', '$2y$10$LBgSksomUd.9nwuJ0SgueeRNWnBS06nEK5gpps6pUWp.v9MblSU3W', 'System Administrator', 'active', 1);
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT u.id, r.id FROM users u JOIN roles r ON r.role_key = 'super_admin' WHERE u.username = 'admin';

-- ---------------------------------------------------------------- starter structure (SAMPLE - edit in Portal > Academic structure)
INSERT IGNORE INTO faculties (code, name, description) VALUES
 ('FNAS', 'Faculty of Natural and Applied Sciences', 'Sample faculty - replace with your institution''s real faculties.'),
 ('FBS',  'Faculty of Business Studies',            'Sample faculty - replace with your institution''s real faculties.'),
 ('FEDU', 'Faculty of Education',                    'Sample faculty - replace with your institution''s real faculties.'),
 ('FHSS', 'Faculty of Humanities and Social Sciences','Sample faculty - replace with your institution''s real faculties.');
INSERT IGNORE INTO departments (faculty_id, code, name)
SELECT f.id, d.code, d.name FROM faculties f JOIN (
  SELECT 'FNAS' fc, 'CSC' code, 'Computer Science and Information Technology' name
  UNION ALL SELECT 'FNAS','MAT','Mathematics and Statistics'
  UNION ALL SELECT 'FBS','ACC','Accounting and Finance'
  UNION ALL SELECT 'FBS','BAM','Business Administration and Management'
  UNION ALL SELECT 'FEDU','EDS','Educational Studies'
  UNION ALL SELECT 'FHSS','SOC','Sociology and Social Work'
) d ON d.fc = f.code;
INSERT IGNORE INTO programmes (department_id, code, name, level, duration_years, study_modes, total_credits, entry_requirements, description)
SELECT dp.id, p.code, p.name, p.level, p.years, p.modes, p.credits, p.req, p.descr FROM departments dp JOIN (
  SELECT 'CSC' dc, 'BSC-CS' code, 'Bachelor of Science in Computer Science' name, 'bachelor' level, 4.0 years, 'full_time,part_time' modes, 480 credits, 'Sample entry requirement: Grade 12 certificate with credits in Mathematics, English and a science subject.' req, 'Sample programme description.' descr
  UNION ALL SELECT 'CSC','BSC-IT','Bachelor of Science in Information Technology','bachelor',4.0,'full_time,part_time',480,'Sample entry requirement: Grade 12 certificate with credits in Mathematics and English.','Sample programme description.'
  UNION ALL SELECT 'MAT','BSC-STAT','Bachelor of Science in Statistics','bachelor',4.0,'full_time',480,'Sample entry requirement: Grade 12 certificate with credits in Mathematics and English.','Sample programme description.'
  UNION ALL SELECT 'ACC','BACC','Bachelor of Accountancy','bachelor',4.0,'full_time,part_time',480,'Sample entry requirement: Grade 12 certificate with credits in Mathematics and English.','Sample programme description.'
  UNION ALL SELECT 'BAM','BBA','Bachelor of Business Administration','bachelor',4.0,'full_time,part_time,distance',480,'Sample entry requirement: Grade 12 certificate with five credits including English.','Sample programme description.'
  UNION ALL SELECT 'EDS','BED-PRIM','Bachelor of Education (Primary)','bachelor',4.0,'full_time',480,'Sample entry requirement: Grade 12 certificate with five credits including English.','Sample programme description.'
  UNION ALL SELECT 'SOC','BA-SW','Bachelor of Social Work','bachelor',4.0,'full_time',480,'Sample entry requirement: Grade 12 certificate with five credits including English.','Sample programme description.'
  UNION ALL SELECT 'CSC','MSC-CI','Master of Science in Computing and Informatics','masters',2.0,'full_time,part_time',240,'Sample entry requirement: a bachelor''s degree in a related field.','Sample programme description.'
) p ON p.dc = dp.code;

INSERT IGNORE INTO academic_years (name, start_date, end_date, is_current) VALUES ('2026/2027', '2026-09-01', '2027-08-31', 1);
INSERT IGNORE INTO semesters (academic_year_id, name, start_date, end_date, registration_opens, registration_closes, is_current)
SELECT y.id, s.name, s.sd, s.ed, s.ro, s.rc, s.cur FROM academic_years y JOIN (
  SELECT 'Semester 1' name, '2026-09-14' sd, '2026-12-18' ed, '2026-08-17' ro, '2026-10-02' rc, 1 cur
  UNION ALL SELECT 'Semester 2', '2027-02-01', '2027-06-04', '2027-01-11', '2027-02-19', 0
) s WHERE y.name = '2026/2027';

INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
 ('institution_name', 'UniAssist University'),
 ('institution_tagline', 'One Platform. Every Student Service. Smarter University Management.'),
 ('student_number_format', '{YEAR}{SEQ:5}'),
 ('contact_email', 'info@university.example'),
 ('contact_phone', '+000 00 000 0000'),
 ('contact_address', 'Main Campus (sample address - edit in Portal > System settings)');

INSERT INTO announcements (title, body, category, audience, is_public)
SELECT 'Welcome to the UniAssist platform', 'Students, applicants and staff can now sign in to the new UniAssist University Management System. Ask the UniAssist assistant (bottom-right corner) about registration, fees, examinations and more.', 'news', 'all', 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM announcements WHERE title = 'Welcome to the UniAssist platform');
