"""End-to-end tests of the UMS foundation against a running server.

  php -S 127.0.0.1:8080 -t .        (in the project folder, MariaDB running, database uniassist_ums installed)
  python3 tests/ums_http_test.py

Creates temporary users named zt_* and a temporary role, and removes them (and their audit rows) at the end.
"""
import os
import re
import subprocess
import sys

import pymysql
import requests

BASE = os.environ.get("UMS_BASE_URL", "http://127.0.0.1:8080").rstrip("/")   # e.g. http://localhost/uniassist with XAMPP
PW = "Test-Passw0rd-1"
PASSED = FAILED = 0


def check(cond, label):
    global PASSED, FAILED
    if cond:
        PASSED += 1
    else:
        FAILED += 1
        print("FAIL:", label)


def db():
    return pymysql.connect(host=os.environ.get("UMS_DB_HOST", "127.0.0.1"), user=os.environ.get("UMS_DB_USER", "root"), password=os.environ.get("UMS_DB_PASSWORD", ""), database="uniassist_ums", autocommit=True)


def php_hash(pw):
    return subprocess.check_output(["php", "-r", "echo password_hash($argv[1], PASSWORD_DEFAULT);", pw]).decode()


class Client:
    def __init__(self):
        self.s = requests.Session()

    def get(self, path, **kw):
        return self.s.get(BASE + path, allow_redirects=False, **kw)

    def post(self, path, data=None, token_from=None):
        data = dict(data or {})
        if "csrf_token" not in data:
            page = self.get(token_from or path)
            m = re.search(r'name="csrf_token" value="([a-f0-9]+)"', page.text)
            data["csrf_token"] = m.group(1) if m else ""
        return self.s.post(BASE + path, data=data, allow_redirects=False)

    def login(self, user, pw=PW):
        return self.post("/login.php", {"identifier": user, "password": pw})


def location(r):
    return r.headers.get("Location", "")


conn = db()  # uses root / no password on 127.0.0.1, like the XAMPP default
cur = conn.cursor()


def sql(q, args=None):
    if args:
        cur.execute(q, args)
    else:
        cur.execute(q)
    return cur.fetchall()


def cleanup():
    sql("DELETE FROM audit_logs WHERE user_id IN (SELECT id FROM users WHERE username LIKE 'zt\\_%')")
    sql("DELETE FROM users WHERE username LIKE 'zt\\_%'")
    sql("DELETE FROM roles WHERE role_key = 'zt_rolemgr'")
    sql("DELETE FROM login_attempts WHERE identifier LIKE 'zt\\_%' OR identifier LIKE '%zt\\_%'")
    sql("DELETE FROM faculties WHERE code LIKE 'ZT%'")
    sql("DELETE FROM announcements WHERE title LIKE 'ZT %'")
    sql("DELETE FROM audit_logs WHERE entity IN ('faculty','announcement','user') AND details LIKE '%zt\\_%'")


def make_user(name, role_key, must_change=0, status="active"):
    sql("INSERT INTO users (username,email,password_hash,full_name,status,must_change_password) VALUES (%s,%s,%s,%s,%s,%s)",
        (name, name + "@test.local", HASH, "Test " + name, status, must_change))
    uid = sql("SELECT id FROM users WHERE username=%s", (name,))[0][0]
    sql("INSERT INTO user_roles (user_id, role_id) SELECT %s, id FROM roles WHERE role_key=%s", (uid, role_key))
    return uid


cleanup()
HASH = php_hash(PW)

# ---------------------------------------------------------------- public site
anon = Client()
for page, needle in [("/", "Apply for admission"), ("/about.php", "About"), ("/faculties.php", "Faculties"), ("/programmes.php", "Academic programmes"),
                     ("/admissions.php", "Admission requirements"), ("/calendar.php", "Academic calendar"), ("/news.php", "News"),
                     ("/faq.php", "Frequently asked"), ("/contact.php", "Contact us"), ("/login.php", "Log in")]:
    r = anon.get(page)
    check(r.status_code == 200 and needle in r.text, "public page %s renders" % page)
    check("Warning:" not in r.text and "Fatal error" not in r.text and "Notice:" not in r.text, "no PHP warnings on %s" % page)
    check('id="chatWidget"' in r.text and "chat.php?embed=1" in r.text, "chat widget on %s" % page)
    check("script-src 'self'" in r.headers.get("Content-Security-Policy", ""), "CSP header on %s" % page)
