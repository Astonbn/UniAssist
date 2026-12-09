<?php
/** JSON status for the ML overview page (admin only, read-only). */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ml_client.php';
require_admin();

$train = MlClient::trainStatus();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
echo json_encode(array(
    'reachable' => $train['status'] === 'ok',
    'train'     => $train['status'] === 'ok' ? array(
        'state'   => isset($train['data']['state']) ? (string) $train['data']['state'] : 'idle',
        'message' => isset($train['data']['message']) ? (string) $train['data']['message'] : '',
        'log'     => isset($train['data']['log']) && is_array($train['data']['log']) ? array_map('strval', $train['data']['log']) : array(),
    ) : null,
), JSON_UNESCAPED_UNICODE);
