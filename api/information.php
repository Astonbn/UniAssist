<?php
/**
 * GET /api/information.php                      -> all university information
 * GET /api/information.php?category=Library     -> filter by information category
 * GET /api/information.php?calendar=1           -> academic calendar events (optional &year=2026/2027)
 *
 * Chatbot settings and suggested questions are never exposed here.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    json_response(array('ok' => false, 'error' => 'Method not allowed. Use GET.'), 405);
}

try {
    $pdo = db();

    if (isset($_GET['calendar']) && $_GET['calendar'] === '1') {
        $year = get_str('year', 20);
        if ($year !== '') {
            $stmt = $pdo->prepare('SELECT id, event_name, event_description, event_date, academic_year FROM academic_calendar WHERE academic_year = ? ORDER BY event_date, id');
            $stmt->execute(array($year));
        } else {
            $stmt = $pdo->query('SELECT id, event_name, event_description, event_date, academic_year FROM academic_calendar ORDER BY event_date, id');
        }
        json_response(array('ok' => true, 'events' => $stmt->fetchAll()));
    }

    $category = get_str('category', 100);
    $sql = 'SELECT id, information_category, title, content, last_updated FROM university_information WHERE information_category NOT IN (?, ?)';
    $params = array(UNIASSIST_INFO_SETTING, UNIASSIST_INFO_SUGGESTED);
    if ($category !== '') {
        $sql .= ' AND information_category = ?';
        $params[] = $category;
    }
    $sql .= ' ORDER BY information_category, title';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_response(array('ok' => true, 'information' => $stmt->fetchAll()));
} catch (Exception $ex) {
    error_log('UniAssist information error: ' . $ex->getMessage());
    json_response(array('ok' => false, 'error' => 'Could not load information.'), 500);
}
