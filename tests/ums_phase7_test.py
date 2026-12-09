"""Phase 7 hardening tests: page x role crawl, CSRF, headers, private files, mobile layout hints, Flask-offline behaviour.

  php -S 127.0.0.1:8080 -t .   (MariaDB running)   python3 tests/ums_phase7_test.py
Test users use the prefix zt7 and are removed afterwards. Set UMS_FLASK_OFFLINE=1 to also run the Flask-offline checks
(stop the Flask service first).
"""
import glob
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


def login(user):
    s = requests.Session()
    t = re.search(r'name="csrf_token" value="([a-f0-9]+)"', s.get(BASE + "/login.php").text).group(1)
    s.post(BASE + "/login.php", data={"identifier": user, "password": PW, "csrf_token": t}, allow_redirects=False)
    return s


def cleanup():
    uids = [r[0] for r in sql("SELECT id FROM users WHERE username LIKE 'zt7\\_%'")]
    if uids:
        inl = ",".join(str(i) for i in uids)
        sql("DELETE FROM students WHERE user_id IN (%s)" % inl)
        sql("DELETE FROM staff_profiles WHERE user_id IN (%s)" % inl)
        sql("DELETE FROM audit_logs WHERE user_id IN (%s)" % inl)
        sql("DELETE FROM users WHERE id IN (%s)" % inl)
    sql("DELETE FROM login_attempts WHERE identifier LIKE 'zt7%'")


