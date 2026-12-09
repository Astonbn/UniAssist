<?php
/** Child process of php_integration_test.php: runs messages through the real chat service and prints JSON. */
$scenario = $argv[1];
$port = (int) $argv[2];
define('ML_API_URL', 'http://127.0.0.1:' . $port);
define('ML_TIMEOUT', 1);
define('ML_CONNECT_TIMEOUT', 1);
define('ML_COOLDOWN_SECONDS', 0);
if ($scenario === 'disabled') { define('ML_ENABLED', false); }
if ($scenario === 'real') { define('ML_API_TOKEN', getenv('UA_TOKEN') ?: 'change-this-ml-token'); }
if ($scenario === 'badtoken') { define('ML_API_TOKEN', 'definitely-wrong'); }

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/chat_service.php';

$pdo = db();
$pdo->beginTransaction();                 // everything the chat service logs is rolled back at the end
$messages = json_decode($argv[3], true);
$out = array();
foreach ($messages as $m) {
    $t = microtime(true);
    $r = handle_chat_message($pdo, $m['text'], isset($m['ctx']) ? $m['ctx'] : array());
    $log = $pdo->query('SELECT method, ml_intent, ml_confidence, ml_accepted, ml_status FROM chatbot_logs ORDER BY id DESC LIMIT 1')->fetch();
    $out[$m['text']] = array(
        'matched' => $r['matched'], 'rule_id' => $r['context']['rule_id'], 'category' => $r['context']['category_id'],
        'options' => count($r['options']), 'reply_len' => strlen($r['reply']), 'reply' => substr(strip_tags($r['reply']), 0, 160), 'titles' => array_column($r['options'], 'title'), 'secs' => round(microtime(true) - $t, 2), 'log' => $log,
    );
}
$pdo->rollBack();
echo json_encode($out);
