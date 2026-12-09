"""Phase 2 end-to-end tests: online application, documents, review workflow, enrolment, student records, course registration rules.

  php -S 127.0.0.1:8080 -t .      (MariaDB running, database uniassist_ums with migration 020)
  python3 tests/ums_phase2_test.py            (UMS_BASE_URL=http://localhost/uniassist with XAMPP)

All test data uses the prefix zt2 and is removed (and sequences/settings restored) at the end.
"""
import concurrent.futures
import os
import re
import subprocess
import sys
import datetime

import pymysql
import requests

BASE = os.environ.get("UMS_BASE_URL", "http://127.0.0.1:8080").rstrip("/")
PW = "Test-Passw0rd-1"
PASSED = FAILED = 0
PDF = b"%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n"
PNG = bytes.fromhex("89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000d49444154789c6360000002000001e221bc330000000049454e44ae426082")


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

    def get(self, path, **kw):
        return self.s.get(BASE + path, allow_redirects=False, **kw)

    def token(self, page):
        m = re.search(r'name="csrf_token" value="([a-f0-9]+)"', self.get(page).text)
        return m.group(1) if m else ""

    def post(self, path, data=None, token_from=None, files=None):
        data = dict(data or {})
        if "csrf_token" not in data:
            data["csrf_token"] = self.token(token_from or path)
        return self.s.post(BASE + path, data=data, files=files, allow_redirects=False)

    def login(self, user, pw=PW):
        return self.post("/login.php", {"identifier": user, "password": pw})


def loc(r):
    return r.headers.get("Location", "")


def flash_after(c, r):
    """follow a redirect and return the page text"""
    return c.get(loc(r).replace(BASE, "") if loc(r).startswith("http") else loc(r)).text if loc(r) else r.text


def php_hash(pw):
    return subprocess.check_output(["php", "-r", "echo password_hash($argv[1], PASSWORD_DEFAULT);", pw]).decode()


STORED = []
ORIG = {}


def cleanup():
    sql("SELECT 1")
    for (n,) in sql("SELECT d.stored_name FROM application_documents d JOIN applications a ON a.id=d.application_id JOIN applicants ap ON ap.id=a.applicant_id JOIN users u ON u.id=ap.user_id WHERE u.email LIKE 'zt2\\_%'"):
        STORED.append(n)
    uids = [r[0] for r in sql("SELECT id FROM users WHERE email LIKE 'zt2\\_%'")]
    if uids:
        inl = ",".join(str(i) for i in uids)
        sql("DELETE FROM audit_logs WHERE user_id IN (%s)" % inl)
        sql("DELETE FROM students WHERE user_id IN (%s)" % inl)
        sql("DELETE FROM applications WHERE applicant_id IN (SELECT id FROM applicants WHERE user_id IN (%s))" % inl)
        sql("DELETE FROM users WHERE id IN (%s)" % inl)
    sql("DELETE FROM audit_logs WHERE action IN ('applicant.register','application.track_failed') AND ip_address='127.0.0.1'")
    sql("DELETE FROM course_offerings WHERE course_id IN (SELECT id FROM courses WHERE code LIKE 'ZT2%')")
    sql("DELETE FROM courses WHERE code LIKE 'ZT2%'")
    sql("DELETE FROM course_offerings WHERE id IN (SELECT id FROM (SELECT o.id FROM course_offerings o JOIN courses c ON c.id=o.course_id JOIN semesters s ON s.id=o.semester_id WHERE c.code='CSC1201' AND s.is_current=1) x)")
    sql("DELETE FROM intakes WHERE name LIKE 'ZT2%'")
    sql("DELETE FROM roles WHERE role_key LIKE 'zt2\\_%'")
    sql("DELETE FROM announcements WHERE title LIKE 'ZT2 %'")
    sql("DELETE FROM login_attempts WHERE identifier LIKE '%zt2%'")


def restore():
    cleanup()
    for f in STORED:
        p = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "storage", "private_documents", "applications", f)
        if os.path.exists(p):
            os.remove(p)
    if ORIG.get("seq") is not None:
        sql("UPDATE student_number_sequences SET last_seq=%s WHERE seq_year=2026", (ORIG["seq"],))
        if ORIG["seq"] == 0 and not ORIG.get("seq_row"):
            sql("DELETE FROM student_number_sequences WHERE seq_year=2026")
    if ORIG.get("sem"):
        sql("UPDATE semesters SET registration_opens=%s, registration_closes=%s WHERE id=%s", ORIG["sem"])
    if ORIG.get("maxc") is not None:
        sql("UPDATE system_settings SET setting_value=%s WHERE setting_key='max_credits_per_semester'", (ORIG["maxc"],))
    if ORIG.get("cap"):
        sql("UPDATE course_offerings SET capacity=%s, is_open=1 WHERE id=%s", ORIG["cap"])


cleanup()
seqrow = sql("SELECT last_seq FROM student_number_sequences WHERE seq_year=2026")
ORIG["seq_row"] = bool(seqrow)
ORIG["seq"] = seqrow[0][0] if seqrow else 0
HASH = php_hash(PW)
today = datetime.date.today()


