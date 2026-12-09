"""Phase 4 end-to-end tests: finance, accommodation, library, student requests, HR leave, integrations.

  php -S 127.0.0.1:8080 -t .      (MariaDB running, database uniassist_ums with migrations 020-040)
  python3 tests/ums_phase4_test.py            (UMS_BASE_URL=http://localhost/uniassist with XAMPP)
All test data uses the prefix zt4 / ZT4 and is removed afterwards; changed semester dates are restored.
"""
import concurrent.futures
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


def cleanup():
    uids = [r[0] for r in sql("SELECT id FROM users WHERE username LIKE 'zt4\\_%'")]
    sids = [r[0] for r in sql("SELECT s.id FROM students s JOIN users u ON u.id=s.user_id WHERE u.username LIKE 'zt4\\_%'")]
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
    sql("DELETE FROM library_items WHERE accession LIKE 'ZT4%'")
    sql("DELETE FROM hostels WHERE code LIKE 'ZT4%'")
    sql("DELETE FROM request_types WHERE name LIKE 'ZT4%'")
    sql("DELETE FROM leave_types WHERE name LIKE 'ZT4%'")
    sql("DELETE FROM fee_structures WHERE name LIKE 'ZT4%'")
    sql("DELETE FROM course_offerings WHERE course_id IN (SELECT id FROM courses WHERE code LIKE 'ZT4%')")
    sql("DELETE FROM courses WHERE code LIKE 'ZT4%'")
    sql("DELETE FROM login_attempts WHERE identifier LIKE 'zt4%'")


ORIG = {}


def restore():
    cleanup()
    for k, v in SETTINGS.items():
        sql("UPDATE system_settings SET setting_value=%s WHERE setting_key=%s", (v, k))
    if ORIG.get("sem"):
        sql("UPDATE semesters SET registration_opens=%s, registration_closes=%s WHERE id=%s", ORIG["sem"])


cleanup()
HASH = php_hash(PW)
today = datetime.date.today()
sem = sql("SELECT id, registration_opens, registration_closes FROM semesters WHERE is_current=1")[0]
ORIG["sem"] = (sem[1], sem[2], sem[0])
for k, in sql("SELECT setting_key FROM system_settings WHERE setting_key IN ('registration_clearance_percent','library_max_loans','library_loan_days','library_max_renewals','library_fine_per_day')"):
    SETTINGS[k] = sql("SELECT setting_value FROM system_settings WHERE setting_key=%s", (k,))[0][0]


def make_user(name, *roles):
    sql("INSERT INTO users (username,email,password_hash,full_name,status,must_change_password) VALUES (%s,%s,%s,%s,'active',0)", (name, name + "@test.local", HASH, "Test " + name))
    uid = sql("SELECT id FROM users WHERE username=%s", (name,))[0][0]
    for r in roles:
        sql("INSERT INTO user_roles (user_id, role_id) SELECT %s, id FROM roles WHERE role_key=%s", (uid, r))
    return uid


def flash_has(c, resp, text):
    return resp.status_code == 302 and text.lower() in c.page("/portal/index.php").lower()


def week(n):
    """Monday of the n-th week from now whose Mon-Fri stays inside one year"""
    d = today + datetime.timedelta(days=(7 - today.weekday()) % 7 or 7)
    d += datetime.timedelta(weeks=n - 1)
    while (d + datetime.timedelta(days=4)).year != d.year:
        d += datetime.timedelta(weeks=1)
    return d


