<?php
/**
 * UniAssist - client for the Python ML service (Flask REST API).
 *
 * THE ONLY FILE that talks to Flask. It sends JSON over HTTP, handles timeouts, bad status codes,
 * invalid JSON and an unavailable service, and validates everything that comes back, so the rest of
 * the application only ever sees a small, checked array. The model never returns answer text.
 */

require_once __DIR__ . '/../config/ml.php';

class MlClient
{
    const INTENT_PATTERN = '/^[a-z][a-z0-9_]{0,59}$/';

    /* ------------------------------------------------------------------ */
    /* Prediction (student-facing path)                                    */
    /* ------------------------------------------------------------------ */

    /**
     * Classify one message.
     *
     * @return array {
     *   status: ok | disabled | unavailable | error,
     *   intent, confidence, threshold, accepted, model_version, top[]   (only when status = ok)
     *   error                                                            (otherwise)
     * }
     */
    public static function predict($message, $respectCooldown = true)
    {
        if (!ML_ENABLED) {
            return array('status' => 'disabled', 'error' => 'Machine learning is switched off in config/ml.php.');
        }
        if ($respectCooldown && self::inCooldown()) {
            return array('status' => 'unavailable', 'error' => 'The ML service did not respond recently; skipped for a few seconds.');
        }

        $res = self::request('POST', '/predict', array('message' => (string) $message), true);
        if ($res['status'] !== 'ok') {
            if ($res['status'] === 'unavailable') {
                self::startCooldown();
            }
            return $res;
        }

        $d = $res['data'];
        $intent = isset($d['intent']) && is_string($d['intent']) ? $d['intent'] : '';
        $confidence = isset($d['confidence']) && is_numeric($d['confidence']) ? (float) $d['confidence'] : -1.0;
        $threshold = isset($d['threshold']) && is_numeric($d['threshold']) ? (float) $d['threshold'] : -1.0;

        if (empty($d['success']) || !preg_match(self::INTENT_PATTERN, $intent)
            || $confidence < 0.0 || $confidence > 1.0 || $threshold <= 0.0 || $threshold > 1.0
            || !array_key_exists('accepted', $d) || !is_bool($d['accepted'])) {
            return array('status' => 'error', 'error' => 'The ML service returned an unexpected response.');
        }

        $top = array();
        if (isset($d['top_predictions']) && is_array($d['top_predictions'])) {
            foreach (array_slice($d['top_predictions'], 0, 5) as $t) {
                if (is_array($t) && isset($t['intent'], $t['confidence']) && is_string($t['intent'])
                    && preg_match(self::INTENT_PATTERN, $t['intent']) && is_numeric($t['confidence'])) {
                    $top[] = array('intent' => $t['intent'], 'confidence' => max(0.0, min(1.0, (float) $t['confidence'])));
                }
            }
        }

        return array(
            'status'        => 'ok',
            'intent'        => $intent,
            'confidence'    => $confidence,
            'threshold'     => $threshold,
            // PHP re-checks the threshold itself: both the flag and the numbers must agree.
            'accepted'      => $d['accepted'] === true && $confidence >= $threshold,
            'model_version' => isset($d['model_version']) && is_scalar($d['model_version']) ? substr((string) $d['model_version'], 0, 20) : null,
            'reason'        => isset($d['reason']) && is_string($d['reason']) ? substr($d['reason'], 0, 40) : null,
            'top'           => $top,
        );
    }

    /* ------------------------------------------------------------------ */
    /* Administration helpers (never called while a student is chatting)   */
    /* ------------------------------------------------------------------ */

    public static function health()
    {
        return self::request('GET', '/health', null, false);
    }

    public static function modelInfo()
    {
        return self::request('GET', '/model-info', null, false);
    }

    public static function evaluation()
    {
        return self::request('GET', '/evaluation', null, false);
    }

    public static function versions()
    {
        return self::request('GET', '/versions', null, false);
    }