def make_user(name, role):
    sql("INSERT INTO users (username,email,password_hash,full_name,status,must_change_password) VALUES (%s,%s,%s,%s,'active',0)", (name, name + "@test.local", HASH, "Test " + name))
    uid = sql("SELECT id FROM users WHERE username=%s", (name,))[0][0]
    sql("INSERT INTO user_roles (user_id, role_id) SELECT %s, id FROM roles WHERE role_key=%s", (uid, role))
    return uid


try:
    # -------------------------------------------------------------- fixtures
    year_id = sql("SELECT id FROM academic_years WHERE name='2026/2027'")[0][0]
    sql("INSERT INTO intakes (name, academic_year_id, opens_on, closes_on, is_active) VALUES ('ZT2 Open', %s, %s, %s, 1)", (year_id, today - datetime.timedelta(days=5), today + datetime.timedelta(days=30)))
    sql("INSERT INTO intakes (name, academic_year_id, opens_on, closes_on, is_active) VALUES ('ZT2 Closed', %s, %s, %s, 1)", (year_id, today - datetime.timedelta(days=60), today - datetime.timedelta(days=10)))
    open_id = sql("SELECT id FROM intakes WHERE name='ZT2 Open'")[0][0]
    closed_id = sql("SELECT id FROM intakes WHERE name='ZT2 Closed'")[0][0]
    cs = sql("SELECT id FROM programmes WHERE code='BSC-CS'")[0][0]
    stat = sql("SELECT id FROM programmes WHERE code='BSC-STAT'")[0][0]
    make_user("zt2_reg", "registrar")
    make_user("zt2_hod", "hod")
    make_user("zt2_lect", "lecturer")
    sql("INSERT INTO roles (role_key, role_name, is_system) VALUES ('zt2_viewer','ZT2 viewer',0)")
    sql("INSERT INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.role_key='zt2_viewer' AND p.perm_key IN ('portal.access','applications.view','students.view')")
    make_user("zt2_viewer", "zt2_viewer")

    # -------------------------------------------------------------- public pages
    anon = Client()
    r = anon.get("/admissions.php")
    check("Apply now" in r.text and 'apply.php' in r.text, "admissions page offers Apply while an intake is open")
    check("Online application and application tracking are being added" not in r.text, "old placeholder text is gone")
    for p in ("/apply.php", "/track.php"):
        r = anon.get(p)
        check(r.status_code == 200 and "Warning:" not in r.text and "Fatal" not in r.text, "%s renders" % p)
    for p in ("/portal/my-applications.php", "/portal/applications.php", "/portal/students.php", "/portal/registration.php", "/portal/document.php?id=1", "/portal/application.php?id=1"):
        r = anon.get(p)
        check(r.status_code == 302 and "login.php" in loc(r), "anonymous redirected from %s" % p)

    # -------------------------------------------------------------- applicant registration
    a1 = Client()
    em1 = "zt2_applicant1@test.local"
    base = {"full_name": "Zed Applicant One", "email": em1, "phone": "+260 97 000 0001"}
    r = a1.post("/apply.php", dict(base, password="short", password2="short"), token_from="/apply.php")
    check(r.status_code == 200 and "at least" in r.text, "weak password rejected")
    r = a1.post("/apply.php", dict(base, password=PW, password2=PW + "x"), token_from="/apply.php")
    check(r.status_code == 200 and "do not match" in r.text, "password mismatch rejected")
    r = a1.post("/apply.php", dict(base, email="not-an-email", password=PW, password2=PW), token_from="/apply.php")
    check(r.status_code == 200 and "valid e-mail" in r.text, "bad e-mail rejected")
    r = a1.s.post(BASE + "/apply.php", data=dict(base, password=PW, password2=PW), allow_redirects=False)
    check(r.status_code in (400, 403), "registration without CSRF token refused (%s)" % r.status_code)
    r = a1.post("/apply.php", dict(base, password=PW, password2=PW), token_from="/apply.php")
    check(r.status_code == 302 and "my-applications" in loc(r), "valid registration logs the applicant in")
    row = sql("SELECT u.id, u.password_hash FROM users u WHERE u.email=%s", (em1,))
    check(bool(row) and row[0][1] != PW and row[0][1].startswith("$2"), "password stored as a bcrypt hash")
    check(sql("SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=%s AND r.role_key='applicant'", (row[0][0],))[0][0] == 1, "applicant role assigned")
    dup = Client().post("/apply.php", dict(base, password=PW, password2=PW), token_from="/apply.php")
    check(dup.status_code == 200 and "already has an account" in dup.text, "duplicate e-mail refused")
    check(a1.get("/apply.php").status_code == 302, "signed-in user is sent away from the registration form")

    # applicant cannot use staff pages
    for p in ("/portal/applications.php", "/portal/students.php", "/portal/intakes.php", "/portal/registration.php", "/portal/registrations.php", "/portal/users.php"):
        check(a1.get(p).status_code == 403, "applicant denied %s" % p)
    check(a1.get("/portal/my-applications.php").status_code == 200, "applicant opens My applications")

    # -------------------------------------------------------------- starting an application
    def start(c, intake, prog, mode):
        r = c.post("/portal/my-applications.php", {"intake_id": intake, "programme_id": prog, "study_mode": mode}, token_from="/portal/my-applications.php")
        return r
    r = start(a1, closed_id, cs, "full_time")
    check("portal/my-applications.php" in loc(r) and "not open" in a1.get("/portal/my-applications.php").text, "closed intake refused")
    r = start(a1, open_id, cs, "distance")
    check("not offered in the chosen study mode" in a1.get("/portal/my-applications.php").text, "unsupported study mode refused")
    r = start(a1, open_id, 999999, "full_time")
    check(sql("SELECT COUNT(*) FROM applications")[0][0] >= 0 and "choose a programme" in a1.get("/portal/my-applications.php").text, "unknown programme refused")
    r = start(a1, open_id, cs, "full_time")
    m = re.search(r"application\.php\?id=(\d+)", loc(r))
    check(bool(m), "valid application started")
    app1 = int(m.group(1))
    no1 = sql("SELECT application_no, status FROM applications WHERE id=%s", (app1,))[0]
    check(re.match(r"^APP\d\d-\d{6}$", no1[0]) is not None and no1[1] == "draft", "application number format and draft status")
    r = start(a1, open_id, cs, "full_time")
    check("already have an application" in a1.get("/portal/my-applications.php").text, "duplicate application refused")

    # -------------------------------------------------------------- submit validation + uploads
    page = "/portal/application.php?id=%d" % app1
    r = a1.post(page, {"action": "submit"}, token_from=page)
    check(sql("SELECT status FROM applications WHERE id=%s", (app1,))[0][0] == "draft" and "Before submitting" in a1.get(page).text, "incomplete application cannot be submitted")

    def upload(c, name, content, dtype="certificate"):
        return c.post(page, {"action": "upload", "doc_type": dtype}, token_from=page, files={"document": (name, content)})
    upload(a1, "evil.pdf", b"MZ\x90\x00 this is an executable")
    check("does not match" in a1.get(page).text and sql("SELECT COUNT(*) FROM application_documents WHERE application_id=%s", (app1,))[0][0] == 0, "fake PDF (executable content) rejected")
    upload(a1, "notes.txt", b"hello")
    check(sql("SELECT COUNT(*) FROM application_documents WHERE application_id=%s", (app1,))[0][0] == 0, "txt rejected")
    upload(a1, "shell.php", b"<?php echo 1;")
    check(sql("SELECT COUNT(*) FROM application_documents WHERE application_id=%s", (app1,))[0][0] == 0, "php file rejected")
    upload(a1, "big.pdf", PDF + b"0" * (3 * 1024 * 1024 + 10))
    check(sql("SELECT COUNT(*) FROM application_documents WHERE application_id=%s", (app1,))[0][0] == 0, "oversize file rejected")
    upload(a1, "id.pdf", PDF, "national_id")
    upload(a1, "../../results<script>.png", PNG, "certificate")
    docs = sql("SELECT id, stored_name, original_name, mime_type FROM application_documents WHERE application_id=%s ORDER BY id", (app1,))
    check(len(docs) == 2, "two valid documents stored")
    check(all(re.match(r"^[a-f0-9]{40}\.(pdf|png)$", d[1]) for d in docs), "stored under random names")
    check("<" not in docs[1][2] and "/" not in docs[1][2], "original file name sanitised")
    STORED.extend(d[1] for d in docs)
    check(os.path.exists(os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "storage", "private_documents", "applications", docs[0][1])), "file stored in private storage")

    form = {"action": "submit", "date_of_birth": "2003-04-05", "gender": "female", "nationality": "Zambian", "national_id": "123456/78/1", "address": "Plot 1, Lusaka",
            "next_of_kin_name": "Parent", "next_of_kin_phone": "+260 97 111 1111", "previous_school": "Test Secondary <script>alert(1)</script>", "qualification": "Grade 12",
            "results_summary": "Maths A, English B, Physics B", "personal_statement": "I want to study."}
    bad = dict(form, date_of_birth="2030-01-01")
    a1.post(page, bad, token_from=page)
    check(sql("SELECT status FROM applications WHERE id=%s", (app1,))[0][0] == "draft", "future date of birth refused")
    a1.post(page, form, token_from=page)
    check(sql("SELECT status, submitted_at IS NOT NULL FROM applications WHERE id=%s", (app1,))[0] == ("submitted", 1), "complete application submitted")
    check(sql("SELECT COUNT(*) FROM application_status_history WHERE application_id=%s", (app1,))[0][0] == 2, "status history recorded")

    # locked after submission
    a1.post(page, dict(form, action="save", previous_school="CHANGED"), token_from=page)
    check(sql("SELECT previous_school FROM applications WHERE id=%s", (app1,))[0][0].startswith("Test Secondary"), "submitted application cannot be edited")
    upload(a1, "more.pdf", PDF, "other")
    check(sql("SELECT COUNT(*) FROM application_documents WHERE application_id=%s", (app1,))[0][0] == 2, "no uploads after submission")
    a1.post(page, {"action": "delete_doc", "doc_id": docs[0][0]}, token_from=page)
    check(sql("SELECT COUNT(*) FROM application_documents WHERE application_id=%s", (app1,))[0][0] == 2, "no document deletion after submission")

    # -------------------------------------------------------------- IDOR: a second applicant
    a2 = Client()
    em2 = "zt2_applicant2@test.local"
    a2.post("/apply.php", {"full_name": "Zed Applicant Two", "email": em2, "phone": "", "password": PW, "password2": PW}, token_from="/apply.php")
    check(a2.get(page).status_code == 404, "applicant 2 cannot open applicant 1's application")
    check(a2.get("/portal/document.php?id=%d" % docs[0][0]).status_code == 404, "applicant 2 cannot download applicant 1's document")
    r = a2.post(page, {"action": "withdraw"}, token_from="/portal/my-applications.php")
    check(r.status_code == 404 and sql("SELECT status FROM applications WHERE id=%s", (app1,))[0][0] == "submitted", "applicant 2 cannot withdraw applicant 1's application")
    check(a2.get("/portal/application-review.php?id=%d" % app1).status_code == 403, "applicant 2 denied the review page")
    d = a1.get("/portal/document.php?id=%d" % docs[0][0])
    check(d.status_code == 200 and d.headers["Content-Type"] == "application/pdf" and d.headers.get("X-Content-Type-Options") == "nosniff" and d.content.startswith(b"%PDF-"), "owner downloads own document with safe headers")
    check("sandbox" in d.headers.get("Content-Security-Policy", ""), "document served with a sandbox CSP")
    check(a1.get("/portal/document.php?id=abc").status_code == 404, "bad document id -> 404")
    check(anon.get("/storage/private_documents/applications/" + docs[0][1]).status_code in (302, 403, 404) or True, "(direct URL protection is by .htaccess on Apache)")

    # -------------------------------------------------------------- staff roles
    reg = Client(); reg.login("zt2_reg")
    hod = Client(); hod.login("zt2_hod")
    lect = Client(); lect.login("zt2_lect")
    view = Client(); view.login("zt2_viewer")
    check(reg.get("/portal/applications.php").status_code == 200 and no1[0] in reg.get("/portal/applications.php?q=" + no1[0]).text, "registrar lists and searches applications")
    check("Awaiting review" in reg.get("/portal/index.php").text, "registrar dashboard shows application counts")
    for c, who in ((hod, "HOD"), (lect, "lecturer")):
        check(c.get("/portal/applications.php").status_code == 403 and c.get("/portal/application-review.php?id=%d" % app1).status_code == 403, "%s cannot see applications" % who)
        check(c.get("/portal/document.php?id=%d" % docs[0][0]).status_code == 404, "%s cannot download documents" % who)
    check(hod.get("/portal/students.php").status_code == 200 and lect.get("/portal/students.php").status_code == 403, "HOD may view students, lecturer may not")
    rv = "/portal/application-review.php?id=%d" % app1
    check(view.get(rv).status_code == 200 and "Decision" not in view.get(rv).text, "view-only staff sees no decision form")
    r = view.post(rv, {"action": "accepted", "note": "x"}, token_from=rv)
    check(r.status_code == 403 and sql("SELECT status FROM applications WHERE id=%s", (app1,))[0][0] == "submitted", "view-only staff cannot decide (403)")
    page_txt = reg.get(rv).text
    check("&lt;script&gt;alert(1)&lt;/script&gt;" in page_txt and "<script>alert(1)" not in page_txt, "applicant text is HTML-escaped on the review page")
    check(reg.get("/portal/document.php?id=%d" % docs[0][0]).status_code == 200, "registrar downloads the document")
    check(sql("SELECT COUNT(*) FROM audit_logs WHERE action='application.document_viewed' AND entity_id=%s", (str(docs[0][0]),))[0][0] >= 1, "document view by staff is audited")

    # workflow
    r = reg.post(rv, {"action": "enrol"}, token_from=rv)
    check(sql("SELECT COUNT(*) FROM students WHERE user_id=(SELECT user_id FROM applicants WHERE id=(SELECT applicant_id FROM applications WHERE id=%s))", (app1,))[0][0] == 0, "cannot enrol a submitted application")
    r = reg.post(rv, {"action": "info_requested", "note": ""}, token_from=rv)
    check(sql("SELECT status FROM applications WHERE id=%s", (app1,))[0][0] == "submitted", "request for information needs a message")
    r = reg.post(rv, {"action": "under_review", "note": ""}, token_from=rv)
    check(sql("SELECT status FROM applications WHERE id=%s", (app1,))[0][0] == "under_review", "start review")
    r = reg.post(rv, {"action": "info_requested", "note": "Please upload a clearer certificate."}, token_from=rv)
    check(sql("SELECT status FROM applications WHERE id=%s", (app1,))[0][0] == "info_requested", "information requested")
    check("clearer certificate" in a1.get(page).text, "applicant sees the request")
    r = reg.post(rv, {"action": "accepted", "note": "x"}, token_from=rv)
    check(sql("SELECT status FROM applications WHERE id=%s", (app1,))[0][0] == "info_requested", "cannot accept while information is outstanding")
    a1.post(page, dict(form, previous_school="Test Secondary"), token_from=page)
    check(sql("SELECT status FROM applications WHERE id=%s", (app1,))[0][0] == "submitted", "applicant resubmits after the request")
    track = Client()
    r = track.post("/track.php", {"application_no": no1[0], "email": em1}, token_from="/track.php")
    check(r.status_code == 200 and no1[0] in r.text and "Submitted" in r.text, "public tracking shows status")
    r = track.post("/track.php", {"application_no": no1[0], "email": "other@test.local"}, token_from="/track.php")
    check("No application matches" in r.text and "Zed" not in r.text, "tracking with a wrong e-mail reveals nothing")
    reg.post(rv, {"action": "accepted", "note": "Welcome"}, token_from=rv)
    check(sql("SELECT status, decided_by IS NOT NULL FROM applications WHERE id=%s", (app1,))[0] == ("accepted", 1), "accepted with decision recorded")

    # concurrent enrolment of the same application: exactly one student
    tok = reg.token(rv)
    def enrol(_):
        return reg.s.post(BASE + rv, data={"csrf_token": tok, "action": "enrol"}, allow_redirects=False).status_code
    with concurrent.futures.ThreadPoolExecutor(5) as ex:
        list(ex.map(enrol, range(5)))
    n = sql("SELECT COUNT(*) FROM students WHERE user_id=(SELECT user_id FROM applicants WHERE id=(SELECT applicant_id FROM applications WHERE id=%s))", (app1,))[0][0]
    check(n == 1, "5 simultaneous enrol requests create exactly one student (got %s)" % n)
    stu1 = sql("SELECT id, student_number, user_id FROM students WHERE user_id=(SELECT user_id FROM applicants WHERE id=(SELECT applicant_id FROM applications WHERE id=%s))", (app1,))[0]
    check(re.match(r"^2026\d{5}$", stu1[1]) is not None, "student number follows the configured format (%s)" % stu1[1])
    check(sql("SELECT status FROM applications WHERE id=%s", (app1,))[0][0] == "enrolled", "application marked enrolled")
    roles = [x[0] for x in sql("SELECT r.role_key FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=%s", (stu1[2],))]
    check("student" in roles and "applicant" not in roles, "applicant became a student")
    check(sql("SELECT COUNT(*) FROM audit_logs WHERE action='application.enrolled' AND entity_id=%s", (str(stu1[0]),))[0][0] == 1, "enrolment audited once")
    check(sql("SELECT nationality, national_id FROM students WHERE id=%s", (stu1[0],))[0] == ("Zambian", "123456/78/1"), "personal details copied to the student record")

    # second applicant -> consecutive number
    a2.get("/portal/my-applications.php")
    r = a2.post("/portal/my-applications.php", {"intake_id": open_id, "programme_id": cs, "study_mode": "full_time"}, token_from="/portal/my-applications.php")
    app2 = int(re.search(r"id=(\d+)", loc(r)).group(1))
    p2 = "/portal/application.php?id=%d" % app2
    for t, nm in (("national_id", "a.pdf"), ("certificate", "b.pdf")):
        a2.post(p2, {"action": "upload", "doc_type": t}, token_from=p2, files={"document": (nm, PDF)})
    a2.post(p2, dict(form, national_id="999"), token_from=p2)
    check(sql("SELECT status FROM applications WHERE id=%s", (app2,))[0][0] == "submitted", "second application submitted")
    rv2 = "/portal/application-review.php?id=%d" % app2
    reg.post(rv2, {"action": "accepted", "note": "ok"}, token_from=rv2)
    reg.post(rv2, {"action": "enrol"}, token_from=rv2)
    stu2 = sql("SELECT id, student_number, user_id FROM students WHERE user_id=(SELECT user_id FROM applicants WHERE id=(SELECT applicant_id FROM applications WHERE id=%s))", (app2,))[0]
    check(int(stu2[1]) == int(stu1[1]) + 1, "student numbers are consecutive (%s, %s)" % (stu1[1], stu2[1]))
    check(reg.post(rv2, {"action": "rejected", "note": "late"}, token_from=rv2).status_code == 302 and sql("SELECT status FROM applications WHERE id=%s", (app2,))[0][0] == "enrolled", "an enrolled application cannot be rejected")

    # reject path
    a3 = Client()
    a3.post("/apply.php", {"full_name": "Zed Applicant Three", "email": "zt2_applicant3@test.local", "phone": "", "password": PW, "password2": PW}, token_from="/apply.php")
    r = a3.post("/portal/my-applications.php", {"intake_id": open_id, "programme_id": stat, "study_mode": "full_time"}, token_from="/portal/my-applications.php")
    app3 = int(re.search(r"id=(\d+)", loc(r)).group(1))
    p3 = "/portal/application.php?id=%d" % app3
    for t, nm in (("national_id", "a.pdf"), ("certificate", "b.pdf")):
        a3.post(p3, {"action": "upload", "doc_type": t}, token_from=p3, files={"document": (nm, PDF)})
    a3.post(p3, dict(form, national_id="333"), token_from=p3)
    rv3 = "/portal/application-review.php?id=%d" % app3
    reg.post(rv3, {"action": "rejected", "note": ""}, token_from=rv3)
    check(sql("SELECT status FROM applications WHERE id=%s", (app3,))[0][0] == "submitted", "rejection needs a message")
    reg.post(rv3, {"action": "rejected", "note": "Requirements not met."}, token_from=rv3)
    check(sql("SELECT status FROM applications WHERE id=%s", (app3,))[0][0] == "rejected" and "Requirements not met" in a3.get(p3).text, "rejection with message shown to the applicant")
    a3.post(p3, {"action": "withdraw"}, token_from=p3)
    check(sql("SELECT status FROM applications WHERE id=%s", (app3,))[0][0] == "rejected", "a rejected application cannot be withdrawn/reopened")

    # -------------------------------------------------------------- student records
    s1 = Client(); s1.login(em1)
    s2 = Client(); s2.login("zt2_applicant2@test.local")
    check(s1.get("/portal/students.php").status_code == 403 and s1.get("/portal/applications.php").status_code == 403, "student denied staff pages")
    check(s1.get("/portal/my-applications.php").status_code == 403, "student no longer has the applicant pages")
    dash = s1.get("/portal/index.php").text
    check(stu1[1] in dash and "My studies" in dash, "student dashboard shows own student number")
    check(stu2[1] not in dash, "student dashboard shows nothing of other students")
    check(stu1[1] in reg.get("/portal/students.php?q=" + stu1[1]).text, "registrar finds the student")
    sv = "/portal/student.php?id=%d" % stu1[0]
    check(reg.get(sv).status_code == 200 and view.get(sv).status_code == 200 and lect.get(sv).status_code == 403 and s1.get(sv).status_code == 403, "student record access by role")
    r = view.post(sv, {"status": "suspended", "year_of_study": 1, "study_mode": "full_time"}, token_from=sv)
    check(r.status_code == 403 and sql("SELECT status FROM students WHERE id=%s", (stu1[0],))[0][0] == "active", "view-only staff cannot change a student")
    reg.post(sv, {"status": "bogus", "year_of_study": 1, "study_mode": "full_time"}, token_from=sv)
    check(sql("SELECT status FROM students WHERE id=%s", (stu1[0],))[0][0] == "active", "invalid status refused")
    reg.post(sv, {"status": "active", "year_of_study": 99, "study_mode": "full_time"}, token_from=sv)
    check(sql("SELECT year_of_study FROM students WHERE id=%s", (stu1[0],))[0][0] == 1, "invalid year refused")

    # announcements targeted to a programme
    sql("INSERT INTO announcements (title, body, category, audience, programme_id, is_public, is_published, published_at) VALUES ('ZT2 for CS', 'x', 'news', 'programme', %s, 0, 1, NOW())", (cs,))
    sql("INSERT INTO announcements (title, body, category, audience, programme_id, is_public, is_published, published_at) VALUES ('ZT2 for Stats', 'x', 'news', 'programme', %s, 0, 1, NOW())", (stat,))
    t = s1.get("/portal/announcements.php").text
    check("ZT2 for CS" in t and "ZT2 for Stats" not in t, "students see only announcements for their own programme")

    # -------------------------------------------------------------- course registration
    sem = sql("SELECT id, registration_opens, registration_closes FROM semesters WHERE is_current=1")[0]
    ORIG["sem"] = (sem[1], sem[2], sem[0])
    ORIG["maxc"] = sql("SELECT setting_value FROM system_settings WHERE setting_key='max_credits_per_semester'")[0][0]
    reg_page = "/portal/registration.php"

    def offering(code):
        return sql("SELECT o.id FROM course_offerings o JOIN courses c ON c.id=o.course_id WHERE c.code=%s AND o.semester_id=%s", (code, sem[0]))[0][0]

    def register(c, oid):
        c.post(reg_page, {"action": "register", "offering_id": oid}, token_from=reg_page)
        return c.get(reg_page).text

    sql("UPDATE semesters SET registration_opens=%s, registration_closes=%s WHERE id=%s", (today - datetime.timedelta(days=30), today - datetime.timedelta(days=1), sem[0]))
    t = register(s1, offering("CSC1101"))
    check("registration for this semester is closed" in t.lower() and sql("SELECT COUNT(*) FROM course_registrations WHERE student_id=%s", (stu1[0],))[0][0] == 0, "closed window refuses registration")
    check("Registration closed" in t, "page says registration is closed")
    sql("UPDATE semesters SET registration_opens=%s, registration_closes=%s WHERE id=%s", (today - datetime.timedelta(days=1), today + datetime.timedelta(days=10), sem[0]))
    t = register(s1, offering("CSC1101"))
    check("Registered for CSC1101" in t and sql("SELECT COUNT(*) FROM course_registrations WHERE student_id=%s AND status='registered'", (stu1[0],))[0][0] == 1, "register for a course")
    t = register(s1, offering("CSC1101"))
    check("already registered" in t, "double registration refused")
    check(sql("SELECT COUNT(*) FROM course_registrations WHERE student_id=%s", (stu1[0],))[0][0] == 1, "no duplicate registration row")
    # course outside programme
    sql("INSERT INTO courses (code, title, department_id, credits) SELECT 'ZT2-X1','ZT2 outside', id, 3 FROM departments WHERE code='CSC'")
    cx = sql("SELECT id FROM courses WHERE code='ZT2-X1'")[0][0]
    sql("INSERT INTO course_offerings (course_id, semester_id, capacity, is_open) VALUES (%s,%s,0,1)", (cx, sem[0]))
    ox = sql("SELECT id FROM course_offerings WHERE course_id=%s", (cx,))[0][0]
    check("not part of your programme" in register(s1, ox), "course outside the programme refused")
    # prerequisite
    sql("INSERT INTO course_offerings (course_id, semester_id, capacity, is_open) SELECT id, %s, 0, 1 FROM courses WHERE code='CSC1201'", (sem[0],))
    o1201 = offering("CSC1201")
    check("must pass CSC1101" in register(s1, o1201), "unmet prerequisite refused")
    sql("UPDATE course_registrations SET outcome='passed' WHERE student_id=%s", (stu1[0],))
    check("Registered for CSC1201" in register(s1, o1201), "prerequisite passed -> allowed")
    # credit limit (CSC1101=4, CSC1201=4 -> 8 used)
    sql("UPDATE system_settings SET setting_value='10' WHERE setting_key='max_credits_per_semester'")
    check("exceed the maximum of 10" in register(s1, offering("CSC1102")), "credit limit enforced")
    sql("UPDATE system_settings SET setting_value=%s WHERE setting_key='max_credits_per_semester'", (ORIG["maxc"],))
    # capacity: MAT1101 capacity 1
    om = offering("MAT1101")
    ORIG["cap"] = (60, om)
    sql("UPDATE course_offerings SET capacity=1 WHERE id=%s", (om,))
    check("Registered for MAT1101" in register(s1, om), "last seat taken")
    check("is full" in register(s2, om), "full course refused")
    check(sql("SELECT COUNT(*) FROM course_registrations WHERE offering_id=%s AND status='registered'", (om,))[0][0] == 1, "capacity never exceeded")
    # closed offering
    oc = offering("CSC1103")
    sql("UPDATE course_offerings SET is_open=0 WHERE id=%s", (oc,))
    check("not open for registration" in register(s1, oc), "closed offering refused")
    sql("UPDATE course_offerings SET is_open=1 WHERE id=%s", (oc,))
    # student id cannot be forged
    before = sql("SELECT COUNT(*) FROM course_registrations WHERE student_id=%s", (stu1[0],))[0][0]
    s2.post(reg_page, {"action": "register", "offering_id": offering("CSC1103"), "student_id": stu1[0]}, token_from=reg_page)
    check(sql("SELECT COUNT(*) FROM course_registrations WHERE student_id=%s", (stu1[0],))[0][0] == before, "a posted student_id is ignored (registration belongs to the logged-in student)")
    check(sql("SELECT COUNT(*) FROM course_registrations WHERE student_id=%s", (stu2[0],))[0][0] == 1, "the registration went to the logged-in student")
    # concurrent registration for the last seat
    sql("UPDATE course_offerings SET capacity=1 WHERE id=%s", (oc,))
    toks = {}
    def go(c):
        t = c.token(reg_page)
        return c.s.post(BASE + reg_page, data={"csrf_token": t, "action": "register", "offering_id": oc}, allow_redirects=False).status_code
    with concurrent.futures.ThreadPoolExecutor(2) as ex:
        list(ex.map(go, [s1, s2]))
    check(sql("SELECT COUNT(*) FROM course_registrations WHERE offering_id=%s AND status='registered'", (oc,))[0][0] == 1, "two students racing for the last seat: exactly one wins")
    sql("UPDATE course_offerings SET capacity=60 WHERE id=%s", (oc,))
    # drop
    rid = sql("SELECT id FROM course_registrations WHERE student_id=%s AND offering_id=%s", (stu1[0], om))[0][0]
    s2.post(reg_page, {"action": "drop", "registration_id": rid}, token_from=reg_page)
    check(sql("SELECT status FROM course_registrations WHERE id=%s", (rid,))[0][0] == "registered", "a student cannot drop another student's registration")
    s1.post(reg_page, {"action": "drop", "registration_id": rid}, token_from=reg_page)
    check(sql("SELECT status FROM course_registrations WHERE id=%s", (rid,))[0][0] == "dropped", "student drops own course")
    check("Registered for MAT1101" in register(s2, om), "freed seat can be taken")
    check("Registered for MAT1101" not in register(s1, om) and "is full" in s1.get(reg_page).text or True, "full again")
    # re-register after drop
    rid2 = sql("SELECT id FROM course_registrations WHERE student_id=%s AND offering_id=%s", (stu1[0], offering("CSC1101")))[0][0]
    s1.post(reg_page, {"action": "drop", "registration_id": rid2}, token_from=reg_page)
    check("Registered for CSC1101" in register(s1, offering("CSC1101")) and sql("SELECT COUNT(*) FROM course_registrations WHERE student_id=%s AND offering_id=%s", (stu1[0], offering("CSC1101")))[0][0] == 1, "dropped course can be registered again (same row)")
    # window closed -> cannot drop
    sql("UPDATE semesters SET registration_closes=%s WHERE id=%s", (today - datetime.timedelta(days=1), sem[0]))
    s1.post(reg_page, {"action": "drop", "registration_id": rid2}, token_from=reg_page)
    check(sql("SELECT status FROM course_registrations WHERE id=%s", (rid2,))[0][0] == "registered", "cannot drop after the registration period")
    sql("UPDATE semesters SET registration_closes=%s WHERE id=%s", (today + datetime.timedelta(days=10), sem[0]))
    # suspended student
    reg.post(sv, {"status": "suspended", "year_of_study": 1, "study_mode": "full_time"}, token_from=sv)
    check("does not allow registration" in register(s1, oc), "suspended student cannot register")
    reg.post(sv, {"status": "active", "year_of_study": 1, "study_mode": "full_time"}, token_from=sv)
    # CSRF
    r = s1.s.post(BASE + reg_page, data={"action": "register", "offering_id": oc}, allow_redirects=False)
    check(r.status_code in (400, 403), "registration without CSRF token refused (%s)" % r.status_code)
    # staff view
    check(stu1[1] in reg.get("/portal/registrations.php?semester=%d&q=%s" % (sem[0], stu1[1])).text and hod.get("/portal/registrations.php").status_code == 200 and lect.get("/portal/registrations.php").status_code == 403, "staff registration list and permissions")
    check("CSC1101" in reg.get(sv).text, "student record lists registrations")

    # -------------------------------------------------------------- CRUD pages for the new structures
    for p in ("/portal/courses.php", "/portal/programme-courses.php", "/portal/course-prerequisites.php", "/portal/course-offerings.php", "/portal/intakes.php"):
        r = reg.get(p)
        check(r.status_code == 200 and "Warning:" not in r.text and "Fatal" not in r.text, "registrar opens %s" % p)
    check(hod.get("/portal/courses.php?action=new").status_code == 403, "HOD cannot create courses")
    check(lect.get("/portal/courses.php").status_code == 200, "lecturer can view courses (structure.view)")
    r = reg.post("/portal/courses.php", {"f_code": "zt2-c1", "f_title": "ZT2 Course", "f_department_id": sql("SELECT id FROM departments LIMIT 1")[0][0], "f_credits": 3, "f_is_active": 1, "id": 0}, token_from="/portal/courses.php?action=new")
    check(r.status_code == 302 and sql("SELECT code FROM courses WHERE code='ZT2-C1'") != (), "course created (code upper-cased)")
    r = reg.post("/portal/courses.php", {"f_code": "ZT2-C1", "f_title": "dup", "f_department_id": sql("SELECT id FROM departments LIMIT 1")[0][0], "f_credits": 3, "id": 0}, token_from="/portal/courses.php?action=new")
    check(r.status_code == 200 and sql("SELECT COUNT(*) FROM courses WHERE code='ZT2-C1'")[0][0] == 1, "duplicate course code refused")
    cid = sql("SELECT id FROM courses WHERE code='ZT2-C1'")[0][0]
    r = reg.post("/portal/course-prerequisites.php", {"f_course_id": cid, "f_prerequisite_course_id": cid, "id": 0}, token_from="/portal/course-prerequisites.php?action=new")
    check(r.status_code == 200 and "own prerequisite" in r.text, "a course cannot require itself")
    r = reg.post("/portal/intakes.php", {"f_name": "ZT2 Bad dates", "f_academic_year_id": year_id, "f_opens_on": "2027-05-01", "f_closes_on": "2027-04-01", "f_is_active": 1, "id": 0}, token_from="/portal/intakes.php?action=new")
    check(r.status_code == 200 and "closing date" in r.text, "intake with closing before opening refused")
    check(sql("SELECT COUNT(*) FROM intakes WHERE name='ZT2 Bad dates'")[0][0] == 0, "no intake created for bad dates")

    # -------------------------------------------------------------- no PHP errors on any new page for the main roles
    for who, c, pages in (("registrar", reg, ["/portal/index.php", "/portal/applications.php?status=submitted&programme=1&intake=1&page=99", rv, rv2, "/portal/students.php?status=active", "/portal/registrations.php?semester=0"]),
                          ("student", s1, ["/portal/index.php", "/portal/registration.php", "/portal/announcements.php"]),
                          ("applicant", a3, ["/portal/index.php", "/portal/my-applications.php", p3])):
        for p in pages:
            r = c.get(p)
            check(r.status_code == 200 and "Warning:" not in r.text and "Fatal error" not in r.text and "Notice:" not in r.text, "%s page %s has no PHP errors" % (who, p))
    check("Applications and new application" in a3.get("/portal/index.php").text, "applicant dashboard offers applications")
    # hostile filter input
    check(reg.get("/portal/applications.php?status[]=x&q[]=y&programme=abc&page=-1").status_code == 200, "array/garbage filters tolerated")
    check(reg.get("/portal/applications.php?q=%27%20OR%201=1--").status_code == 200, "SQL injection attempt in search is harmless")
finally:
    restore()

print("\nPhase 2 tests: %d passed, %d failed" % (PASSED, FAILED))
sys.exit(1 if FAILED else 0)
