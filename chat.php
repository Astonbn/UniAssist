<?php
/**
 * UniAssist - chat application page.
 * Loads the service list, welcome message and suggested questions from the database,
 * hands them to JavaScript as a JSON data block (no inline scripts needed).
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/chat_service.php';

send_security_headers();
$embed = (isset($_GET['embed']) && $_GET['embed'] === '1');   // inside the floating chat window of the UMS

$dbError = false;
$services = array();
$suggested = array();
$welcome = UNIASSIST_DEFAULT_WELCOME;

try {
    $pdo = db();
    $services = fetch_services($pdo);
    $suggested = fetch_suggested_questions($pdo);
    $welcome = fetch_setting($pdo, 'Welcome Message', UNIASSIST_DEFAULT_WELCOME);
} catch (Exception $ex) {
    error_log('UniAssist chat page error: ' . $ex->getMessage());
    $dbError = true;
}

$config = array(
    'apiUrl'    => 'api/chat.php',
    'welcome'   => $welcome,
    'suggested' => $suggested,
    'services'  => array(),
);
foreach ($services as $s) {
    $config['services'][] = array(
        'id'    => (int) $s['id'],
        'name'  => $s['category_name'],
        'query' => $s['category_name'],
        'icon'  => $s['icon'],
    );
}
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

function asset_url($path)
{
    $file = __DIR__ . '/' . $path;
    return e($path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Chat | <?= e(inst_name()) ?></title>
    <meta name="description" content="Ask <?= e(inst_name()) ?> about registration, fees, admissions, accommodation, examinations and more.">
    <?php if ($embed): ?><base target="_top"><?php endif; ?>
    <link rel="stylesheet" href="<?= asset_url('assets/vendor/fontawesome/css/all.min.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>">
</head>
<body class="chat-body<?= $embed ? ' chat-embed' : '' ?>">

<?php if ($dbError): ?>
    <div class="notice notice-wide" role="alert">
        <i class="fa-solid fa-triangle-exclamation"></i>
        <div>
            <strong>The assistant cannot reach its database.</strong><br>
            Make sure Apache and MySQL are running in the XAMPP Control Panel, that you imported
            <code>database/ums_install.sql</code> in phpMyAdmin, and that <code>config/database.php</code> has the right
            MySQL details. Then <a href="chat.php">reload this page</a>.
        </div>
    </div>
<?php else: ?>

<div class="app">
    <aside class="sidebar" id="sidebar" aria-label="Student services and history">
        <div class="sb-top">
            <a class="sb-brand" href="index.php">
                <span class="brand-mark"><i class="fa-solid fa-graduation-cap" aria-hidden="true"></i></span>
                <?= e(inst_name()) ?>
            </a>
            <button type="button" class="sb-new" data-action="reset">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> New conversation
            </button>
        </div>

        <div class="sb-scroll">
            <div class="sb-title">Student services</div>
            <ul class="sb-list">
                <?php foreach ($services as $s): ?>
                    <li>
                        <button type="button" class="sb-btn" data-send="<?= e($s['category_name']) ?>">
                            <i class="<?= e($s['icon']) ?>" aria-hidden="true"></i>
                            <span><?= e($s['category_name']) ?></span>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="sb-title">Recent questions</div>
            <ul class="sb-list" id="historyList" aria-live="polite"></ul>
        </div>

        <div class="sb-foot">
            <div class="row">
                <a href="index.php"><i class="fa-solid fa-house"></i> Home</a>
                <a href="admin/login.php"><i class="fa-solid fa-lock"></i> Admin</a>
            </div>
            Hybrid assistant: rules + a small topic-recognition model. Answers are written by university staff, not generated. Information may be sample content until the university adds its own.
        </div>
    </aside>
    <div class="scrim" id="scrim"></div>

    <main class="chat">
        <header class="chat-head">
            <button type="button" class="icon-btn menu-btn" id="menuBtn" aria-label="Open services menu">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="avatar"><i class="fa-solid fa-robot" aria-hidden="true"></i></div>
            <div class="head-title">
                <h1><?= e(inst_name()) ?></h1>
                <span class="status">University information assistant</span>
            </div>
            <div class="head-actions">
                <button type="button" class="icon-btn text" data-action="reset" title="Reset chat (start again with the welcome screen)">
                    <i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>Reset chat</span>
                </button>
                <button type="button" class="icon-btn text danger" data-action="clear" title="Clear conversation and recent questions">
                    <i class="fa-regular fa-trash-can" aria-hidden="true"></i><span>Clear</span>
                </button>
            </div>
        </header>

        <section class="messages" id="messages" role="log" aria-live="polite" aria-label="Conversation">
            <div class="messages-inner" id="messagesInner">
                <!-- Rendered by assets/js/chat.js -->
                <div class="skeleton" style="height:64px;width:70%"></div>
                <div class="skeleton" style="height:120px"></div>
                <noscript><div class="notice"><i class="fa-solid fa-triangle-exclamation"></i><div>The assistant needs JavaScript. Please enable it in your browser.</div></div></noscript>
            </div>
        </section>

        <div class="quick-actions" aria-label="Quick actions">
            <button type="button" class="chip" data-send="main menu"><i class="fa-solid fa-table-cells-large"></i> Main menu</button>
            <button type="button" class="chip" data-send="browse student services"><i class="fa-solid fa-compass"></i> Browse services</button>
            <button type="button" class="chip" data-send="academic calendar"><i class="fa-regular fa-calendar"></i> Key dates</button>
            <button type="button" class="chip" data-action="calendar"><i class="fa-solid fa-calendar-days"></i> Calendar view</button>
            <button type="button" class="chip" data-send="contact university departments"><i class="fa-solid fa-phone"></i> Contacts</button>
            <button type="button" class="chip" data-send="contact university support"><i class="fa-solid fa-headset"></i> University support</button>
        </div>

        <div class="composer-wrap">
            <form class="composer" id="chatForm" autocomplete="off">
                <label for="messageInput" class="sr-only">Type your question</label>
                <input type="text" id="messageInput" name="message" maxlength="300"
                       placeholder="Ask about registration, fees, exams, accommodation..." enterkeyhint="send">
                <button type="submit" class="send-btn" id="sendBtn" aria-label="Send message">
                    <i class="fa-solid fa-paper-plane plane"></i>
                    <i class="fa-solid fa-circle-notch spin"></i>
                </button>
            </form>
            <div class="composer-note">
                <span id="inputError" class="error" role="alert"></span>
                <span><span id="charCounter"></span> Please do not type personal details such as ID or card numbers.</span>
            </div>
        </div>
    </main>
</div>

<div class="modal" id="calendarModal" hidden role="dialog" aria-modal="true" aria-labelledby="calTitle">
    <div class="modal-card">
        <div class="cal-head">
            <div class="cal-head-title">
                <span class="cal-kicker"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i> Academic calendar</span>
                <h2 id="calTitle">Loading...</h2>
            </div>
            <div class="cal-nav">
                <button type="button" class="icon-btn" id="calPrev" aria-label="Previous month"><i class="fa-solid fa-chevron-left"></i></button>
                <button type="button" class="icon-btn text" id="calToday">Today</button>
                <button type="button" class="icon-btn" id="calNext" aria-label="Next month"><i class="fa-solid fa-chevron-right"></i></button>
                <button type="button" class="icon-btn" id="calClose" aria-label="Close calendar"><i class="fa-solid fa-xmark"></i></button>
            </div>
        </div>
        <div class="cal-body" id="calBody" aria-busy="false">
            <p class="cal-status" id="calStatus" role="status" hidden></p>
            <div class="cal-grid" id="calGrid" role="grid" aria-label="Month calendar"></div>
            <ul class="cal-legend" id="calLegend" aria-label="Colour key"></ul>
            <h3 class="cal-list-title" id="calListTitle"></h3>
            <ul class="cal-list" id="calList"></ul>
            <p class="cal-note">Sample dates are shown until the university administrator updates the calendar. Always confirm with the official academic calendar.</p>
        </div>
    </div>
</div>

<script type="application/json" id="uniassist-config"><?= json_encode($config, $jsonFlags) ?></script>
<script src="<?= asset_url('assets/js/chatbot-engine.js') ?>"></script>
<script src="<?= asset_url('assets/js/calendar.js') ?>"></script>
<script src="<?= asset_url('assets/js/chat.js') ?>"></script>
<?php endif; ?>
</body>
</html>
