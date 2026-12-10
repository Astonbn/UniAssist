<?php
namespace UniAssist\Core;

/** Page layouts (public site and staff/student portal), flash messages, error pages and the floating chatbot. */
class View
{
    /** Sidebar of the portal. 'perm' = permission needed (null: any signed-in user); 'role' = restrict to these role keys. */
    public static function portalMenu()
    {
        return array(
            array('Main', array(
                array('portal/index.php', 'Dashboard', 'fa-gauge-high', null),
                array('portal/announcements.php', 'Announcements', 'fa-bullhorn', null),
                array('portal/profile.php', 'My profile', 'fa-user', null),
                array('change-password.php', 'Change password', 'fa-key', null),
            )),
            array('Admissions', array(
                array('portal/my-applications.php', 'My applications', 'fa-file-signature', 'applications.apply'),
                array('portal/applications.php', 'Applications', 'fa-inbox', 'applications.view'),
                array('portal/intakes.php', 'Intakes', 'fa-door-open', 'applications.view'),
            )),
            array('Students', array(
                array('portal/registration.php', 'Course registration', 'fa-list-check', 'registration.self'),
                array('portal/students.php', 'Students', 'fa-user-graduate', 'students.view'),
                array('portal/registrations.php', 'Course registrations', 'fa-clipboard-check', 'registration.view'),
            )),
            array('Teaching', array(
                array('portal/my-courses.php', 'My courses', 'fa-chalkboard-user', 'teaching.own'),
                array('portal/results-queue.php', 'Results to process', 'fa-list-check', 'results.approve'),
                array('portal/results-queue.php', 'Results to publish', 'fa-square-check', 'results.publish'),
                array('portal/timetable-view.php', 'Timetable', 'fa-table-cells', 'timetable.view'),
                array('portal/grade-scale.php', 'Grading scale', 'fa-ranking-star', 'results.view'),
            )),
            array('My studies', array(
                array('portal/my-timetable.php', 'My timetable', 'fa-table-cells', 'results.self'),
                array('portal/my-attendance.php', 'My attendance', 'fa-user-check', 'results.self'),
                array('portal/my-results.php', 'My results', 'fa-award', 'results.self'),
                array('portal/transcript.php', 'Transcript', 'fa-scroll', 'results.self'),
            )),
            array('Finance', array(
                array('portal/my-fees.php', 'My fees', 'fa-wallet', 'finance.self'),
                array('portal/invoices.php', 'Invoices', 'fa-file-invoice-dollar', 'finance.view'),
                array('portal/payments.php', 'Payments', 'fa-money-bill-wave', 'finance.view'),
                array('portal/fee-structures.php', 'Fee structures', 'fa-list-ol', 'finance.view'),
            )),
            array('Campus services', array(
                array('portal/my-accommodation.php', 'My accommodation', 'fa-bed', 'accommodation.self'),
                array('portal/my-library.php', 'My library', 'fa-book-open', 'library.self'),
                array('portal/my-requests.php', 'My requests', 'fa-envelope-open-text', 'requests.self'),
                array('portal/accommodation.php', 'Accommodation', 'fa-bed', 'accommodation.manage'),
                array('portal/hostels.php', 'Hostels', 'fa-building', 'accommodation.manage'),
                array('portal/rooms.php', 'Rooms', 'fa-door-open', 'accommodation.manage'),
                array('portal/library-loans.php', 'Library loans', 'fa-book-bookmark', 'library.manage'),
                array('portal/library-items.php', 'Library catalogue', 'fa-books', 'library.manage'),
                array('portal/requests.php', 'Student requests', 'fa-inbox', 'requests.manage'),
                array('portal/request-types.php', 'Request types', 'fa-tags', 'requests.manage'),
            )),
            array('Human resources', array(
                array('portal/my-leave.php', 'My leave', 'fa-umbrella-beach', 'hr.self'),
                array('portal/leave-requests.php', 'Leave requests', 'fa-calendar-check', 'hr.manage'),
                array('portal/staff.php', 'Staff records', 'fa-id-badge', 'hr.manage'),
                array('portal/leave-types.php', 'Leave types', 'fa-list', 'hr.manage'),
            )),
            array('Academic structure', array(
                array('portal/faculties.php', 'Faculties', 'fa-building-columns', 'structure.view'),
                array('portal/departments.php', 'Departments', 'fa-sitemap', 'structure.view'),
                array('portal/programmes.php', 'Programmes', 'fa-graduation-cap', 'structure.view'),
                array('portal/academic-years.php', 'Academic years', 'fa-calendar', 'structure.view'),
                array('portal/semesters.php', 'Semesters', 'fa-calendar-week', 'structure.view'),
                array('portal/courses.php', 'Courses', 'fa-book', 'structure.view'),
                array('portal/programme-courses.php', 'Programme courses', 'fa-diagram-project', 'structure.view'),
                array('portal/course-prerequisites.php', 'Prerequisites', 'fa-link', 'structure.view'),
                array('portal/course-offerings.php', 'Course offerings', 'fa-calendar-plus', 'structure.view'),
                array('portal/course-lecturers.php', 'Lecturer assignments', 'fa-people-roof', 'timetable.view'),
                array('portal/timetable.php', 'Timetable slots', 'fa-clock', 'timetable.manage'),
                array('portal/venues.php', 'Venues', 'fa-door-closed', 'timetable.view'),
                array('portal/calendar-events.php', 'Academic calendar', 'fa-calendar-days', 'calendar.manage'),
                array('portal/contacts.php', 'Department contacts', 'fa-address-book', 'calendar.manage'),
            )),
            array('Communication', array(
                array('portal/announcements-manage.php', 'Manage announcements', 'fa-pen-to-square', 'announcements.manage'),
            )),
            array('Reports', array(
                array('portal/reports.php', 'Reports & analytics', 'fa-chart-column', 'reports.view'),
            )),
            array('Administration', array(
                array('portal/users.php', 'Users', 'fa-users', 'users.manage'),
                array('portal/roles.php', 'Roles & permissions', 'fa-user-shield', 'roles.manage'),
                array('portal/settings.php', 'System settings', 'fa-gear', 'settings.manage'),
                array('portal/site-photos.php', 'Site photos and contacts', 'fa-image', 'settings.manage'),
                array('portal/audit.php', 'Audit log', 'fa-clipboard-list', 'audit.view'),
                array('portal/integrations.php', 'Integrations', 'fa-plug', 'integrations.view'),
                array('admin/dashboard.php', 'Chatbot administration', 'fa-robot', 'chatbot.manage'),
            )),
        );
    }