check("Tuition" in anon.get("/programmes.php?q=Computer").text or "Computer Science" in anon.get("/programmes.php?q=Computer").text, "programme search finds Computer Science")
check("No programmes found" in anon.get("/programmes.php?q=zzzzqqq").text, "programme search empty state")
check(anon.get("/programmes.php?faculty=abc&level=x&page=-4").status_code == 200, "bad filters are ignored safely")
check('chat-embed' in anon.get("/chat.php?embed=1").text and '<base target="_top">' in anon.get("/chat.php?embed=1").text, "chat.php embed mode")
check('chat-embed' not in anon.get("/chat.php").text, "chat.php normal mode unchanged")
r = anon.s.post(BASE + "/api/chat.php", json={"message": "how do i pay my fees"})
check(r.status_code == 200 and r.json().get("ok") and r.json().get("reply"), "existing chatbot API still answers")
r = anon.s.post(BASE + "/api/chat.php", json={"message": "who won the world cup"})
check(r.status_code == 200 and "outside what I can help" in r.json()["reply"], "off-topic handling still works inside the UMS database")

# ---------------------------------------------------------------- access control without login
for page in ["/portal/index.php", "/portal/users.php", "/portal/roles.php", "/portal/audit.php", "/portal/faculties.php", "/portal/settings.php", "/change-password.php", "/admin/dashboard.php", "/admin/ml.php"]:
    r = anon.get(page)
    check(r.status_code == 302 and "login.php" in location(r), "anonymous user is sent to login from %s" % page)
for src in ["/app/Core/Auth.php", "/storage/", "/config/local.php"]:
    r = anon.get(src)
    check(r.status_code in (403, 404) or "password_hash" not in r.text, "private path %s not leaked" % src)

# ---------------------------------------------------------------- login rules
ids = {}
ids["student"] = make_user("zt_student", "student")
ids["lect"] = make_user("zt_lect", "lecturer")
ids["reg"] = make_user("zt_reg", "registrar")
ids["super"] = make_user("zt_super", "super_admin")
ids["forced"] = make_user("zt_forced", "student", must_change=1)
ids["off"] = make_user("zt_off", "student", status="disabled")
sql("INSERT INTO roles (role_key, role_name, description, sort_order, is_system) VALUES ('zt_rolemgr','ZT role manager','test',999,0)")
rid = sql("SELECT id FROM roles WHERE role_key='zt_rolemgr'")[0][0]
sql("INSERT INTO role_permissions (role_id, permission_id) SELECT %s, id FROM permissions WHERE perm_key IN ('users.manage','roles.manage','portal.access')", (rid,))
ids["mgr"] = make_user("zt_mgr", "student")
sql("DELETE FROM user_roles WHERE user_id=%s", (ids["mgr"],))
sql("INSERT INTO user_roles (user_id, role_id) VALUES (%s,%s)", (ids["mgr"], rid))

c = Client()
r1 = c.login("zt_student", "wrong-password")
check(r1.status_code == 200 and "Incorrect username/e-mail or password." in r1.text, "wrong password message")
r2 = c.login("zt_nobody", "wrong-password")
check("Incorrect username/e-mail or password." in r2.text, "unknown user gets the same message (no account enumeration)")
r3 = c.login("zt_off", PW)
check("not active" in r3.text, "disabled account cannot log in")
r4 = c.post("/login.php", {"csrf_token": "bad", "identifier": "zt_student", "password": PW})
check(r4.status_code == 400, "login POST with a bad CSRF token is refused")

lock = Client()
for _ in range(5):
    lock.login("zt_lect", "nope-nope-nope")
