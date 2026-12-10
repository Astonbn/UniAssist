"""Phase 9 tests: premium interface, photo management, contact settings, no emoji, responsive layout.

  php -S 127.0.0.1:8080 -t .   (MariaDB running, migrations through 080)   python3 tests/ums_phase9_test.py
Needs: pymysql, requests, pillow; optional playwright for the mobile overflow check. Test users use the prefix zt9; photos and settings are restored.
"""
import glob
import shutil
import tempfile
import io
import json
import os
import re
import subprocess
import sys

import pymysql
import requests
from PIL import Image

BASE = os.environ.get("UMS_BASE_URL", "http://127.0.0.1:8080").rstrip("/")
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
IMG = os.path.join(ROOT, "assets", "img")
PW = "Test-Passw0rd-1"
PASSED = FAILED = 0


def check(cond, label):
    global PASSED, FAILED
    if cond:
        PASSED += 1
    else:
        FAILED += 1
        print("FAIL:", label)


conn = pymysql.connect(host=os.environ.get("UMS_DB_HOST", "127.0.0.1"), user=os.environ.get("UMS_DB_USER", "root"), password=os.environ.get("UMS_DB_PASSWORD", ""), database="uniassist_ums", autocommit=True)
cur = conn.cursor()


def sql(q, a=None):
    cur.execute(q, a) if a else cur.execute(q)
    return cur.fetchall()


def login(user):
    s = requests.Session()
    t = re.search(r'name="csrf_token" value="([a-f0-9]+)"', s.get(BASE + "/login.php").text).group(1)
    s.post(BASE + "/login.php", data={"identifier": user, "password": PW, "csrf_token": t}, allow_redirects=False)
    return s


def token(s, path):
    return re.search(r'name="csrf_token" value="([a-f0-9]+)"', s.get(BASE + path).text).group(1)


EMOJI = re.compile("[\U0001F300-\U0001FAFF☀-➿⭐✅❌⚠✨⏰⌚️⬆⬇]")
KEYS = ["contact_address", "contact_phone", "contact_phone_admissions", "contact_email", "contact_email_admissions", "contact_email_finance", "contact_email_registrar", "contact_hours", "contact_website", "contact_facebook", "contact_x", "contact_instagram", "contact_youtube", "contact_linkedin", "site_intro_text"]
ORIG = {k: (sql("SELECT setting_value FROM system_settings WHERE setting_key=%s", (k,)) or [[""]])[0][0] for k in KEYS}
HAD = {os.path.basename(f) for f in glob.glob(os.path.join(IMG, "*.jpg")) + glob.glob(os.path.join(IMG, "*.webp"))}
BACKUP = tempfile.mkdtemp()
for f in glob.glob(os.path.join(IMG, "*.jpg")) + glob.glob(os.path.join(IMG, "*.webp")):
    shutil.copy2(f, BACKUP)
PHOTO_SET = sql("SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE 'photo_alt_%' OR setting_key LIKE 'photo_credit_%'")


def cleanup():
    uids = [r[0] for r in sql("SELECT id FROM users WHERE username LIKE 'zt9\\_%'")]
    if uids:
        inl = ",".join(str(i) for i in uids)
        sql("DELETE FROM students WHERE user_id IN (%s)" % inl)
        sql("DELETE FROM audit_logs WHERE user_id IN (%s)" % inl)
        sql("DELETE FROM users WHERE id IN (%s)" % inl)
    sql("DELETE FROM login_attempts WHERE identifier LIKE 'zt9%'")
    for f in glob.glob(os.path.join(IMG, "*.jpg")) + glob.glob(os.path.join(IMG, "*.webp")):
        if os.path.basename(f) not in HAD:
            os.remove(f)
    for k, v in ORIG.items():
        sql("INSERT INTO system_settings (setting_key,setting_value) VALUES (%s,%s) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)", (k, v))
    sql("DELETE FROM system_settings WHERE setting_key LIKE 'photo_alt_%' OR setting_key LIKE 'photo_credit_%'")
    for f in glob.glob(os.path.join(BACKUP, "*")):
        shutil.copy2(f, IMG)
    for k, v in PHOTO_SET:
        sql("INSERT INTO system_settings (setting_key,setting_value) VALUES (%s,%s)", (k, v))


