"""
UniAssist ML service - single configuration file.

Every setting can be overridden with an environment variable, so nothing has to be
edited in the source. The confidence threshold lives ONLY here (PHP reads it from
the service's /predict response; it is never duplicated in PHP).
"""
import os
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "data"
MODELS_DIR = BASE_DIR / "models"
STAGING_DIR = MODELS_DIR / "staging"
ARCHIVE_DIR = MODELS_DIR / "archive"
LOG_DIR = BASE_DIR / "logs"

TRAINING_CSV = DATA_DIR / "training_data.csv"
CHALLENGE_CSV = DATA_DIR / "challenge_set.csv"
INTENTS_JSON = DATA_DIR / "intents.json"

PIPELINE_FILE = "classifier_pipeline.joblib"
METADATA_FILE = "model_metadata.json"
EVALUATION_FILE = "evaluation_results.json"
VERSIONS_FILE = "versions.json"


def _env(name, default):
    value = os.environ.get(name)
    return default if value is None or value == "" else value


# ---- Flask service ---------------------------------------------------------
HOST = _env("UNIASSIST_ML_HOST", "127.0.0.1")          # keep 127.0.0.1: the service is for PHP only
PORT = int(_env("UNIASSIST_ML_PORT", "5001"))          # avoids XAMPP's 80 / 443 / 3306
# Shared secret. Must be identical to ML_API_TOKEN in config/ml.php. CHANGE IT.
API_TOKEN = _env("UNIASSIST_ML_TOKEN", "change-this-ml-token")
MAX_MESSAGE_LENGTH = 300
MAX_REQUEST_BYTES = 8 * 1024

# ---- Confidence threshold --------------------------------------------------
# 1) UNIASSIST_ML_THRESHOLD (or the value below) if you set one explicitly;
# 2) otherwise the threshold tuned on validation data during training;
# 3) otherwise DEFAULT_THRESHOLD.
DEFAULT_THRESHOLD = 0.65
CONFIDENCE_THRESHOLD = _env("UNIASSIST_ML_THRESHOLD", "")   # e.g. "0.60"; empty = use tuned value
TARGET_ACCEPTED_ACCURACY = 0.95    # tuning goal: accuracy of the predictions that are accepted
MIN_COVERAGE = 0.50                # tuning guard: accept at least this share of validation questions


def resolve_threshold(metadata=None):
    """Return (threshold, source) for the active model."""
    if CONFIDENCE_THRESHOLD:
        try:
            value = float(CONFIDENCE_THRESHOLD)
            if 0.0 < value < 1.0:
                return value, "configured"
        except ValueError:
            pass
    if metadata and isinstance(metadata.get("tuned_threshold"), (int, float)):
        return float(metadata["tuned_threshold"]), "tuned on validation data"
    return DEFAULT_THRESHOLD, "default"


# ---- Training --------------------------------------------------------------
RANDOM_SEED = 42
N_SPLITS = 5                       # 1 of 5 hash buckets (about 20%) = final test set; the rest = training + cross-validation
MAX_VARIANTS_PER_GROUP = 2         # keeps at most 2 near-identical template variants of one question
MIN_EXAMPLES_HARD = 8              # an intent with fewer unique examples stops training
MIN_EXAMPLES_WARN = 30             # fewer than this gives a warning
MIN_ACCURACY_GATE = 0.70           # a new model must reach these on the unseen test set to be deployed
MIN_MACRO_F1_GATE = 0.70
ALLOWED_REGRESSION = 0.05          # a new model may not be worse than the active one by more than this (macro F1)
MAX_TEXT_LENGTH = 300

# ---- MySQL / MariaDB (only used when training from the database) ----------------
DB_HOST = _env("UNIASSIST_DB_HOST", "127.0.0.1")
DB_PORT = int(_env("UNIASSIST_DB_PORT", "3306"))
DB_NAME = _env("UNIASSIST_DB_NAME", "uniassist_ums")
DB_USER = _env("UNIASSIST_DB_USER", "root")
DB_PASS = _env("UNIASSIST_DB_PASS", "")
