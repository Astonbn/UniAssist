<?php
/**
 * UniAssist - shared helper functions (escaping, JSON, validation, flash messages).
 */

const UNIASSIST_INFO_SETTING   = 'Chatbot Setting';
const UNIASSIST_INFO_SUGGESTED = 'Suggested Question';
const UNIASSIST_GENERAL_CATEGORY = 'General';

const UNIASSIST_DEFAULT_WELCOME = "Hello. Welcome to Mukuni University. I am the university information assistant and I can help you find information about registration, fees, admissions, accommodation, academic calendars, examinations and other student services. What would you like help with today?";
const UNIASSIST_DEFAULT_FALLBACK = "I'm sorry, I couldn't find an answer to your question in my information database. You can try asking about registration, tuition fees, admissions, accommodation, examinations, academic calendars, library services or student support.";

/** HTML-escape a value for safe output (XSS protection). */
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Send a JSON response and stop. */
function json_response(array $data, $status = 200)
{
    http_response_code((int) $status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Common security headers for HTML pages. */
function send_security_headers()
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; "
        . "style-src 'self' 'unsafe-inline'; "
        . "font-src 'self' data:; "
        . "script-src 'self'; img-src 'self' data:; connect-src 'self'; "
        . "frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
}

/** Redirect and stop. */
function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

/**
 * Normalise text for matching: lowercase, remove apostrophes, replace every
 * other punctuation mark with a space, collapse whitespace.
 * (The JavaScript engine uses the same rules in TextUtils.normalize.)
 */
function normalize_text($text)
{
    $text = mb_strtolower((string) $text, 'UTF-8');
    $text = str_replace(array("'", "\u{2019}", "\u{2018}", '`'), '', $text);
    $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
    if ($clean === null) {
        $clean = '';
    }
    $clean = preg_replace('/\s+/u', ' ', $clean);
    return trim($clean === null ? '' : $clean);
}

/* ------------------------------------------------------------------ */
/* Flash messages                                                      */
/* ------------------------------------------------------------------ */

function set_flash($type, $message)
{
    $_SESSION['flash'] = array('type' => $type, 'message' => $message);
}

function get_flash()
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/* ------------------------------------------------------------------ */
/* Request input helpers                                               */
/* ------------------------------------------------------------------ */

/** Trimmed string from $_POST (no HTML stripping here; output is always escaped). */
function post_str($key, $maxLength = 255)
{
    $value = isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
    $value = str_replace("\0", '', $value);
    if (mb_strlen($value, 'UTF-8') > $maxLength) {
        $value = mb_substr($value, 0, $maxLength, 'UTF-8');
    }
    return $value;
}

function post_int($key, $default = 0)
{
    if (!isset($_POST[$key]) || !is_string($_POST[$key])) {
        return $default;
    }
    $filtered = filter_var($_POST[$key], FILTER_VALIDATE_INT);
    return $filtered === false ? $default : (int) $filtered;
}

function get_int($key, $default = 0)
{
    if (!isset($_GET[$key]) || !is_string($_GET[$key])) {
        return $default;
    }
    $filtered = filter_var($_GET[$key], FILTER_VALIDATE_INT);
    return $filtered === false ? $default : (int) $filtered;
}

function get_str($key, $maxLength = 255)
{
    $value = isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : '';
    if (mb_strlen($value, 'UTF-8') > $maxLength) {
        $value = mb_substr($value, 0, $maxLength, 'UTF-8');
    }
    return $value;
}

/** True when the string is a real calendar date in Y-m-d format. */
function is_valid_date($date)
{
    $d = DateTime::createFromFormat('Y-m-d', (string) $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

/** Mask emails and long digit sequences before anything is logged. */
function anonymise_text($text)
{
    $text = preg_replace('/[^\s@]+@[^\s@]+\.[^\s@]+/u', '[email]', (string) $text);
    $text = preg_replace('/\d{5,}/', '[number]', (string) $text);
    return (string) $text;
}

/** Institution name from system settings (works on the standalone chatbot pages too). */
function inst_name()
{
    static $n = null;
    if ($n === null) {
        $n = 'Mukuni University';
        try {
            $st = db()->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'institution_name'");
            $st->execute();
            $v = $st->fetchColumn();
            if (is_string($v) && trim($v) !== '') {
                $n = trim($v);
            }
        } catch (Exception $ex) {
        }
    }
    return $n;
}

/** Raw system setting value ('' when missing); usable on the standalone chatbot pages. */
function setting_value($key)
{
    try {
        $st = db()->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ?');
        $st->execute(array($key));
        $v = $st->fetchColumn();
        return is_string($v) ? trim($v) : '';
    } catch (Exception $ex) {
        return '';
    }
}
