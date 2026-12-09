# UniAssist ML service (TF-IDF + Logistic Regression + Flask)

Full installation and operating instructions are in the project **README.md** (sections 4, 5, 8, 12). This file documents the Python subsystem itself.

## What it does
Classifies a student's message into one of the approved **intents** (topics). It never produces answer text: PHP maps the intent to a category/rule in MySQL and returns the stored answer.

## Quick start (Windows)
```bat
cd C:\xampp\htdocs\uniassist\ml
python -m venv venv
venv\Scripts\activate
pip install -r requirements.txt
python train_model.py
python app.py
```

## Layout
```
app.py              Flask API
train_model.py      command-line training (exit 0 = deployed, 2 = error/invalid data, 3 = rejected by quality gate)
config.py           every setting (port, token, threshold, split, quality gate) - env vars override
services/
  preprocess.py     clean_text() (shared by training and prediction) and group_key() (template-variant key)
  dataset_loader.py load (CSV / MySQL), validate, prepare
  trainer.py        group-aware split -> tuning -> threshold -> evaluation -> quality gate -> safe deploy
  evaluator.py      metrics, confusion matrix, threshold curve
  predictor.py      loads the pipeline once, predict_proba, top-3, accept/reject
  db.py             approved examples from MySQL, model version record
data/
  training_data.csv     text,intent,source  (built by tools/build_training_csv.py)
  challenge_set.csv     hand-written questions NEVER trained on (independent check)
  intents.json          approved intent taxonomy + mapping from the supplied dataset's categories
  uniassist_dataset_original.csv  the supplied dataset, kept unchanged
  extra_examples.csv    hand-written additions (documented as synthetic_manual)
models/               classifier_pipeline.joblib, model_metadata.json, evaluation_results.json, versions.json, archive/
tests/                pytest suite (38 tests)
tools/                build_training_csv.py, export_seed_sql.py
```

## Method (what is and is not done)
- **Pipeline:** `FeatureUnion[TfidfVectorizer(word 1-2-grams, sublinear_tf) (+ optional char 2-4-grams)] -> LogisticRegression(lbfgs, class_weight="balanced", max_iter=3000, fixed seed)` stored as one joblib Pipeline. The vectoriser is fitted only inside `Pipeline.fit` on training rows; Flask never refits it.
- **Preprocessing:** lowercase, drop apostrophes, punctuation to spaces, collapse whitespace. No stemming, no stop-word removal by default (question words matter); stop words are only a *tuned option*.
- **Settings are chosen by testing:** 32 combinations (char n-grams yes/no, stop words, `min_df`, `C`) are compared by 5-fold stratified-group cross-validation **on the training part only**; among near-ties the best-calibrated (lowest log-loss) wins.
- **No leakage:** the supplied 1,000 rows are 5 template variants of each of 200 questions. Variants share a *group key*; a question group goes to the test side by hash (`sha256(seed:group) % 5 == 0`), so variants never straddle the split and adding data never reshuffles old questions. Only 2 variants per group are kept for training, so duplicates do not inflate scores. The test set is used once, for the final report; the threshold is chosen on out-of-fold validation predictions, never on the test set.
- **Threshold:** the lowest value whose accepted-prediction accuracy is ≥ 0.95 with ≥ 50 % coverage on validation predictions (`config.py`), unless overridden with `UNIASSIST_ML_THRESHOLD`. A confidence score is not accuracy.
- **Quality gate:** a new model is deployed only if accuracy and macro-F1 ≥ 0.70 and macro-F1 is not more than 0.05 below the active model; otherwise it is archived as rejected and the active model stays.
- **Metrics are never hard-coded:** the admin pages read `models/evaluation_results.json`.

## API
| Endpoint | Auth | Purpose |
|---|---|---|
| `POST /predict` `{"message": "..."}` | token | intent, confidence, threshold, accepted, model_version, top_predictions (400 empty/too long/not JSON, 401, 413, 503 no model) |
| `GET /health` | – | status, model_loaded, model_version |
| `GET /model-info` | – | version, training date, intents, dataset size, threshold, headline metrics |
| `GET /evaluation` | – | stored evaluation (404 until trained) |
| `GET /versions` | – | version history |
| `POST /train` `{"source": "db"|"csv"|"both"}` | token | background training job (409 if one is running) |
| `GET /train-status` | – | state, message, last log lines |
| `POST /reload` | token | load the active model from disk |

Token header: `X-UniAssist-Token` (see project README, step 4E). The service listens on `127.0.0.1:5001` only.

## Tests
```bat
pip install -r requirements-dev.txt
python -m pytest tests -q
```
Tests train into a temporary folder and never touch the real model or MySQL.
