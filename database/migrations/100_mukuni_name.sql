-- Phase 9c: correct the university name to "Mukuni University" (matches the official crest).
UPDATE system_settings SET setting_value = REPLACE(REPLACE(setting_value, 'Mukani', 'Mukuni'), 'mukani', 'mukuni') WHERE setting_value LIKE '%ukani%';
UPDATE announcements SET title = REPLACE(title, 'Mukani', 'Mukuni') WHERE title LIKE '%Mukani%';
UPDATE chatbot_rules SET keyword = REPLACE(keyword, 'Mukani', 'Mukuni'), response = REPLACE(response, 'Mukani', 'Mukuni') WHERE keyword LIKE '%Mukani%' OR response LIKE '%Mukani%';
UPDATE university_information SET content = REPLACE(content, 'Mukani', 'Mukuni') WHERE content LIKE '%Mukani%';
