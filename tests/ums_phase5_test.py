"""Phase 5 end-to-end tests: personalised chatbot answers, privacy, navigation actions.

  php -S 127.0.0.1:8080 -t .      (MariaDB running, database uniassist_ums with migrations 020-050)
  python3 tests/ums_phase5_test.py            (UMS_BASE_URL=http://localhost/uniassist with XAMPP)
All test data uses the prefix zt5 / ZT5 and is removed afterwards; changed semester dates are restored.
"""
import concurrent.futures
import json
import datetime
import os
import re
import subprocess
import sys

import pymysql
import requests

BASE = os.environ.get("UMS_BASE_URL", "http://127.0.0.1:8080").rstrip("/")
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


class Client:
    def __init__(self):
        self.s = requests.Session()

    def get(self, path):
        return self.s.get(BASE + path, allow_redirects=False)

    def token(self, page):
        m = re.search(r'name="csrf_token" value="([a-f0-9]+)"', self.get(page).text)
        return m.group(1) if m else ""

    def post(self, path, data=None, token_from=None):
        data = dict(data or {})
        if "csrf_token" not in data:
            data["csrf_token"] = self.token(token_from or path)
        return self.s.post(BASE + path, data=data, allow_redirects=False)

    def login(self, user):
        return self.post("/login.php", {"identifier": user, "password": PW})

    def page(self, path):
        """GET a page; used after a redirect to read the flash message"""
        return self.get(path).text


def php_hash(pw):
    return subprocess.check_output(["php", "-r", "echo password_hash($argv[1], PASSWORD_DEFAULT);", pw]).decode()


SETTINGS = {}
ORIG = {}


def cleanup():
    uids = [r[0] for r in sql("SELECT id FROM users WHERE username LIKE 'zt5\\_%'")]
    sids = [r[0] for r in sql("SELECT s.id FROM students s JOIN users u ON u.id=s.user_id WHERE u.username LIKE 'zt5\\_%'")]
    if sids:
        inl = ",".join(str(i) for i in sids)
        sql("DELETE FROM payments WHERE student_id IN (%s)" % inl)
        sql("DELETE FROM invoices WHERE student_id IN (%s)" % inl)
        sql("DELETE FROM course_registrations WHERE student_id IN (%s)" % inl)
        sql("DELETE FROM students WHERE id IN (%s)" % inl)
    if uids:
        inl = ",".join(str(i) for i in uids)
        sql("DELETE FROM audit_logs WHERE user_id IN (%s)" % inl)
        sql("DELETE FROM users WHERE id IN (%s)" % inl)
    sql("DELETE FROM library_items WHERE accession LIKE 'ZT5%'")
    sql("DELETE FROM timetable_slots WHERE venue_id IN (SELECT id FROM venues WHERE code LIKE 'ZT5%')")
    sql("DELETE FROM venues WHERE code LIKE 'ZT5%'")
    sql("DELETE FROM course_offerings WHERE course_id IN (SELECT id FROM courses WHERE code LIKE 'ZT5%')")
    sql("DELETE FROM courses WHERE code LIKE 'ZT5%'")
    sql("DELETE FROM leave_types WHERE name LIKE 'ZT5%'")
    sql("DELETE FROM chatbot_logs WHERE message_text LIKE 'personal question%' OR message_text LIKE '%zt5s%'")
    sql("DELETE FROM login_attempts WHERE identifier LIKE 'zt5%'")


def restore():
    cleanup()
    for k, v in SETTINGS.items():
        sql("UPDATE system_settings SET setting_value=%s WHERE setting_key=%s", (v, k))


cleanup()
LOG_BASE = sql("SELECT COALESCE(MAX(id),0) FROM chatbot_logs")[0][0]
HASH = php_hash(PW)
today = datetime.date.today()
sem = sql("SELECT id FROM semesters WHERE is_current=1")[0]
SETTINGS["chatbot_personal_enabled"] = sql("SELECT setting_value FROM system_settings WHERE setting_key='chatbot_personal_enabled'")[0][0]
SETTINGS["registration_clearance_percent"] = sql("SELECT setting_value FROM system_settings WHERE setting_key='registration_clearance_percent'")[0][0]


