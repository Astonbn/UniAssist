-- =====================================================================
-- UniAssist  -  MIGRATION 004: smarter handling of questions the model does not know
-- Run AFTER 001_hybrid_ml.sql and 002_seed_training_examples.sql. Safe to run twice.
-- Adds (a) the "out_of_scope" intent (questions that are not about the university)
--      (b) editable chatbot messages for unsure / off-topic / not-resolved / thanks / goodbye / identity
-- Edit the messages afterwards in Admin > University Information (category "Chatbot Setting").
-- =====================================================================
SET NAMES utf8mb4;

INSERT IGNORE INTO ml_intents (intent_name, category_id, default_rule_id, description, is_active)
SELECT 'out_of_scope', c.id, NULL, 'Questions that are not about the university (cooking, sport, politics, weather ...) - answered with a polite explanation', 1
FROM chatbot_categories c WHERE c.category_name = 'General';

-- Old default fallback text -> friendlier text (only if the administrator never changed it)
UPDATE university_information
SET content = 'I''m not sure I understood that one. Could you rephrase it using a few key words, for example "how do I pay my fees" or "when does registration close"? You can also pick a topic below.'
WHERE information_category = 'Chatbot Setting' AND title = 'Fallback Message'
  AND content LIKE 'I''m sorry, I couldn''t find an answer to your question in my information database.%';

INSERT INTO university_information (information_category, title, content)
SELECT 'Chatbot Setting', t.title, t.content FROM (
  SELECT 'Unsure Message' AS title, 'I''m not completely sure what you mean, but I''d like to help. Did you mean one of these topics? Tap one, or try rephrasing with a few key words.' AS content
  UNION ALL SELECT 'Out Of Scope Message', 'That one is outside what I can help with. I''m UniAssist, the university''s student assistant, so I can only answer questions about studying here: registration, tuition fees, admissions, accommodation, examinations, the academic calendar, library services and student support. What would you like to know?'
  UNION ALL SELECT 'Not Resolved Message', 'I''m sorry that didn''t help. Could you tell me a little more, using a few key words (for example "late registration deadline" or "pay fees in instalments")? If you would rather speak to a person, Student Affairs can help directly: {{contact:Student Affairs}}'
  UNION ALL SELECT 'Thanks Message', 'You''re welcome! Is there anything else I can help you with?'
  UNION ALL SELECT 'Goodbye Message', 'Goodbye, and good luck with your studies! Come back any time you have a question.'
  UNION ALL SELECT 'Bot Identity Message', 'I''m UniAssist, the university''s virtual student assistant. I''m a computer program, not a person, and I answer questions about registration, tuition fees, admissions, accommodation, examinations, the academic calendar, library services and student support. What can I help you with?'
) t
WHERE NOT EXISTS (SELECT 1 FROM university_information u WHERE u.information_category = 'Chatbot Setting' AND u.title = t.title);
