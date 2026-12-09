"""Writes database/migrations/002_seed_training_examples.sql from data/training_data.csv.
Run from the ml/ folder:  python tools/export_seed_sql.py
(The SQL is generated, not typed by hand, so it always matches the CSV.)"""
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import pandas as pd

import config
from services.preprocess import clean_text

df = pd.read_csv(config.TRAINING_CSV, dtype=str, keep_default_na=False)
out = Path(config.BASE_DIR).parent / "database" / "migrations" / "002_seed_training_examples.sql"


def q(s):
    return "'" + s.replace("\\", "\\\\").replace("'", "''") + "'"


lines = [
    "-- =====================================================================",
    "-- UniAssist  -  MIGRATION 002: starter training examples (generated from ml/data/training_data.csv)",
    "-- Run AFTER 001_hybrid_ml.sql. Safe to run twice (INSERT IGNORE skips questions already stored).",
    "-- All rows are inserted as APPROVED, because they are the reviewed starter dataset.",
    "-- source = user_dataset (supplied with the project) or synthetic_manual (hand-written additions).",
    "-- =====================================================================",
    "SET NAMES utf8mb4;",
]
rows = []
seen = set()
for _, r in df.iterrows():
    n = clean_text(r["text"])
    if n in seen:
        continue
    seen.add(n)
    rows.append("(%s,%s,%s,1,%s)" % (q(r["text"]), q(n), q(r["intent"]), q(r["source"])))
for i in range(0, len(rows), 100):
    lines.append("INSERT IGNORE INTO ml_training_examples (text, text_norm, intent, is_approved, source) VALUES")
    lines.append(",\n".join(rows[i:i + 100]) + ";")
out.write_text("\n".join(lines) + "\n", encoding="utf-8")
print("Wrote %s (%d examples)" % (out, len(rows)))
