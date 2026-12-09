<?php
/**
 * GET /api/contacts.php                -> all department contacts
 * GET /api/contacts.php?department=ICT -> contacts whose name contains the text
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    json_response(array('ok' => false, 'error' => 'Method not allowed. Use GET.'), 405);
}

try {
    $pdo = db();
    $department = get_str('department', 100);

    if ($department !== '') {
        // Escape LIKE wildcards so the search text is treated literally.
        $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $department) . '%';
        $stmt = $pdo->prepare('SELECT id, department_name, email, phone, office_location, description FROM department_contacts WHERE department_name LIKE ? ORDER BY id');
        $stmt->execute(array($like));
    } else {
        $stmt = $pdo->query('SELECT id, department_name, email, phone, office_location, description FROM department_contacts ORDER BY id');
    }

    json_response(array('ok' => true, 'contacts' => $stmt->fetchAll()));
} catch (Exception $ex) {
    error_log('UniAssist contacts error: ' . $ex->getMessage());
    json_response(array('ok' => false, 'error' => 'Could not load contacts.'), 500);
}
