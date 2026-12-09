<?php
/** Serves an application document to its owner or to staff with applications.view. Files live outside any public page. */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Documents;

$user = Auth::requireLogin();
$st = db()->prepare('SELECT d.*, ap.user_id FROM application_documents d JOIN applications a ON a.id = d.application_id JOIN applicants ap ON ap.id = a.applicant_id WHERE d.id = ?');
$st->execute(array(get_int('id')));
$d = $st->fetch();
$allowed = $d && ((int) $d['user_id'] === (int) $user['id'] || Permission::can('applications.view', (int) $user['id']));
if (!$allowed) {
    if ($d) { Audit::log('access.denied', 'application_document', (string) $d['id'], 'document download attempt'); }
    View::error(404, 'That document was not found.');
}
$path = Documents::path($d['stored_name']);
if (!is_file($path) || !in_array($d['mime_type'], array_values(Documents::TYPES), true)) {
    View::error(404, 'That document was not found.');
}
if ((int) $d['user_id'] !== (int) $user['id']) {
    Audit::log('application.document_viewed', 'application_document', (string) $d['id'], '', (int) $user['id']);
}
header('Content-Type: ' . $d['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="document-' . (int) $d['id'] . '.' . pathinfo($d['stored_name'], PATHINFO_EXTENSION) . '"');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: private, no-store');
readfile($path);
