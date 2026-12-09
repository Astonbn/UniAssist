<?php
/**
 * GET /api/categories.php             -> service categories (without the hidden "General" one)
 * GET /api/categories.php?options=1   -> each category also includes its follow-up options
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/chat_service.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    json_response(array('ok' => false, 'error' => 'Method not allowed. Use GET.'), 405);
}

try {
    $pdo = db();
    $categories = fetch_services($pdo);
    $withOptions = isset($_GET['options']) && $_GET['options'] === '1';

    $result = array();
    foreach ($categories as $c) {
        $item = array(
            'id' => (int) $c['id'],
            'name' => $c['category_name'],
            'description' => $c['description'],
            'icon' => $c['icon'],
        );
        if ($withOptions) {
            $item['options'] = fetch_options($pdo, (int) $c['id']);
        }
        $result[] = $item;
    }
    json_response(array('ok' => true, 'categories' => $result));
} catch (Exception $ex) {
    error_log('UniAssist categories error: ' . $ex->getMessage());
    json_response(array('ok' => false, 'error' => 'Could not load categories.'), 500);
}