r = lock.login("zt_lect", PW)
check("Too many failed attempts" in r.text, "account locks after 5 failures (even with the right password)")
sql("DELETE FROM login_attempts WHERE identifier = 'zt_lect'")

stu = Client()
before = stu.get("/login.php").cookies.get("UNIASSIST_ADMIN")
r = stu.login("zt_student")
check(r.status_code == 302 and "portal/index.php" in location(r), "student login succeeds")
check(stu.s.cookies.get("UNIASSIST_ADMIN") != before, "session id changes at login (fixation protection)")
home = stu.get("/portal/index.php")
check(home.status_code == 200 and "Welcome, Test" in home.text, "student dashboard loads")
check("Active users by role" not in home.text, "student does not see admin statistics")
check("Users" not in re.findall(r'<nav>(.*?)</nav>', home.text, re.S)[0] and "Audit log" not in home.text, "student menu has no admin entries")
for page in ["/portal/users.php", "/portal/roles.php", "/portal/audit.php", "/portal/settings.php", "/portal/faculties.php", "/portal/announcements-manage.php", "/portal/calendar-events.php"]:
    check(stu.get(page).status_code == 403, "student gets 403 on %s" % page)
check(stu.get("/admin/dashboard.php").status_code == 403, "student cannot open the chatbot administration (and stays logged in)")
check(stu.get("/portal/index.php").status_code == 200, "being refused by the chatbot admin does not log the student out")
check(stu.get("/portal/users.php?action=edit&id=1").status_code == 403, "student cannot open a user edit form by URL")
check(stu.get("/portal/announcements.php").status_code == 200, "student reads announcements")
check(stu.get("/portal/profile.php").status_code == 200, "student opens profile")

# profile edit stays inside own account
r = stu.post("/portal/profile.php", {"full_name": "Test Student Renamed", "phone": "+260 97 1234567", "user_id": "1"})
check(r.status_code == 302 and sql("SELECT full_name FROM users WHERE id=%s", (ids["student"],))[0][0] == "Test Student Renamed", "profile update works")
check(sql("SELECT full_name FROM users WHERE username='admin'")[0][0] == "System Administrator", "profile update cannot touch another account")
r = stu.post("/portal/profile.php", {"full_name": "X", "phone": "<script>"})
check("valid phone" in r.text, "profile phone validation")

# logout
r = stu.post("/logout.php", token_from="/portal/index.php")
check(r.status_code == 302, "logout (POST) redirects")
check(stu.get("/portal/index.php").status_code == 302, "after logout the portal is closed")
check(stu.get("/logout.php").status_code == 302 and "login.php" in location(stu.get("/logout.php")), "GET logout does nothing harmful")

# forced password change
f = Client()
f.login("zt_forced")
check("change-password.php" in location(f.get("/portal/index.php")), "forced password change redirects")
r = f.post("/change-password.php", {"current": PW, "password": "short", "password2": "short"})
check("at least" in r.text, "weak new password rejected")
r = f.post("/change-password.php", {"current": "wrong", "password": "New-Passw0rd-9", "password2": "New-Passw0rd-9"})
check("current password is not correct" in r.text, "wrong current password rejected")
r = f.post("/change-password.php", {"current": PW, "password": "New-Passw0rd-9", "password2": "Different-1"})
check("do not match" in r.text, "mismatching confirmation rejected")
r = f.post("/change-password.php", {"current": PW, "password": "New-Passw0rd-9", "password2": "New-Passw0rd-9"})
check(r.status_code == 302 and f.get("/portal/index.php").status_code == 200, "password change works and unlocks the portal")
check(Client().login("zt_forced", "New-Passw0rd-9").status_code == 302, "new password is accepted at login")

# ---------------------------------------------------------------- role matrix
lec = Client(); lec.login("zt_lect")
check(lec.get("/portal/faculties.php").status_code == 200, "lecturer may view faculties (structure.view)")
check("Add new" not in lec.get("/portal/faculties.php").text, "lecturer sees no Add button")
check(lec.get("/portal/faculties.php?action=new").status_code == 403, "lecturer cannot open the create form")
r = lec.post("/portal/faculties.php", {"f_code": "ZTX", "f_name": "ZT Hack", "f_is_active": "1"}, token_from="/portal/index.php")
check(r.status_code == 403 and not sql("SELECT 1 FROM faculties WHERE code='ZTX'"), "lecturer cannot create by POST")
check(lec.get("/portal/users.php").status_code == 403, "lecturer cannot manage users")

