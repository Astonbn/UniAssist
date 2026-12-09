<?php
/**
 * POST /api/chat.php
 * Body (JSON): { "message": "How do I register?", "context": { "category_id": 1, "rule_id": 3 } }
 * Returns JSON: { ok, matched, reply, options[], context{} }
 */

require_once __DIR__ . '/../app/bootstrap.php';       // loads config, helpers and the UMS classes (login session, permissions)
require_once __DIR__ . '/../includes/chat_service.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    json_response(array('ok' => false, 'error' => 'Method not allowed. Use POST.'), 405);
}

$raw = file_get_contents('php://input', false, null, 0, 8192);
$data = json_decode($raw === false ? '' : $raw, true);

if (!is_array($data) || !isset($data['message']) || !is_string($data['message'])) {
    json_response(array('ok' => false, 'error' => 'Invalid request. A "message" text is required.'), 400);
}

$message = trim($data['message']);
if ($message === '' || !mb_check_encoding($message, 'UTF-8')) {
    json_response(array('ok' => false, 'error' => 'Please type a message.'), 400);
}
if (mb_strlen($message, 'UTF-8') > 300) {
    json_response(array('ok' => false, 'error' => 'Your message is too long. Please keep it under 300 characters.'), 400);
}

$context = array('category_id' => null, 'rule_id' => null);
if (isset($data['context']) && is_array($data['context'])) {
    foreach (array('category_id', 'rule_id') as $key) {
        if (isset($data['context'][$key]) && (is_int($data['context'][$key]) || ctype_digit((string) $data['context'][$key]))) {
            $context[$key] = (int) $data['context'][$key];
        }
    }
}

try {
    // Personal questions ("what is my fee balance?") and navigation ("open my results") are answered from the logged-in user's own records.
    // Everything else, and every how-to question, goes to the existing rule + ML chatbot unchanged.
    $personal = \UniAssist\Modules\Assistant::answer($message);
    if ($personal !== null) {
        log_interaction(db(), 'personal question ' . $personal['topic'], null, null, true, array('method' => 'personal'));
        json_response(array(
            'ok' => true,
            'matched' => true,
            'reply' => $personal['reply'],
            'options' => $personal['options'],
            'actions' => $personal['actions'],
            'private' => !empty($personal['private']),
            'context' => array('category_id' => null, 'rule_id' => null),
        ));
    }
    $response = handle_chat_message(db(), $message, $context);
    json_response($response);
} catch (Exception $ex) {
    error_log('UniAssist chat error: ' . $ex->getMessage());
    json_response(array(
        'ok' => false,
        'error' => 'The assistant is temporarily unavailable. Please try again in a moment.',
    ), 500);
}