    private static function flashHtml()
    {
        $f = get_flash();
        if (!$f) {
            return '';
        }
        $icons = array('success' => 'fa-circle-check', 'error' => 'fa-circle-exclamation', 'warning' => 'fa-triangle-exclamation', 'info' => 'fa-circle-info');
        $type = isset($icons[$f['type']]) ? $f['type'] : 'info';
        return '<div class="ums-alert ums-alert-' . e($type) . '" role="alert"><i class="fa-solid ' . $icons[$type] . '" aria-hidden="true"></i><div>' . e($f['message']) . '</div></div>';
    }

    private static function head($title, $bodyClass)
    {
        send_security_headers();
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>' . e($title) . ' | ' . e(setting('institution_name', 'Mukuni University')) . '</title>';
        echo '<meta name="robots" content="' . ($bodyClass === 'public' ? 'index,follow' : 'noindex,nofollow') . '">';
        echo '<link rel="stylesheet" href="' . asset('assets/vendor/fontawesome/css/all.min.css') . '">';
        echo '<link rel="stylesheet" href="' . asset('assets/css/ums.css') . '">';
        echo '<link rel="stylesheet" href="' . asset('assets/css/premium.css') . '">';
        if (is_file(UMS_ROOT . '/assets/img/favicon.png')) {
            echo '<link rel="icon" type="image/png" href="' . asset('assets/img/favicon.png') . '">';
        } elseif (is_file(UMS_ROOT . '/assets/img/favicon.ico')) {
            echo '<link rel="icon" href="' . asset('assets/img/favicon.ico') . '">';
        }
        echo '</head><body class="ums-' . e($bodyClass) . '">';
    }

    /** Institution name (settings). */
    public static function name()
    {
        return setting('institution_name', 'Mukuni University');
    }

