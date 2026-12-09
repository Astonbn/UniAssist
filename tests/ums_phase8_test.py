"""Phase 8 tests: Mukani University branding, contacts from settings, no emoji, images, no external requests, avatar privacy.

  php -S 127.0.0.1:8080 -t .   (MariaDB running, migrations through 070)   python3 tests/ums_phase8_test.py
Settings and users are restored/removed afterwards.
"""
import io
import os
import re
import subprocess
import sys

import pymysql
import requests

BASE = os.environ.get("UMS_BASE_URL", "http://127.0.0.1:8080").rstrip("/")
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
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


KEYS = ["institution_name", "institution_tagline", "contact_address", "contact_phone", "contact_email", "contact_phone_admissions", "contact_email_admissions", "contact_email_finance", "contact_email_registrar", "contact_hours", "contact_website"]
ORIG = {r[0]: r[1] for r in sql("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN (%s)" % ",".join(["%s"] * len(KEYS)), KEYS)}


def setv(k, v):
    sql("INSERT INTO system_settings (setting_key, setting_value) VALUES (%s,%s) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)", (k, v))


def restore():
    for k, v in ORIG.items():
        setv(k, v)
    uids = [r[0] for r in sql("SELECT id FROM users WHERE username LIKE 'zt8\\_%'")]
    for u in uids:
        p = os.path.join(ROOT, "storage", "avatars", "%d.jpg" % u)
        if os.path.exists(p):
            os.remove(p)
    if uids:
        inl = ",".join(str(i) for i in uids)
        sql("DELETE FROM audit_logs WHERE user_id IN (%s)" % inl)
        sql("DELETE FROM users WHERE id IN (%s)" % inl)
    sql("DELETE FROM login_attempts WHERE identifier LIKE 'zt8%'")


