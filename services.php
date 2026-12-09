<?php
/** Public student-services overview. Describes only services this system provides. */
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\View;

$name = View::name();
$items = array(
    array('library', 'Library', 'fa-book-open', 'Search the catalogue, borrow and renew items, and see due dates and fines in your account.', 'Library staff issue and return items; the portal shows your loans.', 'The university library'),
    array('accommodation', 'Accommodation', 'fa-bed', 'Apply for a hostel place. The accommodation office allocates rooms and you see your allocation online.', 'Hostel rules (for example gender) are applied by the system.', 'University accommodation'),
    array('students', 'Fees and payments', 'fa-receipt', 'See your invoices, payments and balance, and print receipts. Payments are recorded by the finance office.', 'Online payment is not available yet.', 'Students on campus'),
    array('lecture', 'Registration, timetable and results', 'fa-calendar-check', 'Register for courses in the registration period, view your timetable and attendance, and see published results.', 'Prerequisites and clearance rules are checked automatically.', 'A lecture hall'),
    array('campus', 'Student requests', 'fa-inbox', 'Send a request to a university office (for example a transcript or a letter) and follow every response.', 'Each request has a reference number.', 'Campus buildings'),
    array('graduation', 'Student assistant', 'fa-comments', 'Ask questions about admissions, fees, registration and exams at any time. Signed-in students can also ask about their own records.', 'The assistant shows only your own information.', 'A graduate holding a certificate'),
);
View::publicHeader('Student services', 'services.php');
?>
<section class="page-hero"><?= View::heroPhoto('students') ?><div class="wrap"><p class="eyebrow">Student services</p><h1>Services for students at <?= e($name) ?></h1><p class="lead">Everything you need during your studies, in one signed-in account.</p></div></section>
<section class="wrap section">
<div class="service-list"><?php foreach ($items as $i): $ph = View::photo($i[0], $i[5], 1200, 800, 'photo-card'); ?>
    <article class="service-row" id="<?= e($i[0]) ?>"><?= $ph !== '' ? $ph : '<span class="service-icon"><i class="fa-solid ' . e($i[2]) . '" aria-hidden="true"></i></span>' ?>
        <div><h2><i class="fa-solid <?= e($i[2]) ?>" aria-hidden="true"></i> <?= e($i[1]) ?></h2><p><?= e($i[3]) ?></p><p class="muted"><?= e($i[4]) ?></p></div></article><?php endforeach; ?></div>
<p><a class="btn btn-primary btn-lg" href="<?= e(url('login.php')) ?>"><i class="fa-solid fa-lock" aria-hidden="true"></i> Sign in to use these services</a></p>
</section>
<?php View::publicFooter();
