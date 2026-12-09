
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS uniassist CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE uniassist;

DROP TABLE IF EXISTS chatbot_logs;
DROP TABLE IF EXISTS chatbot_options;
DROP TABLE IF EXISTS chatbot_rules;
DROP TABLE IF EXISTS chatbot_categories;
DROP TABLE IF EXISTS university_information;
DROP TABLE IF EXISTS department_contacts;
DROP TABLE IF EXISTS academic_calendar;
DROP TABLE IF EXISTS admin_users;

-- ---------------------------------------------------------------
-- Categories (service areas shown as cards and used to group rules)
-- ---------------------------------------------------------------
CREATE TABLE chatbot_categories (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_name VARCHAR(100) NOT NULL,
  description   VARCHAR(255) NOT NULL DEFAULT '',
  icon          VARCHAR(60)  NOT NULL DEFAULT 'fa-solid fa-circle-question',
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_category_name (category_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Rules: "keyword" holds comma-separated keywords / phrases
-- ---------------------------------------------------------------
CREATE TABLE chatbot_rules (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_id INT UNSIGNED NOT NULL,
  keyword     TEXT         NOT NULL,
  response    TEXT         NOT NULL,
  priority    INT          NOT NULL DEFAULT 0,
  is_active   TINYINT(1)   NOT NULL DEFAULT 1,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_rules_category (category_id),
  KEY idx_rules_active (is_active),
  CONSTRAINT fk_rules_category FOREIGN KEY (category_id)
    REFERENCES chatbot_categories (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Options: clickable follow-up buttons shown after a category answer
-- option_value is the message sent to the chatbot when clicked
-- ---------------------------------------------------------------
CREATE TABLE chatbot_options (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_id  INT UNSIGNED NOT NULL,
  option_title VARCHAR(100) NOT NULL,
  option_value VARCHAR(255) NOT NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_options_category (category_id),
  CONSTRAINT fk_options_category FOREIGN KEY (category_id)
    REFERENCES chatbot_categories (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE university_information (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  information_category VARCHAR(100) NOT NULL,
  title                VARCHAR(150) NOT NULL,
  content              TEXT         NOT NULL,
  last_updated         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_info_category_title (information_category, title)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE department_contacts (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  department_name VARCHAR(100) NOT NULL,
  email           VARCHAR(150) NOT NULL DEFAULT '',
  phone           VARCHAR(40)  NOT NULL DEFAULT '',
  office_location VARCHAR(150) NOT NULL DEFAULT '',
  description     VARCHAR(500) NOT NULL DEFAULT '',
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE academic_calendar (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_name        VARCHAR(150) NOT NULL,
  event_description VARCHAR(500) NOT NULL DEFAULT '',
  event_date        DATE         NOT NULL,
  academic_year     VARCHAR(20)  NOT NULL,
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_calendar_date (event_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Anonymised interaction log (no IP address, no session id, no name)
-- ---------------------------------------------------------------
CREATE TABLE chatbot_logs (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  message_text VARCHAR(255) NOT NULL,
  rule_id      INT UNSIGNED NULL DEFAULT NULL,
  category_id  INT UNSIGNED NULL DEFAULT NULL,
  was_matched  TINYINT(1)   NOT NULL DEFAULT 0,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_logs_created (created_at),
  KEY idx_logs_matched (was_matched),
  KEY idx_logs_category (category_id),
  CONSTRAINT fk_logs_category FOREIGN KEY (category_id)
    REFERENCES chatbot_categories (id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_logs_rule FOREIGN KEY (rule_id)
    REFERENCES chatbot_rules (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username      VARCHAR(50)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login    DATETIME     NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admin_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- SEED DATA (sample information - edit it in the admin dashboard)
-- ---------------------------------------------------------------
INSERT INTO chatbot_categories (id, category_name, description, icon) VALUES
  (1, 'Registration', 'Registration procedures, requirements, documents and deadlines', 'fa-solid fa-id-card'),
  (2, 'Tuition Fees', 'Fee payment, fee structure, clearance and financial assistance', 'fa-solid fa-money-bill-wave'),
  (3, 'Admission Requirements', 'Undergraduate and postgraduate admission and applications', 'fa-solid fa-graduation-cap'),
  (4, 'Academic Calendar', 'Semester dates, exam periods, holidays and deadlines', 'fa-solid fa-calendar-days'),
  (5, 'Accommodation', 'On-campus and off-campus housing, applications and rules', 'fa-solid fa-building-user'),
  (6, 'Examination Information', 'Exam registration, timetables, rules, results and supplementaries', 'fa-solid fa-file-pen'),
  (7, 'Library Services', 'Opening hours, borrowing, online resources and fines', 'fa-solid fa-book-open'),
  (8, 'Student Support', 'Academic, IT, counselling, welfare and disability support', 'fa-solid fa-hand-holding-heart'),
  (9, 'Contact University Departments', 'Phone numbers, emails and office locations', 'fa-solid fa-address-book'),
  (10, 'General', 'Greetings, menus and general conversation (hidden from service cards)', 'fa-solid fa-comments');

INSERT INTO chatbot_rules (category_id, keyword, response, priority, is_active) VALUES
  (10, 'hello, hi, hey, good morning, good afternoon, good evening, greetings, hello there, hi there, hey there', 'Hello! I''m UniAssist, the university information assistant. I can help with registration, tuition fees, admissions, the academic calendar, accommodation, examinations, library services, student support and department contacts. What would you like to know?', 0, 1),
  (10, 'thank you, thanks, thank you very much, thanks a lot, cheers, much appreciated, appreciate it, thanks for your help', 'You''re welcome! If you have any other questions about university services, just ask.', 0, 1),
  (10, 'bye, goodbye, see you, see you later, that is all, that''s all, i am done, talk later', 'Goodbye! Come back any time you need information about university services.', 0, 1),
  (10, 'yes, yeah, yep, sure, ok, okay, yes please, please do', 'Great! Please choose a service below or type your question.', 0, 1),
  (10, 'no, nope, no thanks, not now, no thank you', 'No problem. If you need anything else, just type your question or pick a service from the menu.', 0, 1),
  (10, 'main menu, menu, view main menu, back to main menu, home, show menu, show me the menu, show options, start over, what can you do, what can you help with, help, i need help', 'Here is the main menu. Select a service below or type your question in your own words, for example "How do I register?" or "When do examinations begin?"', 0, 1),
  (10, 'browse student services, student services, services, all services, list services, what services do you offer, what services are available, available services', 'UniAssist can help with these student services. Select one to get started:
- **Registration** - procedures, requirements and deadlines
- **Tuition Fees** - how to pay, fee structure and clearance
- **Admission Requirements** - applying and entry requirements
- **Academic Calendar** - semester, exam and holiday dates
- **Accommodation** - housing, applications and rules
- **Examination Information** - timetables, rules and results
- **Library Services** - hours, borrowing and online resources
- **Student Support** - academic, IT, counselling and welfare
- **Contact University Departments** - phone numbers and emails', 0, 1),
  (10, 'contact university support, university support, contact support, contact the university, contact university, general enquiries, general inquiries, speak to someone, talk to someone, talk to a human, speak to a person, customer support, enquiries, inquiries', 'For general enquiries you can reach Student Affairs, who will direct you to the right office:
{{contact:Student Affairs}}
For other offices, ask me for the department contacts.', 1, 1),
  (10, 'who are you, what is uniassist, what are you, are you a robot, are you ai, are you human, about uniassist, are you a bot, what is your name, your name', 'I''m UniAssist, a university information assistant. I combine keyword rules with a small machine-learning model that recognises the topic of your question, but I do not write answers myself: every answer comes from information entered by the university administrators. Some details may be sample information until the university adds its official details. If I can''t find an answer, I will point you to the right office.', 0, 1),
  (1, 'registration, student registration, register, how do i register, how can i register, how to register, registration process, registration procedure, registration procedures, help me register, i want to register, register for classes, register for courses, course registration, semester registration, enrol, enroll, enrolment, enrollment, how do i enrol, how do i enroll, need to register, registering', 'Student registration generally involves completing the registration form, paying the required fees, submitting the necessary documents and confirming your registration through the university''s registration system. Specific requirements and deadlines may vary.

What would you like to know more about?', 2, 1),
  (1, 'registration steps, steps to register, step by step registration, registration step by step, steps for registration, how to complete registration, stages of registration', 'Here are the general registration steps:
{{info:Registration Steps}}
Specific steps may vary by programme. If you are unsure, confirm with the Registrar''s Office.', 2, 1),
  (1, 'registration requirements, requirements for registration, what do i need to register, what is required to register, registration criteria, requirements to register, what are the registration requirements, who can register', 'To register you will generally need:
- Evidence of admission or continuing-student status
- Fees paid in full or an approved payment arrangement
- A completed registration form
- Your student ID or national ID
- Course selections approved by your department (where applicable)

Ask me about registration documents for the full document list.', 2, 1),
  (1, 'registration documents, documents for registration, documents needed to register, what documents do i need to register, required documents for registration, documents required for registration, registration papers, documents to register, what documents are needed for registration', 'These are the documents usually required for registration:
{{info:Registration Documents}}
If a document is missing, contact the Registrar''s Office before the deadline.', 2, 1),
  (1, 'registration deadlines, registration deadline, registration dates, when does registration open, when does registration close, last day to register, registration closing date, when is registration, when can i register, deadline for registration, when is the registration deadline', 'Registration deadlines are set each semester. Dates currently on the academic calendar:
{{calendar:registration}}
Always confirm the dates with the official academic calendar or the Registrar''s Office.', 2, 1),
  (1, 'registration fees, registration fee, how much is registration, cost of registration, pay to register, registration payment, registration cost, fees for registration', 'Some universities charge a registration fee in addition to tuition. The amount depends on your programme and level of study, so check the official fee schedule or ask the Finance Department. Registration is usually completed only after the required fees are paid or an approved payment arrangement is in place.', 2, 1),
  (1, 'confirm my registration, confirmation, registration confirmation, confirm registration, am i registered, check registration status, registration status, verify registration, proof of registration, how do i know i am registered, check my registration, how can i confirm my registration', 'You can confirm your registration by:
- Logging in to the student portal and checking your registration status
- Printing your registration or course confirmation slip
- Asking the Registrar''s Office to verify it

If you cannot see your registration:
{{contact:Registrar}}', 2, 1),
  (1, 'missed registration deadline, missed the registration deadline, late registration, register late, after the deadline, i missed registration, registration closed, deadline passed, what if i miss the deadline, what happens if i miss registration, missed deadline, registration has closed, past the registration deadline', 'If you miss the registration deadline:
- Contact the Registrar''s Office as soon as possible
- Ask whether late registration is allowed and whether a late fee applies
- Explain your reason in writing and attach supporting documents if you have a valid reason

Late registration is not always possible, so act quickly.
{{contact:Registrar}}', 2, 1),
  (2, 'tuition fees, tuition, fees, fee, school fees, university fees, how much are tuition fees, how much is tuition, how much are fees, cost of tuition, tuition cost, tuition fee, how much are the fees, how much do i pay', 'Tuition fees vary depending on the programme, academic level and mode of study. Students should consult the official university fee schedule or finance department for the applicable fees.

What would you like to know?', 2, 1),
  (2, 'how do i pay my fees, how do i pay fees, how can i pay my fees, how can i pay fees, pay my fees, pay fees, pay tuition, pay my tuition, how to pay fees, how to pay tuition, i want to pay my fees, paying fees', 'Tuition fees can be paid through the university''s approved payment methods. Would you like to know the payment procedure or where to obtain the fee structure?', 3, 1),
  (2, 'how to pay, the procedure, payment procedure, procedure for paying, payment process, payment steps, payment instructions, steps to pay, pay procedure, payment procedures', 'Follow these steps to pay your tuition fees:
{{info:Tuition Payment Procedure}}', 2, 1),
  (2, 'fee structure, fee schedule, fees schedule, get fee structure, obtain fee structure, fee statement, fee breakdown, tuition schedule, where can i find fees, where do i get the fee structure, tuition fee structure, fees structure', 'The fee structure lists tuition and other charges for each programme and level of study. You can obtain it from:
- The Finance Department
- The university website (fees section)
- Your faculty or department office

{{contact:Finance}}', 2, 1),
  (2, 'payment methods, methods of payment, how can i pay, ways to pay, bank deposit, mobile money, pay online, pay at the bank, payment options, accepted payment, payment method, pay by mobile money', 'Common payment methods include bank deposit or transfer, mobile money, online payment through the student portal and payment at the university cashier. Available methods vary, so confirm the approved methods with the Finance Department.', 2, 1),
  (2, 'payment confirmation, confirmation, confirm payment, proof of payment, receipt, payment receipt, how do i confirm my payment, has my payment been received, payment not showing, payment not reflecting', 'Payment confirmation can normally be obtained through the university''s finance office or student portal. Keep your receipt or proof of payment, and allow some time for the payment to be posted to your account.', 2, 1),
  (2, 'fee clearance, fees clearance, clearance, fee clearance certificate, clear my fees, cleared fees, financial clearance, outstanding fees, fee balance, check my fee balance, how much do i owe, outstanding balance, get cleared', 'Fee clearance means your account has no outstanding balance, or you have an approved payment arrangement. You may need clearance to register, sit examinations or collect results. To get cleared:
- Check your balance with the Finance Department
- Pay any outstanding amount
- Request a clearance confirmation once the payment is posted', 2, 1),
  (8, 'financial assistance, financial aid, scholarship, scholarships, bursary, bursaries, student loan, student loans, funding, sponsorship, fee waiver, payment plan, pay in instalments, instalments, installments, can''t afford, cannot afford fees, help paying fees', 'Financial assistance may be available, such as scholarships, bursaries, sponsorships, student loans or payment plans. Ask the Finance Department or Student Affairs about eligibility, application deadlines and required documents. Availability depends on the university.', 2, 1),
  (2, 'refund, fee refund, refunds, refund of fees, money back, overpaid, paid twice', 'Refund rules depend on the university''s fee policy. Contact the Finance Department with your payment receipt and the reason for your request.
{{contact:Finance}}', 2, 1),
  (2, 'contact finance department, finance department, finance office, bursar, cashier, accounts office, finance contact', 'You can contact the Finance Department here:
{{contact:Finance}}', 2, 1),
  (3, 'admission requirements, admissions, admission, entry requirements, what are the admission requirements, how to get admitted, apply to university, join the university, admission criteria, requirements for admission, how do i get admitted, study at the university', 'Admission requirements depend on the programme and level of study. In general, applicants must meet the minimum academic requirements, submit a complete application with the required documents and apply before the deadline.

Which level are you interested in?', 2, 1),
  (3, 'undergraduate admission, undergraduate, bachelor, bachelors, degree admission, undergraduate requirements, diploma admission, first year admission, first year, undergraduate admissions', 'Undergraduate admission generally requires:
- A completed secondary school certificate or equivalent qualification
- The minimum grades or points set for your chosen programme
- Specific subject requirements for some programmes
- A completed application form and application fee (if applicable)

Check the programme page or the Admissions Office for the exact requirements.', 2, 1),
  (3, 'postgraduate admission, postgraduate, masters, master''s, phd, doctoral, graduate studies, postgraduate requirements, msc, mba, postgraduate admissions', 'Postgraduate admission generally requires:
- A recognised undergraduate degree (or equivalent) in a relevant field
- Academic transcripts and, for some programmes, a minimum grade
- A research proposal or statement of purpose (for research programmes)
- Reference letters or work experience (for some programmes)
- A completed application form

Check with the Admissions Office or the relevant department for the exact requirements.', 2, 1),
  (3, 'how to apply, application procedure, application process, application procedures, how do i apply, apply for admission, submit application, application form, online application, apply online, how can i apply, apply now, i want to apply', 'To apply for admission:
1. Choose your programme and check its requirements
2. Complete the application form (online or paper)
3. Attach the required documents
4. Pay the application fee, if required
5. Submit before the deadline and keep your application reference number

You can then track your application status.', 2, 1),
  (3, 'application documents, required documents, required academic documents, documents for admission, admission documents, what documents do i need to apply, academic documents, certificates required, certificates and transcripts, documents needed for admission, documents required for application', 'Applicants usually need to submit:
- Certified copies of academic certificates and transcripts
- National ID or passport copy
- Passport-size photographs
- Proof of application fee payment (if applicable)
- Reference letters or a statement of purpose (for postgraduate applicants)

The exact list depends on the programme.', 2, 1),
  (3, 'application deadlines, application deadline, admission deadline, admission deadlines, closing date, application closing date, when do applications close, when to apply, application dates, when can i apply, intake, intakes, application period', 'Application deadlines depend on the intake and programme. Dates currently on the academic calendar:
{{calendar:application}}
If no dates are shown, check the official admissions page or contact the Admissions Office.', 2, 1),
  (3, 'application status, check application status, status of my application, track application, did i get admitted, admission results, have i been admitted, admission status, where is my application, application outcome, check my application', 'To check your application status:
- Log in to the application portal with your application reference number
- Or contact the Admissions Office with your full name and reference number

Results are usually communicated by email or through the portal.', 2, 1),
  (3, 'admission confirmation, confirmation, confirm admission, accept offer, accept my offer, offer letter, admission letter, acceptance letter, confirm my place, accept admission, offer of admission, how do i accept', 'If you have been offered a place, confirm admission by:
1. Reading your offer letter and noting the acceptance deadline
2. Accepting the offer as instructed (portal, signed form or email)
3. Paying any required acceptance or registration deposit
4. Proceeding to registration when it opens

Contact the Admissions Office if you have not received your letter.', 2, 1),
  (3, 'contact admissions office, admissions office, admissions contact, admissions department, contact admissions', 'You can contact the Admissions Office here:
{{contact:Admissions}}', 2, 1),
  (4, 'academic calendar, calendar, university calendar, school calendar, academic year, term dates, key dates, important dates, academic dates, what is the academic calendar, academic schedule, upcoming events, upcoming dates, calendar of events', 'Here are the key dates currently entered in the academic calendar:
{{calendar}}
You can also ask about semester dates, registration periods, examination periods, holidays, academic breaks or deadlines.', 2, 1),
  (4, 'semester dates, semester start, when does the semester start, when do classes start, when do lectures start, semester begins, term start, start of semester, when does semester begin, when does the term begin, first day of class, lectures begin, when does school open, when does the university open, when do lectures begin, semester schedule', 'Semester lecture dates:
{{calendar:lectures}}', 2, 1),
  (4, 'registration periods, registration period, registration window, when is the registration period', 'Registration periods:
{{calendar:registration}}', 2, 1),
  (4, 'examination periods, exam periods, exam period, examination period, when do exams start, when do examinations begin, when do examinations start, when are exams, exam dates, when do exams begin, when does the exam period start, examination dates, when are the exams, when do examinations take place', 'Examination periods:
{{calendar:examinations}}', 2, 1),
  (4, 'holidays, holiday, public holidays, university holidays, school holidays, when are holidays, holiday dates, days off, closed days, closure dates', 'Holidays and closures:
{{calendar:holiday}}', 2, 1),
  (4, 'academic breaks, academic break, semester break, mid semester break, midsemester break, term break, vacation, vacations, long vacation, when is the break, recess, when do we go on break, semester breaks', 'Academic breaks:
{{calendar:break}}', 2, 1),
  (4, 'important deadlines, academic deadlines, deadline, deadlines, key deadlines, upcoming deadlines, what deadlines, important academic deadlines', 'Important academic deadlines:
{{calendar:deadline|close}}', 2, 1),
  (4, 'class timetable, lecture timetable, teaching timetable, lecture schedule, class schedule, my timetable, course timetable', 'Class and lecture timetables are normally published by your department or faculty on the student portal and notice boards at the start of the semester. If yours is not available, contact your department:
{{contact:Academic}}', 2, 1),
  (5, 'accommodation, housing, hostel, hostels, residence, residences, dormitory, dorm, where can i stay, student housing, accommodation options, boarding, where do students live', 'The university may offer on-campus accommodation (halls of residence) and support for students looking for private off-campus housing.

What would you like to know?', 2, 1),
  (5, 'on campus accommodation, on campus housing, on campus residence, campus hostel, stay on campus, live on campus, university hostels, halls of residence, hall of residence, campus accommodation, university accommodation', 'On-campus accommodation is provided in university halls of residence. Rooms are usually limited and allocated by application. Typical features include shared or single rooms, common areas and access to campus facilities. Apply early and check which halls are open to your year of study.', 2, 1),
  (5, 'off campus accommodation, off campus housing, private accommodation, private hostels, rent a room, renting, find a room off campus, live off campus, stay off campus, landlord, rental, off campus rooms', 'If you plan to live off campus:
- Look for accommodation near campus or on public transport routes
- Visit the property and ask for a written rental agreement before paying
- Never pay a deposit without a receipt
- Ask the Accommodation Office or Student Affairs whether they keep a list of approved landlords

{{contact:Accommodation}}', 2, 1),
  (5, 'how do i apply for accommodation, apply for accommodation, accommodation application, accommodation applications, book accommodation, book a room, apply for a room, apply for hostel, reserve a room, accommodation form, hostel application, apply for housing, how to apply for accommodation', 'To apply for accommodation:
1. Check that applications are open
2. Complete the accommodation application form (online or at the accommodation office)
3. Submit it with your student number and any required documents
4. Pay any required booking fee or deposit and keep the receipt
5. Wait for the allocation outcome

Contact the Accommodation Office for forms and deadlines.', 2, 1),
  (5, 'accommodation fees, accommodation fee, hostel fees, hostel fee, rent, room fees, room rates, accommodation cost, cost of accommodation, how much is accommodation, how much is a room, housing fees, residence fees, accommodation prices', 'Accommodation fees depend on the type of room (single or shared) and the hall. Fees are usually charged per semester or academic year and may be separate from tuition. Please check the official accommodation fee schedule or ask the Accommodation Office.', 2, 1),
  (5, 'accommodation allocation, room allocation, allocation, allocated, how are rooms allocated, who gets accommodation, room assignment, roommate, room mate, accommodation results, did i get accommodation, accommodation outcome', 'Rooms are normally allocated using the university''s criteria, such as year of study, application date, special needs or distance from campus. Allocation results are communicated through the portal, notice boards or email. If you did not receive a room, ask about the waiting list or off-campus options.', 2, 1),
  (5, 'accommodation rules, hostel rules, residence rules, rules for accommodation, house rules, visitors in hostel, curfew, accommodation policy, residence regulations, hostel regulations, rules in the hostel', 'Accommodation rules (general):
{{info:Accommodation Rules}}', 2, 1),
  (5, 'contact accommodation office, accommodation office, accommodation contact, accommodation department, housing office, who do i contact about accommodation, contact housing', 'You can contact the Accommodation Office here:
{{contact:Accommodation}}', 2, 1),
  (6, 'examination information, exam information, exams, examinations, examination, exam, tests, final exams, end of semester exams, exam info, about exams', 'Examination information covers registration, timetables, rules, venues, eligibility, supplementary exams, results and academic misconduct.

What would you like to know?', 2, 1),
  (6, 'examination registration, exam registration, register for exams, register for examinations, exam entry, examination entry, exam enrolment, sit for exams, how do i register for exams, enter for exams', 'Examination registration (entry) usually works like this:
- Make sure you are registered for your courses and your fees are cleared
- Complete the examination entry process by the deadline (portal or department)
- Check that your examination card or slip is issued

Deadline:
{{calendar:examination entry}}', 2, 1),
  (6, 'exam timetables, exam timetable, examination timetable, examination timetables, timetable, exam schedule, examination schedule, exam time table, when is my exam, what time is my exam, exam times, where do i get the timetable, timetables', 'The examination timetable is usually published by the Registrar or the Examinations Office on the student portal and notice boards before the examination period. Check it carefully for dates, times and venues.

Examination periods:
{{calendar:examinations}}', 2, 1),
  (6, 'exam rules, examination rules, exam regulations, examination regulations, exam conduct, what can i bring to exam, what to bring to the exam, exam requirements, rules during exams, exam instructions, exam policy, rules for exams', 'General examination rules:
{{info:Examination Rules}}', 2, 1),
  (6, 'exam venues, exam venue, examination venues, examination venue, where is my exam, where will my exam be, exam location, exam hall, exam room, where do i write exams, exam centre, exam center', 'Examination venues are normally listed on the examination timetable or your examination slip, which is published on the portal and notice boards before the examination period. Check your venue the day before and arrive early. If you cannot find your venue, contact the Examinations Office or the Registrar.
{{contact:Registrar}}', 2, 1),
  (6, 'exam eligibility, examination eligibility, am i eligible for exams, eligible to write exams, exam clearance, exam card, exam permit, exam slip, exam admission, attendance requirement, minimum attendance, can i sit exams, barred from exams, blocked from exams, allowed to write exams, qualify for exams, eligible for exams, eligibility to sit exams', 'To be eligible to write examinations you generally need:
- To be registered for the course and semester
- To have cleared your fees (or have an approved arrangement)
- To meet minimum attendance and coursework requirements
- To have completed examination entry and hold a valid examination card

If you are barred or unsure, contact your department or the Registrar early.', 2, 1),
  (6, 'supplementary exams, supplementary exam, supplementaries, supplementary examination, supps, supp exams, re sit, resit, re write, rewrite exams, repeat exams, failed a course, failed a module, retake exam, carry over, special exams, deferred exams, second sitting, what if i fail, i failed', 'Supplementary (or deferred) examinations give students another chance to sit certain courses. Eligibility, fees and deadlines depend on university rules and your results. Typically you:
- Check your results and the academic regulations
- Apply or register for the supplementary examination by the deadline
- Pay any required fee

Supplementary dates:
{{calendar:supplementary}}', 2, 1),
  (6, 'exam results, examination results, results, my results, check results, when are results released, when do results come out, release of results, grades, marks, check my grades, view results, results appeal, appeal results, remarking, re marking, remark, grade appeal, appeal my grade, exam appeal', 'Examination results are usually released through the student portal and/or department notice boards after moderation. Results may be withheld if fees are outstanding. If you disagree with a result, ask about the appeal or remarking procedure and its deadline.

Result release dates:
{{calendar:results}}', 2, 1),
  (6, 'academic misconduct, academic misconduct policy, academic misconduct policies, cheating, plagiarism, exam malpractice, malpractice, academic dishonesty, academic integrity, copying in exams, caught cheating, penalties for cheating, disciplinary, misconduct, plagiarism policy', 'Academic misconduct includes cheating, plagiarism, copying, impersonation, fabricating data and helping others to cheat. Consequences can include loss of marks, failing the course, suspension or expulsion, depending on the university''s policy. Always reference your sources and follow assessment instructions. For the official policy, ask the Registrar or consult the student handbook.', 2, 1),
  (7, 'library services, library, libraries, how do i access the library, access the library, use the library, library access, library facilities, library help', 'The library offers books, study spaces, computers and online research resources. You usually need your student ID to enter and borrow.

What would you like to know?', 2, 1),
  (7, 'library opening hours, library hours, opening hours, library opening times, library open, when does the library open, when does the library close, library closing time, is the library open, library times, library schedule, opening times, when is the library open', 'Library opening hours:
{{info:Library Opening Hours}}', 2, 1),
  (7, 'library registration, register at the library, join the library, library membership, library card, get a library card, become a library member, library account, library id, register for the library', 'To register as a library member:
1. Bring your student ID card
2. Complete the library membership form at the circulation desk
3. Collect your library card or account details

New students are often registered during orientation. Ask the library if you have any trouble.', 2, 1),
  (7, 'borrowing books, borrow books, borrow a book, how do i borrow books, how many books can i borrow, loan period, book loans, check out books, issue books, borrowing rules, borrowing limit, renew books, renewal, renew a book, renew my books', 'To borrow books:
- Present your student ID or library card at the circulation desk (or use self-service where available)
- Check the loan period and how many books you may borrow
- Renew items before the due date through your library account or the desk, unless another reader has reserved them

Reference books and some reserve items may not leave the library.', 2, 1),
  (7, 'returning books, return books, return a book, how do i return books, book return, drop off books, overdue books, overdue, return date, due date, book drop box', 'To return books, take them to the circulation desk or use the book drop box if available. Return items by the due date to avoid fines. If a book is lost or damaged, report it to the library immediately.', 2, 1),
  (7, 'online research resources, online resources, research resources, databases, online databases, e resources, eresources, digital library, e library, elibrary, research help, literature search, find research articles, research databases, search for journals', 'The library provides online research resources such as e-books, databases, citation tools and research guides. Access them through the library website or student portal using your student login. Librarians can help you search for sources and cite them correctly.', 2, 1),
  (7, 'library fines, library fine, fines, fine, fine for late books, late fees library, overdue fines, pay library fine, library penalty, lost book, lost library book, damaged book, replace a book, library charges', 'Fines may apply for overdue, lost or damaged items. The amounts and rules are set by the library. To avoid fines, return or renew items before the due date. To pay or query a fine, visit the circulation desk with your student ID.', 2, 1),
  (7, 'access to electronic journals, electronic journals, e journals, ejournals, online journals, journal access, journal articles, access journals, e books, ebooks, electronic books, remote access library, vpn library, off campus access to journals, login to online resources', 'Electronic journals are normally available through the library website using your student login. Off campus you may need to sign in through a proxy or VPN service. If you cannot access a journal, contact the library or ICT support.', 2, 1),
  (7, 'contact the library, library contact, library email, library phone, librarian, speak to a librarian, ask a librarian, library staff, contact library', 'You can contact the Library here:
{{contact:Library}}', 2, 1),
  (8, 'student support, support services, student support services, support, i need support, need assistance, student help', 'Student support services help with academic, personal and technical issues. Select an area below.', 2, 1),
  (8, 'academic support, academic help, academic advice, academic advisor, academic adviser, tutoring, tutor, tutorials, study help, study support, struggling with courses, learning support, extra help with studies, writing centre, writing center, academic counselling, poor grades, study skills, mentor, mentoring', 'Academic support may include academic advising, tutoring, study-skills workshops, writing support and consultation hours with lecturers. Start by contacting your lecturer, course coordinator or department, who can direct you to tutors and advisers.
{{contact:Academic}}', 2, 1),
  (8, 'it support, ict support, it help, it helpdesk, helpdesk, help desk, ict helpdesk, student portal login, forgot password, reset password, password reset, portal password, cannot log in, can''t log in, wifi, wi fi, wifi access, internet access, student email, email account, student email password, computer lab, computer labs, ict services, portal not working, portal login, lms, learning management system, e learning, elearning', 'For IT support you can:
- Reset your student portal or email password through the self-service page, if available
- Visit the ICT helpdesk or a computer lab for Wi-Fi, portal and email problems
- Provide your student number and a clear description of the problem

{{contact:ICT}}', 2, 1),
  (8, 'counselling services, counseling services, counselling, counseling, counsellor, counselor, mental health, stress, stressed, anxiety, depression, feeling overwhelmed, feeling stressed, emotional support, talk to a counsellor, psychological support, wellbeing, well being, wellness, need someone to talk to, i am struggling, i feel depressed, therapy', 'Counselling services provide confidential support for stress, anxiety, personal problems, relationships and adjusting to university life. You can usually book an appointment through Student Affairs or the counselling centre. Reaching out early can really help.
{{contact:Student Affairs}}

If you or someone else is in immediate danger, contact your local emergency services right away.', 2, 1),
  (8, 'student welfare, welfare, welfare office, food support, food bank, hardship, financial hardship, emergency fund, emergency funds, hungry, can''t afford food, medical, clinic, health services, student clinic, sick, illness, medical certificate, sick note, health centre, health center, student health, medical leave', 'Student welfare covers support for health, financial hardship, food insecurity, safety and general wellbeing. Contact the welfare office, student clinic or Student Affairs to learn about available support such as medical services, emergency funds or referrals.
{{contact:Student Affairs}}', 2, 1),
  (8, 'disability support, disability, disabilities, disabled, special needs, accessibility, accessible, wheelchair, learning disability, dyslexia, adhd, visual impairment, hearing impairment, reasonable accommodation, exam accommodations, accessibility support, assistive technology, extra time in exams', 'Students with disabilities or learning needs can request support such as accessible venues, assistive technology, examination arrangements (for example extra time) and academic adjustments. Contact Student Affairs or the disability support office as early as possible and bring any supporting documents.
{{contact:Student Affairs}}', 2, 1),
  (8, 'student affairs, dean of students, dean of student affairs, student union, student council, student representative, student government, clubs, societies, student clubs, student activities, extracurricular, sports, student life, campus life, student discipline, student id card, lost student id, replace student card, student card', 'Student Affairs supports student life, clubs and societies, student representation, discipline and general student concerns. It can also advise on lost student ID cards.
{{contact:Student Affairs}}', 2, 1),
  (8, 'report a problem, reporting problems, report problem, report an issue, report issue, make a complaint, complaint, complaints, file a complaint, how do i complain, i have a problem, i have a complaint, grievance, harassment, sexual harassment, bullying, discrimination, assault, report abuse, report misconduct, unfair treatment, appeal a decision, feedback', 'To report a problem or make a complaint:
1. Collect the details (what happened, when, who was involved, and any evidence)
2. Report it to the relevant office (your department, Student Affairs, Registrar, Finance or ICT)
3. For harassment, bullying or safety concerns, contact Student Affairs promptly
4. Keep a record of your report and any reference number

{{contact:Student Affairs}}', 2, 1),
  (8, 'suicide, suicidal, self harm, hurt myself, kill myself, end my life, want to die, emergency, crisis, in danger, i feel unsafe', 'I''m really sorry you''re going through this. You don''t have to deal with it alone. If you are in immediate danger or thinking about harming yourself, please contact your local emergency number now or go to the nearest hospital, and try to be with someone you trust. The university counselling service and Student Affairs can also support you:
{{contact:Student Affairs}}

I''m an information assistant and can''t provide counselling, but a counsellor, a lecturer, a friend or a family member can.', 20, 1),
  (9, 'contact university departments, department contacts, departments, contacts, contact numbers, phone numbers, contact details, university contacts, directory, contact directory, who do i contact, contact information, contact the university departments, contact a department, department directory, email addresses, contact departments', 'Here are the main university contacts:
{{contacts}}
Choose a department below to see it on its own.', 2, 1),
  (9, 'contact academic departments, academic departments, faculty office, faculty contacts, department office, school office, contact my department, contact my faculty, head of department, hod, dean, faculty, academic department contacts, contact faculty', 'You can contact the academic departments and faculty offices here:
{{contact:Academic}}', 2, 1),
  (9, 'contact the registrar, registrar, registrar''s office, registrar contact, registry, records office, academic records, contact registrar, official transcript, request a transcript, academic transcript, certificate request, graduation, graduation certificate, verify my qualification', 'You can contact the Registrar''s Office here:
{{contact:Registrar}}', 2, 1),
  (9, 'contact the ict department, ict department, contact ict, how can i contact the ict department, ict contact, ict office, ict contacts, it department, contact it department, ict department contact', 'You can contact the ICT Department here:
{{contact:ICT}}', 2, 1),
  (9, 'contact student affairs, student affairs contact, student affairs contacts, student affairs office, contact the dean of students', 'You can contact Student Affairs here:
{{contact:Student Affairs}}', 2, 1);

-- Added: semester closing / opening vocabulary
INSERT INTO chatbot_rules (category_id, keyword, response, priority, is_active) VALUES
(4, 'when are we closing and opening next semester, when does the semester close, when does the semester end, when does semester end, when will semester end, end of semester, last day of semester, when do we close, when do we open, when do we resume, when do classes resume, when does next semester open, when does next semester start, next semester, semester closing, semester opening, closing date, closing dates, opening date, opening dates, closing and opening dates, when does school close, when do we go back to school, reopening, when do lectures end, lectures end',
'Semester opening and closing dates (sample dates - confirm with the official university calendar):

{{calendar:lectures|semester break}}

**Full academic calendar:**

{{calendar}}', 3, 1);

INSERT INTO chatbot_options (category_id, option_title, option_value) VALUES
  (10, 'Registration', 'registration'),
  (10, 'Tuition Fees', 'tuition fees'),
  (10, 'Admission Requirements', 'admission requirements'),
  (10, 'Academic Calendar', 'academic calendar'),
  (10, 'Accommodation', 'accommodation'),
  (10, 'Examination Information', 'examination information'),
  (10, 'Library Services', 'library services'),
  (10, 'Student Support', 'student support'),
  (10, 'Contact University Departments', 'contact university departments'),
  (1, 'Registration Steps', 'registration steps'),
  (1, 'Registration Requirements', 'registration requirements'),
  (1, 'Registration Deadlines', 'registration deadlines'),
  (1, 'Required Documents', 'registration documents'),
  (1, 'Registration Fees', 'registration fees'),
  (1, 'Confirm My Registration', 'confirm my registration'),
  (1, 'Missed the Deadline', 'missed registration deadline'),
  (1, 'Back to Main Menu', 'main menu'),
  (2, 'How to Pay', 'how to pay'),
  (2, 'Fee Structure', 'fee structure'),
  (2, 'Payment Methods', 'payment methods'),
  (2, 'Payment Confirmation', 'payment confirmation'),
  (2, 'Fee Clearance', 'fee clearance'),
  (2, 'Financial Assistance', 'financial assistance'),
  (2, 'Contact Finance Department', 'contact finance department'),
  (2, 'Back to Main Menu', 'main menu'),
  (3, 'Undergraduate Admission', 'undergraduate admission'),
  (3, 'Postgraduate Admission', 'postgraduate admission'),
  (3, 'How to Apply', 'how to apply'),
  (3, 'Required Documents', 'application documents'),
  (3, 'Application Deadlines', 'application deadlines'),
  (3, 'Application Status', 'application status'),
  (3, 'Admission Confirmation', 'admission confirmation'),
  (3, 'Contact Admissions Office', 'contact admissions office'),
  (3, 'Back to Main Menu', 'main menu'),
  (4, 'Semester Dates', 'semester dates'),
  (4, 'Registration Periods', 'registration periods'),
  (4, 'Examination Periods', 'examination periods'),
  (4, 'Holidays', 'holidays'),
  (4, 'Academic Breaks', 'academic breaks'),
  (4, 'Important Deadlines', 'important deadlines'),
  (4, 'View Calendar', 'view calendar'),
  (4, 'Back to Main Menu', 'main menu'),
  (5, 'On-Campus Accommodation', 'on campus accommodation'),
  (5, 'Off-Campus Accommodation', 'off campus accommodation'),
  (5, 'Apply for Accommodation', 'how do i apply for accommodation'),
  (5, 'Accommodation Fees', 'accommodation fees'),
  (5, 'Allocation', 'accommodation allocation'),
  (5, 'Accommodation Rules', 'accommodation rules'),
  (5, 'Contact Accommodation Office', 'contact accommodation office'),
  (5, 'Back to Main Menu', 'main menu'),
  (6, 'Examination Registration', 'examination registration'),
  (6, 'Exam Timetables', 'exam timetables'),
  (6, 'Exam Rules', 'exam rules'),
  (6, 'Exam Venues', 'exam venues'),
  (6, 'Exam Eligibility', 'exam eligibility'),
  (6, 'Supplementary Exams', 'supplementary exams'),
  (6, 'Exam Results', 'exam results'),
  (6, 'Academic Misconduct', 'academic misconduct policy'),
  (6, 'Back to Main Menu', 'main menu'),
  (7, 'Opening Hours', 'library opening hours'),
  (7, 'Library Registration', 'library registration'),
  (7, 'Borrowing Books', 'borrowing books'),
  (7, 'Returning Books', 'returning books'),
  (7, 'Online Resources', 'online research resources'),
  (7, 'Library Fines', 'library fines'),
  (7, 'Electronic Journals', 'access to electronic journals'),
  (7, 'Contact the Library', 'contact the library'),
  (7, 'Back to Main Menu', 'main menu'),
  (8, 'Academic Support', 'academic support'),
  (8, 'IT Support', 'it support'),
  (8, 'Counselling Services', 'counselling services'),
  (8, 'Student Welfare', 'student welfare'),
  (8, 'Disability Support', 'disability support'),
  (8, 'Student Affairs', 'student affairs'),
  (8, 'Report a Problem', 'report a problem'),
  (8, 'Back to Main Menu', 'main menu'),
  (9, 'Academic Departments', 'contact academic departments'),
  (9, 'Finance', 'contact finance department'),
  (9, 'Admissions', 'contact admissions office'),
  (9, 'Registrar', 'contact the registrar'),
  (9, 'ICT Department', 'contact the ict department'),
  (9, 'Library', 'contact the library'),
  (9, 'Accommodation', 'contact accommodation office'),
  (9, 'Student Affairs', 'contact student affairs'),
  (9, 'Back to Main Menu', 'main menu');

INSERT INTO university_information (information_category, title, content) VALUES
  ('Chatbot Setting', 'Welcome Message', 'Hello! Welcome to UniAssist, your university information assistant. I''m here to help you find information about registration, fees, admissions, accommodation, academic calendars, examinations and other student services. What would you like help with today?'),
  ('Chatbot Setting', 'Fallback Message', 'I''m sorry, I couldn''t find an answer to your question in my information database. You can try asking about registration, tuition fees, admissions, accommodation, examinations, academic calendars, library services or student support.'),
  ('Suggested Question', 'How do I register?', 'Shown on the welcome screen.'),
  ('Suggested Question', 'How much are tuition fees?', 'Shown on the welcome screen.'),
  ('Suggested Question', 'What are the admission requirements?', 'Shown on the welcome screen.'),
  ('Suggested Question', 'When do examinations begin?', 'Shown on the welcome screen.'),
  ('Suggested Question', 'How do I apply for accommodation?', 'Shown on the welcome screen.'),
  ('Suggested Question', 'How do I access the library?', 'Shown on the welcome screen.'),
  ('Suggested Question', 'How can I contact the ICT department?', 'Shown on the welcome screen.'),
  ('Registration', 'Registration Steps', '1. Complete the online or paper registration form.
2. Pay the required fees (or arrange an approved payment plan).
3. Submit the required documents to the registration office.
4. Confirm your registration through the student portal.
5. Collect your student ID card and course registration confirmation.
(Sample content - update in Admin > University Information.)'),
  ('Registration', 'Registration Documents', '- Admission letter or continuing-student ID
- National ID or passport (copy)
- Academic certificates and transcripts (new students)
- Passport-size photographs
- Proof of fee payment
- Completed registration form
(Sample content - update in Admin > University Information.)'),
  ('Tuition Fees', 'Tuition Payment Procedure', '1. Obtain your fee statement or the fee structure for your programme.
2. Choose an approved payment method (bank, mobile money, online or cashier).
3. Pay the amount and quote your student number as the payment reference.
4. Keep the receipt or proof of payment.
5. Submit proof of payment to the Finance Office, or upload it on the student portal where required.
(Sample content - update in Admin > University Information.)'),
  ('Library', 'Library Opening Hours', '- Monday to Friday: 08:00 - 20:00
- Saturday: 09:00 - 17:00
- Sunday and public holidays: Closed
- Hours may change during examinations and holidays
(Sample content - update in Admin > University Information.)'),
  ('Accommodation', 'Accommodation Rules', '- Respect quiet hours and other residents
- Visitors must follow the residence visiting rules and sign in where required
- Damage to property may be charged to the occupant
- Cooking, electrical appliances and prohibited items are subject to residence regulations
- Smoking, alcohol and illegal substances are governed by university policy
- Report maintenance problems to the accommodation office
(Sample content - update in Admin > University Information.)'),
  ('Examinations', 'Examination Rules', '- Arrive early (at least 30 minutes before the start is common)
- Bring your student ID and examination card or slip
- Only approved materials are allowed in the examination room
- Mobile phones and smart devices must be switched off and stored away
- Do not communicate with other candidates
- Follow the invigilator''s instructions at all times
(Sample content - update in Admin > University Information.)');

INSERT INTO academic_calendar (event_name, event_description, event_date, academic_year) VALUES
  ('Lectures Begin - Semester 1 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2026-09-14', '2026/2027'),
  ('Examinations Begin - Semester 1 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2026-11-30', '2026/2027'),
  ('Examinations End - Semester 1 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2026-12-18', '2026/2027'),
  ('Semester Break Begins - End of Year (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2026-12-19', '2026/2027'),
  ('Registration Opens - Semester 2 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-01-11', '2026/2027'),
  ('Registration Deadline - Semester 2 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-01-22', '2026/2027'),
  ('Lectures Begin - Semester 2 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-01-25', '2026/2027'),
  ('Late Registration Closes - Semester 2 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-01-29', '2026/2027'),
  ('Fee Payment Deadline - Semester 2 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-02-05', '2026/2027'),
  ('Public Holiday - placeholder date (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-02-12', '2026/2027'),
  ('Mid-Semester Break Begins (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-03-15', '2026/2027'),
  ('Mid-Semester Break Ends (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-03-19', '2026/2027'),
  ('Examination Entry Deadline (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-05-03', '2026/2027'),
  ('Lectures End - Semester 2 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-05-10', '2026/2027'),
  ('Examinations Begin - Semester 2 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-05-17', '2026/2027'),
  ('Examinations End - Semester 2 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-06-04', '2026/2027'),
  ('Results Release - Semester 2 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-06-14', '2026/2027'),
  ('Supplementary Examinations Begin (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-06-28', '2026/2027'),
  ('Applications Close for 2027/2028 Intake (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-07-30', '2027/2028'),
  ('Registration Opens - Semester 1 (Sample)', 'SAMPLE DATE - replace with the official date in Admin > Academic Calendar.', '2027-08-23', '2027/2028');

INSERT INTO department_contacts (department_name, email, phone, office_location, description) VALUES
  ('Academic Departments (Faculty Offices)', 'faculty@university.example', '+000 00 000 0001', 'Faculty Block, Ground Floor (placeholder)', 'Sample placeholder - replace with official details.'),
  ('Finance Department', 'finance@university.example', '+000 00 000 0002', 'Administration Block, Room 101 (placeholder)', 'Sample placeholder - replace with official details.'),
  ('Admissions Office', 'admissions@university.example', '+000 00 000 0003', 'Administration Block, Room 102 (placeholder)', 'Sample placeholder - replace with official details.'),
  ('Registrar''s Office', 'registrar@university.example', '+000 00 000 0004', 'Administration Block, Room 103 (placeholder)', 'Sample placeholder - replace with official details.'),
  ('ICT Department', 'ictsupport@university.example', '+000 00 000 0005', 'ICT Building, Helpdesk (placeholder)', 'Sample placeholder - replace with official details.'),
  ('Library', 'library@university.example', '+000 00 000 0006', 'Main Library, Circulation Desk (placeholder)', 'Sample placeholder - replace with official details.'),
  ('Accommodation Office', 'accommodation@university.example', '+000 00 000 0007', 'Student Services Building, Room 5 (placeholder)', 'Sample placeholder - replace with official details.'),
  ('Student Affairs', 'studentaffairs@university.example', '+000 00 000 0008', 'Student Services Building, Room 1 (placeholder)', 'Sample placeholder - replace with official details.');

INSERT INTO admin_users (username, password_hash) VALUES
  ('admin', '$2y$10$upSD7Z6SLK3KO/2Fv9WJ/OpffDGhKeKUMPc08nI.HFmA3KdN4SFR6');

SET FOREIGN_KEY_CHECKS = 1;

-- Default admin login:  username  admin   |   password  Admin@12345
-- Change the password after the first login (Admin > Change Password).
