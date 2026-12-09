<?php
/** Serves a profile photo to people allowed to see it. Never public. */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\Avatar;

$user = Auth::requireLogin();
$id = get_int('id');
if ($id <= 0 || !Avatar::canView((int) $user['id'], $id) || !Avatar::exists($id)) {
    http_response_code(404);
    exit;
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize(Avatar::path($id)));
header('Cache-Control: private, max-age=300');
header('X-Content-Type-Options: nosniff');
readfile(Avatar::path($id));