try:
    sql("UPDATE semesters SET registration_opens=%s, registration_closes=%s WHERE id=%s", (today - datetime.timedelta(days=5), today + datetime.timedelta(days=30), sem[0]))
    cs = sql("SELECT id FROM programmes WHERE code='BSC-CS'")[0][0]
    csc = sql("SELECT id FROM departments WHERE code='CSC'")[0][0]
    u_fin = make_user("zt4_fin", "finance_officer")
    u_acc = make_user("zt4_acc", "accommodation_officer")
    u_acc2 = make_user("zt4_acc2", "accommodation_officer")
    u_lib = make_user("zt4_lib", "librarian")
    u_hr = make_user("zt4_hr", "hr_officer")
    u_reg = make_user("zt4_reg", "registrar")
    u_lect = make_user("zt4_lect", "lecturer")
    u_sa = make_user("zt4_sa", "super_admin")
    stu = {}
    genders = {1: "female", 2: "male", 3: "female", 4: "female"}
    for i in (1, 2, 3, 4):
        uid = make_user("zt4_s%d" % i, "student")
        sql("INSERT INTO students (user_id, student_number, programme_id, enrolled_on, gender) VALUES (%s,%s,%s,CURDATE(),%s)", (uid, "ZT4S%d" % i, cs, genders[i]))
        stu[i] = sql("SELECT id FROM students WHERE user_id=%s", (uid,))[0][0]
    sql("INSERT INTO courses (code, title, department_id, credits) VALUES ('ZT4101','ZT4 course',%s,3)", (csc,))
    cid = sql("SELECT id FROM courses WHERE code='ZT4101'")[0][0]
    sql("INSERT INTO programme_courses (programme_id, course_id, year_of_study, semester_no, is_core) VALUES (%s,%s,1,1,1)", (cs, cid))
    sql("INSERT INTO course_offerings (course_id, semester_id, capacity, is_open) VALUES (%s,%s,0,1)", (cid, sem[0]))
    off = sql("SELECT id FROM course_offerings WHERE course_id=%s", (cid,))[0][0]

    fin = Client(); fin.login("zt4_fin")
    acc = Client(); acc.login("zt4_acc")
    acc2 = Client(); acc2.login("zt4_acc2")
    lib = Client(); lib.login("zt4_lib")
    hr = Client(); hr.login("zt4_hr")
    reg = Client(); reg.login("zt4_reg")
    lect = Client(); lect.login("zt4_lect")
    sa = Client(); sa.login("zt4_sa")
    s = {i: Client() for i in (1, 2, 3, 4)}
    for i in s:
        s[i].login("zt4_s%d" % i)

    def crud_post(c, path, data):
        d = {("f_" + k): v for k, v in data.items()}
        d["id"] = 0
        return c.post(path, d, token_from=path + "?action=new")

    # ---------------------------------------------------------- pages and permissions
    ok_pages = (("finance", fin, ["/portal/invoices.php", "/portal/payments.php", "/portal/fee-structures.php", "/portal/payment-new.php", "/portal/invoice-generate.php", "/portal/index.php"]),
                ("accommodation", acc, ["/portal/accommodation.php", "/portal/hostels.php", "/portal/rooms.php", "/portal/index.php"]),
                ("librarian", lib, ["/portal/library-loans.php", "/portal/library-items.php", "/portal/index.php"]),
                ("hr", hr, ["/portal/leave-requests.php", "/portal/staff.php", "/portal/leave-types.php", "/portal/my-leave.php", "/portal/index.php"]),
                ("registrar", reg, ["/portal/requests.php", "/portal/request-types.php", "/portal/invoices.php", "/portal/index.php"]),
                ("lecturer", lect, ["/portal/my-leave.php", "/portal/index.php"]),
                ("student", s[1], ["/portal/my-fees.php", "/portal/my-accommodation.php", "/portal/my-library.php", "/portal/my-requests.php", "/portal/index.php"]),
                ("super admin", sa, ["/portal/integrations.php", "/portal/invoices.php", "/portal/leave-requests.php", "/portal/library-loans.php"]))
    for who, c, pages in ok_pages:
        for p in pages:
            r = c.get(p)
            check(r.status_code == 200 and "Warning:" not in r.text and "Fatal error" not in r.text and "Notice:" not in r.text, "%s opens %s" % (who, p))
    for p in ("/portal/invoices.php", "/portal/payments.php", "/portal/fee-structures.php", "/portal/payment-new.php", "/portal/accommodation.php", "/portal/hostels.php", "/portal/rooms.php", "/portal/library-loans.php", "/portal/library-items.php",
              "/portal/requests.php", "/portal/request-types.php", "/portal/leave-requests.php", "/portal/staff.php", "/portal/leave-types.php", "/portal/integrations.php", "/portal/my-leave.php", "/portal/invoice-generate.php"):
        check(s[1].get(p).status_code == 403, "student denied %s" % p)
    for p in ("/portal/my-fees.php", "/portal/my-library.php", "/portal/my-accommodation.php", "/portal/my-requests.php"):
        check(fin.get(p).status_code == 403, "staff has no student page %s" % p)
    check(acc.get("/portal/invoices.php").status_code == 403 and lib.get("/portal/payments.php").status_code == 403 and fin.get("/portal/accommodation.php").status_code == 403 and fin.get("/portal/leave-requests.php").status_code == 403, "cross-module access denied")
    check(lect.get("/portal/leave-requests.php").status_code == 403 and fin.get("/portal/integrations.php").status_code == 403 and hr.get("/portal/integrations.php").status_code == 403, "lecturer/finance/hr cannot approve leave or see integrations")
    for p in ("/portal/my-fees.php", "/portal/invoices.php", "/portal/my-leave.php", "/portal/library-loans.php"):
        check(Client().get(p).status_code == 302, "anonymous redirected from %s" % p)
    t = sa.get("/portal/integrations.php").text
    check("Pending configuration" in t and "Connected" not in t and "Enabled" not in t.replace("MAIL_ENABLED", ""), "integrations page is honest: all pending")
    check("Total invoiced" in fin.get("/portal/index.php").text and "Fee balance" in s[1].get("/portal/index.php").text, "dashboards show finance data")

    # ---------------------------------------------------------- finance
    r = crud_post(fin, "/portal/fee-structures.php", {"programme_id": cs, "year_of_study": 0, "name": "ZT4 Tuition", "amount": "1000.00", "is_active": 1})
    check(r.status_code == 302, "finance adds fee item via CRUD")
    check(crud_post(s[1], "/portal/fee-structures.php", {"programme_id": cs, "year_of_study": 0, "name": "ZT4 Evil", "amount": "1", "is_active": 1}).status_code == 403, "student cannot add fee item")
    sql("INSERT INTO fee_structures (programme_id, year_of_study, name, amount) VALUES (%s,1,'ZT4 Lab',200)", (cs,))
    sql("INSERT INTO fee_structures (programme_id, year_of_study, name, amount) VALUES (%s,2,'ZT4 Y2 only',999)", (cs,))
    check(crud_post(fin, "/portal/fee-structures.php", {"programme_id": cs, "year_of_study": 0, "name": "ZT4 Tuition", "amount": "5", "is_active": 1}).status_code == 200, "duplicate fee item refused")
    check(fin.post("/portal/invoice-generate.php", {"semester_id": sem[0], "programme_id": cs, "csrf_token": "bad"}).status_code in (400, 403, 419), "generate rejects bad CSRF")
    r = fin.post("/portal/invoice-generate.php", {"semester_id": sem[0], "programme_id": cs})
    check(r.status_code == 302, "invoices generated")
    inv1 = sql("SELECT id, total, invoice_no FROM invoices WHERE student_id=%s", (stu[1],))
    check(len(inv1) == 1 and float(inv1[0][1]) == 1200.0 and inv1[0][2].startswith("INV-"), "s1 invoice = tuition + year-1 lab only (year-2 fee excluded)")
    fin.post("/portal/invoice-generate.php", {"semester_id": sem[0], "programme_id": cs})
    check(sql("SELECT COUNT(*) FROM invoices WHERE student_id=%s", (stu[1],))[0][0] == 1, "generating twice creates no duplicate")
    inv_id = inv1[0][0]
    inv2 = sql("SELECT id FROM invoices WHERE student_id=%s", (stu[2],))[0][0]
    check(s[1].get("/portal/invoice.php?id=%d" % inv_id).status_code == 200 and inv1[0][2] in s[1].get("/portal/my-fees.php").text, "student sees own invoice")
    check(s[1].get("/portal/invoice.php?id=%d" % inv2).status_code == 404, "IDOR: student cannot open another student's invoice")
    check(s[1].post("/portal/invoice.php?id=%d" % inv_id, {"reason": "x"}, token_from="/portal/invoice.php?id=%d" % inv_id).status_code == 403, "student cannot cancel invoice")
    check(fin.get("/portal/student-account.php?id=%d" % stu[1]).status_code == 200 and s[1].get("/portal/student-account.php?id=%d" % stu[1]).status_code == 403, "account statement: staff only")

    pn = "/portal/payment-new.php"
    def pay(student_no, amount, method="cash", ref="", date=None):
        return fin.post(pn, {"student_number": student_no, "amount": amount, "method": method, "reference": ref, "paid_on": (date or today).isoformat()}, token_from=pn)
    check(pay("ZT4S1", "0").status_code == 302 and sql("SELECT COUNT(*) FROM payments WHERE student_id=%s", (stu[1],))[0][0] == 0, "zero payment refused")
    pay("ZT4S1", "-5")
    pay("ZT4S1", "10", date=today + datetime.timedelta(days=3))
    pay("ZT4S1", "10", "bank_deposit", "")
    pay("ZT4NONE", "10")
    check(sql("SELECT COUNT(*) FROM payments WHERE student_id=%s", (stu[1],))[0][0] == 0, "negative, future, missing-reference and unknown-student payments refused")
    r = pay("ZT4S1", "500")
    check(r.status_code == 302 and "/payment.php?id=" in r.headers["Location"], "cash payment recorded, redirected to receipt")
    pid = int(r.headers["Location"].split("id=")[1])
    rec = sql("SELECT receipt_no FROM payments WHERE id=%s", (pid,))[0][0]
    check(rec.startswith("RCT-") and s[1].get("/portal/payment.php?id=%d" % pid).status_code == 200 and s[2].get("/portal/payment.php?id=%d" % pid).status_code == 404, "receipt: owner and finance only (IDOR)")
    check(abs(float(sql("SELECT COALESCE(SUM(total),0) FROM invoices WHERE student_id=%s", (stu[1],))[0][0]) - 500.0 - 700.0) < 0.01 and "700.00" in fin.get("/portal/student-account.php?id=%d" % stu[1]).text, "balance = 1200 - 500 = 700")
    pay("ZT4S1", "50", "bank_deposit", "ZT4REF1")
    pay("ZT4S2", "50", "bank_deposit", "ZT4REF1")
    check(sql("SELECT COUNT(*) FROM payments WHERE reference='ZT4REF1' AND status='valid'", )[0][0] == 1, "duplicate bank reference refused")
    def race_pay(i):
        c = Client(); c.login("zt4_fin")
        return c.post(pn, {"student_number": "ZT4S3", "amount": "10", "method": "cheque", "reference": "ZT4RACE", "paid_on": today.isoformat()}, token_from=pn)
    with concurrent.futures.ThreadPoolExecutor(5) as ex:
        list(ex.map(race_pay, range(5)))
    check(sql("SELECT COUNT(*) FROM payments WHERE reference='ZT4RACE' AND status='valid'")[0][0] == 1, "5 simultaneous payments with one reference: exactly one recorded")
    check(s[1].post("/portal/payment.php?id=%d" % pid, {"reason": "x"}, token_from="/portal/payment.php?id=%d" % pid).status_code == 403, "student cannot reverse payment")

    # clearance rule
    sql("UPDATE system_settings SET setting_value='50' WHERE setting_key='registration_clearance_percent'")
    s[1].get("/portal/registration.php")
    def register(c):
        return c.post("/portal/registration.php", {"action": "register", "offering_id": off}, token_from="/portal/registration.php")
    # s1 paid 550/1200 = 45.8% < 50
    check(register(s[1]).status_code == 302 and sql("SELECT COUNT(*) FROM course_registrations WHERE student_id=%s", (stu[1],))[0][0] == 0 and "fees paid" in s[1].get("/portal/registration.php").text.lower(), "registration blocked below clearance percent, with a clear message")
    pay("ZT4S1", "100")
    register(s[1])
    check(sql("SELECT COUNT(*) FROM course_registrations WHERE student_id=%s AND status='registered'", (stu[1],))[0][0] == 1, "registration allowed once 50% is paid")
    sql("UPDATE system_settings SET setting_value='0' WHERE setting_key='registration_clearance_percent'")
    register(s[2])
    check(sql("SELECT COUNT(*) FROM course_registrations WHERE student_id=%s", (stu[2],))[0][0] == 1, "clearance 0 = no restriction")
    # reversal
    pend = sql("SELECT id FROM payments WHERE student_id=%s ORDER BY id DESC LIMIT 1", (stu[1],))[0][0]
    pp = "/portal/payment.php?id=%d" % pend
    check(fin.post(pp, {"reason": ""}).status_code == 302 and sql("SELECT status FROM payments WHERE id=%s", (pend,))[0][0] == "valid", "reversal needs a reason")
    fin.post(pp, {"reason": "bounced cheque"})
    check(sql("SELECT status FROM payments WHERE id=%s", (pend,))[0][0] == "reversed", "payment reversed")
    fin.post(pp, {"reason": "again"})
    check(sql("SELECT COUNT(*) FROM audit_logs WHERE action='payment.reversed' AND entity_id=%s", (str(pend),))[0][0] == 1, "double reversal has no effect")
    ip = "/portal/invoice.php?id=%d" % inv2
    fin.post(ip, {"reason": ""})
    check(sql("SELECT status FROM invoices WHERE id=%s", (inv2,))[0][0] == "issued", "cancel needs a reason")
    fin.post(ip, {"reason": "wrong programme"})
    check(sql("SELECT status FROM invoices WHERE id=%s", (inv2,))[0][0] == "cancelled" and abs(float(sql("SELECT COALESCE(SUM(total),0) FROM invoices WHERE student_id=%s AND status='issued'", (stu[2],))[0][0])) < 0.01, "invoice cancelled and excluded from balance")

    # ---------------------------------------------------------- accommodation
    sql("INSERT INTO hostels (code,name,gender) VALUES ('ZT4F','ZT4 Female Hostel','female'),('ZT4M','ZT4 Male Hostel','male')")
    hf = sql("SELECT id FROM hostels WHERE code='ZT4F'")[0][0]
    hm = sql("SELECT id FROM hostels WHERE code='ZT4M'")[0][0]
    sql("INSERT INTO rooms (hostel_id, room_no, capacity, fee) VALUES (%s,'R1',1,150),(%s,'R2',2,0),(%s,'R3',1,0),(%s,'M1',2,0)", (hf, hf, hf, hm))
    room = {r[0]: r[1] for r in sql("SELECT room_no, id FROM rooms WHERE hostel_id IN (%s,%s)", (hf, hm))}
    ma = "/portal/my-accommodation.php"
    check(s[1].post(ma, {"note": "near campus"}).status_code == 302, "student applies")
    s[1].post(ma, {"note": "again"})
    check(sql("SELECT COUNT(*) FROM accommodation_applications WHERE student_id=%s", (stu[1],))[0][0] == 1, "one application per semester")
    app1 = sql("SELECT id FROM accommodation_applications WHERE student_id=%s", (stu[1],))[0][0]
    s[2].post(ma, {"action": "cancel", "application_id": app1}, token_from=ma)
    check(sql("SELECT status FROM accommodation_applications WHERE id=%s", (app1,))[0][0] == "pending", "IDOR: another student cannot cancel my application")
    s[1].post(ma, {"action": "cancel", "application_id": app1}, token_from=ma)
    check(sql("SELECT status FROM accommodation_applications WHERE id=%s", (app1,))[0][0] == "cancelled", "own pending application cancelled")
    s[1].post(ma, {"note": "reapply"})
    check(sql("SELECT status FROM accommodation_applications WHERE id=%s", (app1,))[0][0] == "pending", "re-application allowed after cancel")
    ac = "/portal/accommodation.php"
    check(s[1].post(ac, {"action": "allocate", "application_id": app1, "room_id": room["R1"]}, token_from=ma).status_code == 403, "student cannot allocate")
    acc.post(ac, {"action": "allocate", "application_id": app1, "room_id": room["M1"]})
    check(sql("SELECT status FROM accommodation_applications WHERE id=%s", (app1,))[0][0] == "pending", "female student not placed in male hostel")
    acc.post(ac, {"action": "allocate", "application_id": app1, "room_id": room["R1"]})
    check(sql("SELECT status FROM accommodation_applications WHERE id=%s", (app1,))[0][0] == "allocated", "room allocated")
    check(sql("SELECT COUNT(*) FROM invoices WHERE student_id=%s AND invoice_type='other' AND total=150", (stu[1],))[0][0] == 1, "room fee invoiced automatically")
    s[3].post(ma, {"note": ""}); app3 = sql("SELECT id FROM accommodation_applications WHERE student_id=%s", (stu[3],))[0][0]
    acc.post(ac, {"action": "allocate", "application_id": app3, "room_id": room["R1"]})
    check(sql("SELECT status FROM accommodation_applications WHERE id=%s", (app3,))[0][0] == "pending", "full room refused")
    s[4].post(ma, {"note": ""}); app4 = sql("SELECT id FROM accommodation_applications WHERE student_id=%s", (stu[4],))[0][0]
    def race_alloc(c, a):
        return c.post(ac, {"action": "allocate", "application_id": a, "room_id": room["R3"]})
    with concurrent.futures.ThreadPoolExecutor(2) as ex:
        list(ex.map(lambda t: race_alloc(*t), ((acc, app3), (acc2, app4))))
    check(sql("SELECT COUNT(*) FROM room_allocations WHERE room_id=%s AND status='active'", (room["R3"],))[0][0] == 1, "last bed given to exactly one student under a race")
    acc.post(ac, {"action": "reject", "application_id": app3 if sql("SELECT status FROM accommodation_applications WHERE id=%s", (app3,))[0][0] == "pending" else app4, "note": ""})
    al = sql("SELECT id FROM room_allocations WHERE room_id=%s AND status='active'", (room["R1"],))[0][0]
    acc.post(ac, {"action": "vacate", "allocation_id": al})
    check(sql("SELECT status FROM room_allocations WHERE id=%s", (al,))[0][0] == "vacated", "vacate frees the bed")
    check(crud_post(acc, "/portal/rooms.php", {"hostel_id": hf, "room_no": "R9", "capacity": 2, "fee": "0", "is_active": 1}).status_code == 302, "rooms CRUD works")

    # ---------------------------------------------------------- library
    sql("INSERT INTO library_items (accession,title,copies) VALUES ('ZT4-B1','ZT4 Alpha book',1),('ZT4-B2','ZT4 Beta book',3),('ZT4-B3','ZT4 Gamma book',1),('ZT4-B4','ZT4 Delta book',3),('ZT4-B5','ZT4 Epsilon book',3)")
    sql("UPDATE system_settings SET setting_value='3' WHERE setting_key='library_max_loans'")
    ll = "/portal/library-loans.php"
    def issue(c, sn, acn):
        return c.post(ll, {"action": "issue", "student_number": sn, "accession": acn}, token_from=ll)
    def loans(i, acn=None):
        q = "SELECT COUNT(*) FROM library_loans l JOIN library_items i ON i.id=l.item_id WHERE l.student_id=%s AND l.returned_on IS NULL"
        return sql(q + (" AND i.accession='%s'" % acn if acn else ""), (stu[i],))[0][0]
    check(issue(s[1], "ZT4S1", "ZT4-B1").status_code == 403, "student cannot issue books")
    issue(lib, "ZT4S1", "ZT4-B1")
    check(loans(1, "ZT4-B1") == 1, "item issued")
    issue(lib, "ZT4S1", "ZT4-B1"); issue(lib, "ZT4S2", "ZT4-B1")
    check(loans(1, "ZT4-B1") == 1 and loans(2, "ZT4-B1") == 0, "no duplicate loan; last copy not issued twice")
    with concurrent.futures.ThreadPoolExecutor(2) as ex:
        def rc(sn):
            c = Client(); c.login("zt4_lib"); return issue(c, sn, "ZT4-B3")
        list(ex.map(rc, ("ZT4S2", "ZT4S3")))
    check(sql("SELECT COUNT(*) FROM library_loans l JOIN library_items i ON i.id=l.item_id WHERE i.accession='ZT4-B3' AND l.returned_on IS NULL")[0][0] == 1, "single copy borrowed by exactly one of two simultaneous requests")
    issue(lib, "ZT4S1", "ZT4-B2"); issue(lib, "ZT4S1", "ZT4-B4"); issue(lib, "ZT4S1", "ZT4-B5")
    check(loans(1) == 3, "loan limit enforced (max 3)")
    l1 = sql("SELECT id FROM library_loans WHERE student_id=%s AND item_id=(SELECT id FROM library_items WHERE accession='ZT4-B1')", (stu[1],))[0][0]
    lib.post(ll, {"action": "renew", "loan_id": l1})
    d1 = sql("SELECT renewals, due_on FROM library_loans WHERE id=%s", (l1,))[0]
    check(d1[0] == 1 and (d1[1] - today).days == 28, "renewed once (+14 days)")
    lib.post(ll, {"action": "renew", "loan_id": l1})
    check(sql("SELECT renewals FROM library_loans WHERE id=%s", (l1,))[0][0] == 1, "renewal limit enforced")
    sql("UPDATE library_loans SET due_on=DATE_SUB(CURDATE(), INTERVAL 5 DAY) WHERE id=%s", (l1,))
    lib.post(ll, {"action": "renew", "loan_id": l1})
    check(sql("SELECT renewals FROM library_loans WHERE id=%s", (l1,))[0][0] == 1, "overdue item cannot be renewed")
    check("overdue" in s[1].get("/portal/my-library.php").text.lower() and "ZT4 Alpha" in s[1].get("/portal/my-library.php").text and "ZT4 Alpha" not in s[2].get("/portal/my-library.php").text, "student sees only own loans, marked overdue")
    sql("UPDATE system_settings SET setting_value='1.00' WHERE setting_key='library_fine_per_day'")
    lib.post(ll, {"action": "return", "loan_id": l1})
    f = sql("SELECT fine_amount, fine_status, returned_on FROM library_loans WHERE id=%s", (l1,))[0]
    check(float(f[0]) == 5.0 and f[1] == "unpaid" and f[2] is not None, "overdue return: fine 5 days x 1.00")
    lib.post(ll, {"action": "return", "loan_id": l1})
    check(float(sql("SELECT fine_amount FROM library_loans WHERE id=%s", (l1,))[0][0]) == 5.0, "double return changes nothing")
    for acn in ("ZT4-B2", "ZT4-B4", "ZT4-B5"):
        lid = sql("SELECT l.id FROM library_loans l JOIN library_items i ON i.id=l.item_id WHERE l.student_id=%s AND i.accession=%s AND l.returned_on IS NULL", (stu[1], acn))[0][0]
        lib.post(ll, {"action": "return", "loan_id": lid})
    issue(lib, "ZT4S1", "ZT4-B2")
    check(loans(1) == 0, "unpaid fine blocks new loans")
    check("unpaid library fines" in s[1].get("/portal/my-library.php").text.lower(), "student warned about unpaid fine")
    lib.post(ll, {"action": "fine", "loan_id": l1, "how": "paid"})
    issue(lib, "ZT4S1", "ZT4-B2")
    check(loans(1) == 1, "borrowing allowed again after fine settled")
    check(crud_post(lib, "/portal/library-items.php", {"accession": "zt4-new", "title": "ZT4 New", "author": "A", "isbn": "", "copies": 2, "is_active": 1}).status_code == 302, "catalogue CRUD works")

    # ---------------------------------------------------------- requests
    check(crud_post(reg, "/portal/request-types.php", {"name": "ZT4 Letter", "description": "d", "is_active": 1}).status_code == 302, "request type created")
    tid = sql("SELECT id FROM request_types WHERE name='ZT4 Letter'")[0][0]
    mr = "/portal/my-requests.php"
    s[1].post(mr, {"type_id": tid, "subject": "", "details": "x"})
    check(sql("SELECT COUNT(*) FROM student_requests WHERE student_id=%s", (stu[1],))[0][0] == 0, "empty subject refused")
    s[1].post(mr, {"type_id": tid, "subject": "ZT4 need a letter", "details": "Please issue"})
    rq = sql("SELECT id, request_no FROM student_requests WHERE student_id=%s", (stu[1],))[0]
    check(rq[1].startswith("REQ-") and rq[1] in s[1].get(mr).text, "request submitted and listed")
    rp = "/portal/request.php?id=%d" % rq[0]
    check(s[2].get(rp).status_code == 404 and reg.get(rp).status_code == 200 and s[1].get(rp).status_code == 200, "IDOR: only owner and staff open a request")
    check(s[2].post(rp, {"action": "reply", "body": "hack"}, token_from=mr).status_code == 404, "other student cannot comment")
    reg.post(rp, {"action": "reply", "body": "ZT4INTERNALNOTE", "internal": 1})
    reg.post(rp, {"action": "reply", "body": "ZT4VISIBLEREPLY"})
    t = s[1].get(rp).text
    check("ZT4VISIBLEREPLY" in t and "ZT4INTERNALNOTE" not in t and "ZT4INTERNALNOTE" in reg.get(rp).text, "internal notes hidden from the student")
    s[1].post(rp, {"action": "status", "to": "completed", "note": ""}, token_from=rp)
    check(sql("SELECT status FROM student_requests WHERE id=%s", (rq[0],))[0][0] == "submitted", "student cannot change status")
    reg.post(rp, {"action": "status", "to": "rejected", "note": ""})
    check(sql("SELECT status FROM student_requests WHERE id=%s", (rq[0],))[0][0] == "submitted", "rejection needs an explanation")
    reg.post(rp, {"action": "status", "to": "in_progress", "note": ""})
    s[1].post(rp, {"action": "cancel"}, token_from=rp)
    check(sql("SELECT status FROM student_requests WHERE id=%s", (rq[0],))[0][0] == "in_progress", "cannot cancel once picked up")
    reg.post(rp, {"action": "status", "to": "completed", "note": "Letter ready at the registry"})
    reg.post(rp, {"action": "status", "to": "in_progress", "note": ""})
    check(sql("SELECT status, resolution_note FROM student_requests WHERE id=%s", (rq[0],))[0] == ("completed", "Letter ready at the registry"), "completed is final; outcome note stored")
    check("Letter ready" in s[1].get(rp).text, "student sees the outcome note")
    for i in range(6):
        s[3].post(mr, {"type_id": tid, "subject": "ZT4 bulk %d" % i, "details": "x"})
    check(sql("SELECT COUNT(*) FROM student_requests WHERE student_id=%s", (stu[3],))[0][0] == 5, "max 5 open requests per student")
    s[3].post(mr, {"type_id": tid, "subject": "ZT4 cancel me", "details": "x"})
    rq2 = sql("SELECT id FROM student_requests WHERE student_id=%s ORDER BY id LIMIT 1", (stu[3],))[0][0]
    s[3].post("/portal/request.php?id=%d" % rq2, {"action": "cancel"}, token_from="/portal/request.php?id=%d" % rq2)
    check(sql("SELECT status FROM student_requests WHERE id=%s", (rq2,))[0][0] == "cancelled", "student cancels own submitted request")

    # ---------------------------------------------------------- HR
    sql("INSERT INTO leave_types (name, days_per_year) VALUES ('ZT4 A', 5), ('ZT4 B', 3)")
    ta = sql("SELECT id FROM leave_types WHERE name='ZT4 A'")[0][0]
    tb = sql("SELECT id FROM leave_types WHERE name='ZT4 B'")[0][0]
    ml = "/portal/my-leave.php"
    w1, w2, w3 = week(1), week(2), week(3)
    def apply(c, tid_, a, b, reason="t"):
        return c.post(ml, {"leave_type_id": tid_, "start_date": a.isoformat(), "end_date": b.isoformat(), "reason": reason}, token_from=ml)
    def nleave(uid, st=None):
        return sql("SELECT COUNT(*) FROM leave_requests WHERE user_id=%s" % uid + (" AND status='%s'" % st if st else ""))[0][0]
    check(s[1].get(ml).status_code == 403, "student has no staff leave page")
    apply(lect, ta, today - datetime.timedelta(days=3), today)
    apply(lect, ta, w1 + datetime.timedelta(days=4), w1)
    apply(lect, ta, w1 + datetime.timedelta(days=5), w1 + datetime.timedelta(days=6))
    apply(lect, ta, datetime.date(today.year, 12, 30), datetime.date(today.year + 1, 1, 2))
    check(nleave(u_lect) == 0, "past dates, reversed dates, weekend-only and cross-year requests refused")
    apply(lect, ta, w1, w1 + datetime.timedelta(days=4))
    row = sql("SELECT days, status FROM leave_requests WHERE user_id=%s", (u_lect,))
    check(row == ((5, "pending"),), "Mon-Fri request = 5 working days, pending")
    apply(lect, ta, w1 + datetime.timedelta(days=2), w1 + datetime.timedelta(days=3))
    apply(lect, ta, w2, w2)
    check(nleave(u_lect) == 1, "overlap and over-balance (5/5 used) refused")
    check("0" in lect.get(ml).text and "ZT4 A" in lect.get(ml).text, "balance page shows the type")
    check(lect.post("/portal/leave-requests.php", {"id": 1, "decision": "approve"}, token_from=ml).status_code == 403, "lecturer cannot approve leave")
    lr = sql("SELECT id FROM leave_requests WHERE user_id=%s", (u_lect,))[0][0]
    lq = "/portal/leave-requests.php"
    hr.post(lq, {"id": lr, "decision": "reject", "note": ""})
    check(sql("SELECT status FROM leave_requests WHERE id=%s", (lr,))[0][0] == "pending", "rejection needs a reason")
    hr.post(lq, {"id": lr, "decision": "approve", "note": "ok"})
    check(sql("SELECT status FROM leave_requests WHERE id=%s", (lr,))[0][0] == "approved", "HR approves leave")
    hr.post(lq, {"id": lr, "decision": "reject", "note": "late"})
    check(sql("SELECT status FROM leave_requests WHERE id=%s", (lr,))[0][0] == "approved", "decided request cannot be decided again")
    apply(hr, tb, w1, w1)
    own = sql("SELECT id FROM leave_requests WHERE user_id=%s", (u_hr,))[0][0]
    hr.post(lq, {"id": own, "decision": "approve", "note": ""})
    check(sql("SELECT status FROM leave_requests WHERE id=%s", (own,))[0][0] == "pending", "nobody approves their own leave")
    reg.post(ml, {"action": "cancel", "id": lr}, token_from=ml)
    check(sql("SELECT status FROM leave_requests WHERE id=%s", (lr,))[0][0] == "approved", "IDOR: cannot cancel someone else's leave")
    lect.post(ml, {"action": "cancel", "id": lr})
    check(sql("SELECT status FROM leave_requests WHERE id=%s", (lr,))[0][0] == "cancelled", "owner cancels future approved leave")
    # balance race: type B has 3 days; two simultaneous 2-day requests
    def race_leave(a):
        c = Client(); c.login("zt4_lect"); return apply(c, tb, a, a + datetime.timedelta(days=1))
    with concurrent.futures.ThreadPoolExecutor(2) as ex:
        list(ex.map(race_leave, (w2, w3)))
    check(sql("SELECT COALESCE(SUM(days),0) FROM leave_requests WHERE user_id=%s AND leave_type_id=%s AND status IN ('pending','approved')", (u_lect, tb))[0][0] == 2, "two simultaneous requests cannot exceed the balance")
    r = crud_post(hr, "/portal/staff.php", {"user_id": u_lect, "staff_number": "zt4-001", "job_title": "Lecturer", "department_id": csc, "employment_type": "permanent", "hire_date": "2020-01-01", "contract_end": "", "status": "active"})
    check(r.status_code == 302 and sql("SELECT staff_number FROM staff_profiles WHERE user_id=%s", (u_lect,))[0][0] == "ZT4-001", "staff record created (number upper-cased)")
    r = crud_post(hr, "/portal/staff.php", {"user_id": u_reg, "staff_number": "ZT4-002", "job_title": "Registrar", "department_id": "", "employment_type": "contract", "hire_date": "2024-05-01", "contract_end": "2024-01-01", "status": "active"})
    check(r.status_code == 200, "contract end before hire date refused")
    sql("DELETE FROM staff_profiles WHERE staff_number LIKE 'ZT4%'")

    # ---------------------------------------------------------- CSRF
    for path, data in (("/portal/payment-new.php", {"student_number": "ZT4S1", "amount": "5", "method": "cash", "paid_on": today.isoformat()}), ("/portal/library-loans.php", {"action": "issue"}), ("/portal/my-leave.php", {"leave_type_id": ta}), ("/portal/my-requests.php", {"subject": "x"})):
        c = fin if "payment" in path else lib if "library" in path else lect if "leave" in path else s[1]
        data = dict(data); data["csrf_token"] = "bad"
        check(c.s.post(BASE + path, data=data, allow_redirects=False).status_code in (400, 403, 419), "CSRF enforced on %s" % path)
    check(sql("SELECT COUNT(*) FROM payments WHERE amount=5 AND student_id=%s", (stu[1],))[0][0] == 0, "no payment created without CSRF token")
finally:
    restore()
    print("\nPhase 4 tests: %d passed, %d failed" % (PASSED, FAILED))
    sys.exit(1 if FAILED else 0)
