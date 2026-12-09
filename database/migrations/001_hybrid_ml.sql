-- =====================================================================
-- UniAssist  -  MIGRATION 001: Hybrid Rule-Based + Machine Learning upgrade
-- ---------------------------------------------------------------------
-- SAFE for an existing UniAssist database:
--   * it does NOT drop or empty any existing table (categories, rules, options,
--     information, contacts, calendar, logs and admin users are kept);
--   * it only CREATES the new ML tables (IF NOT EXISTS) and ADDS columns to chatbot_logs;
--   * it can be run more than once.
--
-- BEFORE YOU RUN IT - BACK UP (phpMyAdmin > select "uniassist" > Export > Quick > Go),
-- or from a command prompt:   C:\xampp\mysql\bin\mysqldump -u root uniassist > uniassist_backup.sql
--
-- HOW TO RUN: phpMyAdmin > select the "uniassist" database > Import > choose this file > Go.
-- Requires MariaDB 10.0.2+ (the version shipped with XAMPP) or any recent MySQL that
-- supports "ADD COLUMN IF NOT EXISTS" - on plain MySQL 8 remove the "IF NOT EXISTS" words
-- from the ALTER TABLE lines the first time you run it.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------
-- ml_intents: the approved intent labels the model may predict.
-- Each intent maps to ONE existing chatbot category, and optionally to the
-- "default" rule whose response is used when no more specific rule matches.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ml_intents (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  intent_name     VARCHAR(60)  NOT NULL,
  category_id     INT UNSIGNED NOT NULL,
  default_rule_id INT UNSIGNED NULL DEFAULT NULL,
  description     VARCHAR(255) NOT NULL DEFAULT '',
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ml_intent_name (intent_name),
  KEY idx_ml_intent_category (category_id),
  CONSTRAINT fk_ml_intent_category FOREIGN KEY (category_id)
    REFERENCES chatbot_categories (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_ml_intent_rule FOREIGN KEY (default_rule_id)
    REFERENCES chatbot_rules (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- ml_training_examples: labelled student questions used to train the model.
-- Only rows with is_approved = 1 are ever used for training. Questions that are
-- merely logged by the chatbot never land here automatically.
-- text_norm = normalised text, unique, so the same question cannot be stored twice.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ml_training_examples (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  text        VARCHAR(300) NOT NULL,
  text_norm   VARCHAR(300) NOT NULL,
  intent      VARCHAR(60)  NOT NULL,
  is_approved TINYINT(1)   NOT NULL DEFAULT 0,
  source      VARCHAR(30)  NOT NULL DEFAULT 'admin',
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_example_norm (text_norm),
  KEY idx_example_intent (intent),
  KEY idx_example_approved (is_approved),
  CONSTRAINT fk_example_intent FOREIGN KEY (intent)
    REFERENCES ml_intents (intent_name) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- ml_model_versions: history of trained models (written by train_model.py / the admin Train button).
-- Evaluation details (per-intent metrics, confusion matrix) stay in ml/models/*.json - the single
-- source of truth - so the numbers are never duplicated or hand-edited here.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ml_model_versions (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  model_version        VARCHAR(20)  NOT NULL,
  training_date        DATETIME     NOT NULL,
  dataset_size         INT UNSIGNED NOT NULL DEFAULT 0,
  intent_count         INT UNSIGNED NOT NULL DEFAULT 0,
  accuracy             DECIMAL(5,4) NULL DEFAULT NULL,
  macro_f1             DECIMAL(5,4) NULL DEFAULT NULL,
  weighted_f1          DECIMAL(5,4) NULL DEFAULT NULL,
  confidence_threshold DECIMAL(4,2) NULL DEFAULT NULL,
  model_status         VARCHAR(20)  NOT NULL DEFAULT 'archived',   -- active | archived | rejected
  notes                VARCHAR(255) NOT NULL DEFAULT '',
  created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_model_status (model_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Prediction logging re-uses chatbot_logs (no second, duplicate log table):
--   method        rule | ml | rule_secondary | fallback
--   ml_intent     intent predicted by the model (NULL when the model was not consulted)
--   ml_confidence its probability (0-1)
--   ml_accepted   1 = accepted (>= threshold), 0 = rejected as low confidence
--   ml_status     ok | unavailable | error | unmapped | skipped
-- Existing rows are kept; they are labelled from their was_matched value.
-- ---------------------------------------------------------------
ALTER TABLE chatbot_logs
  ADD COLUMN IF NOT EXISTS method        VARCHAR(20)  NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS ml_intent     VARCHAR(60)  NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS ml_confidence DECIMAL(5,4) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS ml_accepted   TINYINT(1)   NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS ml_status     VARCHAR(20)  NULL DEFAULT NULL;

ALTER TABLE chatbot_logs
  ADD INDEX IF NOT EXISTS idx_logs_method (method),
  ADD INDEX IF NOT EXISTS idx_logs_ml_intent (ml_intent);

UPDATE chatbot_logs SET method = CASE WHEN was_matched = 1 THEN 'rule' ELSE 'fallback' END WHERE method IS NULL;

-- ---------------------------------------------------------------
-- Seed the approved intents (one per chatbot category, matched BY NAME so
-- it works whatever the numeric ids are in your database).
-- ---------------------------------------------------------------
INSERT IGNORE INTO ml_intents (intent_name, category_id, description)
SELECT 'registration', id, 'Registration procedure, documents, deadlines, confirmation, late registration' FROM chatbot_categories WHERE category_name = 'Registration';
INSERT IGNORE INTO ml_intents (intent_name, category_id, description)
SELECT 'tuition_fees', id, 'Fee amounts, payment methods and procedure, receipts, balances, refunds' FROM chatbot_categories WHERE category_name = 'Tuition Fees';
INSERT IGNORE INTO ml_intents (intent_name, category_id, description)
SELECT 'admissions', id, 'Entry requirements, applications, offers, application status' FROM chatbot_categories WHERE category_name = 'Admission Requirements';
INSERT IGNORE INTO ml_intents (intent_name, category_id, description)
SELECT 'academic_calendar', id, 'Semester, term, break, holiday and key dates' FROM chatbot_categories WHERE category_name = 'Academic Calendar';
INSERT IGNORE INTO ml_intents (intent_name, category_id, description)
SELECT 'accommodation', id, 'Hostel and residence applications, fees, allocation and rules' FROM chatbot_categories WHERE category_name = 'Accommodation';
INSERT IGNORE INTO ml_intents (intent_name, category_id, description)
SELECT 'examinations', id, 'Exam timetables, rules, results, supplementary exams' FROM chatbot_categories WHERE category_name = 'Examination Information';
INSERT IGNORE INTO ml_intents (intent_name, category_id, description)
SELECT 'library_services', id, 'Library hours, borrowing, fines, online resources' FROM chatbot_categories WHERE category_name = 'Library Services';
INSERT IGNORE INTO ml_intents (intent_name, category_id, description)
SELECT 'student_support', id, 'Counselling, welfare, academic support, disability support, complaints' FROM chatbot_categories WHERE category_name = 'Student Support';
INSERT IGNORE INTO ml_intents (intent_name, category_id, description)
SELECT 'department_contacts', id, 'Phone numbers, emails and locations of offices' FROM chatbot_categories WHERE category_name = 'Contact University Departments';
INSERT IGNORE INTO ml_intents (intent_name, category_id, description)
SELECT 'general', id, 'Greetings, thanks, goodbye, menus and general help' FROM chatbot_categories WHERE category_name = 'General';

-- Default response for each intent = the first (overview) rule of its category;
-- for "general" it is the main-menu rule. Change them in Admin > ML Intents.
UPDATE ml_intents i
   SET i.default_rule_id = (SELECT MIN(r.id) FROM chatbot_rules r WHERE r.category_id = i.category_id AND r.is_active = 1)
 WHERE i.default_rule_id IS NULL AND i.intent_name <> 'general';

UPDATE ml_intents i
   SET i.default_rule_id = (SELECT MIN(r.id) FROM chatbot_rules r
                             WHERE r.category_id = i.category_id AND r.is_active = 1 AND r.keyword LIKE 'main menu,%')
 WHERE i.default_rule_id IS NULL AND i.intent_name = 'general';
