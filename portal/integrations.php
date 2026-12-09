<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\Mailer;
use UniAssist\Core\View;

Auth::requirePermission('integrations.view');
$items = array(
    array('Moodle (LMS)', 'Single sign-on and course sync.', 'No connection is configured.'),
    array('Koha (library catalogue)', 'Catalogue search and loans. Loans are currently kept locally in this system.', 'No connection is configured.'),
    array('SMS gateway', 'Text-message notices.', 'No provider is configured; no SMS is sent.'),
    array('Mobile money', 'Online fee payment (MTN, Airtel, Zamtel).', 'No provider is configured. Payments are recorded manually by finance staff.'),
    array('Bank reconciliation', 'Automatic matching of bank statements.', 'No connection is configured.'),
    array('Accounting system', 'Export of invoices and receipts.', 'No connection is configured.'),
);
View::portalHeader('Integrations', 'portal/integrations.php');
echo '<div class="ums-card"><h2>External integrations</h2><p class="muted">This system never pretends to talk to an outside system. Each item below is a prepared interface that stays "pending configuration" until a real connection is set up by the administrator.</p></div><div class="ums-card table-card"><div class="table-scroll"><table class="ums-table"><thead><tr><th>System</th><th>Purpose</th><th>Status</th></tr></thead><tbody>';
$mail = Mailer::isConfigured();
echo '<tr><td data-label="System"><strong>E-mail</strong></td><td data-label="Purpose">Password resets and notices.</td><td data-label="Status"><span class="badge ' . ($mail ? 'badge-ok' : 'badge-warn') . '">' . ($mail ? 'Enabled in config/local.php' : 'Pending configuration') . '</span> ' . ($mail ? '' : '<small class="muted">No e-mail is sent until MAIL_ENABLED is set.</small>') . '</td></tr>';
foreach ($items as $i) { echo '<tr><td data-label="System"><strong>' . e($i[0]) . '</strong></td><td data-label="Purpose">' . e($i[1]) . '</td><td data-label="Status"><span class="badge badge-warn">Pending configuration</span> <small class="muted">' . e($i[2]) . '</small></td></tr>'; }
echo '</tbody></table></div></div>';
View::portalFooter();
