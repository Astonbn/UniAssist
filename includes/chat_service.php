<?php
/**
 * UniAssist - chat service.
 *
 * Everything the chatbot needs from the database lives here. Every query uses
 * prepared statements. The optional ML service only classifies a message into a topic (intent); every answer text comes from MySQL.
 */

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/matcher.php';
require_once __DIR__ . '/ml_client.php';

const UNIASSIST_YES_WORDS = array('yes', 'yeah', 'yep', 'yup', 'sure', 'ok', 'okay', 'yes please', 'please do', 'go ahead');

/** Options offered after the fallback message. Values are matched by rules in the "General" category. */
function fallback_options()
{
    return array(
        array('title' => 'Browse Student Services', 'value' => 'browse student services'),
        array('title' => 'View Main Menu', 'value' => 'view main menu'),
        array('title' => 'Contact University Support', 'value' => 'contact university support'),
    );
}

/** Service cards: every category except the hidden "General" one. */
function fetch_services(PDO $pdo)
{
    $stmt = $pdo->prepare('SELECT id, category_name, description, icon FROM chatbot_categories WHERE category_name <> ? ORDER BY id');
    $stmt->execute(array(UNIASSIST_GENERAL_CATEGORY));
    return $stmt->fetchAll();
}

function fetch_setting(PDO $pdo, $title, $default)
{
    $stmt = $pdo->prepare('SELECT content FROM university_information WHERE information_category = ? AND title = ? LIMIT 1');
    $stmt->execute(array(UNIASSIST_INFO_SETTING, $title));
    $row = $stmt->fetch();
    return ($row && trim($row['content']) !== '') ? $row['content'] : $default;
}

function fetch_suggested_questions(PDO $pdo)
{
    $stmt = $pdo->prepare('SELECT title FROM university_information WHERE information_category = ? ORDER BY id');
    $stmt->execute(array(UNIASSIST_INFO_SUGGESTED));
    $list = array();
    foreach ($stmt->fetchAll() as $row) {
        $list[] = $row['title'];
    }
    return $list;
}

function fetch_active_rules(PDO $pdo)
{
    $stmt = $pdo->query('SELECT id, category_id, keyword, response, priority FROM chatbot_rules WHERE is_active = 1');
    return $stmt->fetchAll();
}

function fetch_options(PDO $pdo, $categoryId)
{
    $stmt = $pdo->prepare('SELECT option_title, option_value FROM chatbot_options WHERE category_id = ? ORDER BY id');
    $stmt->execute(array((int) $categoryId));
    $options = array();
    foreach ($stmt->fetchAll() as $row) {
        $options[] = array('title' => $row['option_title'], 'value' => $row['option_value']);
    }
    return $options;
}

/* ------------------------------------------------------------------ */
/* Placeholders inside rule responses                                  */
/*   {{calendar}}              all calendar events                     */
/*   {{calendar:exam|break}}   events whose name contains any term     */
/*   {{contacts}}              all department contacts                 */
/*   {{contact:Finance}}       contacts whose name contains the term   */
/*   {{info:Some Title}}       content of a university_information row */
/* ------------------------------------------------------------------ */

