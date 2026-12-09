<?php
/**
 * UniAssist - home page (introduction + quick-access service cards).
 * Each service card opens chat.php and sends the matching question automatically.
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/chat_service.php';

send_security_headers();

$services = array();
$dbError = false;
try {
    $services = fetch_services(db());
} catch (Exception $ex) {
    error_log('UniAssist home page error: ' . $ex->getMessage());
    $dbError = true;
}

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
    <title>Student information assistant | <?= e(inst_name()) ?></title>
    <meta name="description" content="The <?= e(inst_name()) ?> assistant answers student questions about registration, fees, admissions, accommodation, examinations and more.">
    <link rel="stylesheet" href="<?= asset_url('assets/vendor/fontawesome/css/all.min.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>">
</head>
<body>

<header class="site-header">
    <div class="inner">
        <a class="brand" href="chatbot-home.php">
            <span class="brand-mark"><i class="fa-solid fa-graduation-cap" aria-hidden="true"></i></span>
            <?= e(inst_name()) ?>
        </a>
        <nav class="site-nav" aria-label="Main">
            <a class="link" href="#services">Services</a>
            <a class="link" href="#how">How it works</a>
            <a class="btn btn-primary" href="chat.php"><i class="fa-solid fa-comments" aria-hidden="true"></i> Start chatting</a>
        </nav>
    </div>
</header>

<section class="hero">
    <div class="inner">
        <div>
            <span class="eyebrow"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Student information assistant</span>
            <h1>Get university answers <span>without leaving your room.</span></h1>
            <p class="lead">
                Ask the assistant about registration, tuition fees, admissions, accommodation, examinations, the library
                and student support. No queues, no office visits.
            </p>
            <div class="hero-actions">
                <a class="btn btn-primary" href="chat.php"><i class="fa-solid fa-comments" aria-hidden="true"></i> Ask the assistant</a>
                <a class="btn btn-ghost" href="#services"><i class="fa-solid fa-table-cells-large" aria-hidden="true"></i> Browse services</a>
            </div>
            <div class="hero-points">
                <span><i class="fa-solid fa-bolt" aria-hidden="true"></i> Instant answers</span>
                <span><i class="fa-solid fa-user-shield" aria-hidden="true"></i> No personal data collected</span>
                <span><i class="fa-solid fa-clock" aria-hidden="true"></i> Available any time</span>
            </div>
        </div>

        <div class="preview" aria-hidden="true">
            <div class="preview-head">
                <div class="avatar"><i class="fa-solid fa-robot"></i></div>
                <div><strong>Assistant</strong><small>Online</small></div>
            </div>
            <div class="preview-body">
                <div class="msg msg-user"><div class="bubble">How do I pay my fees?</div></div>
                <div class="msg msg-bot"><div class="bubble">Tuition fees can be paid through the university's approved payment methods. Would you like the payment procedure or the fee structure?</div></div>
                <div class="chips">
                    <span class="chip">How to Pay</span>
                    <span class="chip">Fee Structure</span>
                    <span class="chip">Payment Confirmation</span>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section" id="services">
    <div class="section-head">
        <h2>Quick-access services</h2>
        <p>Pick a service and the assistant starts the conversation for you.</p>
    </div>

    <?php if ($dbError): ?>
        <div class="notice notice-wide" role="alert">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <div>
                <strong>The service list could not be loaded.</strong><br>
                Start Apache and MySQL in XAMPP and import <code>database/uniassist.sql</code>, then reload this page.
            </div>
        </div>
    <?php elseif (empty($services)): ?>
        <p class="notice notice-wide"><i class="fa-solid fa-circle-info"></i><span>No services have been added yet. An administrator can add them in the admin dashboard.</span></p>
    <?php else: ?>
        <div class="service-grid-landing">
            <?php foreach ($services as $s): ?>
                <a class="service-card" href="chat.php?q=<?= e(rawurlencode($s['category_name'])) ?>">
                    <span class="icon"><i class="<?= e($s['icon']) ?>" aria-hidden="true"></i></span>
                    <h3><?= e($s['category_name']) ?></h3>
                    <p><?= e($s['description']) ?></p>
                    <span class="go">Ask about this <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="section" id="how">
    <div class="section-head">
        <h2>How the assistant works</h2>
        <p>The assistant combines keyword rules with a small machine-learning model that recognises what topic your question is about. It does not generate text: every answer comes from information written by university staff.</p>
    </div>
    <div class="steps">
        <div class="step"><div class="num">1</div><h3>You ask</h3><p>Type a question in your own words or tap a service or suggested question.</p></div>
        <div class="step"><div class="num">2</div><h3>Rules find the answer</h3><p>Keywords, phrases and the topic of your conversation are matched against predefined rules.</p></div>
        <div class="step"><div class="num">3</div><h3>You get guidance</h3><p>You receive the answer plus follow-up options, or a pointer to the right university office.</p></div>
    </div>
</section>

<section class="cta-band">
    <div class="box">
        <h2>Have a question right now?</h2>
        <p>Open the chat and ask about registration, fees, exams or anything else on campus.</p>
        <a class="btn btn-primary" href="chat.php"><i class="fa-solid fa-comments" aria-hidden="true"></i> Start chatting</a>
    </div>
</section>

<footer class="site-footer">
    <div class="inner">
        <span>&copy; <?= date('Y') ?> <?= e(inst_name()) ?></span>
        <span><a href="admin/login.php">Administrator login</a></span>
    </div>
</footer>

</body>
</html>