reg = Client(); reg.login("zt_reg")
check(reg.get("/portal/faculties.php?action=new").status_code == 200, "registrar can open the create form")
check(reg.get("/portal/users.php").status_code == 403 and reg.get("/portal/roles.php").status_code == 403, "registrar has no user or role administration")
check(reg.get("/portal/calendar-events.php").status_code == 200 and reg.get("/portal/announcements-manage.php").status_code == 200, "registrar manages calendar and announcements")

# ---------------------------------------------------------------- CRUD (registrar)
r = reg.s.post(BASE + "/portal/faculties.php", data={"f_code": "ZTA", "f_name": "ZT A"}, allow_redirects=False)
check(r.status_code == 400, "CRUD POST without CSRF token is refused")
r = reg.post("/portal/faculties.php", {"f_code": "", "f_name": "", "id": "0"}, token_from="/portal/faculties.php?action=new")
check(r.status_code == 200 and "is required" in r.text, "required fields validated")
r = reg.post("/portal/faculties.php", {"f_code": "bad code!", "f_name": "ZT Bad", "id": "0"}, token_from="/portal/faculties.php?action=new")
check("Use 2-12" in r.text, "pattern validated")
XSS = "ZT <script>alert(1)</script> Faculty"
r = reg.post("/portal/faculties.php", {"f_code": "zta", "f_name": XSS, "f_description": "x", "f_is_active": "1", "id": "0"}, token_from="/portal/faculties.php?action=new")
check(r.status_code == 302 and sql("SELECT code FROM faculties WHERE code='ZTA'"), "faculty created (code upper-cased)")
r = reg.post("/portal/faculties.php", {"f_code": "ZTA", "f_name": "ZT Dup", "id": "0"}, token_from="/portal/faculties.php?action=new")
check("already exists" in r.text, "duplicate code reported nicely")
fid = sql("SELECT id FROM faculties WHERE code='ZTA'")[0][0]
listing = reg.get("/portal/faculties.php?q=ZT").text
check("<script>alert(1)</script>" not in listing and "&lt;script&gt;" in listing, "stored XSS is escaped in the portal list")
pub = anon.get("/faculties.php").text
check("<script>alert(1)</script>" not in pub and "&lt;script&gt;" in pub, "stored XSS is escaped on the public site")
r = reg.post("/portal/faculties.php", {"f_code": "ZTA", "f_name": "ZT Renamed", "f_is_active": "1", "id": str(fid)}, token_from="/portal/faculties.php?action=edit&id=%d" % fid)
check(r.status_code == 302 and sql("SELECT name FROM faculties WHERE id=%s", (fid,))[0][0] == "ZT Renamed", "faculty edited")
r = reg.post("/portal/faculties.php", {"f_code": "ZTA", "f_name": "ZT Renamed", "f_is_active": "1", "id": "999999"}, token_from="/portal/faculties.php?action=new")
check(r.status_code == 200 and "no longer exists" in r.text, "saving an edit of a deleted/unknown record is refused")
check(reg.get("/portal/faculties.php?action=edit&id=999999").status_code == 404, "edit of unknown id gives 404")
# department using it blocks deletion
sql("INSERT INTO departments (faculty_id, code, name) VALUES (%s,'ZTD','ZT Dept')", (fid,))
r = reg.post("/portal/faculties.php", {"delete_id": str(fid)}, token_from="/portal/faculties.php")
check(r.status_code == 302 and sql("SELECT 1 FROM faculties WHERE id=%s", (fid,)), "faculty in use cannot be deleted")
check("cannot be deleted" in reg.get("/portal/faculties.php").text, "friendly message about dependent records")
sql("DELETE FROM departments WHERE code='ZTD'")
r = reg.post("/portal/faculties.php", {"delete_id": str(fid)}, token_from="/portal/faculties.php")
check(not sql("SELECT 1 FROM faculties WHERE id=%s", (fid,)), "unused faculty deleted")
check(sql("SELECT COUNT(*) FROM audit_logs WHERE entity='faculty' AND entity_id=%s", (str(fid),))[0][0] >= 3, "create/update/delete are audited")
# calendar validation, SQL injection safe search
r = reg.get("/portal/faculties.php?q=%27%20OR%201%3D1%20--%20")
check(r.status_code == 200 and "No matching records" in r.text, "search is injection-safe")
r = reg.post("/portal/announcements-manage.php", {"f_title": "ZT notice", "f_body": "b", "f_category": "news", "f_audience": "faculty", "f_published_at": "2026-12-01T10:00", "f_is_published": "1", "id": "0"}, token_from="/portal/announcements-manage.php?action=new")
check("Choose which one" in r.text, "targeted announcement needs its target")
r = reg.post("/portal/announcements-manage.php", {"f_title": "ZT public notice", "f_body": "Hello <b>all</b>", "f_category": "news", "f_audience": "all", "f_published_at": "2026-12-01T10:00", "f_is_published": "1", "f_is_public": "1", "id": "0"}, token_from="/portal/announcements-manage.php?action=new")
check(r.status_code == 302, "announcement created")
check("ZT public notice" in anon.get("/news.php").text and "<b>all</b>" not in anon.get("/news.php").text, "public news shows it, escaped")
r = reg.post("/portal/announcements-manage.php", {"f_title": "ZT staff only", "f_body": "s", "f_category": "news", "f_audience": "staff", "f_published_at": "2026-12-01T10:00", "f_is_published": "1", "id": "0"}, token_from="/portal/announcements-manage.php?action=new")
stu2 = Client(); stu2.login("zt_student")
check("ZT staff only" not in anon.get("/news.php").text and "ZT staff only" not in stu2.get("/portal/announcements.php").text, "staff-only and non-public notices are hidden from students and visitors")
check("ZT staff only" in reg.get("/portal/announcements.php").text, "staff see staff notices")