    /** Logo image when assets/img/logo.svg (or .png) exists, otherwise a plain text wordmark. */
    public static function brand($light = false, $href = 'index.php')
    {
        $logo = '';
        foreach (array('logo.svg', 'logo-crest.png', 'logo.png') as $f) {
            if (is_file(UMS_ROOT . '/assets/img/' . $f)) {
                $logo = $f;
                break;
            }
        }
        $inner = $logo !== ''
            ? '<img src="' . asset('assets/img/' . $logo) . '" alt="" width="51" height="44" class="brand-logo"><span class="brand-name">' . e(self::name()) . '</span>'
            : '<span class="brand-mark" aria-hidden="true"><i class="fa-solid fa-graduation-cap"></i></span><span class="brand-name">' . e(self::name()) . '</span>';
        return '<a class="pub-brand' . ($light ? ' light' : '') . '" href="' . e(url($href)) . '">' . $inner . '</a>';
    }

    /**
     * A photo from assets/img/<name>.webp / .jpg. Returns '' when no file has been added yet, so layouts never show a broken image.
     * $decorative = true gives alt="" (background photos).
     */
    public static function photo($name, $alt, $w, $h, $class = '', $eager = false, $decorative = false)
    {
        $base = UMS_ROOT . '/assets/img/' . $name;
        $jpg = is_file($base . '.jpg');
        $webp = is_file($base . '.webp');
        if (!$jpg && !$webp) {
            return '';
        }
        $alt = \UniAssist\Modules\SitePhotos::alt($name, $alt);
        $img = '<img src="' . asset('assets/img/' . $name . ($jpg ? '.jpg' : '.webp')) . '" alt="' . ($decorative ? '' : e($alt)) . '" width="' . (int) $w . '" height="' . (int) $h . '"'
            . ($eager ? ' fetchpriority="high"' : ' loading="lazy" decoding="async"') . '>';
        $pic = $webp && $jpg ? '<source srcset="' . asset('assets/img/' . $name . '.webp') . '" type="image/webp">' : '';
        return '<picture class="photo ' . e($class) . '"' . ($decorative ? ' aria-hidden="true"' : '') . '>' . $pic . $img . '</picture>';
    }

    /** Decorative photo behind a page banner (empty if the photo has not been added). */
    public static function heroPhoto($name)
    {
        return self::photo($name, '', 1600, 600, 'hero-bg', true, true);
    }

    /** Rotating home banner: every uploaded slot among hero, hero2 .. hero5, as stacked pictures that assets/js/hero.js cross-fades. Returns '' when none exist. */
    public static function heroSlides()
    {
        $out = '';
        $n = 0;
        foreach (array('hero', 'hero2', 'hero3', 'hero4', 'hero5') as $slot) {
            $pic = self::photo($slot, 'Campus of ' . self::name(), 1920, 1080, 'hero-bg hero-slide' . ($n === 0 ? ' is-active' : ''), $n === 0, $n !== 0 ? false : false);
            if ($pic !== '') {
                $out .= $pic;
                $n++;
            }
        }
        if ($n === 0) {
            return '';
        }
        $dots = '';
        if ($n > 1) {
            $dots = '<div class="hero-dots" role="group" aria-label="Choose banner picture">';
            for ($i = 0; $i < $n; $i++) {
                $dots .= '<button type="button" class="hero-dot' . ($i === 0 ? ' is-active' : '') . '" aria-label="Picture ' . ($i + 1) . ' of ' . $n . '"></button>';
            }
            $dots .= '</div>';
        }
        return '<div class="hero-slides" data-hero-slides>' . $out . '</div>' . $dots;
    }

    /** Non-empty contact details from the settings, in display order: key => array(label, value, href|null). */
    public static function contacts()
    {
        $map = array(
            'contact_address' => array('Address', null),
            'contact_phone' => array('Telephone', 'tel'),
            'contact_email' => array('E-mail', 'mailto'),
            'contact_phone_admissions' => array('Admissions telephone', 'tel'),
            'contact_email_admissions' => array('Admissions e-mail', 'mailto'),
            'contact_email_finance' => array('Finance office', 'mailto'),
            'contact_email_registrar' => array('Registrar', 'mailto'),
            'contact_hours' => array('Office hours', null),
            'contact_website' => array('Website', 'url'),
        );
        $out = array();
        foreach ($map as $k => $m) {
            $v = trim((string) setting($k, ''));
            if ($v === '') {
                continue;
            }
            $href = null;
            if ($m[1] === 'tel') {
                $href = 'tel:' . preg_replace('/[^0-9+]/', '', $v);
            } elseif ($m[1] === 'mailto' && filter_var($v, FILTER_VALIDATE_EMAIL)) {
                $href = 'mailto:' . $v;
            } elseif ($m[1] === 'url' && preg_match('#^https?://#i', $v)) {
                $href = $v;
            }
            $out[$k] = array($m[0], $v, $href);
        }
        return $out;
    }

