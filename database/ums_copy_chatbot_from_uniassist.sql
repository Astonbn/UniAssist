-- =====================================================================
-- UniAssist UMS - OPTIONAL: bring your existing chatbot data into uniassist_ums
-- Use this if you already ran the chatbot in the old database `uniassist` and edited rules, options,
-- calendar, contacts, logs or training examples.
--
-- ORDER: 1) import database/ums_install.sql   2) import THIS file (once).
-- It REPLACES the starter chatbot rows inside uniassist_ums with the rows of the old database.
-- The old database `uniassist` is only READ - it is not changed or deleted.
-- Requires that the old database already has migrations 001, 002 and 004 applied (same table layout).
-- =====================================================================
SET NAMES utf8mb4;
USE uniassist_ums;
SET FOREIGN_KEY_CHECKS = 0;

DELETE FROM chatbot_logs;
DELETE FROM ml_training_examples;
DELETE FROM ml_model_versions;
DELETE FROM ml_intents;
DELETE FROM chatbot_options;
DELETE FROM chatbot_rules;
DELETE FROM chatbot_categories;
DELETE FROM university_information;
DELETE FROM department_contacts;
DELETE FROM academic_calendar;
DELETE FROM admin_users;

INSERT INTO chatbot_categories    SELECT * FROM uniassist.chatbot_categories;
INSERT INTO chatbot_rules         SELECT * FROM uniassist.chatbot_rules;
INSERT INTO chatbot_options       SELECT * FROM uniassist.chatbot_options;
INSERT INTO university_information SELECT * FROM uniassist.university_information;
INSERT INTO department_contacts   SELECT * FROM uniassist.department_contacts;
INSERT INTO academic_calendar     SELECT * FROM uniassist.academic_calendar;
INSERT INTO ml_intents            SELECT * FROM uniassist.ml_intents;
INSERT INTO ml_training_examples  SELECT * FROM uniassist.ml_training_examples;
INSERT INTO ml_model_versions     SELECT * FROM uniassist.ml_model_versions;
INSERT INTO chatbot_logs          SELECT * FROM uniassist.chatbot_logs;
INSERT INTO admin_users           SELECT * FROM uniassist.admin_users;

SET FOREIGN_KEY_CHECKS = 1;
