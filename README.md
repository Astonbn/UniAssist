> **University Management System:** see [README_UMS.md](README_UMS.md) (Phase 1). The text below describes the chatbot and its ML upgrade.

# UniAssist – Hybrid Rule-Based + Supervised Machine Learning University Chatbot

UniAssist answers student questions about registration, fees, admissions, the academic calendar, accommodation,
examinations, the library, student support and department contacts.

It is a **hybrid** system:

- **Rule engine (PHP + MySQL)** – menus, follow-up buttons, exact keywords, priority rules, conversation context and all **answer texts**.
- **Supervised machine learning (Python)** – a **TF-IDF + Logistic Regression** classifier (scikit-learn) behind a small **Flask** REST API. It recognises the *topic* ("intent") of a free-text question even when the wording is not in any keyword list.

The model **never writes answers**. It only picks an intent; PHP then loads the predefined answer and follow-up buttons from MySQL. No generative AI / LLM is used. If the ML service is stopped or untrained, UniAssist silently works as the original rule-based chatbot.

Stack: HTML5, CSS3, JavaScript, PHP 7.4+, MySQL/MariaDB, XAMPP, Python 3.10+, scikit-learn, Flask. Icons: Font Awesome (loaded from a CDN, so an internet connection is needed to see icons; the chatbot works without it).

**Contents:** 1 Install (XAMPP) · 2 Database · 3 Admin login · 4 Python ML service (install, train, start, verify) · 5 Upgrading an existing installation · 6 What is where · 7 How a message is answered · 8 Admin: machine-learning pages · 9 Adding content · 10 Testing · 11 Security · 12 Troubleshooting · 13 Honest limitations

---

## 1. Install on XAMPP (Windows / macOS / Linux)

1. Install XAMPP (PHP 7.4 or newer) from apachefriends.org.
2. Open the **XAMPP Control Panel** and **Start Apache** and **Start MySQL**.
3. Copy the whole `uniassist` folder into XAMPP's web folder:
   - Windows: `C:\xampp\htdocs\uniassist`
   - macOS: `/Applications/XAMPP/htdocs/uniassist`
   - Linux: `/opt/lampp/htdocs/uniassist`
4. Import the database (section 2).
5. Open **http://localhost/uniassist/** in your browser.

## 2. Import the database with phpMyAdmin

1. Go to **http://localhost/phpmyadmin**.
2. Click the **Import** tab (top menu).
3. Click **Choose file** and select `uniassist/database/uniassist.sql`.
4. Leave the defaults and click **Import** (bottom of the page).
5. You should see the new database **uniassist** with 8 tables:
   `chatbot_categories`, `chatbot_rules`, `chatbot_options`, `university_information`,
   `department_contacts`, `academic_calendar`, `chatbot_logs`, `admin_users`.
6. **Then add the machine-learning tables** (still in phpMyAdmin): click the `uniassist` database in the left list → **Import** → run, in this order:
   1. `database/migrations/001_hybrid_ml.sql` – creates `ml_intents`, `ml_training_examples`, `ml_model_versions` and adds ML columns to `chatbot_logs`
   2. `database/migrations/002_seed_training_examples.sql` – loads the 3,455 starter training examples (approved)
   3. `database/migrations/003_optional_move_financial_rule.sql` – optional, see section 5
   4. `database/migrations/004_unknown_question_handling.sql` – adds the `out_of_scope` intent and the editable messages used for unknown questions (section 5b)

   The database now has 11 tables (the 8 above plus `ml_intents`, `ml_training_examples`, `ml_model_versions`).

The first file creates the database itself, so you do **not** need to create it first.
**Re-importing `uniassist.sql` wipes and recreates everything (including your edits) – do it only for a fresh start.**

**Different MySQL password or port?** Edit `config/database.php` (`DB_USER`, `DB_PASS`, `DB_PORT`) – and tell the ML service too (section 4, step 6).

XAMPP's default is user `root`, empty password, port 3306.