    /** Contact lines as HTML (label + value), used by the footer, contact page and printed documents. */
    public static function contactHtml(array $keys = array(), $tag = 'div')
    {
        $h = '';
        foreach (self::contacts() as $k => $c) {
            if ($keys && !in_array($k, $keys, true)) {
                continue;
            }
            $val = $c[2] ? '<a href="' . e($c[2]) . '">' . e($c[1]) . '</a>' : e($c[1]);
            $h .= '<' . $tag . ' class="contact-line"><span class="contact-label">' . e($c[0]) . '</span> ' . $val . '</' . $tag . '>';
        }
        return $h;
    }

    /** Letterhead and contact footer for printed invoices and receipts. */
    public static function printHead()
    {
        $logo = is_file(UMS_ROOT . '/assets/img/logo.png') ? '<img src="' . asset('assets/img/logo.png') . '" alt="" width="84" height="67" class="print-logo">' : '';
        return '<div class="print-head">' . $logo . '<span>' . e(self::name()) . '</span></div>';
    }

    public static function printFoot()
    {
        $c = self::contactHtml(array('contact_address', 'contact_phone', 'contact_email_finance', 'contact_email', 'contact_website'), 'span');
        return $c !== '' ? '<div class="print-foot">' . $c . '</div>' : '';
    }

    /* ------------------------------------------------------------ public site */

    public static function publicHeader($title, $active = '')
    {
        self::head($title, 'public');
        $nav = array('index.php' => array('Home', array('index.php')), 'about.php' => array('About', array('about.php')),
            'programmes.php' => array('Academics', array('programmes.php', 'faculties.php')), 'admissions.php' => array('Admissions', array('admissions.php', 'apply.php', 'track.php')),
            'services.php' => array('Student Services', array('services.php')), 'news.php' => array('News and Events', array('news.php', 'calendar.php')),
            'contact.php' => array('Contact', array('contact.php', 'faq.php')));
        echo '<a class="skip-link" href="#main">Skip to content</a>';
        echo '<header class="pub-header"><div class="wrap pub-bar">';
        echo self::brand();
        echo '<button type="button" class="nav-toggle" id="navToggle" aria-expanded="false" aria-controls="pubNav" aria-label="Open menu"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>';
        echo '<nav class="pub-nav" id="pubNav" aria-label="Main">';
        foreach ($nav as $file => $item) {
            $on = in_array($active, $item[1], true);
            echo '<a href="' . e(url($file)) . '"' . ($on ? ' class="active" aria-current="page"' : '') . '>' . e($item[0]) . '</a>';
        }
        echo '<span class="nav-actions">';
        if (Auth::check()) {
            echo '<a class="btn btn-primary btn-sm" href="' . e(url('portal/index.php')) . '">My portal</a>';
        } else {
            echo '<a class="btn btn-ghost btn-sm" href="' . e(url('login.php')) . '"><i class="fa-solid fa-lock" aria-hidden="true"></i> Student login</a><a class="btn btn-primary btn-sm" href="' . e(url('apply.php')) . '">Apply now</a>';
        }
        echo '</span></nav></div></header><main id="main">';
        echo self::flashHtml();
    }

    /** Social links that have been entered in the settings: array(label, icon, url). */
    public static function socials()
    {
        $map = array('contact_facebook' => array('Facebook', 'fa-brands fa-facebook-f'), 'contact_x' => array('X', 'fa-brands fa-x-twitter'), 'contact_linkedin' => array('LinkedIn', 'fa-brands fa-linkedin-in'),
            'contact_instagram' => array('Instagram', 'fa-brands fa-instagram'), 'contact_youtube' => array('YouTube', 'fa-brands fa-youtube'));
        $out = array();
        foreach ($map as $k => $m) {
            $v = trim((string) setting($k, ''));
            if ($v !== '' && preg_match('#^https?://#i', $v)) {
                $out[] = array($m[0], $m[1], $v);
            }
        }
        return $out;
    }

