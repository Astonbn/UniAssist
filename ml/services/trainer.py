"""Training pipeline: validate -> split (group-aware) -> tune -> evaluate -> gate -> deploy.

Used by train_model.py (command line) and by the Flask /train endpoint (administrator button).
Design rules:
  * the TF-IDF vectoriser is fitted inside a scikit-learn Pipeline, only on training data;
  * template variants of one question never sit on both sides of a split (no leakage);
  * the test set is never used for fitting, tuning or choosing the confidence threshold;
  * a new model replaces the active one only if it passes a quality gate.
"""
import hashlib
import itertools
import json
import os
import shutil
import warnings
from datetime import datetime, timezone
from pathlib import Path

import joblib
import numpy as np
import pandas as pd
import sklearn
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import log_loss
from sklearn.model_selection import StratifiedGroupKFold, cross_val_predict, cross_validate
from sklearn.pipeline import FeatureUnion, Pipeline

import config
from services import dataset_loader, evaluator
from services.preprocess import clean_text


class TrainingError(Exception):
    def __init__(self, message, report=None):
        super().__init__(message)
        self.report = report


GRID = {
    "char_features": [False, True],
    "stop_words": [None, "english"],
    "min_df": [1, 2],
    "C": [1.0, 5.0, 20.0, 50.0],
}


def build_pipeline(params, seed=config.RANDOM_SEED):
    word = TfidfVectorizer(
        preprocessor=clean_text, analyzer="word", ngram_range=(1, 2),
        min_df=params["min_df"], sublinear_tf=True, stop_words=params["stop_words"],
    )
    parts = [("word", word)]
    if params["char_features"]:
        parts.append(("char", TfidfVectorizer(preprocessor=clean_text, analyzer="char_wb", ngram_range=(2, 4), min_df=2, sublinear_tf=True)))
    clf = LogisticRegression(C=params["C"], max_iter=3000, solver="lbfgs", class_weight="balanced", random_state=seed)
    return Pipeline([("features", FeatureUnion(parts)), ("clf", clf)])


def _hash_bucket(group):
    """Deterministic bucket 0..N_SPLITS-1 for a question group (bucket 0 = held-out test set)."""
    digest = hashlib.sha256(("%d:%s" % (config.RANDOM_SEED, group)).encode("utf-8")).hexdigest()
    return int(digest[:12], 16) % config.N_SPLITS


def _now():
    return datetime.now(timezone.utc).replace(microsecond=0)


def read_versions():
    path = config.MODELS_DIR / config.VERSIONS_FILE
    if path.is_file():
        try:
            return json.loads(path.read_text(encoding="utf-8"))
        except Exception:
            return []
    return []


def _write_json(path, data):
    path.write_text(json.dumps(data, indent=2, ensure_ascii=False), encoding="utf-8")


def _next_version():
    return "1.%d" % (len(read_versions()) + 1)


