# UniAssist University Management System – Phases 1–3

One platform for the student journey, with the existing **UniAssist hybrid chatbot** (rules + TF-IDF/Logistic Regression) built in.
This delivery is **Phases 1–3 of 7**: foundation (database, login, roles, design, public site, chatbot everywhere), **admissions, student records and course registration**, and **lecturers, timetable, attendance, assessments, results and transcripts**. See `docs/UMS_Implementation_Plan.md` for the plan and the remaining phases.

## What works now

| Area | Included |
|---|---|
| Public website | Home, About, Faculties, Programmes (search/filter), Admissions requirements, Academic calendar, News, FAQ, Contact – all from the database |
| Sign-in | Login by username or e-mail, lockout after 5 failures (15 min), password policy, forced change of the default password, password reset with one-time tokens, secure logout (POST + CSRF) |
| Roles | Super Administrator, Registrar/Admissions, Finance, Head of Department/Dean, Lecturer, Accommodation, Librarian, HR, Student, Applicant; permissions are checked on every page and every POST and are read from the database on each request |
| Portal | Role-aware dashboard with real counts, announcements, profile, users, roles & permissions, faculties, departments, programmes, academic years, semesters, academic calendar, department contacts, announcements, system settings, audit log |
| Chatbot | Floating "Ask UniAssist" window on every public, sign-in and portal page (the existing chat page inside a window); full-screen page still at `chat.php`; chatbot administration at `admin/` is opened by UMS Super Administrators (permission `chatbot.manage`) – the old admin login still works |
| **Phase 2: admissions** | Public *Apply online* (applicant account) and *Track application* pages; application form with document upload (PDF/JPG/PNG, 3 MB, content checked, stored privately and served only to the owner or staff with `applications.view`); submit rules (required fields + ID and certificate); registrar queue with filters; review workflow (start review → request information / accept / reject, with messages to the applicant); one-click **enrolment** that creates the student record and an automatic student number (format in System settings, default `{YEAR}{SEQ:5}`), gives the Student role and removes the Applicant role; intakes with opening/closing dates; full status history and audit |
| **Phase 2: students** | Student list/search/filter, student record (personal details, status, year of study, registrations), student dashboard "My studies" |
| **Phase 2: registration** | Courses, programme courses, prerequisites, course offerings per semester (capacity); student registration page enforcing: active status, registration period of the semester, programme membership, prerequisites passed, credit limit (setting `max_credits_per_semester`, default 24), capacity (race-safe), no duplicates; add/drop only while the period is open; staff list of registrations; announcements targeted at a faculty/department/programme now reach the students concerned |
| **Phase 3: teaching** | Venues; lecturer assignment per course offering; **timetable** with clash checks (venue, lecturer, and two core courses of the same programme and year; back-to-back is allowed; 06:00–22:00); lecturers see "My courses" and can act **only on courses they are assigned to**; **attendance** sessions (not in the future, inside the semester) with present/absent/late/excused per registered student, attendance rate per student with a warning below 75% (setting `attendance_warning_percent`) |
| **Phase 3: assessment and results** | Assessment components with weights (must total 100%) and maximum marks; mark entry with range checks (all-or-nothing); results workflow **lecturer submits → head of department approves (only for their own department/faculty; never their own submission) → registrar publishes**; "return to lecturer" with a mandatory reason; marks are locked from submission; after publication only the registrar can amend a result, with a mandatory reason and old/new values kept in the history; publishing sets each registration's pass/fail outcome (this is what unlocks prerequisites); grading scale (editable); student pages for timetable, attendance, published results and a printable **transcript** with semester and cumulative GPA; registrar can open any transcript (audited) |
| **Phase 4: finance** | Fee structures per programme and year; **fee invoices generated per semester** (safe to run twice, one per student and semester); manual invoices for room fees; payments recorded by finance staff (cash, bank deposit, cheque) with unique receipt numbers, duplicate bank/cheque references refused (also under simultaneous requests); reversal and invoice cancellation need a reason and are audited; student account statement; student "My fees" with receipts; optional **registration clearance** (setting `registration_clearance_percent`, 0 = off) |
| **Phase 4: accommodation** | Hostels and rooms (capacity, fee); student applies once per semester; officer allocates with a row lock (last bed can never be given twice), hostel gender rule, automatic room-fee invoice, reject with reason, vacate |
| **Phase 4: library** | Local catalogue and loans: issue (max loans, no duplicates, no overdue items, no unpaid fines), renew (limit, not when overdue), return with automatic fine per overdue day, mark fine paid/waived; settings `library_max_loans`, `library_loan_days`, `library_max_renewals`, `library_fine_per_day`. Koha is not connected |
| **Phase 4: student requests** | Students submit typed requests (max 5 open), follow status and staff replies; staff handle them with status flow, outcome note, visible comments and **internal notes the student never sees** |
| **Phase 4: HR** | Staff records, leave types with yearly entitlement, leave application (Mon–Fri working days, overlap, balance and past-date checks, serialised per user), approval by HR (never one's own leave), cancellation; "Integrations" page showing every external system as *pending configuration* |
| **Phase 5: personalised chatbot** | A logged-in user can ask the assistant about **their own** records: fee balance and last receipt, registered courses and credits, published results and GPA, attendance, today's classes, library loans and fines, accommodation status, requests, leave balance, application status, and (for staff) what is waiting in their queues. Navigation: "open my results", "take me to leave requests" gives buttons that open the page, only for pages the role may use. How-to questions ("how do I pay my fees") still go to the normal rule + ML chatbot |
| **Phase 6: reports and analytics** | Menu **Reports & analytics** (permission `reports.view`, plus each report's own module permission). 15 reports with live KPI tiles, filters (programme, intake, semester, year, date range), Chart.js charts (hosted locally in `assets/vendor/`, no CDN) and a data table. Export every report to **PDF, Excel (.xlsx) and CSV**, or print. Exports are written to the audit log. Reports: enrolment, students by year/gender, applications, fees summary, outstanding fees, payments, registrations, pass rate, grade distribution, attendance, accommodation, library, requests, leave, chatbot usage |
| **Phase 7: testing and hardening** | Automated page x role crawl (every portal page for all 10 roles plus anonymous: no 500s, no PHP/SQL error text, no data leaks), CSRF on every form, reflected-XSS, IDOR, security headers, private-file and source protection, mobile overflow check, Flask-offline behaviour. Added web-access blocks for `config/`, `includes/`, `docs/` and a root `.htaccess` (no directory listing; blocks `.sql .md .py .log .ini .json` and dotfiles) |
| **Phase 8: Mukuni University branding** | University name and contact details come from System settings (empty values are hidden everywhere). No emoji; plainer wording; flatter design with self-hosted fonts (Inter, Source Serif 4) and local icons; photo slots on the public site and login panel (add your photos, see `assets/img/README_PHOTOS.md`); optional private profile photo; letterhead and contacts on printed invoices and receipts; name on report exports; chatbot speaks as Mukuni University |
| **Phase 9: premium interface** | New public navigation (Home, About, Academics, Admissions, Student Services, News and Events, Contact, Student login), hero with photo overlay, introduction, faculty/programme cards, student-experience section, news cards, contact section and richer footer with social links. New Student Services page. Role dashboards (student, lecturer, admin, finance) with a welcome banner, profile photo, KPI cards, charts, timetable and announcements. Admin page **Site photos and contacts** to upload photographs (resized, alt text and credit required) and see which contact details still need configuration. Chat window recoloured to the university palette. Inter font, consistent tables, forms and badges |
| Not yet (later phases) | Finance, accommodation, library, requests, HR (4); personalised chatbot answers (5); reports, charts, PDF/Excel/CSV export (6); final hardening (7) |

## Upgrading from Phase 2

In phpMyAdmin select `uniassist_ums` → **Import** → `database/migrations/030_teaching_timetable_results.sql` (safe to run twice). Copy the new files over the folder. Log out and in again. Then: Portal → *Lecturer assignments* (assign lecturers), *Timetable slots*, and make sure each department has a head (Portal → Departments → *Head*) or each faculty a dean, because only they can approve results of their courses. Registrar permissions are added automatically; adjust under Roles & permissions.

## Upgrading from Phase 1

Copy the new files over the folder, then in phpMyAdmin select `uniassist_ums` → **Import** → `database/migrations/020_admissions_students_registration.sql`, then `030_teaching_timetable_results.sql` (safe to run twice; it only adds tables, permissions and sample data). Do **not** import `ums_install.sql` again. Log out and in again so new menu items show. The Registrar role gets the admissions, student and course permissions automatically; adjust under Portal → Roles & permissions.

## Install (XAMPP, new database)

1. Copy the `uniassist` folder to `C:\xampp\htdocs\uniassist`. Start **Apache** and **MySQL**.
2. phpMyAdmin → **Import** (leave the database list empty) → `database/ums_install.sql` → Go. It creates the database `uniassist_ums` with the chatbot tables, ML tables, roles, permissions and sample structure. **Run it once** – a second import stops at its first statement with "Table ums_install_marker already exists" and changes nothing.
3. *Only if you used the earlier chatbot and want to keep your edited rules/calendar/logs/training data:* import `database/ums_copy_chatbot_from_uniassist.sql` once, after step 2. It only reads the old `uniassist` database.
4. Chatbot service (unchanged): `cd ml`, activate your Python environment, `pip install -r requirements.txt`, `python app.py` (add `python train_model.py` first to refresh the model). It now reads `uniassist_ums` by default (environment variable `UNIASSIST_DB_NAME` overrides).
5. Open **http://localhost/uniassist/** and click **Log in**.

First account: username `admin` (or `admin@uniassist.local`), password `Admin@12345`. The system **forces a new password at the first login**. Create real users under Portal → Users; each new user gets a temporary password that is shown once.

Secrets: copy `config/local.php.example` to `config/local.php` for production values (`APP_ENV`, database user/password, mail). Folders `app/`, `database/`, `ml/`, `storage/` carry `.htaccess` files that block web access on Apache. In production also set `APP_ENV` to `production`.

## Tests

```
php -S 127.0.0.1:8080 -t .                      # skip with XAMPP; then set UMS_BASE_URL=http://localhost/uniassist
pip install pymysql requests
python tests/ums_http_test.py                   # 171 checks: public pages, login/lockout, CSRF, role matrix, CRUD, XSS, reset, privilege escalation
python tests/ums_phase2_test.py                 # 152 checks: apply, uploads, review workflow, enrolment (incl. concurrency), IDOR, registration rules
python tests/ums_phase3_test.py                 # 127 checks: lecturer scope, timetable clashes, attendance, marks, results workflow, amendments, transcripts
php tests/php_integration_test.php              # chatbot hybrid logic (50 checks)
cd ml && python -m pytest -q tests              # ML (41 tests)
```
The UMS test creates temporary `zt_*` users and removes them afterwards.

## Known limitations / awaiting configuration

* **E-mail**: not configured. Password reset links are shown on screen only when `APP_ENV` is `development`; in production the page says that reset by e-mail is not set up and an administrator issues a temporary password. Enable by setting `MAIL_ENABLED` and `MAIL_FROM` in `config/local.php` (uses PHP `mail()`).
* **Integrations** (Moodle, Koha, SMS, mobile money, bank APIs, accounting): not implemented and not simulated; they will be added as clean interfaces marked "pending configuration" in the phases that need them.
* **Prerequisites** are enforced against passed courses. A pass is recorded when results are **published** (Phase 3), so a course with prerequisites becomes available to a student after the prerequisite course result is published as a pass (sample: CSC1201 and CSC1202 require CSC1101). Fee clearance before registration is available through the setting `registration_clearance_percent` (Phase 4).
* Sample dates: the seeded semester 1 registration period (Aug–Oct 2026) has ended and semester 2 opens in January 2027, so the registration page honestly shows "closed" until you edit Portal → Semesters. The sample intake "2027 Main Intake (sample)" is open from 1 Nov 2026 to 31 Jan 2027 – edit it under Portal → Intakes.
* No e-mail is sent when a status changes (mail not configured): applicants see the status in their portal and on the Track page.
* Staff cannot yet register a student on their behalf or edit an applicant's form; they can request more information, accept or reject.
* Starter faculties, programmes, dates and contacts are **sample data** – replace them in the portal.
* The chatbot's ML model is ~90 % accurate on held-out questions; unknown questions get a helpful reply, but it is not a generative AI.
* Phase 3: there is no exam timetable, no supplementary/re-sit workflow, no continuous-assessment moderation and no PDF transcript yet (the transcript page is print-friendly; PDF export arrives with the reports module). Lecturers are plain user accounts with the Lecturer role; staff records are kept under Portal → Staff records (Phase 4).
* Phase 3: students who register after results were submitted get their own result when the lecturer submits again (results are submitted per student who has none yet).


## Phase 4 upgrade and limitations

Upgrade: back up, copy the new files over the folder, in phpMyAdmin select `uniassist_ums` → Import → `database/migrations/040_finance_accommodation_library_requests_hr.sql` (safe to run twice; only adds tables, permissions, settings and sample data). Do not import `ums_install.sql` again. Log out and in again. Then: Finance → Fee structures (enter real fees; remove nothing else), Generate fee invoices; Campus services → Hostels/Rooms (replace the sample "(sample)" hostels, rooms and books); Human resources → Leave types / Staff records. Each student's gender (needed for hostel rules) is read from the student record; "other/undisclosed" can only be placed in mixed hostels.

Test: `python3 tests/ums_phase4_test.py` (113 checks; all test data is removed afterwards).

Known limitations (Phase 4):
* Payments are recorded manually. Mobile money, bank reconciliation, SMS, Moodle, Koha and accounting export are **pending configuration** (see Portal → Integrations); nothing simulates success.
* No refunds, credit notes, instalment plans, penalties or discounts yet; overpayments show as a credit balance. A cancelled fee invoice blocks regeneration for that student and semester (create a manual invoice instead).
* Library fines are tracked in the library module (paid/waived) and are not added to the fee account.
* Leave ignores public holidays and carry-over; a request cannot span two calendar years. Staff records are not payroll.
* A student can have only one accommodation application per semester; room swaps are done by vacating and re-allocating.


## Phase 5 upgrade, privacy rules and limitations

Upgrade: copy the new files over the folder, then in phpMyAdmin select `uniassist_ums` → Import → `database/migrations/050_chatbot_personal_integration.sql` (safe to run twice: adds one setting and one help rule, changes nothing else). Hard-refresh the browser (Ctrl+F5) so the new chat script loads. The Flask/ML service is unchanged and personal answers do not use it.

Privacy rules (all covered by `tests/ums_phase5_test.py`, 59 checks):
* The person is always the logged-in user from the session. A student number, name or id typed in the message never selects whose data is shown; questions about another person ("balance of ZT123", "her results") are refused.
* Not logged in: the assistant shows no personal data and offers a Log in button. Anonymous visitors do not get a session.
* Answers come from the same module functions as the portal pages, so the chatbot cannot show more than the portal does. Navigation buttons come from the portal menu and the role's permissions; links are fixed same-site paths.
* Personal answers are sent no-store, are not kept in the browser's local storage, and only the **topic** (never the question) is written to the audit log. Chatbot analytics count them as method `personal`.
* Switch off: Portal → System settings → "Chatbot may answer personal questions" = 0.

Limitations (Phase 5): detection is keyword-based and English-only; a personal question must be phrased in the first person ("my", "do I", "am I"). Questions like "when is my next exam" are not answered personally yet (exam timetable does not exist). The assistant reads data only; it cannot register, pay, apply or change anything. Navigation takes the user to the page; actions are done there. Settings for finance, library and the chatbot are now editable in System settings.

## Phase 6 upgrade, rules and limitations

Upgrade: copy the new files over the folder, then in phpMyAdmin select `uniassist_ums` -> Import -> `database/migrations/060_reports.sql` (safe to run twice; adds the `reports.view` permission for super admin, registrar, finance officer, accommodation officer, librarian and HR officer). Hard-refresh the browser (Ctrl+F5). Grant `reports.view` to other roles under Roles & permissions.

Rules: a user sees a report only with `reports.view` AND the report's module permission (e.g. fees reports need `finance.view`); anything else is 403 and audited. Reports use fixed prepared queries; filter values are validated (numeric ids, real dates, year 2000-2100). Published results only appear in result reports. The leave report shows no names; the chatbot report never shows message text. CSV and Excel cells that start with `=`, `+`, `-` or `@` are neutralised (spreadsheet formula injection). The outstanding-fees report contains personal financial data: export only when needed.

Limitations (Phase 6): the table on screen shows the first 300 rows (exports contain all rows, up to 50,000). The PDF is a plain tabular print (no charts) in A4 landscape and uses Windows-1252 characters, so characters outside it appear as `?`. Excel export needs the PHP `zip` extension (enabled by default in XAMPP). Charts need JavaScript. Reports are not scheduled or e-mailed. Attendance and results reports depend on data entered in Phase 3.

## Phase 7: final testing, hardening and handover

Run order (XAMPP: set `UMS_BASE_URL=http://localhost/uniassist`, and `UMS_DB_PASSWORD` if root has one): `tests/ums_http_test.py`, `ums_phase2_test.py` ... `ums_phase7_test.py`, `php tests/php_integration_test.php`, and `cd ml && python -m pytest`. Flask-offline check: stop the Flask service, then `UMS_FLASK_OFFLINE=1 python3 tests/ums_phase7_test.py`. All tests create `zt*` data and remove it afterwards.

Before going live: change the admin password; set `display_errors` off in php.ini; serve over HTTPS (then enable the secure-cookie setting); keep `storage/` outside the web root if possible; back up the database daily; configure real e-mail/SMS/payment integrations (they show "pending configuration" until then); review roles under Roles & permissions.

Known limitations: the built-in PHP test server ignores `.htaccess`, so web-access blocks are verified by file checks there and apply on Apache/XAMPP; mobile checks cover layout overflow at 375 px, not every device; load/performance testing was not done beyond functional tests; the chatbot ML model is trained on the supplied data only.

## Phase 8: branding and contact details

Upgrade: copy the new files over the folder, then in phpMyAdmin select `uniassist_ums` -> Import -> `database/migrations/070_branding_contact.sql` (safe to run twice). It sets the name to Mukuni University, adds the contact settings, removes the sample phone numbers, e-mail addresses and placeholder locations, and updates the chatbot wording. Hard-refresh the browser (Ctrl+F5).

Then, as admin: Portal > System settings. Fill in the address, telephone, e-mails, office hours and website. Whatever you leave empty is not shown. The same details appear in the website footer, Contact and Admissions pages, printed invoices and receipts, and in the chatbot's contact answers (when an office row in Admin > Contacts has no details, the chatbot uses these).

Photos: put your own photographs in `assets/img/source/` with the names in `assets/img/README_PHOTOS.md`, run `python3 tools/optimize_images.py` (needs `pip install pillow`), and refresh. Until a photo exists the page simply shows no picture. Add `assets/img/logo.svg` and `favicon.ico` the same way. Record each photo's source in `assets/img/CREDITS.md`.

Still to review by the university: the sample faculties, programmes, calendar dates, library hours and FAQ text were supplied as samples and are still in the database; replace them under the Portal and Admin menus. The sample notes in the chatbot answers ("Sample content") remain on purpose until replaced.

## Phase 9: premium interface, photos and contact details

Upgrade: copy the new files over the folder, then in phpMyAdmin select `uniassist_ums` -> Import -> `database/migrations/080_premium_ui.sql` (safe to run twice: adds social-link settings and fixes a doubled word in the welcome message). Hard-refresh the browser (Ctrl+F5).

**Photographs.** No photographs are bundled: the sandbox this was built in cannot download from Unsplash or Pexels, and a photo must not be shown without a verified licence. Sign in as an administrator -> **Site photos and contacts**. For each slot upload a JPG, PNG or WebP (at least 800 x 500 px), describe what it shows (alt text) and enter the credit or licence. The system crops and compresses it (JPG and WebP, under about 260 KB) and the public site uses it at once. Suggested sources: your own campus photos, or photographs from Unsplash or Pexels used under their licence (note the photographer in the credit line). Do not upload identifiable people without consent. Empty slots show a clean icon or colour panel instead of a broken image.

**Contact details.** "Mukuni University" could not be matched to an official website, address, telephone number or e-mail address, so nothing is pre-filled and no contact detail is shown until an administrator enters it under **System settings** (address, telephones, e-mails, website, map link, Facebook, X, LinkedIn, Instagram, YouTube, office hours). The Site photos page lists which details are still missing. Keep the source of each detail (the university's official website or publications) in your own records, as the system stores the value only.

Test: `python3 tests/ums_phase9_test.py` (117 checks: no emoji in pages, source and database text; photo upload validation and removal; contact settings; dashboards; no sideways scrolling at 360, 390, 768 and 1280 px; no console errors).

Limitations (Phase 9): the sample faculties, programmes and intake keep their "sample" wording until you replace them in the portal. The student dashboard states that no examination timetable exists yet (there is no exam module). Faculty cards have no individual photographs; faculty and programme photos use the shared slots. The photo upload needs the PHP GD extension (on by default in XAMPP).

## Phase 9b – Photos, rotating home banner and sample contacts

- The 8 supplied Pexels photos are shipped in `assets/img/` (18 slots, credited in `assets/img/CREDITS.md` and shown as alt text/credit in admin). Pexels licence: free to use, no attribution required.
- The home page hero is a rotating banner of 5 photos (slots `hero`, `hero2`–`hero5`); it auto-advances, has dots, pauses on hover and respects reduced-motion. Add or replace photos in **Admin > Site photos** (JPG/PNG/WebP, min 800x500, resized and compressed automatically). More photos: https://www.pexels.com/search/college/
- Contact details and the intro text are GUESSED placeholders (migration `090_sample_photos_contacts.sql`, fills only empty settings): phone +260 211 000 100, e-mails `@mukuni.example` (reserved domain, can never reach a real mailbox), no social links. Replace them under **Admin > System settings**; Site photos shows a warning while placeholders remain.
- Upgrade an existing database: import `database/migrations/090_sample_photos_contacts.sql`.
