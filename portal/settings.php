<?php
/** Portal > System settings. */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\View;

Auth::requirePermission('settings.manage');
$pdo = db();
$self = 'portal/settings.php';
$defs = array(
    'institution_name' => array('University name', 120, 'Shown in the header, footer, page titles, printed documents, report exports and the assistant.'),
    'institution_tagline' => array('Short description (optional)', 200, 'One plain sentence shown on the home page and footer. Leave empty to show nothing.'),
    'contact_address' => array('Address', 200, 'Contact details are shown only when filled in. Empty fields are hidden everywhere.'),
    'contact_phone' => array('Main telephone', 40, ''),
    'contact_email' => array('General e-mail', 150, ''),
    'contact_phone_admissions' => array('Admissions telephone', 40, ''),
    'contact_email_admissions' => array('Admissions e-mail', 150, ''),
    'contact_email_finance' => array('Finance office e-mail', 150, 'Also printed on invoices and receipts.'),
    'contact_email_registrar' => array('Registrar e-mail', 150, ''),
    'contact_hours' => array('Office hours', 150, 'For example: Monday to Friday, 08:00 to 17:00.'),
    'contact_website' => array('Website address', 150, 'Must start with http:// or https://'),
    'contact_facebook' => array('Facebook page (optional)', 200, 'Must start with http:// or https://'),
    'contact_x' => array('X (Twitter) account (optional)', 200, 'Must start with http:// or https://'),
    'contact_linkedin' => array('LinkedIn page (optional)', 200, 'Must start with http:// or https://'),
    'contact_instagram' => array('Instagram account (optional)', 200, 'Must start with http:// or https://'),
    'contact_youtube' => array('YouTube channel (optional)', 200, 'Must start with http:// or https://'),
    'contact_map_url' => array('Map link (optional)', 300, 'A link to the campus location on a map, starting with https://'),
    'site_intro_text' => array('Home page introduction (optional)', 600, 'Two or three plain sentences about the university shown beside the introduction photo. Leave empty to hide the section.'),
    'about_text' => array('About text (public About page)', 1000, ''),
    'currency' => array('Currency code', 5, 'Shown on invoices and receipts, for example ZMW.'),
    'registration_clearance_percent' => array('Registration clearance (% of fees paid)', 6, 'Phase 4. A student must have paid at least this percent of everything invoiced before registering for courses. 0 turns the rule off.'),
    'library_max_loans' => array('Library: maximum items per student', 3, ''),
    'library_loan_days' => array('Library: loan period (days)', 3, ''),
    'library_max_renewals' => array('Library: renewals allowed', 2, ''),
    'library_fine_per_day' => array('Library: fine per overdue day', 8, ''),
    'chatbot_personal_enabled' => array('Chatbot may answer personal questions (1 = yes, 0 = no)', 1, 'Phase 5. When 0 the assistant answers only general questions.'),
    'student_number_format' => array('Student number format', 40, 'Used in Phase 2. {YEAR} = admission year, {SEQ:5} = 5-digit running number (for example {YEAR}{SEQ:5} gives 202600001).'),
);
$errors = array();
$vals = array();
foreach ($defs as $k => $d) {
    $vals[$k] = setting($k, '');
}
if (is_post()) {
    verify_csrf();
    foreach ($defs as $k => $d) {
        $v = isset($_POST['s_' . $k]) && is_string($_POST['s_' . $k]) ? trim($_POST['s_' . $k]) : '';
        $vals[$k] = $v;
        if (mb_strlen($v) > $d[1]) {
            $errors[$k] = 'Too long (maximum ' . $d[1] . ' characters).';
        }
    }
    if ($vals['institution_name'] === '') {
        $errors['institution_name'] = 'The institution name is required.';
    }
    foreach (array('contact_email', 'contact_email_admissions', 'contact_email_finance', 'contact_email_registrar') as $k) {
        if ($vals[$k] !== '' && !filter_var($vals[$k], FILTER_VALIDATE_EMAIL)) {
            $errors[$k] = 'Enter a valid e-mail address.';
        }
    }
    foreach (array('contact_website', 'contact_facebook', 'contact_x', 'contact_linkedin', 'contact_instagram', 'contact_youtube', 'contact_map_url') as $k) {
        if ($vals[$k] !== '' && !preg_match('#^https?://[^\s<>"]+$#i', $vals[$k])) {
            $errors[$k] = 'Enter a full address starting with http:// or https://';
        }
    }
    if ($vals['student_number_format'] === '' || !preg_match('/^[A-Za-z0-9{}:_\-]+$/', $vals['student_number_format']) || strpos($vals['student_number_format'], '{SEQ:') === false) {
        $errors['student_number_format'] = 'The format must contain a running number such as {SEQ:5}.';
    }
    $ranges = array('registration_clearance_percent' => array(0, 100, false), 'library_max_loans' => array(1, 20, true), 'library_loan_days' => array(1, 90, true), 'library_max_renewals' => array(0, 5, true), 'library_fine_per_day' => array(0, 1000, false), 'chatbot_personal_enabled' => array(0, 1, true));
    foreach ($ranges as $k => $r) {
        $v = $vals[$k];
        if ($v === '' || !is_numeric($v) || (float) $v < $r[0] || (float) $v > $r[1] || ($r[2] && (string) (int) $v !== $v)) {
            $errors[$k] = 'Enter a ' . ($r[2] ? 'whole number' : 'number') . ' from ' . $r[0] . ' to ' . $r[1] . '.';
        }
    }
    if (!preg_match('/^[A-Za-z]{2,5}$/', $vals['currency'])) {
        $errors['currency'] = 'Use 2-5 letters, for example ZMW.';
    }
    if (!$errors) {
        $st = $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        foreach ($vals as $k => $v) {
            $st->execute(array($k, $v));
        }
        Audit::log('settings.updated', 'settings', '', implode(', ', array_keys($vals)));
        set_flash('success', 'Settings saved.');
        redirect(url($self));
    }
}
View::portalHeader('System settings', $self);
echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<div class="form-grid">';
foreach ($defs as $k => $d) {
    echo '<div class="field' . (isset($errors[$k]) ? ' has-error' : '') . '"><label for="s_' . e($k) . '">' . e($d[0]) . '</label><input type="text" id="s_' . e($k) . '" name="s_' . e($k) . '" value="' . e($vals[$k]) . '" maxlength="' . (int) $d[1] . '">';
    if ($d[2] !== '') {
        echo '<small class="help">' . e($d[2]) . '</small>';
    }
    if (isset($errors[$k])) {
        echo '<small class="error-text" role="alert">' . e($errors[$k]) . '</small>';
    }
    echo '</div>';
}
echo '</div><div class="form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save settings</button></div></form>';
View::portalFooter();
