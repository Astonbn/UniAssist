-- =====================================================================
-- UniAssist UMS  -  MIGRATION 060: reports and analytics (Phase 6)
-- Only adds a permission and role assignments (INSERT IGNORE). No tables are created or changed. Safe to run twice. Run AFTER 050.
-- Each report also needs its own module permission (for example finance.view for the fee reports), so reports.view alone shows nothing.
-- =====================================================================
SET NAMES utf8mb4;

INSERT IGNORE INTO permissions (perm_key, module, description) VALUES
 ('reports.view', 'reports', 'Open the reports and analytics area (each report also needs its own module permission) and export reports');

INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key = 'super_admin';
INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p
 WHERE r.role_key IN ('registrar','finance_officer','accommodation_officer','librarian','hr_officer') AND p.perm_key = 'reports.view';
