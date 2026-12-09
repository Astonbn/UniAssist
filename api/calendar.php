<?php
/**
 * GET /api/calendar.php             -> all academic calendar events (oldest first)
 * GET /api/calendar.php?year=2027   -> events whose date falls in that calendar year
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    json_response(array('ok' => false, 'error' => 'Method not allowed. Use GET.'), 405);
}

try {
    $pdo = db();
    $year = isset($_GET['year']) ? (int) $_GET['year'] : 0;

    if ($year >= 1900 && $year <= 2200) {
        $stmt = $pdo->prepare('SELECT id, event_name, event_description, event_date, academic_year FROM academic_calendar WHERE YEAR(event_date) = ? ORDER BY event_date ASC, id ASC');
        $stmt->execute(array($year));
    } else {
        $stmt = $pdo->query('SELECT id, event_name, event_description, event_date, academic_year FROM academic_calendar ORDER BY event_date ASC, id ASC');
    }

    json_response(array('ok' => true, 'events' => $stmt->fetchAll()));
} catch (Exception $ex) {
    error_log('UniAssist calendar error: ' . $ex->getMessage());
    json_response(array('ok' => false, 'error' => 'Could not load the academic calendar.'), 500);
}