BAD = re.compile(r"Fatal error|Parse error|Warning:|Notice:|Deprecated:|Uncaught|Stack trace|SQLSTATE|PDOException")
cleanup()
hash_ = subprocess.check_output(["php", "-r", "echo password_hash($argv[1], PASSWORD_DEFAULT);", PW]).decode()
ROLES = [r[0] for r in sql("SELECT role_key FROM roles ORDER BY id")]
try:
    for rk in ROLES:
        n = "zt7_" + rk[:14]
        sql("INSERT INTO users (username,email,password_hash,full_name,status,must_change_password) VALUES (%s,%s,%s,%s,'active',0)", (n, n + "@test.local", hash_, "Test " + rk))
        sql("INSERT INTO user_roles (user_id, role_id) SELECT u.id, r.id FROM users u, roles r WHERE u.username=%s AND r.role_key=%s", (n, rk))
    cs = sql("SELECT id FROM programmes ORDER BY id LIMIT 1")[0][0]
    if "student" in ROLES:
        sql("INSERT INTO students (user_id, student_number, programme_id, enrolled_on, gender) SELECT id,'ZT7S1',%s,CURDATE(),'male' FROM users WHERE username=%s", (cs, "zt7_student"))

    pages = sorted(os.path.basename(p) for p in glob.glob(os.path.join(ROOT, "portal", "*.php")))
    public = sorted(os.path.basename(p) for p in glob.glob(os.path.join(ROOT, "*.php")))
    SKIP_GET = {"logout.php"}
    check(len(pages) > 60, "found %d portal pages" % len(pages))

    # 1. anonymous: every portal page needs login, nothing leaks
    anon = requests.Session()
    for p in pages:
        r = anon.get(BASE + "/portal/" + p, allow_redirects=False)
        check(r.status_code in (301, 302, 401, 403) and "Test " not in r.text, "anonymous /portal/%s -> %s" % (p, r.status_code))

    # 2. every role x every page: never 500 and never PHP/SQL error text
    for rk in ROLES:
        s = login("zt7_" + rk[:14])
        for p in pages:
            if p in SKIP_GET:
                continue
            r = s.get(BASE + "/portal/" + p, allow_redirects=False)
            ok = r.status_code in (200, 301, 302, 400, 403, 404) and not BAD.search(r.text)
            check(ok, "%s /portal/%s -> %s%s" % (rk, p, r.status_code, " (error text)" if BAD.search(r.text) else ""))
        for p in ("admin/dashboard.php", "admin/index.php"):
            r = s.get(BASE + "/" + p, allow_redirects=False)
            if rk != "super_admin":
                check(r.status_code in (301, 302, 403, 404), "%s cannot open /%s (%s)" % (rk, p, r.status_code))

    # 3. CSRF: POST without a token is refused on every page that contains a form
    s = login("zt7_super_admin")
    forms = 0
    for p in pages:
        if p in SKIP_GET:
            continue
        r = s.get(BASE + "/portal/" + p, allow_redirects=False)
        if r.status_code == 200 and re.search(r'<form[^>]*method="post"', r.text, re.I):
            forms += 1
            before = sql("SELECT COUNT(*) FROM audit_logs")[0][0]
            pr = s.post(BASE + "/portal/" + p, data={"id": "1", "action": "delete"}, allow_redirects=False)
            after = sql("SELECT COUNT(*) FROM audit_logs")[0][0]
            check(pr.status_code in (400, 403, 419) or (pr.status_code in (200, 301, 302) and after == before), "CSRF: POST without token changes nothing on %s (%s)" % (p, pr.status_code))
            check(not BAD.search(pr.text), "CSRF: no error text on %s" % p)
    check(forms >= 10, "CSRF checked on %d forms" % forms)

    # 4. security headers and cookies
    r = requests.get(BASE + "/login.php")
    check(r.headers.get("X-Content-Type-Options") == "nosniff", "nosniff header")
    check("SAMEORIGIN" in r.headers.get("X-Frame-Options", "") or "frame-ancestors" in r.headers.get("Content-Security-Policy", ""), "clickjacking protection")
    csp = r.headers.get("Content-Security-Policy", "")
    check("script-src 'self'" in csp and "unsafe-inline" not in csp.split("script-src")[1].split(";")[0], "CSP script-src self without unsafe-inline")
    ck = r.headers.get("Set-Cookie", "")
    check("HttpOnly" in ck and "SameSite" in ck, "session cookie HttpOnly + SameSite")
    check(re.search(r"<script(?![^>]*\bsrc=)(?![^>]*application/json)[^>]*>", requests.get(BASE + "/portal/reports.php").text) is None, "no inline executable script on public pages")

    # 5. private files and sources not web-accessible (Apache honours .htaccess; php -S does not, so verify the rules files too)
    for d in ("app", "config", "database", "includes", "tests", "docs", "ml", "storage"):
        f = os.path.join(ROOT, d, ".htaccess")
        check(os.path.exists(f) and "Require all denied" in open(f).read(), "%s/.htaccess denies web access" % d)
    root_ht = open(os.path.join(ROOT, ".htaccess")).read()
    check("-Indexes" in root_ht and "sql" in root_ht and "md" in root_ht, "root .htaccess blocks listing and data files")
    for path in ("/config/database.php", "/app/bootstrap.php", "/includes/auth.php", "/includes/functions.php"):
        r = requests.get(BASE + path, allow_redirects=False)
        check("<?php" not in r.text and "password" not in r.text.lower() and r.status_code < 500, "%s does not reveal source (%s)" % (path, r.status_code))
    for path in ("/storage/private_documents/", "/storage/logs/", "/.git/config"):
        code = requests.get(BASE + path, allow_redirects=False).status_code
        check(code in (301, 302, 403, 404), "%s not exposed (%s)" % (path, code))

    # 6. user input never reflected unescaped
    xss = "<img src=x onerror=alert(1)>"
    for p in ("login.php", "track.php", "faq.php", "news.php", "programmes.php", "forgot-password.php"):
        r = requests.get(BASE + "/" + p, params={"q": xss, "ref": xss, "search": xss, "id": xss}, allow_redirects=False)
        check(xss not in r.text and r.status_code < 500, "no reflected XSS / error on /%s" % p)
    r = s.get(BASE + "/portal/users.php", params={"q": xss, "search": xss})
    check(xss not in r.text and r.status_code < 500, "no reflected XSS on users search")

    # 7. IDOR spot check: student cannot open another student's invoice/payment/request by id
    st = login("zt7_student")
    for p in ("invoice.php", "payment.php", "request.php", "student-account.php"):
        for i in (1, 2, 3, 999999):
            r = st.get(BASE + "/portal/%s?id=%d" % (p, i), allow_redirects=False)
            check(r.status_code in (302, 403, 404) and not BAD.search(r.text), "student IDOR %s?id=%d -> %s" % (p, i, r.status_code))

    # 8. mobile: viewport meta and responsive stylesheet on key pages
    for path in ("/index.php", "/login.php", "/chat.php"):
        t = requests.get(BASE + path).text
        check('name="viewport"' in t, "viewport meta on %s" % path)
    css = open(os.path.join(ROOT, "assets", "css", "ums.css")).read()
    check("@media (max-width" in css and "table-scroll" in css, "responsive CSS and scrollable tables")

    # 9. Flask offline: portal and rule fallback remain usable
    if os.environ.get("UMS_FLASK_OFFLINE"):
        r = requests.post(BASE + "/api/chat.php", json={"message": "how do I apply for admission", "context": {}}, timeout=30)
        check(r.status_code == 200 and r.headers.get("Content-Type", "").startswith("application/json") and not BAD.search(r.text), "chat API answers with Flask offline")
        r = requests.post(BASE + "/api/chat.php", json={"message": "asdf qwer zxcv", "context": {}}, timeout=30)
        check(r.status_code == 200 and "reply" in r.text, "chat API graceful for unknown text with Flask offline")
        check(requests.get(BASE + "/index.php").status_code == 200, "public site works with Flask offline")
        check(login("zt7_super_admin").get(BASE + "/portal/index.php").status_code == 200, "portal works with Flask offline")
finally:
    cleanup()
    conn.close()
print("Phase 7 tests: %d passed, %d failed" % (PASSED, FAILED))
sys.exit(1 if FAILED else 0)
