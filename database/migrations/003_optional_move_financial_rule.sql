-- =====================================================================
-- UniAssist  -  MIGRATION 003 (OPTIONAL): put the financial-assistance rule under "Student Support"
-- ---------------------------------------------------------------------
-- The supplied training dataset files "scholarship / bursary / financial assistance" questions under
-- Student Support, while the original sample rule sat under Tuition Fees. For the model and the rules to
-- agree, move that one rule. It only changes the category of ONE rule (the one whose keywords start with
-- "financial assistance") - nothing is deleted. If you already edited that rule or do not want it moved,
-- simply skip this file.   Run in phpMyAdmin > uniassist > Import (or SQL tab). Safe to run twice.
-- =====================================================================
UPDATE chatbot_rules
   SET category_id = (SELECT id FROM chatbot_categories WHERE category_name = 'Student Support' LIMIT 1)
 WHERE keyword LIKE 'financial assistance,%'
   AND category_id = (SELECT id FROM chatbot_categories WHERE category_name = 'Tuition Fees' LIMIT 1)
   AND EXISTS (SELECT 1 FROM (SELECT id FROM chatbot_categories WHERE category_name = 'Student Support') x);
