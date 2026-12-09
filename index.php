<?php
/** Public home page. Every figure and list comes from the database; photos appear only when they have been uploaded (Portal > Site photos). */
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\Notice;
use UniAssist\Core\View;
use UniAssist\Modules\Admissions;

$pdo = db();
$name = View::name();
$nFaculties = (int) $pdo->query('SELECT COUNT(*) FROM faculties WHERE is_active = 1')->fetchColumn();
$nProgrammes = (int) $pdo->query('SELECT COUNT(*) FROM programmes WHERE is_active = 1')->fetchColumn();
$nStudents = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE status = 'active'")->fetchColumn();
$faculties = $pdo->query('SELECT f.id, f.name, f.description, (SELECT COUNT(*) FROM programmes p JOIN departments d ON d.id = p.department_id WHERE d.faculty_id = f.id AND p.is_active = 1) AS n FROM faculties f WHERE f.is_active = 1 ORDER BY f.name LIMIT 6')->fetchAll();
$programmes = $pdo->query("SELECT p.id, p.name, p.level, p.duration_years, f.name AS faculty FROM programmes p JOIN departments d ON d.id = p.department_id JOIN faculties f ON f.id = d.faculty_id WHERE p.is_active = 1 ORDER BY p.name LIMIT 6")->fetchAll();
$news = Notice::publicNews(3);
$dates = $pdo->query('SELECT event_name, event_date FROM academic_calendar WHERE event_date >= CURDATE() ORDER BY event_date LIMIT 5')->fetchAll();
$open = Admissions::openIntakes();
$levels = array('certificate' => 'Certificate', 'diploma' => 'Diploma', 'bachelor' => 'Bachelor', 'postgraduate_diploma' => 'Postgraduate diploma', 'masters' => 'Masters', 'doctorate' => 'Doctorate');
$tagline = trim((string) setting('institution_tagline', ''));
$intro = trim((string) setting('site_intro_text', ''));
$heroPhoto = View::heroSlides();
$aboutPhoto = View::photo('about', 'The ' . $name . ' campus', 1600, 900, 'photo-card');
$newsPhoto = View::photo('news', 'University news', 1200, 800, 'photo-card');
$exp = array(
    array('campus', 'Campus life', 'fa-building-columns', 'Lecture rooms, offices and shared spaces across the campus.', 'Campus buildings'),
    array('library', 'Library', 'fa-book-open', 'Borrow books online, see your loans, due dates and fines in the portal.', 'The university library'),
    array('lecture', 'Teaching and learning', 'fa-chalkboard-user', 'Lecture rooms and teaching spaces that support your programme.', 'An academic building'),
    array('accommodation', 'Accommodation', 'fa-bed', 'Apply for a hostel place and follow your allocation online.', 'University accommodation'),
    array('students', 'Student support', 'fa-hand-holding-heart', 'Send requests to university offices and track each response.', 'Students on campus'),
);

View::publicHeader('Home', 'index.php');
?>
<section class="hero hero-xl<?= $heroPhoto !== '' ? ' hero-photo' : '' ?>"><?= $heroPhoto ?><div class="wrap hero-inner">
    <p class="eyebrow">Student and staff services online</p>
    <h1><?= e($name) ?></h1>
    <p class="lead"><?= e($tagline !== '' ? $tagline : 'Apply for admission, register for courses, pay fees and see your results online.') ?></p>
    <div class="hero-actions">
        <a class="btn btn-primary btn-lg" href="<?= e(url('apply.php')) ?>">Apply now</a>
        <a class="btn btn-ondark btn-lg" href="<?= e(url('login.php')) ?>"><i class="fa-solid fa-lock" aria-hidden="true"></i> Student portal</a>
    </div>
</div></section>