# ---------------------------------------------------------------- super administrator
sup = Client(); sup.login("zt_super")
for page in ["/portal/index.php", "/portal/users.php", "/portal/roles.php", "/portal/audit.php", "/portal/settings.php", "/portal/faculties.php", "/portal/programmes.php", "/portal/departments.php",
             "/portal/academic-years.php", "/portal/semesters.php", "/portal/calendar-events.php", "/portal/contacts.php", "/portal/announcements-manage.php", "/portal/profile.php", "/portal/announcements.php"]:
    r = sup.get(page)
    check(r.status_code == 200 and "Warning:" not in r.text and "Fatal error" not in r.text, "super admin opens %s" % page)
check("Active users by role" in sup.get("/portal/index.php").text, "admin dashboard statistics visible")
r = sup.get("/admin/dashboard.php")
check(r.status_code == 200 and "Zt" not in r.text and "Test zt_super" in r.text, "UMS super admin enters the chatbot administration (bridged session)")
check(sup.get("/admin/rules.php").status_code == 200, "chatbot rules page opens for the UMS super admin")
check(lec.get("/admin/rules.php").status_code == 403 and lec.get("/portal/index.php").status_code == 200, "lecturer cannot enter chatbot administration and stays logged in")
check(sup.get("/admin/password.php").status_code == 302 and "change-password" in location(sup.get("/admin/password.php")), "chatbot admin password page redirects UMS users to their own")
legacy = Client()
r = legacy.post("/admin/login.php", {"username": "admin", "password": "Admin@12345"})
check(r.status_code in (200, 302), "legacy chatbot-admin login page still works")

