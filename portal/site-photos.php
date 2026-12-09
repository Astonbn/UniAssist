<?php
/** Portal > Site photos and contact status. Administrators manage public-site photographs without editing code. */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\SitePhotos;

Auth::requirePermission('settings.manage');
$self = 'portal/site-photos.php';
$slots = SitePhotos::slots();

if (is_post()) {
    verify_csrf();
    $slot = post_str('slot');
    $action = post_str('action');
    if (!isset($slots[$slot])) {
        set_flash('error', 'Unknown photo slot.');
        redirect(url($self));
    }
    $save = db()->prepare('INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    if ($action === 'upload') {
        $alt = mb_substr(trim(post_str('alt')), 0, 200);
        $credit = mb_substr(trim(post_str('credit')), 0, 250);
        if ($alt === '' || $credit === '') {
            set_flash('error', 'Enter the alt text (describing the photo for screen readers) and the credit or licence before uploading.');
            redirect(url($self . '#slot-' . $slot));
        }
        $err = SitePhotos::saveUpload($slot, isset($_FILES['photo']) ? $_FILES['photo'] : array());
        if ($err !== null) {
            set_flash('error', $err);
        } else {
            $save->execute(array('photo_alt_' . $slot, $alt));
            $save->execute(array('photo_credit_' . $slot, $credit));
            Audit::log('sitephoto.upload', 'site_photo', $slot, '');
            set_flash('success', 'Photo saved for "' . $slots[$slot][0] . '". Hard-refresh the public site to see it.');
        }
    } elseif ($action === 'meta' && SitePhotos::has($slot)) {
        $alt = mb_substr(trim(post_str('alt')), 0, 200);
        $credit = mb_substr(trim(post_str('credit')), 0, 250);
        if ($alt === '' || $credit === '') {
            set_flash('error', 'Alt text and credit cannot be empty.');
        } else {
            $save->execute(array('photo_alt_' . $slot, $alt));
            $save->execute(array('photo_credit_' . $slot, $credit));
            Audit::log('sitephoto.meta', 'site_photo', $slot, '');
            set_flash('success', 'Alt text and credit updated.');
        }
    } elseif ($action === 'remove') {
        SitePhotos::delete($slot);
        $save->execute(array('photo_alt_' . $slot, ''));
        $save->execute(array('photo_credit_' . $slot, ''));
        Audit::log('sitephoto.remove', 'site_photo', $slot, '');
        set_flash('success', 'Photo removed. The site shows no image in that place.');
    }
    redirect(url($self . '#slot-' . $slot));
}

// contact completeness
$need = array('contact_address' => 'Physical address', 'contact_phone' => 'Main telephone', 'contact_email' => 'General e-mail', 'contact_phone_admissions' => 'Admissions telephone',
    'contact_email_admissions' => 'Admissions e-mail', 'contact_website' => 'Official website', 'contact_map_url' => 'Map link', 'contact_facebook' => 'Facebook page');
$missing = 0;

View::portalHeader('Site photos and contact details', $self);
$placeholder = false;
foreach (array('contact_email', 'contact_email_admissions', 'contact_website') as $k) { if (stripos((string) setting($k, ''), '.example') !== false) { $placeholder = true; } }
if ($placeholder) {
    echo '<div class="ums-alert ums-alert-warning" role="alert"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><div><strong>Placeholder contact details are in use.</strong> The telephone numbers, addresses and e-mail addresses (ending in .example) were guessed for the demonstration and are not official. Replace them under System settings before the site goes live.</div></div>';
}
echo '<section class="ums-card pad"><h3>Contact details</h3><p class="muted">Only details entered here appear on the public site, printed documents and the assistant. Nothing is pre-filled: enter only details you have confirmed from the university\'s official publications, and keep the source in your records.</p><ul class="check-list">';
foreach ($need as $k => $label) {
    $has = trim((string) setting($k, '')) !== '';
    if (!$has) { $missing++; }
    echo '<li class="' . ($has ? 'ok' : 'todo') . '"><i class="fa-solid ' . ($has ? 'fa-circle-check' : 'fa-circle-exclamation') . '" aria-hidden="true"></i> ' . e($label) . ' <span class="muted">' . ($has ? 'configured' : 'requires administrator configuration') . '</span></li>';
}
echo '</ul><a class="btn btn-primary" href="' . e(url('portal/settings.php')) . '"><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit contact details</a> <a class="btn btn-light" href="' . e(url('contact.php')) . '" target="_blank" rel="noopener">View public contact page</a></section>';

