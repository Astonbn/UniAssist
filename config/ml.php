<?php
/**
 * UniAssist - connection settings for the Python ML service (Flask).
 *
 * The service runs separately (python app.py) on 127.0.0.1:5001 - never on Apache's ports.
 * The confidence threshold is NOT set here: it lives in ml/config.py (one place only) and the
 * service sends it back with every prediction.
 */

// Turn the machine-learning layer off completely (the chatbot then works exactly as the original
// rule-based version). Everything below is ignored when this is false.
if (!defined('ML_ENABLED'))   { define('ML_ENABLED', true); }

// Address of the Flask service. Keep it on localhost.
if (!defined('ML_API_URL'))   { define('ML_API_URL', 'http://127.0.0.1:5001'); }

// Shared secret. MUST be identical to UNIASSIST_ML_TOKEN / API_TOKEN in ml/config.py. CHANGE IT.
if (!defined('ML_API_TOKEN')) { define('ML_API_TOKEN', 'change-this-ml-token'); }

// Seconds to wait for a prediction before giving up and using the rules (keep it short).
if (!defined('ML_TIMEOUT'))         { define('ML_TIMEOUT', 3); }
if (!defined('ML_CONNECT_TIMEOUT')) { define('ML_CONNECT_TIMEOUT', 1); }

// After the service fails, skip it for this many seconds so students are not kept waiting.
if (!defined('ML_COOLDOWN_SECONDS')) { define('ML_COOLDOWN_SECONDS', 15); }

// A rule whose priority is at least this value always wins over the model
// (safety rules such as the counselling/crisis rule use priority 20).
if (!defined('ML_RULE_OVERRIDE_PRIORITY')) { define('ML_RULE_OVERRIDE_PRIORITY', 10); }