def train(source="csv", notes="", log=print):
    """Run the full training + evaluation and return (pipeline, metadata, evaluation). Nothing is deployed here."""
    warnings.filterwarnings("ignore")
    intents, valid, _ = dataset_loader.load_intents()

    log("1/7 Loading dataset (source: %s)" % source)
    raw = dataset_loader.load_source(source)
    log("2/7 Validating %d rows" % len(raw))
    report = dataset_loader.validate(raw, valid)
    for w in report["warnings"]:
        log("    warning: " + w)
    if report["errors"]:
        for e in report["errors"]:
            log("    ERROR: " + e)
        raise TrainingError("Dataset validation failed: " + " | ".join(report["errors"]), report)

    data, prep = dataset_loader.prepare(raw)
    log("    %d rows after cleaning (%d exact duplicates and %d template variants dropped); %d distinct questions"
        % (prep["rows_out"], prep["exact_duplicates_dropped"], prep["template_variants_dropped"], prep["groups"]))

    labels = sorted(data["intent"].unique())
    X, y, groups = data["text"].values, data["intent"].values, data["group"].values

    log("3/7 Splitting (stable group-aware split, seed %d)" % config.RANDOM_SEED)
    # Each distinct question (group) goes to the test side by a hash of its text: adding or removing other
    # examples never moves an existing question between train and test, so metrics of different model
    # versions stay comparable, and variants of one question can never straddle the split (no leakage).
    in_test = np.array([_hash_bucket(g) == 0 for g in groups])
    train_idx, test_idx = np.where(~in_test)[0], np.where(in_test)[0]
    Xtr, ytr, gtr = X[train_idx], y[train_idx], groups[train_idx]
    Xte, yte = X[test_idx], y[test_idx]
    if set(groups[train_idx]) & set(groups[test_idx]):  # defensive: must never happen
        raise TrainingError("Data leakage detected between training and test sets.")
    missing = sorted(set(labels) - set(yte))
    if missing:
        log("    warning: no test examples for: " + ", ".join(missing))
    log("    training rows: %d, unseen test rows: %d" % (len(Xtr), len(Xte)))

    log("4/7 Tuning on the training split only (%d-fold group cross-validation)" % config.N_SPLITS)
    cv = StratifiedGroupKFold(n_splits=config.N_SPLITS, shuffle=True, random_state=config.RANDOM_SEED)
    folds = list(cv.split(Xtr, ytr, gtr))
    results = []
    keys = list(GRID.keys())
    for combo in itertools.product(*[GRID[k] for k in keys]):
        params = dict(zip(keys, combo))
        scores = cross_validate(build_pipeline(params), Xtr, ytr, cv=folds, scoring={"f1": "f1_macro", "acc": "accuracy"})
        results.append({
            "params": params,
            "cv_macro_f1": round(float(scores["test_f1"].mean()), 4),
            "cv_macro_f1_std": round(float(scores["test_f1"].std()), 4),
            "cv_accuracy": round(float(scores["test_acc"].mean()), 4),
        })
    # Candidates within 0.01 macro-F1 of the best are treated as equally accurate; among them the one whose
    # probabilities are best (lowest out-of-fold log-loss) wins, because the confidence threshold relies on them.
    results.sort(key=lambda r: (-r["cv_macro_f1"], r["params"]["char_features"], r["params"]["C"]))
    top_score = results[0]["cv_macro_f1"]
    contenders = [r for r in results if r["cv_macro_f1"] >= top_score - 0.01][:8]
    for r in contenders:
        p_oof = cross_val_predict(build_pipeline(r["params"]), Xtr, ytr, cv=folds, method="predict_proba")
        r["cv_log_loss"] = round(float(log_loss(ytr, p_oof, labels=labels)), 4)
    best = min(contenders, key=lambda r: r["cv_log_loss"])
    log("    best settings: %s  (cv macro-F1 %.3f +/- %.3f)" % (best["params"], best["cv_macro_f1"], best["cv_macro_f1_std"]))

    log("5/7 Choosing the confidence threshold on validation (out-of-fold) predictions")
    oof = cross_val_predict(build_pipeline(best["params"]), Xtr, ytr, cv=folds, method="predict_proba")
    curve = evaluator.threshold_curve(oof, ytr, labels)
    threshold, reason = evaluator.choose_threshold(curve)
    log("    threshold %.2f  (%s)" % (threshold, reason))

    log("6/7 Fitting the final pipeline on the training split and evaluating on unseen test data")
    pipeline = build_pipeline(best["params"])
    pipeline.fit(Xtr, ytr)
    pred = pipeline.predict(Xte)
    ev = evaluator.evaluate(yte, pred, labels)
    ev["at_threshold"] = evaluator.at_threshold(pipeline.predict_proba(Xte), yte, pipeline.classes_, threshold)

    # Independent challenge set (hand-written, never trained on)
    challenge = None
    if config.CHALLENGE_CSV.is_file():
        ch = pd.read_csv(config.CHALLENGE_CSV, dtype=str, keep_default_na=False)
        known = set(clean_text(t) for t in data["text"])
        ch["leaked"] = ch["text"].map(lambda t: clean_text(t) in known)
        ch = ch[~ch["leaked"] & ch["intent"].isin(labels)]
        if len(ch):
            cp = pipeline.predict(ch["text"].values)
            cev = evaluator.evaluate(ch["intent"].values, cp, labels)
            cev["at_threshold"] = evaluator.at_threshold(pipeline.predict_proba(ch["text"].values), ch["intent"].values, pipeline.classes_, threshold)
            challenge = cev
            log("    challenge set (%d hand-written questions never used for training): accuracy %.3f" % (len(ch), cev["accuracy"]))

    log("    unseen test accuracy %.3f | macro-F1 %.3f | weighted-F1 %.3f" % (ev["accuracy"], ev["macro"]["f1"], ev["weighted"]["f1"]))

    version = _next_version()
    trained_at = _now().isoformat().replace("+00:00", "Z")
    meta = {
        "model_version": version,
        "trained_at": trained_at,
        "algorithm": "TF-IDF (word 1-2 grams%s) + LogisticRegression" % (" + char 2-4 grams" if best["params"]["char_features"] else ""),
        "parameters": best["params"],
        "logistic_regression": {"C": best["params"]["C"], "solver": "lbfgs", "max_iter": 3000, "class_weight": "balanced"},
        "random_seed": config.RANDOM_SEED,
        "intents": labels,
        "tuned_threshold": threshold,
        "threshold_reason": reason,
        "dataset": {
            "source": source,
            "rows_loaded": report["rows_loaded"],
            "rows_used": prep["rows_out"],
            "distinct_questions": prep["groups"],
            "intent_count": len(labels),
            "train_rows": int(len(Xtr)),
            "test_rows": int(len(Xte)),
            "exact_duplicates_dropped": prep["exact_duplicates_dropped"],
            "template_variants_dropped": prep["template_variants_dropped"],
            "rows_per_intent": {k: int(v) for k, v in data["intent"].value_counts().sort_index().items()},
            "sources": {k: int(v) for k, v in data["source"].value_counts().items()},
            "warnings": report["warnings"],
            "fingerprint_sha256": dataset_loader.dataset_fingerprint(data),
        },
        "libraries": {"scikit-learn": sklearn.__version__, "numpy": np.__version__, "pandas": pd.__version__},
        "notes": notes,
    }
    evaluation = dict(ev)
    evaluation.update({
        "model_version": version,
        "evaluated_at": trained_at,
        "test_set": "group-disjoint hold-out (%d%% of distinct questions), never used for fitting or tuning" % int(100 / config.N_SPLITS),
        "tuning": {"folds": config.N_SPLITS, "candidates": results[:10], "candidates_tried": len(results), "selected": best},
        "threshold_curve": curve,
        "threshold_selection": {"value": threshold, "reason": reason, "based_on": "out-of-fold predictions on the training split"},
        "challenge_set": challenge,
        "limitations": [
            "The built-in dataset is largely synthetic (templated and hand-written); real student wording will differ.",
            "Scores are measured on questions similar in style to the training data; expect lower accuracy on unseen phrasing.",
            "Model confidence is a probability estimate, not a guarantee of correctness.",
        ],
    })
    return pipeline, meta, evaluation