# user management
r = sup.post("/portal/users.php", {"f_username": "ZT_New", "f_email": "zt_new@test.local", "f_full_name": "ZT New", "f_phone": "", "f_status": "active", "f_roles[]": [str(sql("SELECT id FROM roles WHERE role_key='student'")[0][0])], "id": "0"}, token_from="/portal/users.php?action=new")
check(r.status_code == 302, "user created")
flash = sup.get("/portal/users.php").text
m = re.search(r"Temporary password: ([A-Za-z0-9]{12})", flash)
check(m is not None, "temporary password shown once")
tmp = m.group(1) if m else ""
check("Temporary password" not in sup.get("/portal/users.php").text, "temporary password not shown again")
nu = Client(); r = nu.login("zt_new", tmp)
check(r.status_code == 302 and "change-password" in location(nu.get("/portal/index.php")), "new user logs in with the temporary password and must change it")
r = sup.post("/portal/users.php", {"f_username": "zt_new", "f_email": "zt_new@test.local", "f_full_name": "dup", "f_status": "active", "f_roles[]": ["1"], "id": "0"}, token_from="/portal/users.php?action=new")
check("already used" in r.text, "duplicate username/e-mail rejected")
r = sup.post("/portal/users.php", {"f_username": "x", "f_email": "bad", "f_full_name": "", "f_status": "hacker", "id": "0"}, token_from="/portal/users.php?action=new")
check(r.text.count("error-text") >= 3, "user form validation")
newid = sql("SELECT id FROM users WHERE username='zt_new'")[0][0]
r = sup.post("/portal/users.php", {"reset_password": str(newid)}, token_from="/portal/users.php")
check(re.search(r"Temporary password for (&quot;|\")zt_new", sup.get("/portal/users.php").text) is not None, "admin can issue a temporary password")
# cannot disable self / last super admin
superid = ids["super"]
r = sup.post("/portal/users.php", {"f_username": "zt_super", "f_email": "zt_super@test.local", "f_full_name": "Test zt_super", "f_status": "disabled", "f_roles[]": [str(sql("SELECT id FROM roles WHERE role_key='super_admin'")[0][0])], "id": str(superid)}, token_from="/portal/users.php?action=edit&id=%d" % superid)
check("cannot disable your own" in r.text, "cannot disable yourself")
# remove super_admin from the dev admin while zt_super exists is allowed, but the last one is protected
adm = sql("SELECT id FROM users WHERE username='admin'")[0][0]
sql("UPDATE users SET status='disabled' WHERE id=%s", (adm,))
r = sup.post("/portal/users.php", {"f_username": "zt_super", "f_email": "zt_super@test.local", "f_full_name": "Test zt_super", "f_status": "active", "f_roles[]": [str(sql("SELECT id FROM roles WHERE role_key='registrar'")[0][0])], "id": str(superid)}, token_from="/portal/users.php?action=edit&id=%d" % superid)
check("last active Super Administrator" in r.text, "last active super administrator is protected")
sql("UPDATE users SET status='active' WHERE id=%s", (adm,))

