<?php
/**
 * TEST-ONLY fake ML service used to simulate failures that cannot be triggered safely on the real
 * Flask service (timeout, invalid JSON, HTTP 500, an intent the application does not know ...).
 * It is never used by the application itself. Started by php_integration_test.php:
 *   UA_STUB=<scenario> php -S 127.0.0.1:<port> tests/stub_ml_service.php
 */
$scenario = getenv('UA_STUB') ?: 'timeout';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if ($path !== '/predict') { echo json_encode(array('success' => true)); return; }

$ok = function ($intent, $conf, $accepted, $thr = 0.8) {
    return json_encode(array('success' => true, 'intent' => $intent, 'confidence' => $conf, 'threshold' => $thr, 'accepted' => $accepted,
        'model_version' => 'stub', 'top_predictions' => array(array('intent' => $intent, 'confidence' => $conf))));
};
switch ($scenario) {
    case 'timeout':        sleep(6); echo $ok('registration', 0.9, true); break;
    case 'badjson':        echo '<html>not json</html>'; break;
    case 'http500':        http_response_code(500); echo json_encode(array('success' => false, 'error' => 'boom')); break;
    case 'http503':        http_response_code(503); echo json_encode(array('success' => false, 'error' => 'The model is not available.')); break;
    case 'unknown_intent': echo $ok('hack_the_planet', 0.99, true); break;
    case 'bad_intent_chars': echo $ok('x; DROP TABLE', 0.99, true); break;
    case 'bad_values':     echo $ok('registration', 7.5, true); break;
    case 'lowconf':        echo $ok('tuition_fees', 0.41, false); break;
    case 'flag_lies':      echo $ok('tuition_fees', 0.30, true); break;          // says "accepted" although 0.30 < threshold 0.80
    case 'high_conf':      echo $ok('tuition_fees', 0.95, true); break;
    case 'missing_flag':   echo json_encode(array('success' => true, 'intent' => 'registration', 'confidence' => 0.9, 'threshold' => 0.8)); break;
    default:               http_response_code(404); echo '{}';
}