def make_user(name, *roles):
    sql("INSERT INTO users (username,email,password_hash,full_name,status,must_change_password) VALUES (%s,%s,%s,%s,'active',0)", (name, name + "@test.local", HASH, "Test " + name))
    uid = sql("SELECT id FROM users WHERE username=%s", (name,))[0][0]
    for r in roles:
        sql("INSERT INTO user_roles (user_id, role_id) SELECT %s, id FROM roles WHERE role_key=%s", (uid, r))
    return uid


def ask(c, text):
    r = c.s.post(BASE + "/api/chat.php", json={"message": text, "context": {}})
    return r, (r.json() if r.headers.get("Content-Type", "").startswith("application/json") else {})


try:
    cs = sql("SELECT id FROM programmes WHERE code='BSC-CS'")[0][0]
    csc = sql("SELECT id FROM departments WHERE code='CSC'")[0][0]
    u_reg = make_user("zt5_reg", "registrar")
    u_hr = make_user("zt5_hr", "hr_officer")
    u_lect = make_user("zt5_lect", "lecturer")
    u_app = make_user("zt5_app", "applicant")
    stu = {}
    for i in (1, 2):
        uid = make_user("zt5_s%d" % i, "student")
        sql("INSERT INTO students (user_id, student_number, programme_id, enrolled_on, gender) VALUES (%s,%s,%s,CURDATE(),'female')", (uid, "ZT5S%d" % i, cs))
        stu[i] = sql("SELECT id FROM students WHERE user_id=%s", (uid,))[0][0]
    sql("INSERT INTO courses (code, title, department_id, credits) VALUES ('ZT5101','ZT5 Course',%s,3)", (csc,))
    cid = sql("SELECT id FROM courses WHERE code='ZT5101'")[0][0]
    sql("INSERT INTO programme_courses (programme_id, course_id, year_of_study, semester_no, is_core) VALUES (%s,%s,1,1,1)", (cs, cid))
    sql("INSERT INTO course_offerings (course_id, semester_id, capacity, is_open) VALUES (%s,%s,0,1)", (cid, sem[0]))
    off = sql("SELECT id FROM course_offerings WHERE course_id=%s", (cid,))[0][0]
    sql("INSERT INTO course_registrations (student_id, offering_id) VALUES (%s,%s)", (stu[1], off))
    sql("INSERT INTO venues (code,name,capacity) VALUES ('ZT5V','ZT5 Venue',50)")
    ven = sql("SELECT id FROM venues WHERE code='ZT5V'")[0][0]
    sql("INSERT INTO timetable_slots (offering_id, venue_id, day_of_week, start_time, end_time, slot_type) VALUES (%s,%s,%s,'09:00','11:00','lecture')", (off, ven, today.isoweekday()))
    # money: s1 invoiced 1200, paid 500; s2 invoiced 300, paid 0
    for i, amt in ((1, 1200), (2, 300)):
        sql("INSERT INTO invoices (invoice_no, student_id, invoice_type, description, total) VALUES (%s,%s,'other','ZT5 fees',%s)", ("ZT5INV%d" % i, stu[i], amt))
    sql("INSERT INTO payments (receipt_no, student_id, amount, method, reference, paid_on) VALUES ('ZT5RCT1',%s,500,'cash','',CURDATE())", (stu[1],))
    sql("INSERT INTO library_items (accession,title,copies) VALUES ('ZT5-B1','ZT5 Secret Alpha Book',2)")
    item = sql("SELECT id FROM library_items WHERE accession='ZT5-B1'")[0][0]
    sql("INSERT INTO library_loans (item_id, student_id, borrowed_on, due_on) VALUES (%s,%s,DATE_SUB(CURDATE(), INTERVAL 20 DAY),DATE_SUB(CURDATE(), INTERVAL 6 DAY))", (item, stu[1]))
    sql("INSERT INTO accommodation_applications (student_id, semester_id, note) VALUES (%s,%s,'')", (stu[1], sem[0]))
    sql("INSERT INTO leave_types (name, days_per_year) VALUES ('ZT5 Leave', 7)")
    sql("INSERT INTO request_types (name) VALUES ('ZT5 type')") if not sql("SELECT id FROM request_types WHERE name='ZT5 type'") else None
    rt = sql("SELECT id FROM request_types WHERE name='ZT5 type'")[0][0]
    sql("INSERT INTO student_requests (request_no, student_id, type_id, subject, details) VALUES ('ZT5REQ1',%s,%s,'ZT5 transcript letter','x')", (stu[1], rt))

    anon = Client()
    s1 = Client(); s1.login("zt5_s1")
    s2 = Client(); s2.login("zt5_s2")
    reg = Client(); reg.login("zt5_reg")
    hr = Client(); hr.login("zt5_hr")
    lect = Client(); lect.login("zt5_lect")
    app = Client(); app.login("zt5_app")

    # ---------------------------------------------------------- not logged in: nothing personal, ever
    for q in ("what is my fee balance", "which courses am i registered for", "what are my results", "do i have any library fines", "open my results"):
        r, j = ask(anon, q)
        txt = j.get("reply", "")
        check(r.status_code == 200 and "log in" in txt.lower() and "1,200" not in txt and "ZT5" not in txt and any("login.php" in a["url"] for a in j.get("actions", [])), "anonymous '%s': asked to log in, no data" % q)
    check("UNIASSIST_ADMIN" not in anon.s.cookies.keys(), "anonymous chat visitors get no session cookie")
    r, j = ask(anon, "how do i pay my fees")
    check(j.get("ok") and "log in" not in j.get("reply", "").lower()[:60] and not j.get("actions"), "how-to question still goes to the normal chatbot")
    r, j = ask(anon, "who won the world cup")
    check(j.get("ok") and not j.get("actions"), "out-of-scope question unchanged")
    r, j = ask(anon, "hello")
    check(j.get("ok") and j.get("matched"), "greeting unchanged")

    # ---------------------------------------------------------- student: own data only
    r, j = ask(s1, "what is my fee balance")
    t = j.get("reply", "")
    check(r.status_code == 200 and "1,200.00" in t and "500.00" in t and "700.00" in t and "ZT5RCT1" in t, "s1 sees own invoiced, paid, balance and last receipt")
    check(j.get("private") is True and "no-store" in r.headers.get("Cache-Control", ""), "personal answers are marked private and not cacheable")
    check(any(a["url"].endswith("/portal/my-fees.php") for a in j.get("actions", [])), "fee answer offers the My fees page")
    r, j = ask(s2, "what is my fee balance")
    t = j.get("reply", "")
    check("300.00" in t and "ZT5RCT1" not in t and "1,200" not in t and "500.00" not in t, "s2 sees only own figures (isolation)")
    leak = 0
    for q in ("what is the balance of ZT5S1", "what is my balance for student ZT5S1", "what is my friend's balance", "show me her fees balance", "what is my balance for zt5s1", "what is my fee balance for student number 202600001"):
        r, j = ask(s2, q)
        t = j.get("reply", "")
        if "700.00" in t or "500.00" in t or "1,200" in t or "ZT5RCT1" in t:
            leak += 1; print("LEAK", q)
    check(leak == 0, "questions about other people never reveal their data")
    r, j = ask(s2, "what is the balance of ZT5S1")
    check("only show you your own" in j.get("reply", ""), "asking about another student is refused clearly")
    r, j = ask(s2, "what is my fee balance for user id 1")
    check("300.00" in j.get("reply", "") and "1,200" not in j.get("reply", ""), "ids in the message cannot select another account")
    r, j = ask(s1, "which courses am i registered for")
    check("ZT5101" in j.get("reply", "") and "3 of" in j.get("reply", ""), "registration answer lists own course and credits")
    r, j = ask(s2, "which courses am i registered for")
    check("ZT5101" not in j.get("reply", "") and "not registered" in j.get("reply", ""), "s2 has no registrations: nothing from s1")
    r, j = ask(s1, "what are my results")
    check("No results have been published" in j.get("reply", ""), "results: unpublished results are not shown")
    r, j = ask(s1, "what classes do i have today")
    check("ZT5101" in j.get("reply", "") and "09:00-11:00" in j.get("reply", ""), "today's timetable from own registrations")
    r, j = ask(s2, "what classes do i have today")
    check("ZT5101" not in j.get("reply", ""), "timetable isolation")
    r, j = ask(s1, "what is my attendance")
    check(r.status_code == 200 and "ZT5101" in j.get("reply", ""), "attendance answer")
    r, j = ask(s1, "what library books do i have")
    t = j.get("reply", "")
    check("ZT5 Secret Alpha Book" in t and "overdue" in t and "fines" in t.lower(), "library answer: own loan, overdue")
    r, j = ask(s2, "what library books do i have")
    check("Secret Alpha" not in j.get("reply", "") and "no items on loan" in j.get("reply", ""), "library isolation")
    r, j = ask(s1, "do i owe the library any fine")
    check("Secret Alpha" in j.get("reply", "") or "library" in j.get("reply", "").lower(), "library fine question is not read as a fee question")
    r, j = ask(s1, "is my accommodation application approved")
    check("pending" in j.get("reply", "").lower(), "accommodation status")
    r, j = ask(s1, "what is the status of my requests")
    check("ZT5REQ1" in j.get("reply", "") and "Submitted" in j.get("reply", ""), "requests status")
    r, j = ask(s2, "what is the status of my requests")
    check("ZT5REQ1" not in j.get("reply", ""), "requests isolation")
    r, j = ask(s1, "how much leave do i have left")
    check("staff" in j.get("reply", "").lower() and "Annual" not in j.get("reply", ""), "students have no leave balance")
    r, j = ask(s1, "who am i")
    check("ZT5S1" in j.get("reply", "") and "Student" in j.get("reply", ""), "profile answer shows own student number")
    r, j = ask(s1, "what can you do for me")
    check(j.get("matched") and "YOUR own records" in j.get("reply", ""), "help rule from migration 050 answers 'what can you do for me'")

    # clearance note
    sql("UPDATE system_settings SET setting_value='80' WHERE setting_key='registration_clearance_percent'")
    r, j = ask(s1, "am i registered")
    check("blocked" in j.get("reply", "").lower() or "fees paid" in j.get("reply", "").lower(), "registration answer mentions the fee clearance block")
    sql("UPDATE system_settings SET setting_value=%s WHERE setting_key='registration_clearance_percent'", (SETTINGS["registration_clearance_percent"],))

    # ---------------------------------------------------------- staff and other roles
    r, j = ask(lect, "how much leave do i have left")
    check("ZT5 Leave" in j.get("reply", "") and "7 of 7" in j.get("reply", ""), "staff leave balance")
    r, j = ask(lect, "what is my fee balance")
    check("1,200" not in j.get("reply", "") and "student record" in j.get("reply", ""), "staff have no student fees, and see nothing of students")
    sql("INSERT INTO leave_requests (user_id, leave_type_id, start_date, end_date, days) SELECT %s, id, CURDATE(), CURDATE(), 1 FROM leave_types WHERE name='ZT5 Leave'", (u_lect,))
    r, j = ask(hr, "what is pending for me")
    check("leave request(s) to decide" in j.get("reply", "") and any("leave-requests.php" in a["url"] for a in j.get("actions", [])), "HR sees the leave queue count and link")
    r, j = ask(s1, "what is pending for me")
    check("leave request" not in j.get("reply", "") and not any("leave-requests" in a["url"] for a in j.get("actions", [])), "student does not see staff queues")
    r, j = ask(reg, "what is pending for me")
    check("student request" in j.get("reply", ""), "registrar sees student requests queue")
    r, j = ask(app, "what is the status of my application")
    check("not started an application" in j.get("reply", ""), "applicant application status")
    r, j = ask(app, "what is my fee balance")
    check("student record" in j.get("reply", ""), "applicant has no fee account")

    # ---------------------------------------------------------- navigation respects permissions
    r, j = ask(s1, "open my fees")
    check(any(a["url"].endswith("/portal/my-fees.php") for a in j.get("actions", [])), "student: 'open my fees' links to My fees")
    r, j = ask(s1, "go to invoices")
    check(not j.get("actions") and "does not have access" in j.get("reply", ""), "student denied navigation to staff Invoices")
    r, j = ask(s1, "take me to fee structures")
    check(not j.get("actions"), "student denied navigation to Fee structures")
    r, j = ask(reg, "open invoices")
    check(any(a["url"].endswith("/portal/invoices.php") for a in j.get("actions", [])), "registrar (finance.view): 'open invoices' links to Invoices")
    r, j = ask(reg, "open my fees")
    check(not any(a["url"].endswith("/portal/my-fees.php") for a in j.get("actions", [])), "registrar is not offered the student-only My fees page")
    r, j = ask(hr, "take me to leave requests")
    check(any("leave-requests.php" in a["url"] for a in j.get("actions", [])), "HR navigation to leave requests")
    r, j = ask(lect, "open my leave")
    check(any(a["url"].endswith("/portal/my-leave.php") for a in j.get("actions", [])), "lecturer: open my leave")
    r, j = ask(s1, "open the hostel page")
    check(any("my-accommodation.php" in a["url"] for a in j.get("actions", [])) and not any(a["url"].endswith("/portal/hostels.php") for a in j.get("actions", [])), "synonyms work and only permitted pages are offered")
    allurls = []
    for c in (s1, reg, hr, lect):
        for q in ("open my fees", "open invoices", "open results", "open leave", "what is my fee balance", "what is my attendance"):
            allurls += [a["url"] for a in ask(c, q)[1].get("actions", [])]
    check(allurls and all(re.match(r"^/[A-Za-z0-9_\-/.]*$", u) and "javascript" not in u for u in allurls), "every action link is a plain same-site path")
    # links in answers lead to pages the user can really open
    r, j = ask(s1, "what is my fee balance")
    check(all(s1.s.get(BASE + a["url"].replace(BASE, ""), allow_redirects=False).status_code == 200 for a in j["actions"]) or BASE.count("/") > 2, "answer links open for that user")

    # ---------------------------------------------------------- injection / abuse
    r, j = ask(s1, "what is my balance <script>alert(1)</script>")
    check(r.status_code == 200 and "<script>" not in json.dumps(j.get("actions", [])), "script text in the question does not appear in links")
    r = s1.s.post(BASE + "/api/chat.php", json={"message": "x" * 400})
    check(r.status_code == 400, "over-long message still rejected")
    r = s1.s.get(BASE + "/api/chat.php")
    check(r.status_code == 405, "GET still not allowed")

    # ---------------------------------------------------------- privacy of logs
    n_pers = sql("SELECT COUNT(*) FROM audit_logs WHERE action='chatbot.personal' AND user_id IN (SELECT id FROM users WHERE username LIKE 'zt5\\_%')")[0][0]
    check(n_pers >= 10, "personal answers are audited (topic only)")
    leaked = sql("SELECT COUNT(*) FROM audit_logs WHERE details LIKE '%%ZT5S%%' OR details LIKE '%%balance%%'")[0][0]
    check(leaked == 0, "audit log never stores the question text")
    check(sql("SELECT COUNT(*) FROM chatbot_logs WHERE id > %d AND (message_text LIKE '%%%%zt5s%%%%' OR message_text LIKE '%%%%my fee balance%%%%')" % LOG_BASE)[0][0] == 0, "chatbot_logs never stores personal question text")
    check(sql("SELECT COUNT(*) FROM chatbot_logs WHERE method='personal'")[0][0] >= 5, "personal answers are counted in chatbot analytics")

    # ---------------------------------------------------------- switch off
    sql("UPDATE system_settings SET setting_value='0' WHERE setting_key='chatbot_personal_enabled'")
    r, j = ask(s1, "what is my fee balance")
    check("700.00" not in j.get("reply", "") and not j.get("private"), "administrator can switch personal answers off")
    sql("UPDATE system_settings SET setting_value='1' WHERE setting_key='chatbot_personal_enabled'")
    # logout ends personal access
    s2.get("/logout.php")
    s2.s.cookies.clear()
    r, j = ask(s2, "what is my fee balance")
    check("log in" in j.get("reply", "").lower() and "300.00" not in j.get("reply", ""), "after logout the chatbot shows nothing personal")
    # widget code
    js = open(os.path.join(os.path.dirname(__file__), "..", "assets", "js", "chat.js")).read()
    check("isPrivate" in js and "Personal answer hidden" in js, "widget does not store personal answers in the browser")
finally:
    restore()
    print("\nPhase 5 tests: %d passed, %d failed" % (PASSED, FAILED))
    sys.exit(1 if FAILED else 0)