    public static function publicFooter()
    {
        $contact = self::contactHtml();
        echo '</main><footer class="pub-footer"><div class="wrap pub-foot-grid">';
        echo '<div><div class="foot-name">' . e(self::name()) . '</div>';
        $tag = trim((string) setting('institution_tagline', ''));
        if ($tag !== '') {
            echo '<p>' . e($tag) . '</p>';
        }
        $addr = trim((string) setting('contact_address', ''));
        if ($addr !== '') {
            echo '<p class="foot-address">' . nl2br(e($addr)) . '</p>';
        }
        $soc = self::socials();
        if ($soc) {
            echo '<div class="foot-social">';
            foreach ($soc as $x) {
                echo '<a href="' . e($x[2]) . '" rel="noopener" target="_blank" aria-label="' . e($x[0]) . '"><i class="' . e($x[1]) . '" aria-hidden="true"></i></a>';
            }
            echo '</div>';
        }
        echo '</div>';
        echo '<div><h4>Quick links</h4><a href="' . e(url('index.php')) . '">Home</a><a href="' . e(url('about.php')) . '">About</a><a href="' . e(url('news.php')) . '">News and events</a><a href="' . e(url('faq.php')) . '">FAQ</a><a href="' . e(url('contact.php')) . '">Contact</a></div>';
        echo '<div><h4>Academics</h4><a href="' . e(url('programmes.php')) . '">Programmes</a><a href="' . e(url('faculties.php')) . '">Faculties</a><a href="' . e(url('admissions.php')) . '">Admissions</a><a href="' . e(url('apply.php')) . '">Apply online</a><a href="' . e(url('calendar.php')) . '">Academic calendar</a></div>';
        echo '<div><h4>Student portal</h4><a href="' . e(url('login.php')) . '">Student login</a><a href="' . e(url('services.php')) . '">Student services</a><a href="' . e(url('track.php')) . '">Track an application</a><a href="' . e(url('forgot-password.php')) . '">Forgot password</a></div>';
        $rest = self::contactHtml(array('contact_phone', 'contact_email', 'contact_phone_admissions', 'contact_email_admissions', 'contact_hours', 'contact_website'));
        if ($rest !== '') {
            echo '<div><h4>Contact</h4>' . $rest . '</div>';
        }
        echo '</div><div class="wrap pub-copy">&copy; ' . date('Y') . ' ' . e(self::name()) . '. All rights reserved.</div></footer>';
        self::chatWidget();
        echo '<script src="' . asset('assets/js/ums.js') . '"></script></body></html>';
    }

    /* ------------------------------------------------------------ portal */

    public static function portalHeader($title, $activeFile = '')
    {
        $u = Auth::user();
        self::head($title, 'portal');
        $roles = $u ? Permission::roleKeys((int) $u['id']) : array();
        $roleNames = array();
        if ($roles) {
            $in = implode(',', array_fill(0, count($roles), '?'));
            $st = db()->prepare("SELECT role_name FROM roles WHERE role_key IN ($in) ORDER BY sort_order");
            $st->execute($roles);
            $roleNames = $st->fetchAll(\PDO::FETCH_COLUMN);
        }
        echo '<a class="skip-link" href="#main">Skip to content</a><div class="portal">';
        echo '<aside class="p-side" id="pSide" aria-label="Portal menu"><div class="p-side-top">' . self::brand(true, 'portal/index.php') . '</div><nav>';
        foreach (self::portalMenu() as $group) {
            $items = '';
            foreach ($group[1] as $it) {
                if ($it[3] !== null && !Permission::can($it[3])) {
                    continue;
                }
                $isActive = $activeFile !== '' && $activeFile === $it[0];
                $items .= '<a href="' . e(url($it[0])) . '"' . ($isActive ? ' class="active" aria-current="page"' : '') . '><i class="fa-solid ' . e($it[2]) . '" aria-hidden="true"></i><span>' . e($it[1]) . '</span></a>';
            }
            if ($items !== '') {
                echo '<div class="p-group">' . e($group[0]) . '</div>' . $items;
            }
        }
        echo '</nav><div class="p-side-foot"><a href="' . e(url('index.php')) . '"><i class="fa-solid fa-house" aria-hidden="true"></i><span>Public website</span></a>';
        echo '<form method="post" action="' . e(url('logout.php')) . '">' . csrf_field() . '<button type="submit"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i><span>Log out</span></button></form></div></aside>';
        echo '<div class="p-scrim" id="pScrim"></div><div class="p-main"><header class="p-top">';
        echo '<button type="button" class="icon-btn" id="pMenuBtn" aria-label="Open menu" aria-controls="pSide"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>';
        echo '<h1 class="p-title">' . e($title) . '</h1><div class="p-user"><div class="who"><strong>' . e($u ? $u['full_name'] : '') . '</strong><span>' . e(implode(', ', $roleNames)) . '</span></div>';
        echo ($u ? Avatar::badge((int) $u['id'], $u['full_name']) : '') . '</div></header>';
        echo '<main id="main" class="p-content">' . self::flashHtml();
    }