    public static function trainStatus()
    {
        return self::request('GET', '/train-status', null, false);
    }

    /** @param string $source csv | db | both (fixed allow-list; nothing else is ever sent) */
    public static function startTraining($source)
    {
        if (!in_array($source, array('csv', 'db', 'both'), true)) {
            return array('status' => 'error', 'error' => 'Invalid training source.');
        }
        return self::request('POST', '/train', array('source' => $source), true);
    }

    public static function reload()
    {
        return self::request('POST', '/reload', array(), true);
    }

    /* ------------------------------------------------------------------ */
    /* Transport                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * @return array status ok|unavailable|error, plus data (decoded JSON) on ok, or error text.
     *               'http' holds the HTTP status when one was received.
     */
    private static function request($method, $path, $body, $auth)
    {
        $url = rtrim(ML_API_URL, '/') . $path;
        $headers = array('Accept: application/json');
        $payload = null;
        if ($body !== null) {
            $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            $headers[] = 'Content-Type: application/json';
        }
        if ($auth) {
            $headers[] = 'X-UniAssist-Token: ' . ML_API_TOKEN;
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_CONNECTTIMEOUT => (int) ML_CONNECT_TIMEOUT,
                CURLOPT_TIMEOUT        => (int) ML_TIMEOUT,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_MAXFILESIZE    => 2 * 1024 * 1024,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            ));
            if ($payload !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            }
            $raw = curl_exec($ch);
            $errno = curl_errno($ch);
            $http = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($raw === false || $errno !== 0) {
                // 7 = could not connect, 28 = timeout, 6 = could not resolve host, 52/56 = empty / reset
                error_log('UniAssist ML transport error (curl ' . $errno . ') for ' . $path);
                return array('status' => 'unavailable', 'error' => 'The ML service is not reachable (is "python app.py" running?).');
            }
        } else {
            $opts = array('http' => array(
                'method'        => $method,
                'header'        => implode("\r\n", $headers),
                'timeout'       => (float) ML_TIMEOUT,
                'ignore_errors' => true,
            ));
            if ($payload !== null) {
                $opts['http']['content'] = $payload;
            }
            $raw = @file_get_contents($url, false, stream_context_create($opts));
            $http = 0;
            if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
                $http = (int) $m[1];
            }
            if ($raw === false || $http === 0) {
                error_log('UniAssist ML transport error (stream) for ' . $path);
                return array('status' => 'unavailable', 'error' => 'The ML service is not reachable (is "python app.py" running?).');
            }
        }

        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            return array('status' => 'error', 'http' => $http, 'error' => 'The ML service returned invalid JSON.');
        }
        if ($http === 503) {
            return array('status' => 'unavailable', 'http' => $http, 'data' => $data, 'error' => isset($data['error']) ? (string) $data['error'] : 'Model not available.');
        }
        if ($http < 200 || $http >= 300) {
            return array('status' => 'error', 'http' => $http, 'data' => $data, 'error' => isset($data['error']) ? (string) $data['error'] : ('ML service error (HTTP ' . $http . ').'));
        }
        return array('status' => 'ok', 'http' => $http, 'data' => $data);
    }

    /* ---- short cool-down after a failure (a file in the system temp folder) ---- */

    private static function flagPath()
    {
        return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'uniassist_ml_down_' . substr(md5(__DIR__), 0, 8) . '.flag';
    }

    private static function inCooldown()
    {
        $f = self::flagPath();
        return ML_COOLDOWN_SECONDS > 0 && is_file($f) && (time() - (int) @filemtime($f)) < ML_COOLDOWN_SECONDS;
    }

    private static function startCooldown()
    {
        if (ML_COOLDOWN_SECONDS > 0) {
            @touch(self::flagPath());
        }
    }

    public static function clearCooldown()
    {
        @unlink(self::flagPath());
    }
}