function expand_placeholders(PDO $pdo, $text)
{
    $cache = array();

    return preg_replace_callback(
        '/\{\{\s*(calendar|contacts|contact|info)\s*(?::\s*([^}]*?))?\s*\}\}/i',
        function ($m) use ($pdo, &$cache) {
            $type = strtolower($m[1]);
            $arg = isset($m[2]) ? trim($m[2]) : '';
            try {
                if ($type === 'calendar') {
                    if (!isset($cache['calendar'])) {
                        $cache['calendar'] = $pdo->query('SELECT event_name, event_date FROM academic_calendar ORDER BY event_date ASC, id ASC')->fetchAll();
                    }
                    return render_calendar($cache['calendar'], $arg);
                }
                if ($type === 'contacts' || $type === 'contact') {
                    if (!isset($cache['contacts'])) {
                        $cache['contacts'] = $pdo->query('SELECT department_name, email, phone, office_location FROM department_contacts ORDER BY id')->fetchAll();
                    }
                    return render_contacts($cache['contacts'], $type === 'contacts' ? '' : $arg);
                }
                $stmt = $pdo->prepare('SELECT content FROM university_information WHERE title = ? LIMIT 1');
                $stmt->execute(array($arg));
                $row = $stmt->fetch();
                if ($row) {
                    return trim($row['content']);
                }
                return 'This information is not available yet. Please consult the official university sources.';
            } catch (Exception $ex) {
                error_log('UniAssist placeholder error: ' . $ex->getMessage());
                return 'This information is temporarily unavailable.';
            }
        },
        (string) $text
    );
}

function render_calendar(array $events, $filter)
{
    $terms = array();
    foreach (explode('|', $filter) as $t) {
        $t = mb_strtolower(trim($t), 'UTF-8');
        if ($t !== '') {
            $terms[] = $t;
        }
    }

    $lines = array();
    foreach ($events as $ev) {
        if (!empty($terms)) {
            $name = mb_strtolower($ev['event_name'], 'UTF-8');
            $hit = false;
            foreach ($terms as $t) {
                if (mb_strpos($name, $t, 0, 'UTF-8') !== false) {
                    $hit = true;
                    break;
                }
            }
            if (!$hit) {
                continue;
            }
        }
        $ts = strtotime($ev['event_date']);
        $date = $ts ? date('j M Y', $ts) : $ev['event_date'];
        $lines[] = '- **' . $date . '** - ' . $ev['event_name'];
    }

    if (empty($lines)) {
        return "No matching dates are available at the moment. Please consult the official university academic calendar.";
    }
    return implode("\n", $lines);
}

function render_contacts(array $contacts, $filter)
{
    $filter = mb_strtolower(trim($filter), 'UTF-8');
    $blocks = array();
    foreach ($contacts as $c) {
        if ($filter !== '' && mb_strpos(mb_strtolower($c['department_name'], 'UTF-8'), $filter, 0, 'UTF-8') === false) {
            continue;
        }
        $lines = array();
        if ($c['email'] !== '') {
            $lines[] = 'Email: ' . $c['email'];
        }
        if ($c['phone'] !== '') {
            $lines[] = 'Phone: ' . $c['phone'];
        }
        if ($c['office_location'] !== '') {
            $lines[] = 'Location: ' . $c['office_location'];
        }
        if ($lines) {   // an office with no details is left out instead of shown empty
            array_unshift($lines, '**' . $c['department_name'] . '**');
            $blocks[] = implode("\n", $lines);
        }
    }
    if (empty($blocks)) {
        // Fall back to the university's own contact details from System settings (only values that are filled in)
        $map = array('Address' => 'contact_address', 'Telephone' => 'contact_phone', 'Email' => 'contact_email', 'Admissions telephone' => 'contact_phone_admissions',
            'Admissions email' => 'contact_email_admissions', 'Finance email' => 'contact_email_finance', 'Registrar email' => 'contact_email_registrar', 'Office hours' => 'contact_hours');
        $lines = array();
        foreach ($map as $label => $key) {
            $v = setting_value($key);
            if ($v !== '') {
                $lines[] = $label . ': ' . $v;
            }
        }
        if ($lines) {
            return '**' . inst_name() . "**\n" . implode("\n", $lines);
        }
        return 'Contact details have not been added yet. Please visit the university main office.';
    }
    return implode("\n\n", $blocks);
}

/* ------------------------------------------------------------------ */
/* Logging (anonymous: no IP address, no session, masked numbers/emails) */
/* ------------------------------------------------------------------ */

/**
 * @param array|null $meta optional ML details: method, ml_intent, ml_confidence, ml_accepted, ml_status
 *                         (stored in the extra chatbot_logs columns added by migration 001; if the migration
 *                          has not been run yet the original columns are used, so nothing breaks)
 */
