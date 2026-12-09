<?php
/**
 * UniAssist - helpers shared by the "Machine Learning" admin pages.
 * Reads the REAL training outputs (ml/models/*.json written by train_model.py); nothing here is hard-coded.
 */

require_once __DIR__ . '/ml_client.php';

const ML_MODELS_DIR = __DIR__ . '/../ml/models';

/** Read one of the fixed model JSON files (the file name is never taken from a request). */
function ml_read_json($file)
{
    static $allowed = array('model_metadata.json', 'evaluation_results.json', 'versions.json');
    if (!in_array($file, $allowed, true)) {
        return null;
    }
    $path = ML_MODELS_DIR . '/' . $file;
    if (!is_file($path)) {
        return null;
    }
    $data = json_decode((string) @file_get_contents($path), true);
    return is_array($data) ? $data : null;
}

if (!function_exists('like_escape')) {
    function like_escape($text)
    {
        return str_replace(array('|', '%', '_'), array('||', '|%', '|_'), $text);
    }
}

/** All intents (for dropdowns): name => array(category_id, category_name, is_active, default_rule_id, description). */
function ml_intents(PDO $pdo)
{
    $rows = $pdo->query('SELECT i.id, i.intent_name, i.category_id, c.category_name, i.default_rule_id, i.description, i.is_active
                           FROM ml_intents i JOIN chatbot_categories c ON c.id = i.category_id ORDER BY i.id')->fetchAll();
    $out = array();
    foreach ($rows as $r) {
        $out[$r['intent_name']] = $r;
    }
    return $out;
}

/** True when migration 001 has been run. */
function ml_tables_ready(PDO $pdo)
{
    try {
        $pdo->query('SELECT 1 FROM ml_intents LIMIT 1');
        $pdo->query('SELECT 1 FROM ml_training_examples LIMIT 1');
        return true;
    } catch (Exception $ex) {
        return false;
    }
}

function ml_pct($v, $digits = 1)
{
    return $v === null || $v === '' ? '-' : number_format(((float) $v) * 100, $digits) . '%';
}

/** Shows a friendly notice instead of a crash when the migration has not been run. */
function ml_require_tables(PDO $pdo)
{
    if (!ml_tables_ready($pdo)) {
        $pageTitle = 'Machine learning';
        $activePage = 'ml';
        require __DIR__ . '/header.php';
        echo '<div class="card"><h2>Database migration needed</h2><p>The machine-learning tables do not exist yet. In phpMyAdmin, select the <code>uniassist</code> database, open <strong>Import</strong> and run <code>database/migrations/001_hybrid_ml.sql</code> and then <code>002_seed_training_examples.sql</code>. Your existing data is not touched.</p></div>';
        require __DIR__ . '/footer.php';
        exit;
    }
}