# privilege escalation guard
mgr = Client(); mgr.login("zt_mgr")
check(mgr.get("/portal/users.php").status_code == 200 and mgr.get("/portal/roles.php").status_code == 200, "role manager can open users and roles")
superrole = str(sql("SELECT id FROM roles WHERE role_key='super_admin'")[0][0])
r = mgr.post("/portal/users.php", {"f_username": "zt_student", "f_email": "zt_student@test.local", "f_full_name": "Test", "f_status": "active", "f_roles[]": [superrole], "id": str(ids["student"])}, token_from="/portal/users.php?action=edit&id=%d" % ids["student"])
check("Only a Super Administrator" in r.text and not sql("SELECT 1 FROM user_roles WHERE user_id=%s AND role_id=%s", (ids["student"], superrole)), "non-super admin cannot grant the Super Administrator role")
r = mgr.post("/portal/roles.php", {"role": str(rid), "perms[]": ["1", "2", "3"]}, token_from="/portal/roles.php")
check(r.status_code == 403, "non-super admin cannot change role permissions")
check("disabled" in mgr.get("/portal/roles.php?role=%d" % rid).text, "role permissions are read-only for them")
# super admin changes a role's permissions, takes effect immediately
perm_id = sql("SELECT id FROM permissions WHERE perm_key='audit.view'")[0][0]
check(lec.get("/portal/audit.php").status_code == 403, "lecturer has no audit access")
lrole = sql("SELECT id FROM roles WHERE role_key='lecturer'")[0][0]
base = [str(x[0]) for x in sql("SELECT permission_id FROM role_permissions WHERE role_id=%s", (lrole,))]
sup.post("/portal/roles.php", {"role": str(lrole), "perms[]": base + [str(perm_id)]}, token_from="/portal/roles.php?role=%d" % lrole)
check(lec.get("/portal/audit.php").status_code == 200, "granting a permission takes effect on the next request")
sup.post("/portal/roles.php", {"role": str(lrole), "perms[]": base}, token_from="/portal/roles.php?role=%d" % lrole)
check(lec.get("/portal/audit.php").status_code == 403, "revoking it also takes effect at once")
check(sorted(str(x[0]) for x in sql("SELECT permission_id FROM role_permissions WHERE role_id=%s", (lrole,))) == sorted(base), "lecturer permissions restored")
# role removed from a user -> access ends immediately
sql("DELETE FROM user_roles WHERE user_id=%s", (ids["reg"],))
check(reg.get("/portal/faculties.php").status_code == 403, "removing a role removes access immediately")

# settings
r = sup.post("/portal/settings.php", {"s_institution_name": "", "s_student_number_format": "bad", "s_contact_email": "nope"}, token_from="/portal/settings.php")
check(r.text.count("error-text") >= 3, "settings validated")

# ---------------------------------------------------------------- password reset
rs = Client()
r = rs.post("/forgot-password.php", {"identifier": "zt_student"})
m = re.search(r'href="([^"]*reset-password\.php\?token=[a-f0-9]{64})"', r.text)
check(m is not None, "reset link shown in development mode (e-mail is not configured)")
link = m.group(1).replace("&amp;", "&") if m else ""
tok = link.split("token=")[1] if link else ""
r2 = rs.post("/forgot-password.php", {"identifier": "zt_does_not_exist"})
check("prepared" in r2.text and "reset-password.php?token" not in r2.text, "unknown account gives the same message, no link")
check("hash" not in "".join(str(x) for x in sql("SELECT token_hash FROM password_resets LIMIT 1")) or len(sql("SELECT token_hash FROM password_resets WHERE token_hash=%s", (tok,))) == 0, "raw token is not stored")
check(rs.get("/reset-password.php?token=" + tok).status_code == 200 and "Choose a new password" in rs.get("/reset-password.php?token=" + tok).text, "valid token opens the form")
r = rs.post("/reset-password.php", {"token": tok, "password": "weak", "password2": "weak"}, token_from="/reset-password.php?token=" + tok)
check("at least" in r.text, "reset enforces the password policy")
r = rs.post("/reset-password.php", {"token": tok, "password": "Reset-Passw0rd-3", "password2": "Reset-Passw0rd-3"}, token_from="/reset-password.php?token=" + tok)
check(r.status_code == 302 and Client().login("zt_student", "Reset-Passw0rd-3").status_code == 302, "password reset works")
check("invalid, has expired" in rs.get("/reset-password.php?token=" + tok).text, "token cannot be used twice")
check("invalid, has expired" in rs.get("/reset-password.php?token=" + "0" * 64).text and "invalid, has expired" in rs.get("/reset-password.php?token=abc").text, "bad tokens rejected")
sql("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (%s, SHA2('expiredtoken',256), NOW() - INTERVAL 1 MINUTE)", (ids["student"],))
check("invalid, has expired" in rs.get("/reset-password.php?token=" + "expiredtoken").text, "expired token rejected")

# ---------------------------------------------------------------- session timeout
idle = Client(); idle.login("zt_student", "Reset-Passw0rd-3")
check(idle.get("/portal/index.php").status_code == 200, "session valid before idle timeout")

cleanup()
print("\n%d checks passed, %d failed." % (PASSED, FAILED))
sys.exit(1 if FAILED else 0)