cleanup()
hash_ = subprocess.check_output(["php", "-r", "echo password_hash($argv[1], PASSWORD_DEFAULT);", PW]).decode()
try:
    for n, r in (("zt9_sa", "super_admin"), ("zt9_stu", "student"), ("zt9_fin", "finance_officer")):
        sql("INSERT INTO users (username,email,password_hash,full_name,status,must_change_password) VALUES (%s,%s,%s,%s,'active',0)", (n, n + "@test.local", hash_, "Test " + n))
        sql("INSERT INTO user_roles (user_id, role_id) SELECT u.id,r.id FROM users u, roles r WHERE u.username=%s AND r.role_key=%s", (n, r))
    cs = sql("SELECT id FROM programmes ORDER BY id LIMIT 1")[0][0]
    sql("INSERT INTO students (user_id, student_number, programme_id, enrolled_on, gender) SELECT id,'ZT9S1',%s,CURDATE(),'female' FROM users WHERE username='zt9_stu'", (cs,))
    sa, stu, fin = login("zt9_sa"), login("zt9_stu"), login("zt9_fin")

    # ---- public site structure
    home = requests.get(BASE + "/index.php").text
    for label in ("Home", "About", "Academics", "Admissions", "Student Services", "News and Events", "Contact", "Student login"):
        check(label in home, "nav contains %s" % label)
    for label in ("Apply now", "Student portal", "Faculties and programmes", "Studying here", "Latest from the university", "Get in touch", "Quick links"):
        check(label in home, "home section: %s" % label)
    check(requests.get(BASE + "/services.php").status_code == 200, "services page 200")
    check("premium.css" in home and "Inter" in open(os.path.join(ROOT, "assets", "css", "ums.css")).read(), "premium stylesheet + Inter font")
    check(os.path.exists(os.path.join(ROOT, "assets", "css", "premium.css")), "premium.css exists")

    # ---- no emoji anywhere (rendered pages and source)
    pages = ["/index.php", "/about.php", "/services.php", "/programmes.php", "/faculties.php", "/admissions.php", "/news.php", "/calendar.php", "/contact.php", "/faq.php", "/login.php", "/chat.php", "/apply.php", "/track.php"]
    for p in pages:
        check(not EMOJI.search(requests.get(BASE + p).text), "no emoji on %s" % p)
    for p in ("/portal/index.php", "/portal/site-photos.php", "/portal/settings.php", "/portal/reports.php", "/portal/announcements.php", "/portal/users.php", "/portal/students.php"):
        check(not EMOJI.search(sa.get(BASE + p).text), "no emoji on %s" % p)
    bad = []
    for f in glob.glob(os.path.join(ROOT, "**", "*"), recursive=True):
        if f.endswith((".php", ".js", ".css", ".html")) and "/vendor/" not in f and "/tests/" not in f and "/node_modules/" not in f:
            if EMOJI.search(open(f, encoding="utf-8", errors="ignore").read()):
                bad.append(os.path.relpath(f, ROOT))
    check(not bad, "no emoji in source files %s" % bad[:3])
    dbbad = sql("SELECT COUNT(*) FROM chatbot_rules") and [r for t, c in (("chatbot_rules", "response"), ("university_information", "content"), ("announcements", "body")) for r in sql("SELECT %s FROM %s" % (c, t)) if r[0] and EMOJI.search(r[0])]
    check(not dbbad, "no emoji in chatbot/info/announcement text in the database")

    # ---- images always have alt text
    for p in ("/index.php", "/services.php", "/about.php"):
        imgs = re.findall(r"<img\b[^>]*>", requests.get(BASE + p).text)
        check(all("alt=" in i for i in imgs), "all images on %s have an alt attribute" % p)

    # ---- contact details: nothing invented, shown only when entered
    for k in KEYS:
        sql("UPDATE system_settings SET setting_value='' WHERE setting_key=%s", (k,))
    c = requests.get(BASE + "/contact.php").text
    check("have not been added yet" in c and "tel:" not in c and "mailto:" not in c, "empty contact settings publish nothing")
    check("fa-facebook" not in requests.get(BASE + "/index.php").text, "no social icons when none configured")
    check(len(re.findall(r"<picture[^>]*hero-slide", requests.get(BASE + "/index.php").text)) == 5, "five rotating banner pictures on the home page")
    t = token(sa, "/portal/settings.php")
    form = {"csrf_token": t}
    for r in sql("SELECT setting_key, setting_value FROM system_settings"):
        if r[0] in ("institution_name", "currency", "student_number_format", "registration_clearance_percent", "library_max_loans", "library_loan_days", "library_max_renewals", "library_fine_per_day", "chatbot_personal_enabled", "institution_tagline", "about_text"):
            form["s_" + r[0]] = r[1]
    form.update({"s_contact_address": "Test Address Line", "s_contact_phone": "+260 000 000000", "s_contact_email": "test@example.org", "s_contact_facebook": "https://example.org/fb", "s_contact_x": "https://example.org/x", "s_contact_linkedin": "javascript:alert(1)", "s_site_intro_text": "Intro text for test."})
    r = sa.post(BASE + "/portal/settings.php", data=form, allow_redirects=False)
    check(r.status_code in (200, 302) and sql("SELECT setting_value FROM system_settings WHERE setting_key='contact_linkedin'")[0][0] == "", "javascript: social link refused by validation")
    form["s_contact_linkedin"] = "https://example.org/in"
    sa.post(BASE + "/portal/settings.php", data=form, allow_redirects=False)
    h = requests.get(BASE + "/index.php").text
    check("Test Address Line" in h and "fa-facebook" in h and "fa-x-twitter" in h and "fa-linkedin" in h and "Intro text for test." in h, "entered details and social links appear on the home page and footer")
    check('href="mailto:test@example.org"' in requests.get(BASE + "/contact.php").text, "contact page shows entered e-mail as a link")

    # ---- photo management
    check(stu.get(BASE + "/portal/site-photos.php").status_code == 403 and fin.get(BASE + "/portal/site-photos.php").status_code == 403, "only settings managers open Site photos")
    check(requests.get(BASE + "/portal/site-photos.php", allow_redirects=False).status_code == 302, "anonymous redirected from Site photos")
    sql("UPDATE system_settings SET setting_value='a@mukuni.example' WHERE setting_key='contact_email_admissions'")
    page = sa.get(BASE + "/portal/site-photos.php").text
    check("Contact details" in page and "Placeholder contact details are in use" in page, "page warns that placeholder contact details are in use")

    def png(w, h, color=(30, 90, 160)):
        b = io.BytesIO(); Image.new("RGB", (w, h), color).save(b, "PNG"); return b.getvalue()

    def upload(slot, data, name="p.png", mime="image/png", alt="Students walking on the campus", credit="Test photo, own work", tok=True):
        d = {"slot": slot, "action": "upload", "alt": alt, "credit": credit}
        if tok:
            d["csrf_token"] = token(sa, "/portal/site-photos.php")
        return sa.post(BASE + "/portal/site-photos.php", data=d, files={"photo": (name, data, mime)}, allow_redirects=True)

    sha = lambda f: __import__("hashlib").md5(open(os.path.join(IMG, f), "rb").read()).hexdigest()
    before = sha("hero.jpg") if os.path.exists(os.path.join(IMG, "hero.jpg")) else None
    r = upload("hero", b"not an image at all", "x.jpg", "image/jpeg")
    check("JPG, PNG or WebP" in r.text and (before is None or sha("hero.jpg") == before), "non-image disguised as .jpg refused")
    r = upload("hero", png(200, 100))
    check("too small" in r.text and (before is None or sha("hero.jpg") == before), "tiny image refused")
    r = upload("hero", png(1200, 800), alt="")
    check("alt text" in r.text.lower() and (before is None or sha("hero.jpg") == before), "upload without alt text refused")
    r = upload("../evil", png(1200, 800))
    check("Unknown photo slot" in r.text and not os.path.exists(os.path.join(ROOT, "assets", "evil.jpg")), "path-traversal slot refused")
    r = upload("hero", png(1200, 800), tok=False)
    check(r.status_code in (400, 403) or (before is None or sha("hero.jpg") == before), "upload without CSRF token refused")
    r = upload("hero", png(2400, 1500))
    check(os.path.exists(os.path.join(IMG, "hero.jpg")), "valid photo saved")
    if os.path.exists(os.path.join(IMG, "hero.jpg")):
        im = Image.open(os.path.join(IMG, "hero.jpg"))
        check(im.size == (1920, 1080) and os.path.getsize(os.path.join(IMG, "hero.jpg")) < 270 * 1024, "photo cropped to 1920x1080 and under 270 KB")
    h = requests.get(BASE + "/index.php").text
    check("hero-photo" in h and "assets/img/hero.jpg" in h and h.count("hero-slide") >= 2 and "data-hero-slides" in h, "home page uses the hero photo in a rotating banner")
    upload("library", png(1500, 1000, (120, 60, 40)), alt="Students reading in the library", credit="Own work")
    h = requests.get(BASE + "/index.php").text
    check('alt="Students reading in the library"' in h, "student-experience card shows photo with saved alt text")
    check(requests.get(BASE + "/assets/img/library.jpg").status_code == 200, "uploaded photo is served")
    check("Own work" in sa.get(BASE + "/portal/site-photos.php").text, "credit shown in admin")
    t = token(sa, "/portal/site-photos.php")
    sa.post(BASE + "/portal/site-photos.php", data={"csrf_token": t, "slot": "hero", "action": "remove"})
    sa.post(BASE + "/portal/site-photos.php", data={"csrf_token": token(sa, "/portal/site-photos.php"), "slot": "library", "action": "remove"})
    check(not os.path.exists(os.path.join(IMG, "hero.jpg")) and "assets/img/hero.jpg" not in requests.get(BASE + "/index.php").text, "removed photo disappears from the site")
    check(sql("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'sitephoto.%'")[0][0] >= 3, "photo changes audited")

    # ---- dashboards
    sd = stu.get(BASE + "/portal/index.php").text
    check("Quick actions" in sd and "Today" in sd and "Examinations" in sd and "Fee balance" in sd and "Recent announcements" in sd and "ZT9S1" in sd, "student dashboard: banner, fees, classes, quick actions, announcements")
    check("Active students by programme" not in sd and "Total invoiced" not in sd, "student dashboard shows no admin or finance data")
    fd = fin.get(BASE + "/portal/index.php").text
    check("Total invoiced" in fd and "Revenue" in fd and "Fee collection" in fd and 'id="dash-charts"' in fd, "finance dashboard: figures and charts")
    ad = sa.get(BASE + "/portal/index.php").text
    check("Student enrolment" in ad and "Admissions" in ad and 'id="dash-charts"' in ad and "chart.umd.js" in ad, "admin dashboard: charts")
    m = re.search(r'id="dash-charts">(.*?)</script>', ad, re.S)
    check(bool(m) and isinstance(json.loads(m.group(1)), dict), "dashboard chart JSON is valid")
    check(os.path.getsize(os.path.join(ROOT, "assets", "js", "dash.js")) > 0 and requests.get(BASE + "/assets/js/dash.js").status_code == 200, "dash.js served")

    # ---- chat widget colours: no off-palette gold in the stylesheets
    for f in ("style.css", "admin.css"):
        check("f0a81c" not in open(os.path.join(ROOT, "assets", "css", f)).read().lower(), "old gold accent removed from %s" % f)

    # ---- responsive: no horizontal overflow at phone/tablet width, no console errors
    try:
        from playwright.sync_api import sync_playwright
        with sync_playwright() as p:
            b = p.chromium.launch()
            for vw in (360, 390, 768, 1280):
                ctx = b.new_context(viewport={"width": vw, "height": 800})
                pg = ctx.new_page()
                errs = []
                pg.on("console", lambda m: errs.append(m.text) if m.type == "error" else None)
                pg.on("pageerror", lambda e: errs.append(str(e)))
                for path in ("/index.php", "/services.php", "/contact.php", "/login.php", "/chat.php"):
                    pg.goto(BASE + path); pg.wait_for_load_state("networkidle")
                    w = pg.evaluate("[document.documentElement.scrollWidth, window.innerWidth]")
                    check(w[0] <= w[1] + 1, "%s no horizontal overflow at %d px" % (path, vw))
                pg.goto(BASE + "/login.php"); pg.fill("input[name=identifier]", "zt9_sa"); pg.fill("input[name=password]", PW); pg.click("button[type=submit]"); pg.wait_for_load_state("networkidle")
                for path in ("/portal/index.php", "/portal/site-photos.php", "/portal/reports.php", "/portal/users.php", "/portal/settings.php"):
                    pg.goto(BASE + path); pg.wait_for_load_state("networkidle")
                    w = pg.evaluate("[document.documentElement.scrollWidth, window.innerWidth]")
                    check(w[0] <= w[1] + 1, "%s no horizontal overflow at %d px" % (path, vw))
                check(not errs, "no console errors at %d px %s" % (vw, errs[:2]))
                ctx.close()
            b.close()
    except ImportError:
        print("note: playwright not installed, responsive checks skipped")
finally:
    cleanup()
    conn.close()
print("Phase 9 tests: %d passed, %d failed" % (PASSED, FAILED))
sys.exit(1 if FAILED else 0)