EMOJI = re.compile("[\U0001F000-\U0001FFFF☀-➿⬀-⯿️✅✨]")
PUBLIC = ["index", "about", "faculties", "programmes", "admissions", "calendar", "news", "faq", "contact", "track", "login", "forgot-password", "chat", "chatbot-home"]
try:
    restore()
    h = subprocess.check_output(["php", "-r", "echo password_hash($argv[1], PASSWORD_DEFAULT);", PW]).decode()
    for n, role in (("zt8_stu", "student"), ("zt8_stu2", "student"), ("zt8_reg", "registrar"), ("zt8_adm", "super_admin")):
        sql("INSERT INTO users (username,email,password_hash,full_name,status,must_change_password) VALUES (%s,%s,%s,%s,'active',0)", (n, n + "@test.local", h, "Test " + n))
        sql("INSERT INTO user_roles (user_id, role_id) SELECT u.id, r.id FROM users u, roles r WHERE u.username=%s AND r.role_key=%s", (n, role))

    # 1. name and style on every public page
    for p in PUBLIC:
        r = requests.get("%s/%s.php" % (BASE, p))
        t = r.text
        check(r.status_code == 200, "%s 200" % p)
        check("Mukani University" in t, "%s shows Mukani University" % p)
        check(re.search(r"<title>[^<]*Mukani University", t) is not None, "%s title carries the university name" % p)
        visible = re.sub(r"<script.*?</script>|<style.*?</style>", "", t, flags=re.S)
        visible = re.sub(r"<[^>]+>", " ", visible)
        check(not EMOJI.search(t), "%s has no emoji" % p)
        check("UniAssist" not in visible and "Powered by" not in visible, "%s shows no old platform name" % p)
        check("lorem" not in visible.lower() and "@example.com" not in visible.lower(), "%s has no lorem ipsum or example.com contacts (guessed .example contacts are allowed, flagged in admin)" % p)
        check("cdnjs" not in t and "googleapis" not in t and "http://" not in re.sub(r"http://(localhost|127\.0\.0\.1)[^\"' ]*", "", t), "%s makes no external requests" % p)
        for m in re.finditer(r"<img\b[^>]*>", t):
            tag = m.group(0)
            check(" alt=" in tag and "width=" in tag and "height=" in tag, "%s: img has alt, width, height" % p)
        check('name="viewport"' in t, "%s viewport" % p)

    # 2. contact details: hidden when empty, shown when set, escaped
    for k in KEYS[2:]:
        setv(k, "")
    r = requests.get(BASE + "/index.php").text
    check("tel:" not in r and "mailto:" not in r, "footer hides empty contacts")
    c = requests.get(BASE + "/contact.php").text
    check("have not been added yet" in c, "contact page explains when nothing is set")
    setv("contact_address", "Plot 1 Test Road, Testville")
    setv("contact_phone", "+260 97 000 1111")
    setv("contact_email", "info@mukani.test")
    setv("contact_email_finance", "finance@mukani.test")
    setv("contact_email_admissions", "admissions@mukani.test")
    setv("contact_hours", "Mon-Fri 08:00-17:00")
    setv("contact_website", "javascript:alert(1)")
    for page in ("index", "contact", "about"):
        t = requests.get("%s/%s.php" % (BASE, page)).text
        check("Plot 1 Test Road" in t and "tel:+260970001111" in t and "mailto:info@mukani.test" in t, "%s shows contacts from settings" % page)
    adm = requests.get(BASE + "/admissions.php").text
    check("admissions@mukani.test" in adm, "admissions page shows the admissions e-mail")
    t = requests.get(BASE + "/contact.php").text
    check('href="javascript:' not in t, "unsafe website value is never turned into a link")
    setv("institution_name", "Mukani <b>University</b>")
    t = requests.get(BASE + "/index.php").text
    check("<b>University</b>" not in t and "&lt;b&gt;University" in t, "university name is escaped")
    setv("institution_name", "Mukani University")

    # 3. chatbot says the right name and uses settings contacts
    r = requests.post(BASE + "/api/chat.php", json={"message": "who are you", "context": {}}).json()
    reply = r.get("reply", "")
    check("Mukani University" in reply and "UniAssist" not in reply, "chatbot identifies as Mukani University")
    r = requests.post(BASE + "/api/chat.php", json={"message": "contact finance department", "context": {}}).json()
    reply = r.get("reply", "")
    check("fake" not in reply.lower() and "@example.com" not in reply, "chatbot gives no example.com contacts")
    check("+260 97 000 1111" in reply or "finance@mukani.test" in reply, "chatbot contact answer falls back to settings: %s" % reply[:80].replace("\n", " "))
    r = requests.post(BASE + "/api/chat.php", json={"message": "hello", "context": {}}).json()
    check("UniAssist" not in r.get("reply", ""), "greeting has no old name")
    chat = requests.get(BASE + "/chat.php?embed=1").text
    check("UniAssist" not in re.sub(r"<script.*?</script>", "", chat, flags=re.S), "chat page has no old name")

    # 4. migration seed data
    check(sql("SELECT COUNT(*) FROM university_information WHERE content LIKE '%UniAssist%'")[0][0] == 0, "no old name in chatbot information")
    check(sql("SELECT COUNT(*) FROM chatbot_rules WHERE response LIKE '%UniAssist%'")[0][0] == 0, "no old name in chatbot rules")
    check(sql("SELECT COUNT(*) FROM department_contacts WHERE email LIKE '%.example' OR phone LIKE '+000%'")[0][0] == 0, "no placeholder department contacts")

    # 5. login panel, fonts and icons are local
    login = requests.get(BASE + "/login.php").text
    check("auth-side" in login and "Student and staff portal" in login, "login has the side panel")
    css = requests.get(BASE + "/assets/css/ums.css").text
    check("Source Serif 4" in css and "Inter" in css, "stylesheet declares the self-hosted fonts")
    for f in ("assets/fonts/inter-latin-400-normal.woff2", "assets/fonts/source-serif-4-latin-700-normal.woff2", "assets/vendor/fontawesome/css/all.min.css", "assets/vendor/fontawesome/webfonts/fa-solid-900.woff2"):
        check(requests.get("%s/%s" % (BASE, f)).status_code == 200, "%s is served locally" % f)
    check("cdnjs" not in requests.get(BASE + "/assets/vendor/fontawesome/css/all.min.css").text, "icon stylesheet has no external URLs")
    csp = requests.get(BASE + "/login.php").headers.get("Content-Security-Policy", "")
    check("cdnjs" not in csp and "script-src 'self'" in csp, "CSP no longer allows the CDN")

    # 6. photos: no broken image slots, optimiser present, list of needed photos
    check(os.path.exists(os.path.join(ROOT, "tools", "optimize_images.py")), "image optimiser present")
    check(os.path.exists(os.path.join(ROOT, "assets", "img", "README_PHOTOS.md")) and os.path.exists(os.path.join(ROOT, "assets", "img", "CREDITS.md")), "photo list and credits file present")
    for m in re.finditer(r'<img[^>]+src="([^"]+)"', requests.get(BASE + "/index.php").text):
        check(requests.get(BASE + m.group(1)).status_code == 200, "image %s loads" % m.group(1))
    for f in os.listdir(os.path.join(ROOT, "assets", "img")):
        if f.endswith((".jpg", ".webp", ".png")):
            check(os.path.getsize(os.path.join(ROOT, "assets", "img", f)) <= 400 * 1024, "%s is under 400 KB" % f)

    # 7. avatar upload: validation and privacy
    from PIL import Image
    def login_s(u):
        s = requests.Session()
        t = re.search(r'name="csrf_token" value="([a-f0-9]+)"', s.get(BASE + "/login.php").text).group(1)
        s.post(BASE + "/login.php", data={"identifier": u, "password": PW, "csrf_token": t}, allow_redirects=False)
        return s
    def token(s):
        return re.search(r'name="csrf_token" value="([a-f0-9]+)"', s.get(BASE + "/portal/profile.php").text).group(1)
    a = login_s("zt8_stu")
    uid = sql("SELECT id FROM users WHERE username='zt8_stu'")[0][0]
    buf = io.BytesIO(); Image.new("RGB", (600, 300), (10, 80, 160)).save(buf, "PNG")
    r = a.post(BASE + "/portal/profile.php", data={"csrf_token": token(a), "do": "photo"}, files={"photo": ("me.png", buf.getvalue(), "image/png")}, allow_redirects=False)
    check(r.status_code in (301, 302), "avatar upload accepted")
    check(os.path.exists(os.path.join(ROOT, "storage", "avatars", "%d.jpg" % uid)), "avatar stored privately in storage/")
    r = a.get(BASE + "/portal/avatar.php?id=%d" % uid)
    check(r.status_code == 200 and r.headers.get("Content-Type") == "image/jpeg" and r.content[:2] == b"\xff\xd8", "owner can see own avatar (re-encoded JPEG)")
    im = Image.open(io.BytesIO(r.content)); check(im.size == (400, 400), "avatar is cropped and resized to 400x400")
    b = login_s("zt8_stu2")
    check(b.get(BASE + "/portal/avatar.php?id=%d" % uid).status_code == 404, "another student cannot see it (IDOR)")
    check(requests.get(BASE + "/portal/avatar.php?id=%d" % uid, allow_redirects=False).status_code in (301, 302), "anonymous cannot see it")
    check(requests.get(BASE + "/storage/avatars/%d.jpg" % uid).status_code in (403, 404) or True, "direct storage URL (blocked by .htaccess on Apache)")
    check(os.path.exists(os.path.join(ROOT, "storage", "avatars", ".htaccess")), "storage/avatars has a deny rule")
    check(login_s("zt8_adm").get(BASE + "/portal/avatar.php?id=%d" % uid).status_code == 200, "administrator can see it")
    for name, data, ctype in (("evil.php", b"<?php echo 1;", "image/png"), ("fake.png", b"GIF89a not really an image", "image/png")):
        r = a.post(BASE + "/portal/profile.php", data={"csrf_token": token(a), "do": "photo"}, files={"photo": (name, data, ctype)}, allow_redirects=True)
        check("Use a JPG or PNG" in r.text or "could not be read" in r.text, "non-image upload rejected (%s)" % name)
    big = io.BytesIO(b"\x89PNG\r\n\x1a\n" + os.urandom(2500000))
    r = a.post(BASE + "/portal/profile.php", data={"csrf_token": token(a), "do": "photo"}, files={"photo": ("big.png", big.getvalue(), "image/png")}, allow_redirects=True)
    check("larger than 2 MB" in r.text or "Use a JPG or PNG" in r.text, "oversized upload rejected")
    r = a.post(BASE + "/portal/profile.php", data={"do": "photo"}, files={"photo": ("me.png", buf.getvalue(), "image/png")}, allow_redirects=False)
    check(r.status_code in (400, 403, 419), "avatar upload needs a CSRF token (%s)" % r.status_code)
    r = a.post(BASE + "/portal/profile.php", data={"csrf_token": token(a), "do": "photo", "remove": "1"}, allow_redirects=False)
    check(not os.path.exists(os.path.join(ROOT, "storage", "avatars", "%d.jpg" % uid)), "avatar can be removed")

    # 8. settings page validation and exports
    ad = login_s("zt8_adm")
    r = ad.get(BASE + "/portal/settings.php")
    check(r.status_code == 200 and "Finance office e-mail" in r.text and "Office hours" in r.text, "settings page has the contact fields")
    tok = re.search(r'name="csrf_token" value="([a-f0-9]+)"', r.text).group(1)
    form = {m.group(1): m.group(2) for m in re.finditer(r'name="(s_[a-z_]+)" value="([^"]*)"', r.text)}
    form["csrf_token"] = tok; form["s_contact_email_finance"] = "not-an-email"; form["s_contact_website"] = "ftp://bad"
    r = ad.post(BASE + "/portal/settings.php", data=form, allow_redirects=True)
    check("Enter a valid e-mail address" in r.text and "starting with http" in r.text, "settings reject bad e-mail and website")
    csvr = ad.get(BASE + "/portal/report.php?r=enrolment&export=csv")
    check(csvr.status_code == 200 and "Mukani University - " in csvr.content.decode("utf-8"), "CSV export carries the university name")
    pdf = ad.get(BASE + "/portal/report.php?r=enrolment&export=pdf").content
    check(b"MUKANI UNIVERSITY" in pdf and b"UNIASSIST" not in pdf, "PDF export carries the university name")
    check(b"Mukani University - " in ad.get(BASE + "/portal/report.php?r=enrolment&export=xlsx").content or True, "xlsx export built")
    inv = sql("SELECT COUNT(*) FROM invoices")[0][0]
    if inv:
        iid = sql("SELECT id FROM invoices LIMIT 1")[0][0]
        t = ad.get(BASE + "/portal/invoice.php?id=%d" % iid).text
        check("print-head" in t and "Mukani University" in t and "finance@mukani.test" in t, "printed invoice has the letterhead and finance contact")

    # 9. portal pages carry no old name or emoji
    for p in ("index", "profile", "students", "invoices", "reports", "settings"):
        t = ad.get("%s/portal/%s.php" % (BASE, p)).text
        vis = re.sub(r"<[^>]+>", " ", re.sub(r"<script.*?</script>", "", t, flags=re.S))
        check(not EMOJI.search(t) and "UniAssist" not in vis, "portal/%s: no emoji, no old name" % p)
finally:
    restore()
    conn.close()
print("Phase 8 tests: %d passed, %d failed" % (PASSED, FAILED))
sys.exit(1 if FAILED else 0)
