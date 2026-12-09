"""Loading, validating and preparing the supervised training dataset."""
import hashlib
import json

import pandas as pd

import config
from services.preprocess import clean_text, group_key


class DatasetError(Exception):
    """Raised when the dataset cannot be used for training."""


def load_intents(path=None):
    """Return (list of intent dicts, set of intent names, {source category name: intent})."""
    with open(path or config.INTENTS_JSON, "r", encoding="utf-8") as fh:
        data = json.load(fh)
    intents = data["intents"]
    return intents, {i["intent"] for i in intents}, data.get("source_category_to_intent", {})


def load_csv(path=None):
    """Read a CSV with columns text,intent[,source]. Raises DatasetError on a missing or malformed file."""
    path = path or config.TRAINING_CSV
    try:
        df = pd.read_csv(path, dtype=str, keep_default_na=False, encoding="utf-8")
    except FileNotFoundError:
        raise DatasetError("Training file not found: %s" % path)
    except Exception as exc:  # malformed CSV
        raise DatasetError("Could not read %s: %s" % (path, exc))
    missing = {"text", "intent"} - set(df.columns)
    if missing:
        raise DatasetError("%s must have the columns text,intent (missing: %s)" % (path, ", ".join(sorted(missing))))
    if "source" not in df.columns:
        df["source"] = "csv"
    return df[["text", "intent", "source"]].copy()


def load_database():
    """Approved training examples from MySQL (ml_training_examples where is_approved = 1)."""
    from services import db  # imported lazily: PyMySQL is only needed for this source
    rows = db.fetch_approved_examples()
    df = pd.DataFrame(rows, columns=["text", "intent", "source"])
    return df


def load_source(source):
    """source: 'csv' | 'db' | 'both'."""
    if source == "csv":
        return load_csv()
    if source == "db":
        return load_database()
    if source == "both":
        return pd.concat([load_csv(), load_database()], ignore_index=True)
    raise DatasetError("Unknown training source '%s' (use csv, db or both)." % source)


def validate(df, valid_intents):
    """Validate a raw dataset. Returns a report dict; report['errors'] non-empty means 'do not train'."""
    errors, warnings = [], []
    report = {"rows_loaded": int(len(df)), "errors": errors, "warnings": warnings}

    if df.empty:
        errors.append("The dataset is empty.")
        return report

    # 1-2. missing values / empty text
    text = df["text"].fillna("").astype(str)
    intent = df["intent"].fillna("").astype(str).str.strip()
    empty_text = text.str.strip() == ""
    empty_intent = intent == ""
    if empty_text.any():
        errors.append("%d row(s) have empty text." % int(empty_text.sum()))
    if empty_intent.any():
        errors.append("%d row(s) have no intent label." % int(empty_intent.sum()))

    # 3. over-long text
    too_long = text.str.len() > config.MAX_TEXT_LENGTH
    if too_long.any():
        errors.append("%d row(s) are longer than %d characters." % (int(too_long.sum()), config.MAX_TEXT_LENGTH))

    # 4. invalid intent labels
    bad = sorted(set(intent[~intent.isin(valid_intents) & ~empty_intent]))
    if bad:
        errors.append("Unknown intent label(s): %s. Allowed: %s" % (", ".join(bad), ", ".join(sorted(valid_intents))))

    ok = ~(empty_text | empty_intent) & ~too_long
    work = pd.DataFrame({"text": text[ok], "intent": intent[ok]})
    work["norm"] = work["text"].map(clean_text)
    work = work[work["norm"] != ""]

    # 5. exact duplicates and conflicting labels
    dup = work.duplicated(subset=["norm", "intent"], keep="first")
    report["exact_duplicates"] = int(dup.sum())
    if dup.any():
        warnings.append("%d exact duplicate row(s) will be ignored." % int(dup.sum()))
    conflicts = work.groupby("norm")["intent"].nunique()
    conflicts = conflicts[conflicts > 1]
    report["conflicting_labels"] = int(len(conflicts))
    if len(conflicts):
        examples = ", ".join('"%s"' % c for c in list(conflicts.index)[:3])
        errors.append("%d question(s) carry more than one intent label (e.g. %s)." % (len(conflicts), examples))

    # near-duplicate template groups with different labels
    work["group"] = work["text"].map(group_key)
    gconf = work.groupby("group")["intent"].nunique()
    gconf = gconf[gconf > 1]
    if len(gconf):
        errors.append("%d question group(s) are labelled with different intents (e.g. \"%s\")." % (len(gconf), list(gconf.index)[0]))

    # 6. distribution per intent (unique question groups, not raw rows)
    uniq = work.drop_duplicates(subset=["group", "intent"])
    counts = uniq["intent"].value_counts().to_dict()
    report["unique_questions_per_intent"] = {k: int(v) for k, v in sorted(counts.items())}
    report["rows_per_intent"] = {k: int(v) for k, v in sorted(work["intent"].value_counts().items())}
    for name in sorted(valid_intents):
        n = counts.get(name, 0)
        if n == 0:
            errors.append("Intent '%s' has no training examples." % name)
        elif n < config.MIN_EXAMPLES_HARD:
            errors.append("Intent '%s' has only %d unique questions (minimum %d)." % (name, n, config.MIN_EXAMPLES_HARD))
        elif n < config.MIN_EXAMPLES_WARN:
            warnings.append("Intent '%s' has only %d unique questions (recommended: %d or more)." % (name, n, config.MIN_EXAMPLES_WARN))
    if counts:
        hi, lo = max(counts.values()), min(counts.values())
        report["imbalance_ratio"] = round(hi / float(lo), 2) if lo else None
        if lo and hi / float(lo) > 3:
            warnings.append("Classes are imbalanced (largest/smallest = %.1f). class_weight='balanced' is used." % (hi / float(lo)))
    report["unique_questions"] = int(len(uniq))
    return report


def prepare(df):
    """Clean a validated dataset: drop exact duplicates, cap near-identical template variants.

    Returns (DataFrame with columns text, intent, source, group) and a dict describing what was dropped.
    """
    info = {"rows_in": int(len(df))}
    d = df.copy()
    d["text"] = d["text"].astype(str).str.strip()
    d["intent"] = d["intent"].astype(str).str.strip()
    d["norm"] = d["text"].map(clean_text)
    d = d[d["norm"] != ""]
    before = len(d)
    d = d.drop_duplicates(subset=["norm", "intent"], keep="first")
    info["exact_duplicates_dropped"] = int(before - len(d))

    d["group"] = d["text"].map(group_key)
    # deterministic order inside a group: shortest (plain) wording first, then a stable hash
    d["_len"] = d["norm"].str.len()
    d["_h"] = d["norm"].map(lambda s: hashlib.md5(s.encode("utf-8")).hexdigest())
    d = d.sort_values(["group", "_len", "_h"], kind="mergesort")
    before = len(d)
    d = d.groupby(["group", "intent"], sort=False).head(config.MAX_VARIANTS_PER_GROUP)
    info["template_variants_dropped"] = int(before - len(d))
    info["rows_out"] = int(len(d))
    info["groups"] = int(d["group"].nunique())
    d = d.sort_values(["intent", "group", "_len"], kind="mergesort").reset_index(drop=True)
    return d[["text", "intent", "source", "group"]], info


def dataset_fingerprint(df):
    """SHA-256 over the sorted (intent, text) pairs: identifies exactly which data trained a model."""
    h = hashlib.sha256()
    for intent, text in sorted(zip(df["intent"], df["text"])):
        h.update(("%s\t%s\n" % (intent, text)).encode("utf-8"))
    return h.hexdigest()
