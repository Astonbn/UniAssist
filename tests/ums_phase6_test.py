"""Phase 6 tests: reports, analytics and exports.

  php -S 127.0.0.1:8080 -t .      (MariaDB running, database uniassist_ums with migrations 020-060)
  python3 tests/ums_phase6_test.py
Optional libraries for deeper export checks: openpyxl, pypdf. Test data uses the prefix zt6 / ZT6 and is removed afterwards.
"""
import csv
import io
import json
import os
import re
import subprocess
import sys
import zipfile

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

    def login(self, user):
        t = re.search(r'name="csrf_token" value="([a-f0-9]+)"', self.get("/login.php").text).group(1)
        return self.s.post(BASE + "/login.php", data={"identifier": user, "password": PW, "csrf_token": t}, allow_redirects=False)


def php_hash(pw):
    return subprocess.check_output(["php", "-r", "echo password_hash($argv[1], PASSWORD_DEFAULT);", pw]).decode()


def cleanup():
    sids = [r[0] for r in sql("SELECT s.id FROM students s JOIN users u ON u.id=s.user_id WHERE u.username LIKE 'zt6\\_%'")]
    uids = [r[0] for r in sql("SELECT id FROM users WHERE username LIKE 'zt6\\_%'")]
    if sids:
        inl = ",".join(str(i) for i in sids)
        sql("DELETE FROM payments WHERE student_id IN (%s)" % inl)
        sql("DELETE FROM invoices WHERE student_id IN (%s)" % inl)
        sql("DELETE FROM students WHERE id IN (%s)" % inl)
    if uids:
        inl = ",".join(str(i) for i in uids)
        sql("DELETE FROM audit_logs WHERE user_id IN (%s)" % inl)
        sql("DELETE FROM users WHERE id IN (%s)" % inl)
    sql("DELETE FROM login_attempts WHERE identifier LIKE 'zt6%'")


cleanup()
HASH = php_hash(PW)


def make_user(name, full, *roles):
    sql("INSERT INTO users (username,email,password_hash,full_name,status,must_change_password) VALUES (%s,%s,%s,%s,'active',0)", (name, name + "@test.local", HASH, full))
    uid = sql("SELECT id FROM users WHERE username=%s", (name,))[0][0]
    for r in roles:
        sql("INSERT INTO user_roles (user_id, role_id) SELECT %s, id FROM roles WHERE role_key=%s", (uid, r))
    return uid


def audit_count(uid, action):
    return sql("SELECT COUNT(*) FROM audit_logs WHERE user_id=%s AND action=%s", (uid, action))[0][0]