echo '<section class="ums-card pad"><h3>Photographs</h3><p class="muted">Upload real photographs of your own campus, students and staff, or photographs you hold a licence for (for example from Unsplash or Pexels, which allow free use with their licence terms). Each photo needs alt text and a credit or licence line, which are stored with it. Photos are resized and re-encoded automatically (JPG and WebP, each under about 260 KB). Do not upload photographs of identifiable people without their consent. An empty slot simply shows no image.</p></section>';
echo '<div class="photo-grid">';
foreach ($slots as $slot => $d) {
    $has = SitePhotos::has($slot);
    $ver = $has ? (int) @filemtime(SitePhotos::dir() . $slot . (is_file(SitePhotos::dir() . $slot . '.jpg') ? '.jpg' : '.webp')) : 0;
    echo '<article class="ums-card photo-slot" id="slot-' . e($slot) . '"><div class="photo-preview' . ($slot === 'login' ? ' tall' : '') . '">';
    if ($has) {
        echo '<img src="' . e(url('assets/img/' . $slot . (is_file(SitePhotos::dir() . $slot . '.jpg') ? '.jpg' : '.webp') . '?v=' . $ver)) . '" alt="' . e(SitePhotos::alt($slot, $d[0])) . '" loading="lazy" width="' . (int) $d[1] . '" height="' . (int) $d[2] . '">';
    } else {
        echo '<span class="photo-empty"><i class="fa-regular fa-image" aria-hidden="true"></i> No photo yet</span>';
    }
    echo '</div><div class="pad-s"><h4>' . e($d[0]) . '</h4><p class="muted small">' . e($d[3]) . '. Shape: ' . (int) $d[1] . ' x ' . (int) $d[2] . ' px.</p>';
    echo '<form method="post" enctype="multipart/form-data" class="stack">' . csrf_field() . '<input type="hidden" name="slot" value="' . e($slot) . '">';
    echo '<div class="field"><label for="alt_' . e($slot) . '">Alt text (what the photo shows)</label><input id="alt_' . e($slot) . '" name="alt" maxlength="200" required value="' . e(trim((string) setting('photo_alt_' . $slot, ''))) . '"></div>';
    echo '<div class="field"><label for="cr_' . e($slot) . '">Credit or licence</label><input id="cr_' . e($slot) . '" name="credit" maxlength="250" required placeholder="For example: Photo by the university, 2026" value="' . e(SitePhotos::credit($slot)) . '"></div>';
    echo '<div class="field"><label for="f_' . e($slot) . '">' . ($has ? 'Replace photo' : 'Photo') . ' (JPG, PNG or WebP, up to 6 MB)</label><input id="f_' . e($slot) . '" type="file" name="photo" accept="image/jpeg,image/png,image/webp"></div>';
    echo '<div class="form-actions"><button class="btn btn-primary btn-sm" name="action" value="upload" type="submit"><i class="fa-solid fa-upload" aria-hidden="true"></i> Upload</button>';
    if ($has) {
        echo '<button class="btn btn-light btn-sm" name="action" value="meta" type="submit">Save text only</button><button class="btn btn-danger btn-sm" name="action" value="remove" type="submit" data-confirm="Remove this photo from the public site?"><i class="fa-solid fa-trash" aria-hidden="true"></i> Remove</button>';
    }
    echo '</div></form></div></article>';
}
echo '</div>';
View::portalFooter();
