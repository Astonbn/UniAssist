"""Phase 3 end-to-end tests: lecturer assignment, timetable clash checks, attendance, assessments, results workflow (lecturer -> HOD -> registrar), amendments, student views, transcript.

  php -S 127.0.0.1:8080 -t .      (MariaDB running, database uniassist_ums with migrations 020 and 030)
  python3 tests/ums_phase3_test.py            (UMS_BASE_URL=http://localhost/uniassist with XAMPP)
All test data uses the prefix zt3 / ZT3 and is removed afterwards; changed semester dates are restored.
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


ORIG = {}


def cleanup():
    uids = [r[0] for r in sql("SELECT id FROM users WHERE username LIKE 'zt3\\_%'")]
    sql("DELETE FROM course_offerings WHERE course_id IN (SELECT id FROM courses WHERE code LIKE 'ZT3%')")
    sql("DELETE FROM courses WHERE code LIKE 'ZT3%'")
    if uids:
        inl = ",".join(str(i) for i in uids)
        sql("DELETE FROM audit_logs WHERE user_id IN (%s)" % inl)
        sql("UPDATE departments SET head_user_id=NULL WHERE head_user_id IN (%s)" % inl)
        sql("DELETE FROM students WHERE user_id IN (%s)" % inl)
        sql("DELETE FROM users WHERE id IN (%s)" % inl)
    sql("DELETE FROM login_attempts WHERE identifier LIKE 'zt3%'")
    sql("DELETE FROM timetable_slots WHERE offering_id NOT IN (SELECT id FROM course_offerings)")
    sql("DELETE FROM grade_scale WHERE grade='ZZ'")


def restore():
    cleanup()
    if ORIG.get("sem"):
        sql("UPDATE semesters SET start_date=%s, end_date=%s WHERE id=%s", ORIG["sem"])


cleanup()
HASH = php_hash(PW)
today = datetime.date.today()
sem = sql("SELECT id, start_date, end_date FROM semesters WHERE is_current=1")[0]
ORIG["sem"] = (sem[1], sem[2], sem[0])


def make_user(name, *roles):
    sql("INSERT INTO users (username,email,password_hash,full_name,status,must_change_password) VALUES (%s,%s,%s,%s,'active',0)", (name, name + "@test.local", HASH, "Test " + name))
    uid = sql("SELECT id FROM users WHERE username=%s", (name,))[0][0]
    for r in roles:
        sql("INSERT INTO user_roles (user_id, role_id) SELECT %s, id FROM roles WHERE role_key=%s", (uid, r))
    return uid


try:
    sql("UPDATE semesters SET start_date=%s, end_date=%s WHERE id=%s", (today - datetime.timedelta(days=60), today + datetime.timedelta(days=60), sem[0]))
    cs = sql("SELECT id FROM programmes WHERE code='BSC-CS'")[0][0]
    csc = sql("SELECT id FROM departments WHERE code='CSC'")[0][0]
    mat = sql("SELECT id FROM departments WHERE code='MAT'")[0][0]
    u_reg = make_user("zt3_reg", "registrar")
    u_hod = make_user("zt3_hod", "hod")
    u_hod2 = make_user("zt3_hod2", "hod")
    u_hodlect = make_user("zt3_hodlect", "hod", "lecturer")
    u_l1 = make_user("zt3_lect1", "lecturer")
    u_l2 = make_user("zt3_lect2", "lecturer")
    sql("UPDATE departments SET head_user_id=%s WHERE id=%s", (u_hod, csc))
    sql("UPDATE departments SET head_user_id=%s WHERE id=%s", (u_hod2, mat))
    # courses of the CSC department
    for code, cr in (("ZT3101", 3), ("ZT3102", 3), ("ZT3103", 3)):
        sql("INSERT INTO courses (code, title, department_id, credits) VALUES (%s,%s,%s,%s)", (code, "ZT3 course " + code, csc, cr))
    cid = {c: sql("SELECT id FROM courses WHERE code=%s", (c,))[0][0] for c in ("ZT3101", "ZT3102", "ZT3103")}
    for code, core in (("ZT3101", 1), ("ZT3102", 1), ("ZT3103", 0)):
        sql("INSERT INTO programme_courses (programme_id, course_id, year_of_study, semester_no, is_core) VALUES (%s,%s,1,1,%s)", (cs, cid[code], core))
        sql("INSERT INTO course_offerings (course_id, semester_id, capacity, is_open) VALUES (%s,%s,0,1)", (cid[code], sem[0]))
    off = {c: sql("SELECT id FROM course_offerings WHERE course_id=%s AND semester_id=%s", (cid[c], sem[0]))[0][0] for c in cid}
    o1, o2, o3 = off["ZT3101"], off["ZT3102"], off["ZT3103"]
    stu = {}
    for i in (1, 2, 3, 4):
        uid = make_user("zt3_s%d" % i, "student")
        sql("INSERT INTO students (user_id, student_number, programme_id, enrolled_on) VALUES (%s,%s,%s,CURDATE())", (uid, "ZT3S%d" % i, cs))
        stu[i] = sql("SELECT id FROM students WHERE user_id=%s", (uid,))[0][0]
    reg_id = {}
    for i in (1, 2, 3):
        sql("INSERT INTO course_registrations (student_id, offering_id) VALUES (%s,%s)", (stu[i], o1))
        reg_id[i] = sql("SELECT id FROM course_registrations WHERE student_id=%s AND offering_id=%s", (stu[i], o1))[0][0]
    sql("INSERT INTO course_registrations (student_id, offering_id) VALUES (%s,%s)", (stu[1], o2))   # s4 is NOT registered anywhere

    reg = Client(); reg.login("zt3_reg")
    hod = Client(); hod.login("zt3_hod")
    hod2 = Client(); hod2.login("zt3_hod2")
    hodlect = Client(); hodlect.login("zt3_hodlect")
    l1 = Client(); l1.login("zt3_lect1")
    l2 = Client(); l2.login("zt3_lect2")
    s = {i: Client() for i in (1, 2, 3, 4)}
    for i in s:
        s[i].login("zt3_s%d" % i)

    # -------------------------------------------------------------- pages render, permissions
    for who, c, pages in (("registrar", reg, ["/portal/venues.php", "/portal/grade-scale.php", "/portal/course-lecturers.php", "/portal/timetable.php", "/portal/timetable-view.php", "/portal/results-queue.php", "/portal/index.php"]),
                          ("lecturer", l1, ["/portal/my-courses.php", "/portal/timetable-view.php", "/portal/index.php"]),
                          ("student", s[1], ["/portal/my-timetable.php", "/portal/my-attendance.php", "/portal/my-results.php", "/portal/transcript.php", "/portal/index.php"])):
        for p in pages:
            r = c.get(p)
            check(r.status_code == 200 and "Warning:" not in r.text and "Fatal error" not in r.text and "Notice:" not in r.text, "%s opens %s" % (who, p))
    for p in ("/portal/my-courses.php", "/portal/timetable.php?action=new", "/portal/venues.php?action=new", "/portal/results-queue.php", "/portal/transcript.php?student=%d" % stu[1], "/portal/grade-scale.php"):
        check(s[1].get(p).status_code == 403, "student denied %s" % p)
    for p in ("/portal/my-timetable.php", "/portal/my-results.php"):
        check(reg.get(p).status_code == 403, "registrar has no student/lecturer-only page %s" % p)
    check(l1.get("/portal/timetable.php?action=new").status_code == 403 and l1.get("/portal/venues.php?action=new").status_code == 403, "lecturer cannot manage timetable or venues")
    check(l1.get("/portal/grade-scale.php").status_code == 403 and hod.get("/portal/grade-scale.php").status_code == 403, "grading scale hidden from lecturers and department heads")
    for p in ("/portal/my-courses.php", "/portal/timetable-view.php", "/portal/results-queue.php"):
        check(Client().get(p).status_code == 302, "anonymous redirected from %s" % p)

    # -------------------------------------------------------------- assign lecturers
    def crud_post(c, path, data, new=True):
        d = {("f_" + k): v for k, v in data.items()}
        d["id"] = 0
        return c.post(path, d, token_from=path + "?action=new")
    r = crud_post(reg, "/portal/course-lecturers.php", {"offering_id": o1, "user_id": u_l1, "is_lead": 1})
    check(r.status_code == 302, "registrar assigns lecturer 1 to ZT3101")
    r = crud_post(reg, "/portal/course-lecturers.php", {"offering_id": o1, "user_id": u_l1, "is_lead": 1})
    check(r.status_code == 200, "duplicate assignment refused")
    r = crud_post(reg, "/portal/course-lecturers.php", {"offering_id": o1, "user_id": u_reg, "is_lead": 1})
    check(r.status_code == 200 and sql("SELECT COUNT(*) FROM course_lecturers WHERE user_id=%s", (u_reg,))[0][0] == 0, "a non-lecturer cannot be assigned")
    crud_post(reg, "/portal/course-lecturers.php", {"offering_id": o2, "user_id": u_l2, "is_lead": 1})
    crud_post(reg, "/portal/course-lecturers.php", {"offering_id": o3, "user_id": u_l1, "is_lead": 1})
    crud_post(reg, "/portal/course-lecturers.php", {"offering_id": o2, "user_id": u_hodlect, "is_lead": 0})
    check(sql("SELECT COUNT(*) FROM course_lecturers WHERE offering_id IN (%s,%s,%s)", (o1, o2, o3))[0][0] == 4, "assignments stored")
    check("ZT3101" in l1.get("/portal/my-courses.php").text and "ZT3102" not in l1.get("/portal/my-courses.php").text, "lecturer sees only own courses")

    # -------------------------------------------------------------- timetable
    lt1 = sql("SELECT id FROM venues WHERE code='LT1'")[0][0]
    lab1 = sql("SELECT id FROM venues WHERE code='LAB1'")[0][0]

    def slot(off_id, venue, lect, day, st, et, sid=0, typ="lecture"):
        d = {"offering_id": off_id, "venue_id": venue, "lecturer_user_id": lect or "", "day_of_week": day, "start_time": st, "end_time": et, "slot_type": typ}
        d = {("f_" + k): v for k, v in d.items()}
        d["id"] = sid
        return reg.post("/portal/timetable.php", d, token_from="/portal/timetable.php?action=new")
    r = slot(o1, lt1, u_l1, 1, "08:00", "10:00")
    check(r.status_code == 302, "slot A created (Mon 08-10 LT1, lecturer 1)")
    a_id = sql("SELECT id FROM timetable_slots WHERE offering_id=%s", (o1,))[0][0]
    r = slot(o3, lt1, None, 1, "09:00", "11:00")
    check(r.status_code == 200 and "already used by ZT3101" in r.text, "venue clash refused")
    r = slot(o2, lab1, None, 1, "09:00", "11:00")
    check(r.status_code == 200 and "Clash for students" in r.text, "clash between two core courses of the same programme and year refused")
    r = slot(o3, lab1, u_l1, 1, "09:00", "11:00")
    check(r.status_code == 200 and "already teaches ZT3101" in r.text, "lecturer clash refused")
    r = slot(o3, lab1, u_l1, 1, "10:00", "12:00")
    check(r.status_code == 302, "back-to-back slot (10:00 right after 10:00) is allowed")
    r = slot(o3, lab1, None, 1, "10:00", "09:00")
    check(r.status_code == 200 and "after the start" in r.text, "end before start refused")
    r = slot(o3, lab1, None, 2, "8am", "9am")
    check(r.status_code == 200, "bad time format refused")
    r = slot(o3, lab1, None, 2, "05:00", "07:00")
    check(r.status_code == 200 and "between 06:00 and 22:00" in r.text, "times outside 06:00-22:00 refused")
    r = slot(o2, lt1, u_l1, 2, "08:00", "10:00")
    check(r.status_code == 200 and "not assigned to the offering" in r.text, "lecturer must be assigned to the offering")
    r = slot(o2, lt1, None, 2, "08:00", "10:00")
    check(r.status_code == 302, "slot on another day created")
    r = slot(o1, lt1, u_l1, 1, "08:00", "09:30", sid=a_id)
    check(r.status_code == 302 and sql("SELECT TIME_FORMAT(end_time,'%%H:%%i') FROM timetable_slots WHERE id=%s", (a_id,))[0][0] == "09:30", "editing a slot does not clash with itself")
    r = l1.s.post(BASE + "/portal/timetable.php", data={"f_offering_id": o1, "csrf_token": l1.token("/portal/timetable-view.php")}, allow_redirects=False)
    check(r.status_code == 403, "lecturer cannot POST timetable slots")
    t1 = s[1].get("/portal/my-timetable.php").text
    check("ZT3101" in t1 and "Monday" in t1 and "08:00 - 09:30" in t1 and "ZT3102" in t1, "student timetable shows registered courses")
    t2 = s[2].get("/portal/my-timetable.php").text
    check("ZT3101" in t2 and "ZT3102" not in t2, "student timetable shows only own courses")
    check("ZT3101" in reg.get("/portal/timetable-view.php?venue=%d" % lt1).text, "staff timetable view filters by venue")

    # -------------------------------------------------------------- attendance
    att = "/portal/attendance.php?offering=%d" % o1
    check(l2.get(att).status_code == 403 and s[1].get(att).status_code == 403 and hod2.get(att).status_code == 200, "attendance: unassigned lecturer and student denied, HOD may view")
    check(reg.get(att).status_code == 200, "registrar views attendance read-only")
    future = (today + datetime.timedelta(days=2)).isoformat()
    r = l1.post(att, {"session_date": future, "topic": "x"}, token_from=att)
    check(sql("SELECT COUNT(*) FROM class_sessions WHERE offering_id=%s", (o1,))[0][0] == 0, "future session refused")
    r = l1.post(att, {"session_date": (today - datetime.timedelta(days=200)).isoformat(), "topic": "x"}, token_from=att)
    check(sql("SELECT COUNT(*) FROM class_sessions WHERE offering_id=%s", (o1,))[0][0] == 0, "session outside the semester refused")
    r = reg.s.post(BASE + att, data={"csrf_token": reg.token(att), "session_date": today.isoformat()}, allow_redirects=False)
    check(r.status_code == 403 and sql("SELECT COUNT(*) FROM class_sessions WHERE offering_id=%s", (o1,))[0][0] == 0, "registrar cannot create sessions")
    r = l1.post(att, {"session_date": today.isoformat(), "topic": "Intro <b>x</b>"}, token_from=att)
    m = re.search(r"session=(\d+)", r.headers.get("Location", ""))
    check(r.status_code == 302 and bool(m), "assigned lecturer creates a session")
    sess = int(m.group(1))
    mk = "/portal/attendance-mark.php?session=%d" % sess
    check(l2.get(mk).status_code == 403, "other lecturer cannot open the session")
    l1.post(mk, {"att[%d]" % stu[1]: "present", "att[%d]" % stu[2]: "absent", "att[%d]" % stu[3]: "late", "att[%d]" % stu[4]: "present"}, token_from=mk)
    rows = dict(sql("SELECT student_id, status FROM attendance_records WHERE session_id=%s", (sess,)))
    check(rows == {stu[1]: "present", stu[2]: "absent", stu[3]: "late"}, "attendance saved only for registered students (%s)" % rows)
    l1.post(mk, {"att[%d]" % stu[1]: "hacked"}, token_from=mk)
    check(dict(sql("SELECT student_id, status FROM attendance_records WHERE session_id=%s", (sess,)))[stu[1]] == "present", "invalid status ignored")
    r = reg.s.post(BASE + mk, data={"csrf_token": reg.token(mk), "att[%d]" % stu[2]: "present"}, allow_redirects=False)
    check(r.status_code == 403 and dict(sql("SELECT student_id, status FROM attendance_records WHERE session_id=%s", (sess,)))[stu[2]] == "absent", "read-only staff cannot change attendance")
    r = l1.s.post(BASE + mk, data={"att[%d]" % stu[2]: "present"}, allow_redirects=False)
    check(r.status_code in (400, 403) and dict(sql("SELECT student_id, status FROM attendance_records WHERE session_id=%s", (sess,)))[stu[2]] == "absent", "attendance POST without CSRF token refused")
    check("&lt;b&gt;x&lt;/b&gt;" in l1.get(att).text, "session topic is escaped")
    check(">100%<" in s[1].get("/portal/my-attendance.php").text and re.search(r'badge-warn">0%<', s[2].get("/portal/my-attendance.php").text) is not None, "students see their own attendance rate")
    check("below 75%" in s[2].get("/portal/my-attendance.php").text, "low attendance is flagged")
    l1.post(mk, {"att[%d]" % stu[3]: "excused"}, token_from=mk)
    check(sql("SELECT status FROM attendance_records WHERE session_id=%s AND student_id=%s", (sess, stu[3]))[0][0] == "excused", "excused status saved")
    check("no sessions yet" in s[3].get("/portal/my-attendance.php").text or "0 of 0" in s[3].get("/portal/my-attendance.php").text, "excused sessions are not counted")

    # -------------------------------------------------------------- assessments and marks
    mp = "/portal/marks.php?offering=%d" % o1

    def comp(c, name, w, mx):
        return c.post(mp, {"action": "add_component", "name": name, "weight": w, "max_mark": mx}, token_from=mp)
    check(l2.get(mp).status_code == 403 and s[1].get(mp).status_code == 403 and hod.get(mp).status_code == 403, "marks page denied to unassigned lecturer, student and HOD")
    check(reg.get(mp).status_code == 200, "registrar can view marks")
    r = reg.s.post(BASE + mp, data={"csrf_token": reg.token(mp), "action": "add_component", "name": "Hack", "weight": 10, "max_mark": 100}, allow_redirects=False)
    check(r.status_code == 403 and sql("SELECT COUNT(*) FROM assessment_components WHERE offering_id=%s", (o1,))[0][0] == 0, "registrar cannot create assessments")
    comp(l1, "Test", 40, 50)
    comp(l1, "Exam", 70, 100)
    check(sql("SELECT COUNT(*) FROM assessment_components WHERE offering_id=%s", (o1,))[0][0] == 1, "weights over 100% refused")
    comp(l1, "Test", 10, 100)
    check(sql("SELECT COUNT(*) FROM assessment_components WHERE offering_id=%s", (o1,))[0][0] == 1, "duplicate assessment name refused")
    comp(l1, "Bad", -5, 100)
    comp(l1, "Bad", 5, 0)
    comp(l1, "", 5, 100)
    check(sql("SELECT COUNT(*) FROM assessment_components WHERE offering_id=%s", (o1,))[0][0] == 1, "invalid assessments refused")
    comp(l1, "Exam", 60, 100)
    cT, cE = [r[0] for r in sql("SELECT id FROM assessment_components WHERE offering_id=%s ORDER BY id", (o1,))]
    check(sql("SELECT SUM(weight) FROM assessment_components WHERE offering_id=%s", (o1,))[0][0] == 100, "weights add up to 100")

    def marks(c, d):
        data = {"action": "save_marks"}
        for (comp_id, sid), v in d.items():
            data["mark[%d][%d]" % (comp_id, sid)] = v
        return c.post(mp, data, token_from=mp)
    marks(l1, {(cT, stu[1]): "60", (cE, stu[1]): "70"})
    check(sql("SELECT COUNT(*) FROM assessment_marks WHERE component_id IN (%s,%s)", (cT, cE))[0][0] == 0, "a mark above the maximum is refused and nothing is saved")
    marks(l1, {(cT, stu[1]): "40", (cE, stu[1]): "70", (cT, stu[2]): "50", (cE, stu[2]): "90", (cT, stu[3]): "10", (cT, stu[4]): "10"})
    check(sql("SELECT COUNT(*) FROM assessment_marks WHERE component_id IN (%s,%s)", (cT, cE))[0][0] == 5, "marks saved for registered students only (not for the unregistered one)")
    marks(l1, {(cT, stu[1]): "-3"})
    check(float(sql("SELECT mark FROM assessment_marks WHERE component_id=%s AND student_id=%s", (cT, stu[1]))[0][0]) == 40.0, "negative mark refused")
    marks(l1, {(cT, stu[1]): "abc"})
    check(float(sql("SELECT mark FROM assessment_marks WHERE component_id=%s AND student_id=%s", (cT, stu[1]))[0][0]) == 40.0, "non-numeric mark refused")
    page = l1.get(mp).text
    check("74" in page and "incomplete" in page, "totals computed (s1 = 74.0) and incomplete rows flagged")

    # -------------------------------------------------------------- results workflow
    rp = "/portal/results.php?offering=%d" % o1

    def act(c, action, note="", path=rp, extra=None):
        d = {"action": action, "note": note}
        d.update(extra or {})
        return c.post(path, d, token_from=path)

    def statuses(off_id=o1):
        return sorted(r[0] for r in sql("SELECT cr.status FROM course_results cr JOIN course_registrations g ON g.id=cr.registration_id WHERE g.offering_id=%s", (off_id,)))
    check(l2.get(rp).status_code == 403 and s[1].get(rp).status_code == 403 and hod2.get(rp).status_code == 403, "results page denied to unassigned lecturer, student, other department's HOD")
    check(hod.get(rp).status_code == 200 and reg.get(rp).status_code == 200, "HOD of the department and registrar can open the results page")
    act(l1, "submit")
    check(statuses() == [] and "Marks are missing" in l1.get(rp).text, "cannot submit while a student's mark is missing")
    marks(l1, {(cE, stu[3]): "20"})
    r = act(l1, "submit")
    check(statuses() == ["submitted"] * 3, "lecturer submits results for 3 students")
    fm = {r[0]: (float(r[1]), r[2]) for r in sql("SELECT g.student_id, cr.final_mark, cr.grade FROM course_results cr JOIN course_registrations g ON g.id=cr.registration_id WHERE g.offering_id=%s", (o1,))}
    check(fm[stu[1]] == (74.0, "B") and fm[stu[2]] == (94.0, "A") and fm[stu[3]] == (20.0, "F"), "final marks and grades computed from weights (%s)" % fm)
    marks(l1, {(cE, stu[3]): "99"})
    check(float(sql("SELECT mark FROM assessment_marks WHERE component_id=%s AND student_id=%s", (cE, stu[3]))[0][0]) == 20.0, "marks are locked after submission")
    comp(l1, "Late", 1, 10)
    check(sql("SELECT COUNT(*) FROM assessment_components WHERE offering_id=%s", (o1,))[0][0] == 2, "assessments are locked after submission")
    act(l1, "approve")
    check(statuses() == ["submitted"] * 3, "lecturer cannot approve own results")
    act(hod2, "approve")
    check(statuses() == ["submitted"] * 3, "HOD of another department cannot approve")
    act(reg, "publish")
    check(statuses() == ["submitted"] * 3, "registrar cannot publish before approval")
    check("ZT3101" not in s[1].get("/portal/my-results.php").text, "student sees no result before publication")
    act(hod, "return", "")
    check(statuses() == ["submitted"] * 3, "returning needs a reason")
    act(hod, "return", "Please recheck the exam mark of ZT3S3.")
    check(statuses() == [] and sql("SELECT COUNT(*) FROM result_history WHERE offering_id=%s AND action='returned'", (o1,))[0][0] == 1, "HOD returns results with a reason; history kept")
    marks(l1, {(cE, stu[3]): "25"})
    check(float(sql("SELECT mark FROM assessment_marks WHERE component_id=%s AND student_id=%s", (cE, stu[3]))[0][0]) == 25.0, "marks editable again after return")
    act(l1, "submit")
    act(hod, "approve")
    check(statuses() == ["approved"] * 3, "HOD approves")
    act(hod, "approve")
    act(l1, "publish")
    check(statuses() == ["approved"] * 3, "lecturer cannot publish")
    act(hod, "publish")
    check(statuses() == ["approved"] * 3, "HOD cannot publish")
    tok = reg.token(rp)
    def pub(_):
        return reg.s.post(BASE + rp, data={"csrf_token": tok, "action": "publish"}, allow_redirects=False).status_code
    with concurrent.futures.ThreadPoolExecutor(4) as ex:
        list(ex.map(pub, range(4)))
    check(statuses() == ["published"] * 3, "registrar publishes")
    check(sql("SELECT COUNT(*) FROM result_history WHERE offering_id=%s AND action='published'", (o1,))[0][0] == 1, "4 simultaneous publish requests publish exactly once")
    oc = dict(sql("SELECT student_id, outcome FROM course_registrations WHERE offering_id=%s", (o1,)))
    check(oc == {stu[1]: "passed", stu[2]: "passed", stu[3]: "failed"}, "publication sets pass/fail outcomes (prerequisites use them): %s" % oc)
    act(hod, "return", "too late")
    check(statuses() == ["published"] * 3, "published results cannot be returned")
    marks(l1, {(cE, stu[3]): "99"})
    check(float(sql("SELECT mark FROM assessment_marks WHERE component_id=%s AND student_id=%s", (cE, stu[3]))[0][0]) == 25.0, "marks stay locked after publication")

    # student views
    r1 = s[1].get("/portal/my-results.php").text
    check("ZT3101" in r1 and ">74" in r1.replace(" ", "") or "74.0" in r1, "student sees own published result")
    check("GPA 3" in r1 and "<strong>B</strong>" in r1, "grade and GPA shown")
    check("ZT3101" in s[2].get("/portal/my-results.php").text and "<strong>A</strong>" in s[2].get("/portal/my-results.php").text and "<strong>B</strong>" not in s[2].get("/portal/my-results.php").text, "students only see their own results")
    check("ZT3S1" in s[1].get("/portal/transcript.php").text and "Cumulative GPA" in s[1].get("/portal/transcript.php").text, "student opens own transcript")
    check("ZT3S2" not in s[1].get("/portal/transcript.php").text, "transcript shows only the student's own data")
    check(s[1].get("/portal/transcript.php?student=%d" % stu[2]).status_code == 403, "student cannot open someone else's transcript by id")
    check(hod.get("/portal/transcript.php?student=%d" % stu[1]).status_code == 403 and l1.get("/portal/transcript.php?student=%d" % stu[1]).status_code == 403, "HOD and lecturer cannot open transcripts")
    tr = reg.get("/portal/transcript.php?student=%d" % stu[1])
    check(tr.status_code == 200 and "ZT3S1" in tr.text and "Cumulative GPA: 3" in tr.text and sql("SELECT COUNT(*) FROM audit_logs WHERE action='transcript.viewed' AND entity_id=%s", (str(stu[1]),))[0][0] == 1, "registrar opens a transcript (audited)")
    check(reg.get("/portal/transcript.php?student=999999").status_code == 404, "unknown student -> 404")
    gp = sql("SELECT grade_points FROM course_results cr JOIN course_registrations g ON g.id=cr.registration_id WHERE g.student_id=%s AND g.offering_id=%s", (stu[1], o1))[0][0]
    check(float(gp) == 3.0, "grade points of a B are 3.0")

    # amendments
    before = float(sql("SELECT final_mark FROM course_results WHERE registration_id=%s", (reg_id[3],))[0][0])
    check(before == 23.0, "s3 final mark is 23.0 (10/50*40 + 25*0.6)")
    act(reg, "amend", "", extra={"registration_id": reg_id[3], "new_mark": "55"})
    check(float(sql("SELECT final_mark FROM course_results WHERE registration_id=%s", (reg_id[3],))[0][0]) == before, "amend without a reason refused")
    act(reg, "amend", "Remark of the exam script confirmed.", extra={"registration_id": reg_id[3], "new_mark": "150"})
    check(float(sql("SELECT final_mark FROM course_results WHERE registration_id=%s", (reg_id[3],))[0][0]) == before, "amend to an impossible mark refused")
    act(l1, "amend", "I want to change it", extra={"registration_id": reg_id[3], "new_mark": "55"})
    check(float(sql("SELECT final_mark FROM course_results WHERE registration_id=%s", (reg_id[3],))[0][0]) == before, "lecturer cannot amend")
    act(reg, "amend", "Remark of the exam script confirmed.", extra={"registration_id": reg_id[3], "new_mark": "55"})
    row = sql("SELECT final_mark, grade, is_pass FROM course_results WHERE registration_id=%s", (reg_id[3],))[0]
    check(float(row[0]) == 55.0 and row[1] == "D" and row[2] == 1, "registrar amends a published result (new grade D)")
    check(sql("SELECT outcome FROM course_registrations WHERE id=%s", (reg_id[3],))[0][0] == "passed", "outcome follows the amendment")
    h = sql("SELECT old_mark, new_mark, old_grade, new_grade, note FROM result_history WHERE registration_id=%s AND action='amended'", (reg_id[3],))
    check(len(h) == 1 and float(h[0][1]) == 55.0 and h[0][3] == "D" and "Remark" in h[0][4], "amendment recorded with old and new values and the reason")
    other = "/portal/results.php?offering=%d" % o2
    r = act(reg, "amend", "wrong course id", path=other, extra={"registration_id": reg_id[2], "new_mark": "10"})
    check(float(sql("SELECT final_mark FROM course_results WHERE registration_id=%s", (reg_id[2],))[0][0]) == 94.0, "a registration of another course cannot be amended through this page")
    check("Remark of the exam" in reg.get(rp).text, "history is visible on the results page")

    # separation of duties: a department head who submitted results cannot approve them
    cF = None
    mp2 = "/portal/marks.php?offering=%d" % o2
    hodlect.post(mp2, {"action": "add_component", "name": "Final", "weight": 100, "max_mark": 100}, token_from=mp2)
    cF = sql("SELECT id FROM assessment_components WHERE offering_id=%s", (o2,))[0][0]
    hodlect.post(mp2, {"action": "save_marks", "mark[%d][%d]" % (cF, stu[1]): "60"}, token_from=mp2)
    rp2 = "/portal/results.php?offering=%d" % o2
    act(hodlect, "submit", path=rp2)
    check(statuses(o2) == ["submitted"], "department head who also lectures submits results")
    act(hodlect, "approve", path=rp2)
    check(statuses(o2) == ["submitted"], "separation of duties: cannot approve own submission")
    act(hod, "approve", path=rp2)
    check(statuses(o2) == ["approved"], "a different department head approves")
    q = hod2.get("/portal/results-queue.php").text
    check("ZT3102" not in q, "queue of another department's head does not list the course")
    q = reg.get("/portal/results-queue.php").text
    check("ZT3102" in q and "Publish" in q, "registrar queue lists approved results")

    # grading scale
    r = reg.post("/portal/grade-scale.php", {"f_min_mark": "95", "f_grade": "zz", "f_points": "4.5", "f_is_pass": 1, "id": 0}, token_from="/portal/grade-scale.php?action=new")
    check(r.status_code == 302 and sql("SELECT grade FROM grade_scale WHERE grade='ZZ'") != (), "registrar adds a grade")
    sql("DELETE FROM grade_scale WHERE grade='ZZ'")

    # -------------------------------------------------------------- XSS and injection
    check("<script>" not in reg.get("/portal/results.php?offering=%d" % o1).text, "no raw script tags on the results page")
    check(reg.get("/portal/timetable-view.php?semester=abc&venue=-1").status_code == 200, "garbage filters tolerated on the timetable")
    check(l1.get("/portal/attendance.php?offering=abc").status_code == 404 and l1.get("/portal/marks.php?offering=999999").status_code == 404, "unknown offering -> 404")
    check(l1.get("/portal/attendance-mark.php?session=999999").status_code == 404, "unknown session -> 404")
finally:
    restore()

print("\nPhase 3 tests: %d passed, %d failed" % (PASSED, FAILED))
sys.exit(1 if FAILED else 0)