<?php if ($nFaculties > 0 || $nProgrammes > 0 || $nStudents > 0 || $open): ?>
<section class="facts-strip"><div class="wrap facts-row">
    <?php if ($nFaculties > 0): ?><div><strong><?= $nFaculties ?></strong><span><?= $nFaculties === 1 ? 'faculty' : 'faculties' ?></span></div><?php endif; ?>
    <?php if ($nProgrammes > 0): ?><div><strong><?= $nProgrammes ?></strong><span><?= $nProgrammes === 1 ? 'programme' : 'programmes' ?></span></div><?php endif; ?>
    <?php if ($nStudents > 0): ?><div><strong><?= $nStudents ?></strong><span>active students</span></div><?php endif; ?>
    <?php if ($open): ?><div><strong><?= e(date('j M Y', strtotime($open[0]['closes_on']))) ?></strong><span>applications close, <?= e($open[0]['name']) ?></span></div><?php endif; ?>
</div></section>
<?php endif; ?>

<?php if ($intro !== '' || $aboutPhoto !== ''): ?>
<section class="wrap section intro-split<?= $aboutPhoto === '' ? ' no-photo' : '' ?>">
    <div class="intro-text">
        <p class="eyebrow dark">About the university</p>
        <h2>Welcome to <?= e($name) ?></h2>
        <?php if ($intro !== ''): ?><p><?= nl2br(e($intro)) ?></p><?php else: ?><p>Read about the university, its faculties and how to study here.</p><?php endif; ?>
        <a class="btn btn-light" href="<?= e(url('about.php')) ?>">Learn more <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
    </div>
    <?= $aboutPhoto ?>
</section>
<?php endif; ?>

<section class="wrap section"><div class="section-head"><div><p class="eyebrow dark">Academics</p><h2>Faculties and programmes</h2></div><a class="btn btn-link" href="<?= e(url('programmes.php')) ?>">View programmes <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
<?php if (!$faculties): ?><p class="muted">Faculties will be listed here once they are added.</p><?php else: ?>
<div class="card-grid"><?php foreach ($faculties as $f): ?>
    <a class="info-card" href="<?= e(url('programmes.php?faculty=' . (int) $f['id'])) ?>">
        <span class="info-icon"><i class="fa-solid fa-building-columns" aria-hidden="true"></i></span>
        <strong><?= e($f['name']) ?></strong>
        <?php if ($f['description'] !== ''): ?><p><?= e(mb_strlen($f['description']) > 140 ? mb_substr($f['description'], 0, 140) . '...' : $f['description']) ?></p><?php endif; ?>
        <span class="card-foot"><?= (int) $f['n'] ?> programme<?= (int) $f['n'] === 1 ? '' : 's' ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
    </a><?php endforeach; ?></div><?php endif; ?>
<?php if ($programmes): ?>
<h3 class="sub-h">Programmes</h3>
<div class="card-grid cols-3"><?php foreach ($programmes as $p): ?>
    <a class="info-card compact" href="<?= e(url('programmes.php')) ?>"><span class="tag"><?= e($levels[$p['level']]) ?></span><strong><?= e($p['name']) ?></strong>
        <span class="muted"><?= e($p['faculty']) ?> &middot; <?= e(rtrim(rtrim($p['duration_years'], '0'), '.')) ?> years</span></a><?php endforeach; ?></div>
<?php endif; ?>
</section>

<section class="band"><div class="wrap section"><div class="section-head"><div><p class="eyebrow dark">Student experience</p><h2>Studying here</h2></div><a class="btn btn-link" href="<?= e(url('services.php')) ?>">All student services <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
<div class="exp-grid"><?php foreach ($exp as $x): $ph = View::photo($x[0], $x[4], 1200, 800, 'photo-card'); ?>
    <a class="exp-card" href="<?= e(url('services.php#' . $x[0])) ?>"><?= $ph !== '' ? $ph : '<span class="exp-fallback"><i class="fa-solid ' . e($x[2]) . '" aria-hidden="true"></i></span>' ?>
        <span class="exp-body"><strong><?= e($x[1]) ?></strong><span><?= e($x[3]) ?></span></span></a><?php endforeach; ?></div></div></section>

