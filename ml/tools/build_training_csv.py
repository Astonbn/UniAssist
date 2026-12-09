"""Rebuilds data/training_data.csv from the raw files in data/.

  uniassist_dataset_original.csv  columns question,category   (the dataset supplied with the project)
  extra_examples.csv              columns text,intent         (additional hand-written questions)

The challenge set (challenge_set.csv) is NEVER merged: it is kept apart as an independent test.
Run from the ml/ folder:  python tools/build_training_csv.py
"""
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import pandas as pd

import config
from services import dataset_loader
from services.preprocess import clean_text, group_key

_, _, mapping = dataset_loader.load_intents()

orig = pd.read_csv(config.DATA_DIR / "uniassist_dataset_original.csv", dtype=str, keep_default_na=False)
orig = pd.DataFrame({"text": orig["question"], "intent": orig["category"].map(mapping), "source": "user_dataset"})
if orig["intent"].isna().any():
    raise SystemExit("Unmapped category in the original dataset")

# Documented label corrections to the supplied dataset: the intent that clearly matches the question.
CORRECTIONS = {
    "can i speak to student support": "student_support",   # was labelled "General" in the supplied file
    "how do i contact the student affairs office": "department_contacts",   # the supplied file also files "what is the phone number for student affairs" under Department Contacts
    "when are the examination weeks": "examinations",      # supplied file files "when do examinations begin" under Examinations but this under Calendar
}
orig["intent"] = [CORRECTIONS.get(group_key(t), i) for t, i in zip(orig["text"], orig["intent"])]

extra = pd.read_csv(config.DATA_DIR / "extra_examples.csv", dtype=str, keep_default_na=False)
extra["source"] = "synthetic_manual"

# version 2 hand-written questions (tools/new_examples_v2.py)
sys.path.insert(0, str(Path(__file__).resolve().parent))
from new_examples_v2 import DATA as V2
v2_rows = [(line.strip(), intent) for intent, block in V2.items() for line in block.strip().splitlines() if line.strip()]
v2 = pd.DataFrame(v2_rows, columns=["text", "intent"])
v2["source"] = "synthetic_manual_v2"
from new_examples_v3 import DATA as V3
v3 = pd.DataFrame([(l.strip(), i) for i, b in V3.items() for l in b.strip().splitlines() if l.strip()], columns=["text", "intent"])
v3["source"] = "synthetic_manual_v3"
from new_examples_v4 import DATA as V4
v4 = pd.DataFrame([(l.strip(), i) for i, b in V4.items() for l in b.strip().splitlines() if l.strip()], columns=["text", "intent"])
v4["source"] = "synthetic_manual_v4"
from new_examples_v5 import DATA as V5
v5 = pd.DataFrame([(l.strip(), i) for i, b in V5.items() for l in b.strip().splitlines() if l.strip()], columns=["text", "intent"])
v5["source"] = "synthetic_manual_v5"
from new_examples_v6 import DATA as V6
v6 = pd.DataFrame([(l.strip(), "general") for i, b in V6.items() for l in b.strip().splitlines() if l.strip()], columns=["text", "intent"])
v6["source"] = "synthetic_manual_v6"
extra = pd.concat([extra, v2, v3, v4, v5, v6], ignore_index=True)

merged = pd.concat([orig, extra], ignore_index=True)
merged = merged[["text", "intent", "source"]]
merged["_n"] = merged["text"].map(clean_text)
merged = merged.drop_duplicates(subset=["_n"]).drop(columns="_n")

challenge = pd.read_csv(config.CHALLENGE_CSV, dtype=str, keep_default_na=False)
overlap = set(challenge["text"].map(clean_text)) & set(merged["text"].map(clean_text))
if overlap:
    raise SystemExit("Challenge questions also appear in the training data: %s" % sorted(overlap)[:5])

merged.to_csv(config.TRAINING_CSV, index=False, encoding="utf-8")
print("Wrote %s with %d rows" % (config.TRAINING_CSV, len(merged)))
print(merged.groupby(["intent", "source"]).size().unstack(fill_value=0))