def _passes_gate(evaluation, active_meta, active_eval):
    reasons = []
    if evaluation["accuracy"] < config.MIN_ACCURACY_GATE:
        reasons.append("test accuracy %.3f is below the minimum %.2f" % (evaluation["accuracy"], config.MIN_ACCURACY_GATE))
    if evaluation["macro"]["f1"] < config.MIN_MACRO_F1_GATE:
        reasons.append("macro-F1 %.3f is below the minimum %.2f" % (evaluation["macro"]["f1"], config.MIN_MACRO_F1_GATE))
    if active_eval and "macro" in active_eval:
        prev = active_eval["macro"]["f1"]
        if evaluation["macro"]["f1"] < prev - config.ALLOWED_REGRESSION:
            reasons.append("macro-F1 %.3f is more than %.2f worse than the active model (%.3f)" % (evaluation["macro"]["f1"], config.ALLOWED_REGRESSION, prev))
    return reasons


def _atomic_copy(src, dst):
    tmp = Path(str(dst) + ".tmp")
    shutil.copyfile(src, tmp)
    os.replace(tmp, dst)


def deploy(pipeline, meta, evaluation, gate=True, log=print):
    """Save the candidate to staging, apply the quality gate and (only if it passes) make it the active model."""
    from services import db

    config.MODELS_DIR.mkdir(parents=True, exist_ok=True)
    stage = config.STAGING_DIR
    if stage.exists():
        shutil.rmtree(stage)
    stage.mkdir(parents=True)

    joblib.dump(pipeline, stage / config.PIPELINE_FILE)
    _write_json(stage / config.METADATA_FILE, meta)
    _write_json(stage / config.EVALUATION_FILE, evaluation)

    active_meta, active_eval = None, None
    mp, ep = config.MODELS_DIR / config.METADATA_FILE, config.MODELS_DIR / config.EVALUATION_FILE
    if (config.MODELS_DIR / config.PIPELINE_FILE).is_file() and mp.is_file():
        try:
            active_meta = json.loads(mp.read_text(encoding="utf-8"))
            active_eval = json.loads(ep.read_text(encoding="utf-8")) if ep.is_file() else None
        except Exception:
            active_meta = active_eval = None

    reasons = _passes_gate(evaluation, active_meta, active_eval) if gate else []
    entry = {
        "model_version": meta["model_version"], "trained_at": meta["trained_at"], "dataset_size": meta["dataset"]["rows_used"],
        "intent_count": meta["dataset"]["intent_count"], "accuracy": evaluation["accuracy"],
        "macro_f1": evaluation["macro"]["f1"], "weighted_f1": evaluation["weighted"]["f1"],
        "threshold": meta["tuned_threshold"], "notes": meta.get("notes", ""),
    }
    versions = read_versions()

    if reasons:
        log("7/7 Candidate REJECTED by the quality gate - the active model was not changed:")
        for r in reasons:
            log("    - " + r)
        rej = config.ARCHIVE_DIR / ("%s-rejected" % meta["model_version"])
        rej.mkdir(parents=True, exist_ok=True)
        _write_json(rej / config.METADATA_FILE, meta)
        _write_json(rej / config.EVALUATION_FILE, evaluation)
        shutil.rmtree(stage, ignore_errors=True)
        entry.update({"status": "rejected", "reasons": reasons})
        versions.append(entry)
        _write_json(config.MODELS_DIR / config.VERSIONS_FILE, versions)
        db.record_version(meta, evaluation, "rejected")
        return {"deployed": False, "version": meta["model_version"], "reasons": reasons}

    # keep the previous model so it can be restored by hand
    if active_meta:
        arc = config.ARCHIVE_DIR / ("%s" % active_meta.get("model_version", "previous"))
        arc.mkdir(parents=True, exist_ok=True)
        for name in (config.PIPELINE_FILE, config.METADATA_FILE, config.EVALUATION_FILE):
            f = config.MODELS_DIR / name
            if f.is_file():
                shutil.copyfile(f, arc / name)
    for name in (config.PIPELINE_FILE, config.METADATA_FILE, config.EVALUATION_FILE):
        _atomic_copy(stage / name, config.MODELS_DIR / name)
    shutil.rmtree(stage, ignore_errors=True)

    for v in versions:
        if v.get("status") == "active":
            v["status"] = "archived"
    entry["status"] = "active"
    versions.append(entry)
    _write_json(config.MODELS_DIR / config.VERSIONS_FILE, versions)
    db.record_version(meta, evaluation, "active")
    log("7/7 Model %s saved to %s and set as the active model." % (meta["model_version"], config.MODELS_DIR))
    return {"deployed": True, "version": meta["model_version"], "reasons": []}


def run(source="csv", notes="", gate=True, log=print):
    pipeline, meta, evaluation = train(source=source, notes=notes, log=log)
    outcome = deploy(pipeline, meta, evaluation, gate=gate, log=log)
    outcome.update({"accuracy": evaluation["accuracy"], "macro_f1": evaluation["macro"]["f1"],
                    "weighted_f1": evaluation["weighted"]["f1"], "threshold": meta["tuned_threshold"],
                    "dataset_size": meta["dataset"]["rows_used"]})
    return outcome
