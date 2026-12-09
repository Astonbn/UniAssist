<?php
/**
 * PHP <-> Flask integration tests.   Run from the project folder:   php tests/php_integration_test.php
 *
 * Needs: MySQL running with the uniassist database (migrations applied) and, for the "real" scenarios,
 * the real Flask service on 127.0.0.1:5001 with a trained model. Failure scenarios (timeout, invalid
 * JSON, unknown intent ...) use tests/stub_ml_service.php, a test-only fake server. Nothing is written
 * to your logs: every scenario runs inside a transaction that is rolled back.
 */
$root = dirname(__DIR__);
$token = getenv('UA_TOKEN') ?: 'change-this-ml-token';
$pass = 0;
$fail = array();
function check($cond, $msg) { global $pass, $fail; if ($cond) { $pass++; } else { $fail[] = $msg; echo "FAIL: $msg\n"; } }

function run_scenario($root, $scenario, $port, array $messages, $stub = null)
{
    $proc = null;
    if ($stub !== null) {
        $proc = proc_open(array(PHP_BINARY, '-S', '127.0.0.1:' . $port, $root . '/tests/stub_ml_service.php'), array(1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $pipes, $root, array('UA_STUB' => $stub, 'PATH' => getenv('PATH')));
        for ($i = 0; $i < 50; $i++) {   // wait until the stub server accepts connections (up to ~5 s)
            $sock = @fsockopen('127.0.0.1', $port, $en, $es, 0.2);
            if ($sock) { fclose($sock); break; }
            usleep(100000);
        }
    }
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tests/php_scenario.php') . ' ' . escapeshellarg($scenario) . ' ' . (int) $port . ' ' . escapeshellarg(json_encode($messages));
    $raw = shell_exec('UA_TOKEN=' . escapeshellarg(getenv('UA_TOKEN') ?: 'change-this-ml-token') . ' ' . $cmd . ' 2>/dev/null');
    if ($proc) { proc_terminate($proc); proc_close($proc); }
    $d = json_decode((string) $raw, true);
    if (!is_array($d)) { echo "Scenario $scenario produced invalid output: " . substr((string) $raw, 0, 300) . "\n"; return array(); }
    return $d;
}

$msgs = function () { return array(array('text' => 'how can i enrol for my semester'), array('text' => 'banana pancake recipe')); };
$first = 'how can i enrol for my semester';
$vague = 'something vague about money';

// ---------- REAL Flask service ----------
$r = run_scenario($root, 'real', 5001, array(
    array('text' => $first), array('text' => 'my results are missing'), array('text' => 'banana pancake recipe'),
    array('text' => 'view calendar'), array('text' => 'hello'), array('text' => 'yes', 'ctx' => array('category_id' => 1)),
    array('text' => 'do hostels have wifi on campus'),
    array('text' => 'who won the world cup last year'), array('text' => 'i already did that'), array('text' => 'thank you so much for your help'),
    array('text' => 'my situation is complicated'), array('text' => 'blorp', 'ctx' => array('category_id' => 2)), array('text' => 'Tuition Fees'),
));
check(isset($r[$first]) && $r[$first]['log']['method'] === 'ml' && (int) $r[$first]['category'] === 1, 'real: paraphrase answered by ML in category Registration');
check(isset($r[$first]) && $r[$first]['options'] > 0, 'real: ML answer still carries follow-up options (context preserved)');
check(isset($r[$first]) && (int) $r[$first]['log']['ml_accepted'] === 1 && $r[$first]['log']['ml_confidence'] >= 0.5 && $r[$first]['log']['ml_intent'] === 'registration', 'real: prediction logged (intent, confidence, accepted)');
check(isset($r['my results are missing']) && (int) $r['my results are missing']['category'] === 6, 'real: missing results -> Examination category');
check(isset($r['banana pancake recipe']) && $r['banana pancake recipe']['matched'] === false && $r['banana pancake recipe']['log']['ml_status'] === 'ok' && strpos($r['banana pancake recipe']['reply'], 'outside what I can help') !== false, 'real: off-topic question -> polite scope explanation (not the old "I could not find an answer")');
check(isset($r['who won the world cup last year']) && strpos($r['who won the world cup last year']['reply'], 'outside what I can help') !== false, 'real: second off-topic question handled the same way');
check(isset($r['i already did that']) && strpos($r['i already did that']['reply'], 'sorry that didn') !== false && $r['i already did that']['matched'] === true, 'real: "i already did that" -> helpful not-resolved reply');
check(isset($r['thank you so much for your help']) && stripos($r['thank you so much for your help']['reply'], 'welcome') !== false, 'real: thanks -> friendly reply');
check(isset($r['my situation is complicated']) && in_array('View Main Menu', $r['my situation is complicated']['titles'], true) && strpos($r['my situation is complicated']['reply'], 'Did you mean') !== false, 'real: unsure question -> did-you-mean topic buttons');
check(isset($r['blorp']) && strpos($r['blorp']['reply'], 'Tuition Fees') !== false && $r['blorp']['category'] === 2, 'real: unknown text inside a topic -> context-aware reply that keeps the topic');
check(isset($r['Tuition Fees']) && (int) $r['Tuition Fees']['category'] === 2 && $r['Tuition Fees']['log']['method'] === 'rule', 'real: topic name (did-you-mean button) opens that topic deterministically');
check(isset($r['view calendar']) && $r['view calendar']['log']['method'] === 'rule' && $r['view calendar']['log']['ml_status'] === 'skipped', 'real: follow-up button text handled by rules, ML not consulted');
check(isset($r['hello']) && $r['hello']['log']['method'] === 'rule' && $r['hello']['category'] === null, 'real: greeting by rule, context cleared (General)');
check(isset($r['yes']) && $r['yes']['log']['ml_status'] === 'skipped' && $r['yes']['matched'] === true, 'real: "yes" continuation is deterministic');
check(isset($r['do hostels have wifi on campus']) && (int) $r['do hostels have wifi on campus']['category'] === 5 && $r['do hostels have wifi on campus']['matched'], 'real: question with no keyword rule still answered via intent default rule');

// ---------- Failure scenarios: the chatbot must keep answering with rules ----------
$cases = array(
    array('down', 59999, null, 'unavailable', 'service not running'),
    array('timeout', 59101, 'timeout', 'unavailable', 'service timeout'),
    array('badjson', 59102, 'badjson', 'error', 'invalid JSON'),
    array('http500', 59103, 'http500', 'error', 'HTTP 500'),
    array('http503', 59104, 'http503', 'unavailable', 'model not trained (503)'),
    array('bad_values', 59105, 'bad_values', 'error', 'confidence out of range'),
    array('bad_intent_chars', 59106, 'bad_intent_chars', 'error', 'malformed intent label'),
    array('missing_flag', 59107, 'missing_flag', 'error', 'accepted flag missing'),
    array('disabled', 59999, null, 'disabled', 'ML switched off'),
    array('badtoken', 5001, null, 'error', 'wrong API token (401)'),
);
foreach ($cases as $c) {
    $r = run_scenario($root, $c[0], $c[1], $msgs(), $c[2]);
    $a = isset($r[$first]) ? $r[$first] : null;
    check($a !== null && $a['reply_len'] > 10, $c[4] . ': chatbot still replies');
    check($a !== null && $a['log']['ml_status'] === $c[3], $c[4] . ': ml_status = ' . $c[3] . ' (got ' . ($a ? $a['log']['ml_status'] : 'none') . ')');
    check($a !== null && in_array($a['log']['method'], array('rule', 'fallback'), true), $c[4] . ': answered by the rule engine');
    if ($c[0] === 'timeout') { check($a !== null && $a['secs'] < 4, 'timeout: gave up quickly (' . ($a ? $a['secs'] : '?') . 's)'); }
}

// ---------- model answers that must not be trusted ----------
$r = run_scenario($root, 'unknown_intent', 59108, array(array('text' => $vague)), 'unknown_intent');
check(isset($r[$vague]) && $r[$vague]['log']['ml_status'] === 'unmapped' && $r[$vague]['log']['method'] !== 'ml', 'unknown predicted intent is ignored (unmapped)');
$r = run_scenario($root, 'flag_lies', 59109, array(array('text' => $vague)), 'flag_lies');
check(isset($r[$vague]) && (int) $r[$vague]['log']['ml_accepted'] === 0 && $r[$vague]['log']['method'] !== 'ml', 'PHP re-checks the threshold itself (accepted=true but 0.30 < 0.80)');
$r = run_scenario($root, 'lowconf', 59110, array(array('text' => $vague)), 'lowconf');
check(isset($r[$vague]) && (int) $r[$vague]['log']['ml_accepted'] === 0 && in_array($r[$vague]['log']['method'], array('rule_secondary', 'fallback'), true), 'low confidence -> rule matcher / fallback, logged as rejected');
$r = run_scenario($root, 'high_conf', 59111, array(array('text' => $vague)), 'high_conf');
check(isset($r[$vague]) && $r[$vague]['log']['method'] === 'ml' && (int) $r[$vague]['category'] === 2 && $r[$vague]['options'] > 0, 'high-confidence intent -> response + options retrieved from MySQL (Tuition Fees)');

echo "\n$pass checks passed, " . count($fail) . " failed.\n";
exit(count($fail) ? 1 : 0);