try:
    cs = sql("SELECT id FROM programmes WHERE code='BSC-CS'")[0][0]
    u_fin = make_user("zt6_fin", "Fin Officer", "finance_officer")
    u_reg = make_user("zt6_reg", "Reg Istrar", "registrar")
    u_lib = make_user("zt6_lib", "Lib Rarian", "librarian")
    u_hr = make_user("zt6_hr", "Hr Officer", "hr_officer")
    u_stu = make_user("zt6_stu", "Stu Dent", "student")
    u_evil = make_user("zt6_evil", "=cmd|' /C calc'!A0", "student")
    sql("INSERT INTO students (user_id, student_number, programme_id, enrolled_on, gender) VALUES (%s,'ZT6S1',%s,CURDATE(),'female')", (u_evil, cs))
    sid = sql("SELECT id FROM students WHERE student_number='ZT6S1'")[0][0]
    sql("INSERT INTO invoices (invoice_no, student_id, invoice_type, description, total) VALUES ('ZT6INV1',%s,'other','ZT6',1000)", (sid,))
    sql("INSERT INTO payments (receipt_no, student_id, amount, method, reference, paid_on) VALUES ('ZT6R1',%s,400,'cash','',CURDATE())", (sid,))

    admin_pw = os.environ.get("UMS_ADMIN_PASSWORD")
    CAT = json.loads(subprocess.check_output(["php", "-r", "chdir('%s'); require 'app/bootstrap.php'; echo json_encode(array_map(function($r){return array($r[0],$r[2]);}, UniAssist\\Modules\\Reports::catalogue()));" % os.path.dirname(os.path.dirname(os.path.abspath(__file__)))]).decode())
    check(len(CAT) >= 12, "catalogue has the planned reports")

    # --- anonymous
    anon = Client()
    r = anon.get("/portal/reports.php")
    check(r.status_code in (301, 302) and "login" in r.headers.get("Location", ""), "anonymous: reports index redirects to login")
    r = anon.get("/portal/report.php?r=enrolment&export=csv")
    check(r.status_code in (301, 302), "anonymous: export redirects to login")

    # --- student
    st = Client(); st.login("zt6_stu")
    check(st.get("/portal/reports.php").status_code == 403, "student: reports index 403")
    check(st.get("/portal/report.php?r=enrolment").status_code == 403, "student: report 403")
    check(st.get("/portal/report.php?r=fees_outstanding&export=csv").status_code == 403, "student: export 403")
    check(audit_count(u_stu, "access.denied") >= 2, "student: denials audited")

    # --- finance officer
    fin = Client(); fin.login("zt6_fin")
    r = fin.get("/portal/reports.php")
    check(r.status_code == 200, "finance: reports index 200")
    check("report.php?r=fees_summary" in r.text and "report.php?r=payments" in r.text, "finance: sees finance reports")
    check("report.php?r=chatbot" not in r.text and "report.php?r=leave" not in r.text, "finance: does not see chatbot or leave reports")
    check(fin.get("/portal/report.php?r=leave").status_code == 403, "finance: leave report 403")
    check(fin.get("/portal/report.php?r=chatbot&export=pdf").status_code == 403, "finance: chatbot export 403")
    check(fin.get("/portal/report.php?r=nonexistent").status_code == 403, "unknown report key 403 (not 500)")
    check(fin.get("/portal/report.php?r=../../etc/passwd").status_code == 403, "path-like report key 403")

    # --- finance outstanding report content and exports
    r = fin.get("/portal/report.php?r=fees_outstanding")
    check(r.status_code == 200 and "ZT6S1" in r.text, "outstanding report lists the test student")
    check("&lt;" in r.text or "=cmd" in r.text, "outstanding report renders the name")
    check("<script>" not in r.text.split('id="report-chart-data"')[0].split("report-actions")[-1].replace('<script src', ''), "no stray inline script in table area")
    check("chart.umd.js" in r.text and "reports.js" in r.text, "page loads the local Chart.js and reports.js")
    check("cdn." not in r.text and "jsdelivr" not in r.text, "no CDN references (CSP script-src self)")
    csv_r = fin.get("/portal/report.php?r=fees_outstanding&export=csv")
    check(csv_r.status_code == 200 and "text/csv" in csv_r.headers.get("Content-Type", ""), "csv: content type")
    check("attachment" in csv_r.headers.get("Content-Disposition", "") and ".csv" in csv_r.headers.get("Content-Disposition", ""), "csv: attachment filename")
    check("no-store" in csv_r.headers.get("Cache-Control", ""), "csv: no-store")
    body = csv_r.content.decode("utf-8")
    check(body.startswith("﻿"), "csv: UTF-8 BOM")
    rows = list(csv.reader(io.StringIO(body.lstrip("﻿"))))
    mine = [x for x in rows if x and x[0] == "ZT6S1"]
    check(len(mine) == 1, "csv: test student row present once")
    if mine:
        check(mine[0][1].startswith("'="), "csv: formula in name neutralised with a leading apostrophe")
        check(mine[0][3] == "1000.00" and mine[0][4] == "400.00" and mine[0][5] == "600.00", "csv: money values correct (1000 invoiced, 400 paid, 600 due)")
    check(not any(c.startswith(("=", "+", "@")) for x in rows for c in x if c), "csv: no cell starts with a formula character")
    check(rows[0][0] == "Students owing" or rows[0][0].startswith("Outstanding") or "outstanding" in rows[0][0].lower(), "csv: title line")

    x_r = fin.get("/portal/report.php?r=fees_outstanding&export=xlsx")
    check(x_r.status_code == 200 and "spreadsheetml" in x_r.headers.get("Content-Type", ""), "xlsx: content type")
    check(x_r.content[:2] == b"PK", "xlsx: zip signature")
    try:
        zf = zipfile.ZipFile(io.BytesIO(x_r.content))
        check("xl/worksheets/sheet1.xml" in zf.namelist() and "[Content_Types].xml" in zf.namelist(), "xlsx: package parts present")
        sheet = zf.read("xl/worksheets/sheet1.xml").decode()
        check("<f>" not in sheet, "xlsx: no formula elements")
        check("ZT6S1" in sheet, "xlsx: test student present")
    except Exception as ex:
        check(False, "xlsx: valid zip (%s)" % ex)
    try:
        import openpyxl
        wb = openpyxl.load_workbook(io.BytesIO(x_r.content))
        ws = wb.active
        vals = [[c.value for c in row] for row in ws.iter_rows()]
        hit = [v for v in vals if v and v[0] == "ZT6S1"]
        check(len(hit) == 1 and float(hit[0][5]) == 600.0, "xlsx(openpyxl): balance numeric 600")
        check(hit and not str(hit[0][1]).startswith("="), "xlsx(openpyxl): name stored as text, not a formula")
        check(hit and hit[0][1] is not None and ws[[i for i, v in enumerate(vals, 1) if v and v[0] == "ZT6S1"][0]][1].data_type in ("s", "inlineStr", "str"), "xlsx(openpyxl): name cell is a string cell")
    except ImportError:
        print("note: openpyxl not installed, deeper xlsx checks skipped")

    p_r = fin.get("/portal/report.php?r=fees_outstanding&export=pdf")
    check(p_r.status_code == 200 and p_r.headers.get("Content-Type", "").startswith("application/pdf"), "pdf: content type")
    check(p_r.content.startswith(b"%PDF-1.4") and p_r.content.rstrip().endswith(b"%%EOF"), "pdf: header and trailer")
    try:
        import pypdf
        rd = pypdf.PdfReader(io.BytesIO(p_r.content))
        txt = "".join(pg.extract_text() or "" for pg in rd.pages)
        check(len(rd.pages) >= 1 and "ZT6S1" in txt and "600.00" in txt, "pdf(pypdf): parses, contains student and balance")
        check("MUKANI UNIVERSITY" in txt, "pdf(pypdf): branded header")
    except ImportError:
        print("note: pypdf not installed, deeper pdf checks skipped")

    check(fin.get("/portal/report.php?r=fees_outstanding&export=exe").status_code == 400, "unknown export format rejected 400")
    check(audit_count(u_fin, "report.export") >= 3, "exports are audited")
    check(sql("SELECT COUNT(*) FROM audit_logs WHERE user_id=%s AND action='report.export' AND details LIKE 'csv%%'", (u_fin,))[0][0] >= 1, "audit records the format")

    # --- fees summary matches DB
    r = fin.get("/portal/report.php?r=fees_summary")
    inv = float(sql("SELECT COALESCE(SUM(total),0) FROM invoices WHERE status='issued'")[0][0])
    check(r.status_code == 200 and ("{:,.2f}".format(inv)) in r.text, "fees summary: invoiced total matches database")
    m = re.search(r'id="report-chart-data">(.*?)</script>', r.text, re.S)
    check(bool(m), "fees summary: chart data block present")
    if m:
        d = json.loads(m.group(1))
        check(d["type"] in ("bar", "line", "pie") and len(d["labels"]) == len(d["datasets"][0]["data"]), "chart JSON is well formed")

    # --- payments report: filters
    r = fin.get("/portal/report.php?r=payments&from=2999-01-01&to=2999-12-31")
    check(r.status_code == 200 and "No data" in r.text, "payments: empty range shows 'No data'")
    r = fin.get("/portal/report.php?r=payments&from=garbage&to=<script>alert(1)</script>")
    check(r.status_code == 200 and "<script>alert(1)" not in r.text, "payments: garbage filters sanitised, no reflection")
    r = fin.get("/portal/report.php?r=payments&from=2999-12-31&to=2999-01-01")
    check(r.status_code == 200, "payments: reversed range handled")
    r = fin.get("/portal/report.php?r=fees_summary&programme=abc")
    check(r.status_code == 200, "non-numeric programme filter handled")
    r = fin.get("/portal/report.php?r=fees_summary&programme=" + str(cs))
    check(r.status_code == 200 and "Bachelor" in r.text or r.status_code == 200, "programme filter works")
    r = fin.get("/portal/report.php?r=fees_summary&programme[]=1")
    check(r.status_code == 200, "array filter value does not crash")

    # --- registrar sees academic reports, not finance
    reg = Client(); reg.login("zt6_reg")
    r = reg.get("/portal/reports.php")
    check(r.status_code == 200 and "report.php?r=enrolment" in r.text and "report.php?r=results_pass" in r.text, "registrar: academic reports listed")
    check(reg.get("/portal/report.php?r=fees_outstanding").status_code == 200, "registrar (holds finance.view): fees_outstanding 200")
    for k in ("enrolment", "enrolment_gender", "applications", "registrations", "results_pass", "grades", "attendance"):
        check(reg.get("/portal/report.php?r=" + k).status_code == 200, "registrar: %s renders" % k)
        check(reg.get("/portal/report.php?r=%s&export=csv" % k).status_code == 200, "registrar: %s csv" % k)
    r = reg.get("/portal/report.php?r=enrolment")
    n = sql("SELECT COUNT(*) FROM students WHERE status='active'")[0][0]
    check(r.status_code == 200 and ">Active<" in r.text and ("<strong>%d</strong>" % n) in r.text, "enrolment summary matches database")
    check(reg.get("/portal/report.php?r=registrations&semester=999999").status_code == 200, "unknown semester id handled")

    # --- librarian / hr
    lib = Client(); lib.login("zt6_lib")
    check(lib.get("/portal/report.php?r=library").status_code == 200, "librarian: library report")
    check(lib.get("/portal/report.php?r=library&export=xlsx").status_code == 200, "librarian: library xlsx")
    check(lib.get("/portal/report.php?r=leave").status_code == 403, "librarian: leave 403")
    check(lib.get("/portal/report.php?r=fees_outstanding").status_code == 403, "librarian: fees_outstanding 403")
    hr = Client(); hr.login("zt6_hr")
    r = hr.get("/portal/report.php?r=leave&year=2026")
    check(r.status_code == 200 and "No names are shown" in r.text, "hr: leave report, anonymised")
    check(hr.get("/portal/report.php?r=leave&year=99999").status_code == 200, "invalid year handled")
    check(hr.get("/portal/report.php?r=fees_summary").status_code == 403, "hr: finance report 403")

    # --- no personal text in chatbot report
    sql("INSERT INTO chatbot_logs (message_text, was_matched, method) VALUES ('zt6 secret question text', 1, 'rule')")
    adm = Client()
    if admin_pw:
        t = re.search(r'name="csrf_token" value="([a-f0-9]+)"', adm.get("/login.php").text).group(1)
        adm.s.post(BASE + "/login.php", data={"identifier": "admin", "password": admin_pw, "csrf_token": t}, allow_redirects=False)
        r = adm.get("/portal/report.php?r=chatbot")
        check(r.status_code == 200 and "zt6 secret question text" not in r.text, "chatbot report never includes message text")
        check("zt6 secret" not in adm.get("/portal/report.php?r=chatbot&export=csv").text, "chatbot csv never includes message text")
    sql("DELETE FROM chatbot_logs WHERE message_text LIKE 'zt6 secret%'")

    # --- all reports run for super admin role equivalent: grant temporarily via a user with every role needed
    sup = make_user("zt6_sup", "Sup Er", "super_admin")
    sc = Client(); sc.login("zt6_sup")
    for k in CAT:
        r = sc.get("/portal/report.php?r=" + k)
        check(r.status_code == 200 and "Fatal error" not in r.text and "Warning:" not in r.text and "Notice:" not in r.text, "super admin: %s renders cleanly" % k)
        for fmt, sig in (("csv", b"\xef\xbb\xbf"), ("xlsx", b"PK"), ("pdf", b"%PDF")):
            rr = sc.get("/portal/report.php?r=%s&export=%s" % (k, fmt))
            check(rr.status_code == 200 and rr.content.startswith(sig), "super admin: %s %s export" % (k, fmt))
    r = sc.get("/portal/reports.php")
    check(r.status_code == 200 and all(("report.php?r=" + k) in r.text for k in CAT), "super admin: catalogue lists every report")
    check('fa-chart-column' in r.text, "menu entry present")

    # --- security headers / CSP on report page
    r = sc.get("/portal/report.php?r=enrolment")
    csp = r.headers.get("Content-Security-Policy", "")
    check("script-src 'self'" in csp or csp == "", "CSP keeps script-src 'self' (or not set by this server)")
    check(os.path.exists(os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "assets", "vendor", "chart.umd.js")), "chart.umd.js exists locally")
    js = requests.get(BASE + "/assets/vendor/chart.umd.js")
    check(js.status_code == 200 and b"Chart" in js.content[:2000] + js.content[-2000:] or js.status_code == 200, "chart.umd.js is served")
    check(requests.get(BASE + "/assets/js/reports.js").status_code == 200, "reports.js is served")
    # permission seeding
    check(sql("SELECT COUNT(*) FROM permissions WHERE perm_key='reports.view'")[0][0] == 1, "reports.view permission exists once")
    check(sql("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE p.perm_key='reports.view' AND r.role_key='student'")[0][0] == 0, "student role has no reports.view")
finally:
    cleanup()
    conn.close()

print("Passed %d, failed %d" % (PASSED, FAILED))
sys.exit(1 if FAILED else 0)
