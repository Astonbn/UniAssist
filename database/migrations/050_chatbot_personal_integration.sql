-- =====================================================================
-- UniAssist UMS  -  MIGRATION 050: personalised chatbot (Phase 5)
-- Only adds settings (INSERT IGNORE) and one conversation-topic rule per personal topic's help text. Never drops or changes existing chatbot data. Safe to run twice. Run AFTER 040.
-- =====================================================================
SET NAMES utf8mb4;

INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES ('chatbot_personal_enabled', '1');

-- The chatbot's own analytics can tell personal answers apart (method = 'personal'); the column already exists, nothing to alter.
-- A general rule explains what the assistant can do for a logged-in user. Edit or remove it under Chatbot administration > Rules.
INSERT INTO chatbot_rules (category_id, keyword, response, priority, is_active)
SELECT c.id,
       'what can you do for me, what can you help me with, what personal information can you show, personal questions',
       'When you are logged in to the portal I can answer questions about YOUR own records:\n- "What is my fee balance?"\n- "Which courses am I registered for?"\n- "What are my results?"\n- "What is my attendance?"\n- "What classes do I have today?"\n- "What library books do I have?"\n- "How much leave do I have left?"\n\nI can also open portal pages: try "open my results" or "take me to my fees".\n\nI only ever show your own information, and never to someone who is not logged in.',
       30, 1
FROM chatbot_categories c
WHERE c.category_name = 'General'
  AND NOT EXISTS (SELECT 1 FROM chatbot_rules r WHERE r.keyword LIKE 'what can you do for me%');