<section class="wrap section"><div class="section-head"><div><p class="eyebrow dark">Admissions</p><h2>Start your application</h2></div></div>
    <div class="cta-card">
        <div>
        <?php if ($open): ?>
            <p>Applications are open for <strong><?= e($open[0]['name']) ?></strong> and close on <strong><?= e(date('j F Y', strtotime($open[0]['closes_on']))) ?></strong>. You apply online, upload your documents and follow the progress of your application from the same account.</p>
        <?php else: ?>
            <p>No admission intake is open at the moment. Entry requirements for each programme are on the admissions page.</p>
        <?php endif; ?>
            <p class="muted">Already applied? <a href="<?= e(url('track.php')) ?>">Track your application</a>.</p>
        </div>
        <div class="cta-actions"><?php if ($open): ?><a class="btn btn-primary btn-lg" href="<?= e(url('apply.php')) ?>">Apply now</a><?php endif; ?><a class="btn btn-light btn-lg" href="<?= e(url('admissions.php')) ?>">Entry requirements</a></div>
    </div>
</section>

<section class="wrap section"><div class="section-head"><div><p class="eyebrow dark">News and events</p><h2>Latest from the university</h2></div><a class="btn btn-link" href="<?= e(url('news.php')) ?>">All news <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
<div class="split split-wide">
    <div><?php if (!$news): ?><p class="muted">No news has been published yet.</p><?php else: ?>
    <div class="news-cards"><?php foreach ($news as $i => $n): ?>
        <article class="news-card<?= $i === 0 && $newsPhoto !== '' ? ' lead-card' : '' ?>"><?= $i === 0 ? $newsPhoto : '' ?>
            <div><time datetime="<?= e(date('Y-m-d', strtotime($n['published_at']))) ?>"><?= e(date('j M Y', strtotime($n['published_at']))) ?></time>
            <h3><?= e($n['title']) ?></h3><p><?= e(mb_strlen($n['body']) > 150 ? mb_substr($n['body'], 0, 150) . '...' : $n['body']) ?></p>
            <a href="<?= e(url('news.php')) ?>">Read more <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div></article><?php endforeach; ?></div><?php endif; ?></div>
    <aside class="ums-card pad"><h3>Key dates</h3>
    <?php if (!$dates): ?><p class="muted">No upcoming dates have been added.</p><?php else: ?>
    <ul class="date-list"><?php foreach ($dates as $d): ?><li><time datetime="<?= e($d['event_date']) ?>"><?= e(date('j M', strtotime($d['event_date']))) ?></time><span><?= e($d['event_name']) ?></span></li><?php endforeach; ?></ul><?php endif; ?>
    <a class="btn btn-link" href="<?= e(url('calendar.php')) ?>">Academic calendar <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></aside>
</div></section>

<?php $contact = View::contactHtml(); $map = trim((string) setting('contact_map_url', '')); ?>
<section class="band"><div class="wrap section"><div class="section-head"><div><p class="eyebrow dark">Contact</p><h2>Get in touch</h2></div></div>
    <div class="split">
        <div class="ums-card pad"><?php if ($contact !== ''): ?><div class="contact-block"><?= $contact ?></div>
            <?php if ($map !== '' && preg_match('#^https?://#i', $map)): ?><p><a class="btn btn-light" href="<?= e($map) ?>" rel="noopener" target="_blank"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> View on map</a></p><?php endif; ?>
            <?php else: ?><p class="muted">Contact details have not been added yet. An administrator can enter them under System settings in the portal.</p><?php endif; ?></div>
        <div class="ums-card pad"><h3>Have a question?</h3><p>Ask the student assistant (bottom-right corner) about admissions, fees, registration or examinations, or use the contact page.</p><a class="btn btn-primary" href="<?= e(url('contact.php')) ?>">Contact page</a></div>
    </div></div></section>
<script src="<?= e(asset('assets/js/hero.js')) ?>"></script>
<?php View::publicFooter();