function log_interaction(PDO $pdo, $rawMessage, $ruleId, $categoryId, $matched, $meta = null)
{
    static $extended = null;   // null = unknown, true/false after the first attempt
    try {
        $text = normalize_text(anonymise_text($rawMessage));
        if (mb_strlen($text, 'UTF-8') > 255) {
            $text = mb_substr($text, 0, 255, 'UTF-8');
        }
        if ($text === '') {
            return;
        }
        if ($extended !== false) {
            try {
                $m = is_array($meta) ? $meta : array();
                $stmt = $pdo->prepare('INSERT INTO chatbot_logs (message_text, rule_id, category_id, was_matched, method, ml_intent, ml_confidence, ml_accepted, ml_status)
                                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute(array(
                    $text, $ruleId, $categoryId, $matched ? 1 : 0,
                    isset($m['method']) ? $m['method'] : ($matched ? 'rule' : 'fallback'),
                    isset($m['ml_intent']) ? $m['ml_intent'] : null,
                    isset($m['ml_confidence']) ? round((float) $m['ml_confidence'], 4) : null,
                    isset($m['ml_accepted']) ? ($m['ml_accepted'] ? 1 : 0) : null,
                    isset($m['ml_status']) ? $m['ml_status'] : null,
                ));
                $extended = true;
                return;
            } catch (PDOException $ex) {
                if ($extended === true) {
                    throw $ex;           // columns exist, so this is a real error
                }
                $extended = false;       // migration not run yet: use the original table layout
            }
        }
        $stmt = $pdo->prepare('INSERT INTO chatbot_logs (message_text, rule_id, category_id, was_matched) VALUES (?, ?, ?, ?)');
        $stmt->execute(array($text, $ruleId, $categoryId, $matched ? 1 : 0));
    } catch (Exception $ex) {
        error_log('UniAssist logging error: ' . $ex->getMessage());
    }
}

/* ------------------------------------------------------------------ */
/* Hybrid decision: rules + supervised ML (TF-IDF + Logistic Regression) */
/* ------------------------------------------------------------------ */

/** Approved, active intents the model may predict: intent_name => category_id, default_rule_id. */
function fetch_ml_intents(PDO $pdo)
{
    try {
        $rows = $pdo->query('SELECT intent_name, category_id, default_rule_id FROM ml_intents WHERE is_active = 1')->fetchAll();
    } catch (Exception $ex) {          // migration not run yet
        return array();
    }
    $map = array();
    foreach ($rows as $r) {
        $map[$r['intent_name']] = array('category_id' => (int) $r['category_id'], 'default_rule_id' => $r['default_rule_id'] === null ? null : (int) $r['default_rule_id']);
    }
    return $map;
}

/** Normalised values of every follow-up button (+ the fallback buttons): clicking one is a structured interaction. */
function fetch_button_values(PDO $pdo)
{
    $values = array();
    foreach (fallback_options() as $o) {
        $values[normalize_text($o['value'])] = true;
    }
    try {
        foreach ($pdo->query('SELECT option_value FROM chatbot_options')->fetchAll() as $r) {
            $values[normalize_text($r['option_value'])] = true;
        }
    } catch (Exception $ex) {
    }
    return $values;
}

/**
 * Small talk the model groups under "general": thanks, goodbye, "that did not help", questions about the bot.
 * The patterns live in ml/data/conversation_patterns.json (shared with the Python tests).
 * Only consulted when no real topic was recognised, so a question such as "explain the fee structure" is never hijacked.
 * @return string thanks|goodbye|not_resolved|bot_identity|'' 
 */
function conversation_kind($message)
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = array('order' => array(), 'patterns' => array());
        $raw = @file_get_contents(__DIR__ . '/../ml/data/conversation_patterns.json');
        $json = $raw === false ? null : json_decode($raw, true);
        if (is_array($json) && isset($json['order'], $json['patterns'])) {
            $cfg = $json;
        }
    }
    $t = normalize_text($message);
    if ($t === '' || str_word_count($t) > 12) {
        return '';
    }
    foreach ($cfg['order'] as $kind) {
        if (isset($cfg['patterns'][$kind]) && @preg_match('/' . $cfg['patterns'][$kind] . '/i', $t) === 1) {
            return $kind;
        }
    }
    return '';
}

