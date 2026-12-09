-- =====================================================================
-- UniAssist UMS  -  MIGRATION 040: finance, accommodation, library, student requests, HR (Phase 4)
-- Only CREATES tables (IF NOT EXISTS) and seeds with INSERT IGNORE. Never drops, empties or alters existing tables. Safe to run twice. Run AFTER 030.
-- =====================================================================
SET NAMES utf8mb4;

-- ------------------------------------------------------------------ FINANCE
CREATE TABLE IF NOT EXISTS fee_structures (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programme_id     INT UNSIGNED NOT NULL,
  year_of_study    TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = every year of study',
  name             VARCHAR(80)  NOT NULL,
  amount           DECIMAL(12,2) NOT NULL,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_fee (programme_id, year_of_study, name),
  CONSTRAINT fk_fee_programme FOREIGN KEY (programme_id) REFERENCES programmes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoices (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_no    VARCHAR(20)  NOT NULL,
  student_id    INT UNSIGNED NOT NULL,
  semester_id   INT UNSIGNED NULL COMMENT 'set for generated fee invoices: one per student and semester',
  invoice_type  ENUM('fees','other') NOT NULL DEFAULT 'fees',
  description   VARCHAR(190) NOT NULL,
  total         DECIMAL(12,2) NOT NULL,
  status        ENUM('issued','cancelled') NOT NULL DEFAULT 'issued',
  due_date      DATE NULL,
  cancel_reason VARCHAR(300) NOT NULL DEFAULT '',
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_invoice_no (invoice_no),
  UNIQUE KEY uq_invoice_semester (student_id, semester_id, invoice_type),
  KEY idx_invoice_student (student_id),
  CONSTRAINT fk_inv_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE RESTRICT,
  CONSTRAINT fk_inv_semester FOREIGN KEY (semester_id) REFERENCES semesters (id) ON DELETE SET NULL,
  CONSTRAINT fk_inv_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoice_lines (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_id  INT UNSIGNED NOT NULL,
  description VARCHAR(190) NOT NULL,
  amount      DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_line_invoice (invoice_id),
  CONSTRAINT fk_line_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  receipt_no      VARCHAR(20)  NOT NULL,
  student_id      INT UNSIGNED NOT NULL,
  amount          DECIMAL(12,2) NOT NULL,
  method          ENUM('cash','bank_deposit','cheque') NOT NULL,
  reference       VARCHAR(80)  NOT NULL DEFAULT '',
  paid_on         DATE NOT NULL,
  status          ENUM('valid','reversed') NOT NULL DEFAULT 'valid',
  reversed_reason VARCHAR(300) NOT NULL DEFAULT '',
  reversed_by     INT UNSIGNED NULL,
  recorded_by     INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_receipt (receipt_no),
  KEY idx_pay_student (student_id),
  KEY idx_pay_ref (method, reference),
  CONSTRAINT fk_pay_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE RESTRICT,
  CONSTRAINT fk_pay_user FOREIGN KEY (recorded_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_pay_rev FOREIGN KEY (reversed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ ACCOMMODATION
CREATE TABLE IF NOT EXISTS hostels (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code      VARCHAR(16)  NOT NULL,
  name      VARCHAR(120) NOT NULL,
  gender    ENUM('female','male','mixed') NOT NULL DEFAULT 'mixed',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_hostel_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rooms (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  hostel_id   INT UNSIGNED NOT NULL,
  room_no     VARCHAR(16)  NOT NULL,
  capacity    TINYINT UNSIGNED NOT NULL DEFAULT 2,
  fee         DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'charged per semester when a student is allocated (0 = no charge)',
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_room (hostel_id, room_no),
  CONSTRAINT fk_room_hostel FOREIGN KEY (hostel_id) REFERENCES hostels (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accommodation_applications (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id  INT UNSIGNED NOT NULL,
  semester_id INT UNSIGNED NOT NULL,
  note        VARCHAR(300) NOT NULL DEFAULT '',
  status      ENUM('pending','allocated','rejected','cancelled') NOT NULL DEFAULT 'pending',
  decision_note VARCHAR(300) NOT NULL DEFAULT '',
  decided_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_acc_app (student_id, semester_id),
  CONSTRAINT fk_aa_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
  CONSTRAINT fk_aa_semester FOREIGN KEY (semester_id) REFERENCES semesters (id) ON DELETE CASCADE,
  CONSTRAINT fk_aa_user FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS room_allocations (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id INT UNSIGNED NOT NULL,
  student_id     INT UNSIGNED NOT NULL,
  room_id        INT UNSIGNED NOT NULL,
  semester_id    INT UNSIGNED NOT NULL,
  status         ENUM('active','vacated') NOT NULL DEFAULT 'active',
  allocated_by   INT UNSIGNED NULL,
  allocated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  vacated_at     DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_alloc_application (application_id),
  KEY idx_alloc_room (room_id, status),
  KEY idx_alloc_student (student_id, semester_id, status),
  CONSTRAINT fk_ra_application FOREIGN KEY (application_id) REFERENCES accommodation_applications (id) ON DELETE CASCADE,
  CONSTRAINT fk_ra_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
  CONSTRAINT fk_ra_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE RESTRICT,
  CONSTRAINT fk_ra_semester FOREIGN KEY (semester_id) REFERENCES semesters (id) ON DELETE CASCADE,
  CONSTRAINT fk_ra_user FOREIGN KEY (allocated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ LIBRARY (local loans; Koha integration is pending configuration)
CREATE TABLE IF NOT EXISTS library_items (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  accession   VARCHAR(30)  NOT NULL,
  title       VARCHAR(220) NOT NULL,
  author      VARCHAR(160) NOT NULL DEFAULT '',
  isbn        VARCHAR(20)  NOT NULL DEFAULT '',
  copies      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_item_accession (accession),
  KEY idx_item_title (title)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS library_loans (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  item_id     INT UNSIGNED NOT NULL,
  student_id  INT UNSIGNED NOT NULL,
  borrowed_on DATE NOT NULL,
  due_on      DATE NOT NULL,
  renewals    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  returned_on DATE NULL,
  fine_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  fine_status ENUM('none','unpaid','paid','waived') NOT NULL DEFAULT 'none',
  issued_by   INT UNSIGNED NULL,
  PRIMARY KEY (id),
  KEY idx_loan_item (item_id, returned_on),
  KEY idx_loan_student (student_id, returned_on),
  CONSTRAINT fk_loan_item FOREIGN KEY (item_id) REFERENCES library_items (id) ON DELETE RESTRICT,
  CONSTRAINT fk_loan_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
  CONSTRAINT fk_loan_user FOREIGN KEY (issued_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ STUDENT REQUESTS
CREATE TABLE IF NOT EXISTS request_types (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(100) NOT NULL,
  description VARCHAR(300) NOT NULL DEFAULT '',
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_request_type (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_requests (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_no      VARCHAR(20)  NOT NULL,
  student_id      INT UNSIGNED NOT NULL,
  type_id         INT UNSIGNED NOT NULL,
  subject         VARCHAR(160) NOT NULL,
  details         TEXT NOT NULL,
  status          ENUM('submitted','in_progress','approved','rejected','completed','cancelled') NOT NULL DEFAULT 'submitted',
  resolution_note VARCHAR(500) NOT NULL DEFAULT '',
  handled_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_request_no (request_no),
  KEY idx_req_status (status),
  KEY idx_req_student (student_id),
  CONSTRAINT fk_req_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
  CONSTRAINT fk_req_type FOREIGN KEY (type_id) REFERENCES request_types (id) ON DELETE RESTRICT,
  CONSTRAINT fk_req_user FOREIGN KEY (handled_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS request_comments (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id  INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NULL,
  body        VARCHAR(1000) NOT NULL,
  is_internal TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_rc_request (request_id),
  CONSTRAINT fk_rc_request FOREIGN KEY (request_id) REFERENCES student_requests (id) ON DELETE CASCADE,
  CONSTRAINT fk_rc_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ HR
CREATE TABLE IF NOT EXISTS staff_profiles (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  staff_number    VARCHAR(20)  NOT NULL,
  department_id   INT UNSIGNED NULL,
  job_title       VARCHAR(120) NOT NULL,
  employment_type ENUM('permanent','contract','part_time') NOT NULL DEFAULT 'permanent',
  hire_date       DATE NOT NULL,
  contract_end    DATE NULL,
  status          ENUM('active','on_leave','terminated') NOT NULL DEFAULT 'active',
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_user (user_id),
  UNIQUE KEY uq_staff_number (staff_number),
  CONSTRAINT fk_staff_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_dept FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leave_types (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(80) NOT NULL,
  days_per_year SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_leave_type (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leave_requests (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  leave_type_id INT UNSIGNED NOT NULL,
  start_date    DATE NOT NULL,
  end_date      DATE NOT NULL,
  days          SMALLINT UNSIGNED NOT NULL COMMENT 'working days Monday-Friday, inclusive',
  reason        VARCHAR(300) NOT NULL DEFAULT '',
  status        ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  decision_note VARCHAR(300) NOT NULL DEFAULT '',
  decided_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_leave_user (user_id, status),
  CONSTRAINT fk_leave_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_leave_type FOREIGN KEY (leave_type_id) REFERENCES leave_types (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leave_decider FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ permissions
INSERT IGNORE INTO permissions (perm_key, module, description) VALUES
 ('finance.view',        'finance',       'View fee structures, invoices, payments and student accounts'),
 ('finance.manage',      'finance',       'Edit fee structures, generate/cancel invoices, record and reverse payments'),
 ('finance.self',        'finance',       'Students: own fees, invoices, payments and receipts'),
 ('accommodation.manage','accommodation', 'Manage hostels, rooms, applications and room allocation'),
 ('accommodation.self',  'accommodation', 'Students: apply for accommodation and see own allocation'),
 ('library.manage',      'library',       'Manage the catalogue; issue, renew and return items; handle fines'),
 ('library.self',        'library',       'Students: own loans and fines'),
 ('requests.manage',     'requests',      'Handle student requests'),
 ('requests.self',       'requests',      'Students: submit and follow own requests'),
 ('hr.manage',           'hr',            'Staff records, leave types and leave approval'),
 ('hr.self',             'hr',            'Staff: own leave requests and balance'),
 ('integrations.view',   'system',        'See the status of external integrations');

INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'super_admin';
INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'finance_officer' AND p.perm_key IN ('finance.view','finance.manage','hr.self');
INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'registrar' AND p.perm_key IN ('finance.view','requests.manage','hr.self');
INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'accommodation_officer' AND p.perm_key IN ('accommodation.manage','students.view','hr.self');
INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'librarian' AND p.perm_key IN ('library.manage','students.view','hr.self');
INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'hr_officer' AND p.perm_key IN ('hr.manage','hr.self');
INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key IN ('lecturer','hod') AND p.perm_key = 'hr.self';
INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'student' AND p.perm_key IN ('finance.self','accommodation.self','library.self','requests.self');

INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
 ('registration_clearance_percent', '0'),
 ('library_max_loans', '3'), ('library_loan_days', '14'), ('library_max_renewals', '1'), ('library_fine_per_day', '1.00'),
 ('currency', 'ZMW');

-- ------------------------------------------------------------------ sample data (replace in the portal)
INSERT IGNORE INTO request_types (name, description) VALUES
 ('Official letter', 'Proof of enrolment or other official letter'),
 ('Deferment of studies', 'Ask to defer a semester or year'),
 ('Change of programme', 'Ask to move to another programme'),
 ('Result query', 'Ask for a remark or query a result'),
 ('Other', 'Anything else');
INSERT IGNORE INTO leave_types (name, days_per_year) VALUES ('Annual leave', 24), ('Sick leave', 15), ('Study leave', 10), ('Compassionate leave', 5);
INSERT IGNORE INTO hostels (code, name, gender) VALUES ('HA', 'Hostel A (sample)', 'female'), ('HB', 'Hostel B (sample)', 'male'), ('HC', 'Hostel C (sample)', 'mixed');
INSERT IGNORE INTO rooms (hostel_id, room_no, capacity, fee) SELECT h.id, r.n, 2, 0 FROM hostels h JOIN (SELECT '101' n UNION ALL SELECT '102' UNION ALL SELECT '103') r WHERE h.code IN ('HA','HB','HC');
INSERT IGNORE INTO library_items (accession, title, author, isbn, copies) VALUES
 ('LIB-0001', 'Introduction to Algorithms (sample)', 'Cormen et al.', '9780262046305', 3),
 ('LIB-0002', 'Database System Concepts (sample)', 'Silberschatz et al.', '9780078022159', 2),
 ('LIB-0003', 'Calculus: Early Transcendentals (sample)', 'Stewart', '9781285741550', 2);
