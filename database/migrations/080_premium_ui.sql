-- Phase 9: premium interface. Adds optional social-link settings. Safe to run more than once.
USE uniassist_ums;
INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
 ('contact_x', ''), ('contact_linkedin', ''), ('contact_instagram', ''), ('contact_youtube', ''),
 ('site_intro_text', '');

-- Fix doubled wording in the welcome message created by migration 070
UPDATE university_information SET content = REPLACE(content, 'I can help to help you find', 'I can help you find') WHERE content LIKE '%I can help to help you%';