/** Reply for a small-talk kind or the off-topic case, from the editable "Chatbot Setting" entries. */
function conversation_reply(PDO $pdo, $kind)
{
    $map = array(
        'thanks'       => array('Thanks Message', "You're welcome! Is there anything else I can help you with?"),
        'goodbye'      => array('Goodbye Message', 'Goodbye, and good luck with your studies! Come back any time you have a question.'),
        'not_resolved' => array('Not Resolved Message', "I'm sorry that didn't help. Could you tell me a little more, using a few key words? If you would rather speak to a person, Student Affairs can help directly: {{contact:Student Affairs}}"),
        'bot_identity' => array('Bot Identity Message', "I am the " . inst_name() . " virtual student assistant. I'm a computer program, not a person, and I answer questions about studying here. What can I help you with?"),
        'out_of_scope' => array('Out Of Scope Message', "That one is outside what I can help with. I am the " . inst_name() . " student assistant, so I can only answer questions about studying here. What would you like to know?"),
    );
    return expand_placeholders($pdo, fetch_setting($pdo, $map[$kind][0], $map[$kind][1]));
}

/** Topic buttons ("Did you mean ...?") from the model's top predictions. Clicking one is a deterministic category match. */
function did_you_mean_options(PDO $pdo, $ml, $contextCategory)
{
    if (empty($ml['top']) || !is_array($ml['top'])) {
        return array();
    }
    $names = array();
    foreach ($pdo->query('SELECT i.intent_name, c.id, c.category_name FROM ml_intents i JOIN chatbot_categories c ON c.id = i.category_id WHERE i.is_active = 1')->fetchAll() as $r) {
        $names[$r['intent_name']] = array('id' => (int) $r['id'], 'title' => $r['category_name']);
    }
    $out = array();
    foreach ($ml['top'] as $t) {
        if (!isset($names[$t['intent']]) || $names[$t['intent']]['title'] === UNIASSIST_GENERAL_CATEGORY || (float) $t['confidence'] < 0.12) {
            continue;
        }
        $out[] = array('title' => $names[$t['intent']]['title'], 'value' => $names[$t['intent']]['title']);
        if (count($out) >= 3) {
            break;
        }
    }
    return $out;
}

/** Reply for a message nothing could answer: off-topic, small talk, did-you-mean topics, or a context-aware nudge. */
function unknown_reply(PDO $pdo, $message, array $d, $contextCategory)
{
    $ml = is_array($d['ml']) ? $d['ml'] : array();
    $kind = conversation_kind($message);
    if ($kind === '' && isset($ml['intent'], $ml['confidence']) && $ml['intent'] === 'out_of_scope' && (float) $ml['confidence'] >= 0.35) {
        $kind = 'out_of_scope';
    }
    if ($kind !== '') {
        return array('reply' => conversation_reply($pdo, $kind), 'options' => fallback_options(), 'kind' => $kind, 'category_id' => null);
    }

    $suggest = did_you_mean_options($pdo, $ml, $contextCategory);
    $reply = '';
    $options = array();
    if ($contextCategory !== null) {
        $stmt = $pdo->prepare('SELECT category_name FROM chatbot_categories WHERE id = ?');
        $stmt->execute(array($contextCategory));
        $row = $stmt->fetch();
        if ($row && $row['category_name'] !== UNIASSIST_GENERAL_CATEGORY) {
            $reply = "I didn't quite catch that. We were talking about " . $row['category_name'] . ', so here are some things I can help with in that area. You can also ask me about something else.';
            $options = fetch_options($pdo, $contextCategory);
        }
    }
    if ($reply === '' && !empty($suggest)) {
        $reply = fetch_setting($pdo, 'Unsure Message', "I'm not completely sure what you mean, but I'd like to help. Did you mean one of these topics?");
        $options = $suggest;
        $options[] = array('title' => 'View Main Menu', 'value' => 'view main menu');
    }
    if ($reply === '') {
        $reply = fetch_setting($pdo, 'Fallback Message', UNIASSIST_DEFAULT_FALLBACK);
        $options = fallback_options();
    }
    return array('reply' => $reply, 'options' => $options, 'kind' => 'unsure', 'category_id' => $contextCategory);
}