## 3. Admin login

- URL: **http://localhost/uniassist/admin/login.php**
- Username: `admin`
- Password: `Admin@12345`

**Change the password immediately:** Admin → *Change Password*. Passwords are stored with `password_hash()` and checked with `password_verify()`.

To create a hash for another admin manually, run in a terminal: `php -r "echo password_hash('YourPassword', PASSWORD_DEFAULT);"` and insert it into `admin_users`.

## 4. Python ML service – install, train, start, verify

The ML service runs **separately** from Apache and MySQL, on `http://127.0.0.1:5001` (it does not clash with XAMPP's ports 80/443/3306). PHP talks to it over HTTP + JSON. You can skip this whole section: the chatbot then runs as the plain rule-based version.

### A. Install Python and the libraries (Windows)

1. Install Python 3.10 or newer from python.org (tick **"Add python.exe to PATH"**). Check: open *Command Prompt* and run `python --version`.
2. Create a virtual environment and install the libraries:

```bat
cd C:\xampp\htdocs\uniassist\ml
python -m venv venv
venv\Scripts\activate
pip install -r requirements.txt
```
(macOS/Linux: `python3 -m venv venv && source venv/bin/activate && pip install -r requirements.txt`)

### B. Train the model

```bat
python train_model.py
```
The script (about 30–60 seconds) loads `ml/data/training_data.csv`, validates it (empty text, unknown intents, duplicates, conflicting labels, class balance), removes near-identical template variants, splits the questions into training and **unseen test** sets, tunes the TF-IDF/Logistic Regression settings with cross-validation **on the training part only**, picks the confidence threshold on validation predictions, evaluates on the unseen test set and on a separate hand-written challenge set, and saves:

| File (in `ml/models/`) | Content |
|---|---|
| `classifier_pipeline.joblib` | one scikit-learn Pipeline: TF-IDF vectoriser + Logistic Regression |
| `model_metadata.json` | version, training date, dataset size, parameters, intents, threshold |
| `evaluation_results.json` | accuracy, precision, recall, F1, per-intent metrics, confusion matrix |
| `versions.json` | version history |

Other options: `python train_model.py --source db` (approved examples from MySQL) or `--source both`.
**If training fails** (bad dataset, missing library, database down) it prints the reason and exits **without touching the active model**. A new model that scores clearly worse than the active one, or below the quality gate (accuracy/macro-F1 ≥ 0.70), is **rejected** and kept only in `models/archive/`. Previous models are archived in `models/archive/<version>/`.

### C. Start the service

```bat
cd C:\xampp\htdocs\uniassist\ml
venv\Scripts\activate
python app.py
```
Leave this window open. You should see `Model 1.1 loaded. Confidence threshold 0.82 …` and `listening on http://127.0.0.1:5001`.

### D. Verify the service

Open these in a browser, or use `curl.exe` in Command Prompt:

| Check | Command |
|---|---|
| Health | `curl http://127.0.0.1:5001/health` |
| Model info | `curl http://127.0.0.1:5001/model-info` |
| Stored evaluation | `curl http://127.0.0.1:5001/evaluation` |
| Prediction | `curl -X POST http://127.0.0.1:5001/predict -H "Content-Type: application/json" -H "X-UniAssist-Token: change-this-ml-token" -d "{\"message\": \"How do I pay my fees?\"}"` |

(In Windows Command Prompt use the `\"` escaping shown. In PowerShell use `curl.exe` and single quotes around the JSON.)
The prediction answers like `{"success": true, "intent": "tuition_fees", "confidence": 0.9…, "threshold": 0.82, "accepted": true, "model_version": "1.1", "top_predictions": [...]}`.

### E. Change the shared secret (do this before real use)

`/predict`, `/train` and `/reload` require the header `X-UniAssist-Token`. The value must be **identical** in two places:

1. `config/ml.php` → `ML_API_TOKEN`
2. the ML service: `set UNIASSIST_ML_TOKEN=your-long-random-secret` (before `python app.py`)

### F. Other settings (all in `ml/config.py`, or environment variables)

- **Confidence threshold:** by default the value tuned on validation data (see *Model Evaluation*). To force one: `set UNIASSIST_ML_THRESHOLD=0.70`. It lives only in `ml/config.py` – PHP reads it from each prediction.
- **Port:** `set UNIASSIST_ML_PORT=5002` (and change `ML_API_URL` in `config/ml.php`). Keep the host `127.0.0.1`.
- **MySQL for training from the database** (if not `root` / no password): `set UNIASSIST_DB_USER=…`, `UNIASSIST_DB_PASS=…`, `UNIASSIST_DB_HOST`, `UNIASSIST_DB_PORT`, `UNIASSIST_DB_NAME`.
- **Switch ML off completely:** `ML_ENABLED` = `false` in `config/ml.php`.

### G. Start everything (daily routine)

1. XAMPP Control Panel → **Start Apache**, **Start MySQL**.
2. Command Prompt → `cd C:\xampp\htdocs\uniassist\ml`, `venv\Scripts\activate`, `python app.py` (leave open).
3. Student chatbot: **http://localhost/uniassist/** · Admin: **http://localhost/uniassist/admin/login.php** → *Machine Learning → ML Overview* shows the service as **Online**.

## 5. Upgrading an existing UniAssist installation (keep your data)

1. **Back up first.** phpMyAdmin → select `uniassist` → **Export** → *Quick* → **Go** (or `C:\xampp\mysql\bin\mysqldump -u root uniassist > backup.sql`). Also copy your `uniassist` folder.
2. Copy the new files over the old folder (new folders: `ml/`, `tests/`, `database/migrations/`; changed files: `includes/chat_service.php`, `includes/header.php`, `includes/footer.php`, `admin/analytics.php`, `admin/dashboard.php`, `assets/css/admin.css`, `index.php`, `chat.php`, plus the new `includes/ml_*.php`, `includes/analytics_ml.php` and `admin/ml*.php`). **Do not import `uniassist.sql` again** – it would erase your edits.
3. phpMyAdmin → `uniassist` → Import → `001_hybrid_ml.sql` (skip if already run), then `002_seed_training_examples.sql` and `004_unknown_question_handling.sql`. Afterwards run `python train_model.py` and restart `python app.py`. They only **add** tables/columns (old logs get the label *rule*/*fallback*); nothing is deleted, and they are safe to run twice. Requires MariaDB 10.0.2+ (XAMPP) – on plain MySQL 8 delete the words `IF NOT EXISTS` from the two `ALTER TABLE` statements the first time.
4. Optional: `003_optional_move_financial_rule.sql` moves the one "financial assistance" rule from *Tuition Fees* to *Student Support* so that rules and training data agree (the supplied dataset files scholarship/bursary questions under Student Support). Skip it if you changed that rule.
5. Your custom rules (e.g. "Results") are untouched and still win whenever the follow-up-button / exact-keyword / priority ≥ 10 conditions in section 7 apply; otherwise the model decides the *topic* and your rule is used when it is the best match inside that topic.
6. If your "Who are you" answer (rule about *what is UniAssist*) still says it uses no AI, edit it in Admin → Chatbot Rules.
7. Roll back: re-import your backup, or set `ML_ENABLED` to `false` in `config/ml.php`.

## 5b. What happens with questions the model does not know

The old single "I couldn't find an answer…" message is replaced by a decision chain (`includes/chat_service.php`):

| Situation | Reply |
|---|---|
| Not about the university (recipes, football, politics…) – the model's `out_of_scope` class | A polite explanation of what UniAssist covers, with menu buttons (*Out Of Scope Message*) |
| Thanks / goodbye / "that didn't help" / "who are you" (small talk the model files under `general`; patterns in `ml/data/conversation_patterns.json`) | A friendly reply; for "that didn't help" it asks for a rephrase and gives the Student Affairs contact |
| Unsure, but the model has plausible topics | *Unsure Message* + up to 3 **"did you mean" topic buttons** from the model's top predictions; tapping one opens that topic |
| Unsure while a topic is open | Keeps the topic: "We were talking about Tuition Fees…" with that topic's buttons |
| Model offline and nothing matches | The *Fallback Message* (rewritten friendlier by migration 004) with menu buttons |

Every text is editable in Admin → University Information → category *Chatbot Setting* (Unsure Message, Out Of Scope Message, Not Resolved Message, Thanks Message, Goodbye Message, Bot Identity Message, Fallback Message). Unsure and off-topic messages are still logged, so *Review Questions* shows what to teach the model next.

## 6. What is where

```
uniassist/
  index.php              Home page + quick-access service cards
  chat.php               Chat application (sidebar, history, welcome screen)
  config/database.php    MySQL connection (PDO, prepared statements)
  api/
    chat.php             POST  – processes a message, returns JSON
    categories.php       GET   – service categories (+ options with ?options=1)
    information.php      GET   – university information
    contacts.php         GET   – department contacts
  includes/
    matcher.php          Rule matcher (scoring of keywords / phrases / context)
    chat_service.php     Loads rules, fills placeholders, logs, builds the reply
    functions.php        Escaping, JSON, validation, text normalising
    auth.php             Admin sessions, CSRF, secure logout
    header.php/footer.php  Admin layout
  admin/                 login, dashboard, categories, rules, options,
                         information, calendar, contacts, analytics, password, logout
  assets/js/
    chatbot-engine.js    Client engine: normalising, validation, commands, context, API calls
    chat.js              Chat user interface
    admin.js             Admin behaviour
  assets/css/            style.css (public), admin.css
  includes/ml_client.php   ONLY place that talks to Flask (timeouts, validation, cool-down)
  includes/ml_admin.php    helpers for the ML admin pages
  includes/analytics_ml.php  hybrid analytics block
  config/ml.php            ML service address, token, timeouts, override priority
  admin/ml.php ml_examples.php ml_review.php ml_evaluation.php ml_intents.php ml_status.php
  database/uniassist.sql   Schema + sample data (fresh install)
  database/migrations/     001 ML tables + log columns · 002 starter examples · 003 optional rule move · 004 unknown-question handling
  ml/                      Python machine-learning subsystem (see ml/README.md)
    app.py                 Flask API: /predict /health /model-info /evaluation /versions /train /train-status /reload
    train_model.py         training + evaluation + safe deployment
    config.py              all settings, incl. the confidence threshold
    services/              preprocess, dataset_loader, trainer, evaluator, predictor, db
    data/                  training_data.csv, challenge_set.csv, intents.json
    models/                trained pipeline, metadata, evaluation (not web-accessible)
    tests/                 pytest suite
  tests/                   PHP <-> Flask integration tests (php tests/php_integration_test.php)
```

## 7. How a message is answered (hybrid decision)

1. The browser validates the message (max 300 characters) and sends it, plus the **context** (category of the previous answer), to `api/chat.php`. Typed `clear`, `reset` and `calendar` commands never leave the browser.
2. PHP normalises the text (lowercase, no punctuation/apostrophes) and runs the **rule matcher** (keywords scored: exact > phrase > all words > prefix/typo; score = keyword score + rule priority; context breaks near-ties).
3. **Priority 1 – deterministic interactions stay with the rules; the model is not consulted** when the message is: a plain "yes" continuation, the text of a **follow-up button**, an **exact keyword** match, or a rule with **priority ≥ 10** (e.g. the counselling safety rule). Change the 10 in `config/ml.php` (`ML_RULE_OVERRIDE_PRIORITY`).
4. **Priority 2 – supervised ML.** PHP sends the message to Flask `POST /predict`. Flask runs the same preprocessing, TF-IDF, Logistic Regression and returns the intent, confidence, threshold, `accepted` and the top predictions.
5. **Priority 3 – confidence threshold.** PHP re-checks everything it receives (intent format, 0 ≤ confidence ≤ 1, `confidence ≥ threshold`, intent exists and is *active* in `ml_intents`). An unknown or malformed intent is ignored.
6. If **accepted**: the intent maps (table `ml_intents`) to one category. PHP picks the most specific rule *inside that category* for the question, otherwise that intent's **default rule**; the answer and follow-up buttons come from MySQL and the context is updated as before.
7. If the model is **unsure, unavailable, timed out, untrained or returns rubbish**: the rule matcher answers (*secondary recognition*); if no rule matches either, the **fallback message** is shown.
8. Every interaction is logged anonymously with the **recognition method** (`rule`, `ml`, `rule_secondary`, `fallback`), predicted intent, confidence and whether it was accepted. Unrecognised and low-confidence questions appear under *Review Questions* – they are **never** added to the training data automatically.

Typed commands handled in the browser: `clear` (clears the conversation), `reset` (restarts the chat) and `calendar`.

The **Hybrid question tester** (Admin → ML Overview) shows each of these steps for any question.

## 8. Admin: machine-learning pages (sidebar → *Machine Learning*)

| Page | What you can do |
|---|---|
| **ML Overview** | service online/offline, model loaded, version, accuracy / macro-F1 / weighted-F1, threshold, dataset size; **start training** (approved database examples, starter CSV, or both) with live progress; reload model; **hybrid question tester** |
| **Training Examples** | view, search, filter by intent / status, add, edit, delete, approve / reject, **import CSV** (validated: header, 300 chars, known intents, duplicates, max 1 MB / 5,000 rows) and **export CSV**; per-intent counts |
| **Review Questions** | unrecognised and low-confidence questions with the model's guess; pick the correct intent and **Approve** to add them as approved examples, or dismiss; plus the **prediction log** (time, question, method, intent, confidence, accepted) |
| **Model Evaluation** | real metrics from the last training: accuracy, precision, recall, F1 (macro/weighted), per-intent table, **confusion matrix**, challenge-set results, threshold curve, settings tried, **version history** |
| **Intent Mapping** | per intent: category, default rule, description, on/off |
| **Analytics** (existing page) | now also shows rule vs ML vs secondary vs fallback counts, ML acceptance rate, low-confidence count, confidence distribution, most predicted intents, usage per day and average confidence |

**Retraining workflow:** add/approve examples → ML Overview → *Start training* (source "approved examples") → the service trains in the background, evaluates, applies the quality gate and, only if it passes, activates the new model (the previous one is archived) → check *Model Evaluation*. One job at a time; the browser can only choose from a fixed list (`db`, `csv`, `both`) – no command or path ever comes from the web. If you prefer not to use the button, run `python train_model.py --source db` and press *Reload active model*.

**Adding a new intent** (a new topic): add it to `ml/data/intents.json` and to `ml_intents` (category + default rule), add ≥ 30 varied approved examples, retrain.

## 9. Adding or changing chatbot content (no code needed)

**Add a rule:** Admin → *Chatbot Rules* → *Add rule*
1. Choose a **category**.
2. In **Keywords and phrases**, list many variations separated by commas, e.g.
   `how do i register, registration process, help me register, student registration`
3. Write the **response**. Formatting: `**bold**`, lines starting with `- ` become bullets, `1. ` makes numbered steps, a blank line starts a new paragraph.
4. Optional **live data placeholders** (so dates and contacts stay editable in the database):
   - `{{calendar}}` – all calendar events
   - `{{calendar:exam|break}}` – events whose name contains "exam" or "break"
   - `{{contacts}}` – every department contact
   - `{{contact:Finance}}` – the contact whose name contains "Finance"
   - `{{info:Library Opening Hours}}` – text of a *University Information* entry with that exact title
5. Set **priority** (default 2; higher wins ties; use 10+ for urgent or very specific rules).
6. Save, then use **Test a question** at the bottom of the page to confirm which rule answers.

**Follow-up buttons:** Admin → *Follow-up Options*. The *value* is the message sent when the button is clicked, so a rule must match it.

**Add a new service card:** Admin → *Categories* → add it (name, description, Font Awesome icon such as `fa-solid fa-futbol`). The card sends the category name as its question, so also add a rule whose keywords include that name.

**Dates:** Admin → *Academic Calendar*. **Contacts:** *Department Contacts*. **Texts such as steps, hours, rules, welcome and fallback messages:** *University Information*.

**Improve recognition:** Admin → *Analytics* lists the questions the bot could not recognise, with a *Create rule* button. For wording variations of an existing topic, prefer *Review Questions → Approve* (it teaches the model) over piling up keywords.

> All university details in the seed data are **clearly labelled samples/placeholders** (e.g. `@university.example` emails, "(Sample)" dates). Replace them with official information before real use.

## 10. Testing

| Suite | Command | Covers |
|---|---|---|
| Python (41 tests) | `cd ml`, activate venv, `pip install -r requirements-dev.txt`, `python -m pytest tests -q` | dataset loading/validation, leak-free split, training, artifacts, real metrics, prediction & confidence, invalid messages, missing/corrupt model, Flask endpoints, auth, input limits, quality gate |
| PHP ↔ Flask (50 checks) | `php tests/php_integration_test.php` (MySQL + Flask running; use `C:\xampp\php\php.exe`) | real predictions, high/low confidence, unknown intent, wrong flags, service down, timeout, invalid JSON, HTTP 500/503, wrong token, rule fallback, MySQL response retrieval, context, follow-up buttons, off-topic / small-talk / did-you-mean replies |
| Regression | open the chat and admin pages | rule responses, buttons, context, reset, clear, history, admin CRUD, analytics, security |

The failure scenarios use `tests/stub_ml_service.php`, a test-only fake server; the application itself never uses mock data. Integration tests run inside a database transaction and leave your logs untouched.

## 11. Security features

- Prepared statements (PDO, real prepared statements) everywhere.
- Output escaping with `htmlspecialchars` in PHP; chat text is escaped before formatting in JavaScript; Content-Security-Policy blocks inline scripts.
- Admin: `password_hash` / `password_verify`, hardened session cookies (HttpOnly, SameSite), session ID regeneration on login, 30-minute idle timeout, CSRF tokens on every form, login throttling after 5 failures, secure logout (POST + session destroy), every admin page protected by `require_admin()`.
- Input validation on the API (type, length, JSON).
- ML service: bound to `127.0.0.1`; shared-secret token (constant-time compare) on `/predict`, `/train`, `/reload`; JSON-only, 300-character / 8 KB limits; generic error messages (no stack traces); model path fixed in configuration (no uploads, no paths from requests); training source limited to `csv|db|both`, one job at a time, CSRF-protected admin button; `ml/` is blocked from the web by `.htaccess`, and model files are loaded only from `ml/models/`.
- PHP side: every Flask response is validated (types, ranges, intent whitelist from `ml_intents`) and PHP re-checks the threshold; short cool-down after failures so students never wait; CSV import validated and formula-injection-safe export.
- Privacy: logs store only the normalised question text. No IP address, name or session. E-mails and numbers of 5+ digits are masked.

## 12. Troubleshooting

| Problem | Fix |
|---|---|
| "UniAssist cannot reach its database" | Start MySQL in XAMPP, import `uniassist.sql`, check `config/database.php` |
| Blank page / PHP error | Use XAMPP with PHP 7.4+; check `xampp/apache/logs/error.log` |
| Icons missing | Needs internet (Font Awesome CDN). Or download Font Awesome into `assets/` and change the `<link>` |
| Can't log in | Username `admin`, password `Admin@12345` (case-sensitive). Wait 5 minutes after 5 wrong tries |
| Chat says "could not reach the server" | Apache is not running, or you opened the files directly instead of via `http://localhost/uniassist/` |
| Changes to old chats not showing | Use *Clear* in the chat (history is saved in your browser's local storage) |
| ML Overview says **Offline** / chatbot answers only by rules | Flask is not running: `cd ml`, `venv\Scripts\activate`, `python app.py`. Check `ML_API_URL` / port in `config/ml.php`. Another program on port 5001? use `UNIASSIST_ML_PORT` |
| "ML service rejected the request" | Token mismatch: `ML_API_TOKEN` (config/ml.php) must equal `UNIASSIST_ML_TOKEN` |
| Service runs but "Not trained" / `/predict` returns 503 / "Model file not found" | Run `python train_model.py`, then *Reload active model* |
| `ModuleNotFoundError` (sklearn, flask, pymysql…) | Activate the venv, then `pip install -r requirements.txt` |
| "The model could not be loaded" | Model saved by another scikit-learn version – retrain with the installed version |
| Training: "Cannot connect to MySQL" | Start MySQL; set `UNIASSIST_DB_USER` / `UNIASSIST_DB_PASS` if not root/no password; or train with `--source csv` |
| Training: "Could not read ml_training_examples" | Run migrations 001 and 002 |
| Replies for off-topic / unsure questions look like the old message | Run migration 004; the texts are editable in Admin → University Information → *Chatbot Setting* |
| Migration error near `IF NOT EXISTS` | Plain MySQL 8: remove those words from the `ALTER TABLE` lines of 001 (first run only) |
| Migration 002: "foreign key" warnings | An intent's category is missing in your database (renamed category?). Fix the category name or add the intent in `ml_intents`, then re-run 002 |
| Questions often go to the fallback | Expected for unusual wording: the model must be at least `threshold` confident. Approve such questions under *Review Questions* and retrain. Lowering the threshold gives more ML answers but more mistakes |
| A question gets the wrong topic | Use *Hybrid question tester*, then approve the correct wording as an example (or lower-ranked: add a priority ≥ 10 rule) and retrain |
| Predicted intent "unmapped" in logs | The intent is switched off or missing in *Intent Mapping* |
| Training result "rejected by the quality gate" | The new model was worse than the active one or below 0.70 accuracy/macro-F1; the active model is unchanged. Review the new examples (wrong labels?) |

## 13. Honest limitations

- **Reported performance** (model 1.11, 576 questions the model never saw; split by question so variants of one question can never sit on both sides): **accuracy 90.4 %, macro-F1 0.904, weighted-F1 0.904**. A stricter check – 5-fold grouped cross-validation over the whole dataset, repeated with three seeds – gives **90.2 %**. On a separate set of 64 hand-written challenge questions that are never trained on: 87.5 % (small sample – indicative only). With the threshold of 0.70, 84 % of test questions are answered by the model and **96 % of those are correct**; the rest go to the rules or the "did you mean" reply.
- The starter dataset is the supplied file (1,000 rows = 5 variants of 200 questions; the trainer keeps at most 2 per question, so the extra variants are *not* used, to avoid inflating results) plus about 2,400 hand-written questions in varied wording (`ml/tools/new_examples_v2..v6.py`, `ml/data/extra_examples.csv`). A few mislabelled rows of the supplied file were corrected (`CORRECTIONS` in `ml/tools/build_training_csv.py`). Real student wording will be messier: expect lower accuracy until you add genuine, reviewed questions.
- A confidence score is the model's estimate, **not** a guarantee. The model now has an `out_of_scope` class, but an unrelated question that shares many words with a topic can still be sent to that topic. Rules with priority ≥ 10, or reviewing logs, are the remedy.
- **"Answers all kinds of questions"**: the chatbot answers every question *about the university* from the database, and replies sensibly to everything else (see 5b). It deliberately does not invent answers to arbitrary world-knowledge questions; that would need a generative language model, which the project specification excludes.
- The model chooses a **topic**; it does not understand sub-questions. Inside a topic the most specific rule is found by keywords, otherwise the topic's default rule is shown.
- All university facts in the seed data are sample placeholders.