    public static function portalFooter()
    {
        echo '</main></div></div>';
        self::chatWidget();
        echo '<script src="' . asset('assets/js/ums.js') . '"></script></body></html>';
    }

    /** Page for login and password screens: photo/name panel beside the form. */
    public static function authHeader($title)
    {
        self::head($title, 'auth');
        echo '<div class="auth-split"><aside class="auth-side">' . self::photo('login', '', 900, 1200, 'auth-photo', true, true)
            . '<div class="auth-side-text"><div class="auth-side-name">' . e(self::name()) . '</div><p>Student and staff portal</p></div></aside>';
        echo '<main class="auth-wrap"><div class="auth-card">' . self::brand();
        echo '<h1>' . e($title) . '</h1>' . self::flashHtml();
    }

    public static function authFooter()
    {
        echo '<p class="auth-back"><a href="' . e(url('index.php')) . '"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to the website</a></p></div></main></div>';
        self::chatWidget();
        echo '<script src="' . asset('assets/js/ums.js') . '"></script></body></html>';
    }

    /** The floating student assistant: the existing chat page (chat.php) inside a window. */
    public static function chatWidget()
    {
        echo '<div class="chat-fab-wrap" id="chatWidget" data-src="' . e(url('chat.php?embed=1')) . '">';
        echo '<div class="chat-window" id="chatWindow" hidden role="dialog" aria-label="Student assistant"><div class="chat-window-bar"><span><i class="fa-solid fa-comments" aria-hidden="true"></i> Student assistant</span>';
        echo '<span><a href="' . e(url('chat.php')) . '" class="cw-btn" title="Open full screen" target="_blank" rel="noopener"><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i><span class="sr-only">Open full screen</span></a>';
        echo '<button type="button" class="cw-btn" id="chatClose" aria-label="Close chat"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></span></div>';
        echo '<iframe id="chatFrame" title="Student assistant" loading="lazy"></iframe></div>';
        echo '<button type="button" class="chat-fab" id="chatFab" aria-expanded="false" aria-controls="chatWindow" aria-label="Open the student assistant"><i class="fa-solid fa-comments" aria-hidden="true"></i><span>Ask a question</span></button></div>';
    }

    /** Standalone error page (403, 404 ...). Stops the request. */
    public static function error($code, $message)
    {
        http_response_code((int) $code);
        if (Auth::check()) {
            self::portalHeader($code === 403 ? 'Access denied' : 'Error', '');
            echo '<div class="ums-card empty"><i class="fa-solid fa-lock" aria-hidden="true"></i><h2>' . e($message) . '</h2><p><a class="btn btn-primary" href="' . e(url('portal/index.php')) . '">Back to my dashboard</a></p></div>';
            self::portalFooter();
        } else {
            self::publicHeader('Error');
            echo '<section class="wrap section"><div class="ums-card empty"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><h2>' . e($message) . '</h2><p><a class="btn btn-primary" href="' . e(url('index.php')) . '">Back to the home page</a></p></div></section>';
            self::publicFooter();
        }
        exit;
    }
}