/**
 * Decide which rule answers a message. Does NOT write anything (the admin tester uses it too).
 *
 * Order (see README / architecture document):
 *   1. deterministic  - "yes" continuation, follow-up button text, exact keyword match, high-priority rules
 *   2. supervised ML  - accepted only when confidence >= the threshold and the intent maps to an active category
 *   3. rules          - secondary recognition when the model is unsure or unavailable
 *   4. fallback
 *
 * @return array rule (row|null), method, effective, ml (array|null), trace (list of text steps)
 */
function hybrid_resolve(PDO $pdo, $message, array $context)
{
    $contextCategory = isset($context['category_id']) ? (int) $context['category_id'] : null;
    if ($contextCategory !== null && $contextCategory <= 0) {
        $contextCategory = null;
    }
    $trace = array();
    $norm = normalize_text($message);
    $rules = fetch_active_rules($pdo);

    // "yes" continues with the first suggestion of the current topic.
    $effective = $message;
    $isYes = false;
    if ($contextCategory !== null && in_array($norm, UNIASSIST_YES_WORDS, true)) {
        foreach (fetch_options($pdo, $contextCategory) as $opt) {
            if (normalize_text($opt['value']) !== 'main menu') {
                $effective = $opt['value'];
                $isYes = true;
                break;
            }
        }
    }

    $ruleHit = RuleMatcher::best($rules, $effective, $contextCategory);

    // A topic name typed or tapped ("Tuition Fees", from a did-you-mean button) opens that topic's default answer.
    if ($ruleHit === null) {
        $intentsForNames = fetch_ml_intents($pdo);
        foreach ($pdo->query('SELECT id, category_name FROM chatbot_categories')->fetchAll() as $c) {
            if ($c['category_name'] !== UNIASSIST_GENERAL_CATEGORY && normalize_text($c['category_name']) === $norm) {
                foreach ($intentsForNames as $iname => $im) {
                    if ($im['category_id'] === (int) $c['id'] && $im['default_rule_id'] !== null) {
                        foreach ($rules as $r) {
                            if ((int) $r['id'] === $im['default_rule_id']) {
                                $trace[] = 'Deterministic: the message is the topic name "' . $c['category_name'] . '" - its default rule answered.';
                                return array('rule' => $r, 'method' => 'rule', 'effective' => $effective, 'ml' => array('status' => 'skipped'), 'trace' => $trace);
                            }
                        }
                    }
                }
            }
        }
    }

    // ---- 1. deterministic interactions: handled by the rule engine, never by the model ----
    $deterministic = '';
    if ($ruleHit !== null) {
        $keywordScore = (int) $ruleHit['score'] - (int) $ruleHit['priority'];
        $buttons = fetch_button_values($pdo);
        if ($isYes) {
            $deterministic = 'a "yes" continuation of the current topic';
        } elseif (isset($buttons[normalize_text($effective)])) {
            $deterministic = 'a follow-up button';
        } elseif ($keywordScore >= 100) {
            $deterministic = 'an exact keyword match';
        } elseif ((int) $ruleHit['priority'] >= (int) ML_RULE_OVERRIDE_PRIORITY) {
            $deterministic = 'a high-priority rule (priority ' . (int) $ruleHit['priority'] . ')';
        }
    }
    if ($deterministic !== '') {
        $trace[] = 'Deterministic: ' . $deterministic . ' - rule #' . (int) $ruleHit['id'] . ' answered; the ML model was not consulted.';
        return array('rule' => $ruleHit, 'method' => 'rule', 'effective' => $effective, 'ml' => array('status' => 'skipped'), 'trace' => $trace);
    }

    // ---- 2. supervised ML classification ----
    $pred = MlClient::predict($message);
    $mlMeta = array('status' => $pred['status']);
    if ($pred['status'] !== 'ok') {
        $trace[] = 'ML service: ' . $pred['status'] . ' (' . (isset($pred['error']) ? $pred['error'] : '') . ') - using the rule matcher.';
        if ($ruleHit !== null) {
            $trace[] = 'Rule #' . (int) $ruleHit['id'] . ' matched.';
        }
        return array('rule' => $ruleHit, 'method' => 'rule', 'effective' => $effective, 'ml' => $mlMeta, 'trace' => $trace);
    }

    $mlMeta += array('intent' => $pred['intent'], 'confidence' => $pred['confidence'], 'threshold' => $pred['threshold'],
                     'accepted' => $pred['accepted'], 'model_version' => $pred['model_version'], 'top' => $pred['top']);
    $trace[] = sprintf('ML predicted "%s" with confidence %.3f (threshold %.2f) - %s.', $pred['intent'], $pred['confidence'], $pred['threshold'],
        $pred['accepted'] ? 'accepted' : 'rejected' . (!empty($pred['reason']) && $pred['reason'] === 'no_known_terms' ? ' (no words the model knows)' : ''));

    if ($pred['accepted'] && $pred['intent'] === 'out_of_scope') {
        $trace[] = 'The model recognised an off-topic question - no university answer exists for it.';
        return array('rule' => null, 'method' => 'ml', 'effective' => $effective, 'ml' => $mlMeta, 'trace' => $trace, 'special' => 'out_of_scope');
    }

    if ($pred['accepted']) {
        $intents = fetch_ml_intents($pdo);
        if (!isset($intents[$pred['intent']])) {
            $mlMeta['status'] = 'unmapped';
            $trace[] = 'The intent has no active mapping in ml_intents - ignored, using the rule matcher.';
        } else {
            $map = $intents[$pred['intent']];
            $inCategory = array();
            $byId = array();
            foreach ($rules as $r) {
                $byId[(int) $r['id']] = $r;
                if ((int) $r['category_id'] === $map['category_id']) {
                    $inCategory[] = $r;
                }
            }
            // most specific answer inside the predicted category, otherwise that intent's default answer
            $chosen = RuleMatcher::best($inCategory, $effective, $contextCategory);
            if ($chosen !== null) {
                $trace[] = 'Most specific rule inside the predicted category: #' . (int) $chosen['id'] . '.';
            } elseif ($map['default_rule_id'] !== null && isset($byId[$map['default_rule_id']])
                      && (int) $byId[$map['default_rule_id']]['category_id'] === $map['category_id']) {
                $chosen = $byId[$map['default_rule_id']];
                $trace[] = 'No specific rule matched; using the intent\'s default rule #' . (int) $chosen['id'] . '.';
            } elseif (!empty($inCategory)) {
                $chosen = $inCategory[0];
                $trace[] = 'No default rule configured; using the first rule of the category (#' . (int) $chosen['id'] . ').';
            }
            if ($pred['intent'] === 'general' && conversation_kind($message) !== '') {
                $trace[] = 'General small talk recognised as "' . conversation_kind($message) . '".';
                return array('rule' => null, 'method' => 'ml', 'effective' => $effective, 'ml' => $mlMeta, 'trace' => $trace, 'special' => conversation_kind($message));
            }
            if ($chosen !== null) {
                return array('rule' => $chosen, 'method' => 'ml', 'effective' => $effective, 'ml' => $mlMeta, 'trace' => $trace);
            }
            $mlMeta['status'] = 'unmapped';
            $trace[] = 'The mapped category has no active rules - using the rule matcher.';
        }
    }

    // ---- 3. rules as the secondary recognition mechanism ----
    if ($ruleHit !== null) {
        $trace[] = 'Rule matcher (secondary): rule #' . (int) $ruleHit['id'] . ' matched.';
        return array('rule' => $ruleHit, 'method' => 'rule_secondary', 'effective' => $effective, 'ml' => $mlMeta, 'trace' => $trace);
    }

    // ---- 4. fallback ----
    $trace[] = 'No rule matched either - fallback message.';
    return array('rule' => null, 'method' => 'fallback', 'effective' => $effective, 'ml' => $mlMeta, 'trace' => $trace);
}

