-- Phase 8: Mukani University branding and contact settings. Safe to run more than once.
-- Only settings, sample text and placeholder contact values are touched.
USE uniassist_ums;

INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
 ('institution_name', 'Mukani University'),
 ('institution_tagline', ''),
 ('university_short_name', 'Mukani'),
 ('contact_phone', ''), ('contact_email', ''), ('contact_address', ''),
 ('contact_phone_admissions', ''), ('contact_email_admissions', ''),
 ('contact_email_finance', ''), ('contact_email_registrar', ''),
 ('contact_hours', ''), ('contact_website', ''), ('contact_facebook', ''), ('contact_map_url', '');

-- Replace the old default name and the old marketing tagline
UPDATE system_settings SET setting_value = 'Mukani University' WHERE setting_key = 'institution_name' AND setting_value IN ('', 'UniAssist University');
UPDATE system_settings SET setting_value = '' WHERE setting_key = 'institution_tagline' AND setting_value LIKE 'One Platform.%';

-- Remove the sample contact values shipped earlier, so no fake number or address is ever shown
UPDATE system_settings SET setting_value = '' WHERE setting_key = 'contact_address' AND (setting_value LIKE '%sample%' OR setting_value LIKE '%example%');
UPDATE system_settings SET setting_value = '' WHERE setting_key = 'contact_email' AND setting_value LIKE '%.example';
UPDATE system_settings SET setting_value = '' WHERE setting_key = 'contact_phone' AND setting_value LIKE '+000%';
UPDATE department_contacts SET email = '' WHERE email LIKE '%.example';
UPDATE department_contacts SET phone = '' WHERE phone LIKE '+000%';
UPDATE department_contacts SET office_location = '' WHERE office_location LIKE '%sample%' OR office_location LIKE '%example%' OR office_location LIKE '%placeholder%';
UPDATE department_contacts SET description = TRIM(REPLACE(description, 'Sample placeholder - replace with official details.', '')) WHERE description LIKE '%Sample placeholder%';

-- Welcome notice
UPDATE announcements SET title = 'Welcome to the Mukani University student portal',
 body = 'Students, applicants and staff can sign in to the portal to register for courses, view fees and results, and send requests. The assistant in the bottom-right corner answers questions about registration, fees and examinations.'
 WHERE title = 'Welcome to the UniAssist platform';

-- Chatbot wording: the assistant speaks for the university (idempotent REPLACE calls)
UPDATE university_information SET content = REPLACE(content, 'Welcome to UniAssist, your university information assistant. I''m here', 'Welcome to Mukani University. I am the university information assistant and I can help') WHERE content LIKE '%Welcome to UniAssist, your%';
UPDATE university_information SET content = REPLACE(content, 'I''m UniAssist, the university''s virtual student assistant', 'I am the Mukani University virtual student assistant');
UPDATE university_information SET content = REPLACE(content, 'I''m UniAssist, the university''s student assistant', 'I am the Mukani University student assistant');
UPDATE university_information SET content = REPLACE(content, 'UniAssist', 'Mukani University') WHERE content LIKE '%UniAssist%';
UPDATE chatbot_rules SET response = REPLACE(response, 'I''m UniAssist, the university information assistant', 'I am the Mukani University information assistant');
UPDATE chatbot_rules SET response = REPLACE(response, 'I''m UniAssist, a university information assistant', 'I am the Mukani University information assistant');
UPDATE chatbot_rules SET response = REPLACE(response, 'UniAssist can help with these student services', 'I can help with these student services');
UPDATE chatbot_rules SET response = REPLACE(response, 'UniAssist', 'Mukani University') WHERE response LIKE '%UniAssist%';
UPDATE chatbot_rules SET keyword = CONCAT(keyword, ', who is mukani university, about mukani university, what is mukani university')
 WHERE keyword LIKE '%what is uniassist%' AND keyword NOT LIKE '%about mukani university%';