/* ------------------------------------------------------------------ */
/* Main entry point                                                    */
/* ------------------------------------------------------------------ */

/**
 * @param PDO    $pdo
 * @param string $message  the student's message (already validated)
 * @param array  $context  array('category_id' => int|null, 'rule_id' => int|null)
 * @return array response for the JSON API (the same shape as before the ML upgrade)
 */
function handle_chat_message(PDO $pdo, $message, array $context)
{
    $contextCategory = isset($context['category_id']) ? (int) $context['category_id'] : null;
    if ($contextCategory !== null && $contextCategory <= 0) {
        $contextCategory = null;
    }

    $d = hybrid_resolve($pdo, $message, $context);
    $rule = $d['rule'];
    $ml = $d['ml'];
    $meta = array(
        'method'        => $d['method'],
        'ml_intent'     => isset($ml['intent']) ? $ml['intent'] : null,
        'ml_confidence' => isset($ml['confidence']) ? $ml['confidence'] : null,
        'ml_accepted'   => isset($ml['accepted']) ? (bool) $ml['accepted'] : null,
        'ml_status'     => isset($ml['status']) ? $ml['status'] : null,
    );

    if ($rule === null) {
        if (!empty($d['special'])) {
            $kind = $d['special'];
            $matched = $kind !== 'out_of_scope';
            log_interaction($pdo, $message, null, null, $matched, $meta);
            return array(
                'ok' => true,
                'matched' => $matched,
                'reply' => conversation_reply($pdo, $kind),
                'options' => fallback_options(),
                'context' => array('category_id' => $kind === 'not_resolved' ? $contextCategory : null, 'rule_id' => null),
            );
        }
        $u = unknown_reply($pdo, $message, $d, $contextCategory);
        $isSmallTalk = $u['kind'] !== 'unsure' && $u['kind'] !== 'out_of_scope';
        log_interaction($pdo, $message, null, null, $isSmallTalk, $meta);
        return array(
            'ok' => true,
            'matched' => $isSmallTalk,
            'reply' => $u['reply'],
            'options' => $u['options'],
            'context' => array('category_id' => $u['category_id'], 'rule_id' => null),
        );
    }

    $categoryId = (int) $rule['category_id'];
    $reply = expand_placeholders($pdo, $rule['response']);
    $options = fetch_options($pdo, $categoryId);

    // The hidden "General" category (greetings, menus) clears the conversation topic.
    $stmt = $pdo->prepare('SELECT category_name FROM chatbot_categories WHERE id = ?');
    $stmt->execute(array($categoryId));
    $cat = $stmt->fetch();
    $isGeneral = $cat && $cat['category_name'] === UNIASSIST_GENERAL_CATEGORY;

    log_interaction($pdo, $message, (int) $rule['id'], $categoryId, true, $meta);

    return array(
        'ok' => true,
        'matched' => true,
        'reply' => $reply,
        'options' => $options,
        'context' => array(
            'category_id' => $isGeneral ? null : $categoryId,
            'rule_id' => (int) $rule['id'],
        ),
    );
}
