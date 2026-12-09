"""Model evaluation: metrics computed from real predictions on unseen data, plus threshold analysis."""
import numpy as np
from sklearn.metrics import accuracy_score, classification_report, confusion_matrix, precision_recall_fscore_support

import config


def _r(x, n=4):
    return round(float(x), n)


def evaluate(y_true, y_pred, labels):
    """Accuracy, precision, recall, F1 (macro / weighted / per intent) and confusion matrix."""
    y_true, y_pred = list(y_true), list(y_pred)
    p, r, f, s = precision_recall_fscore_support(y_true, y_pred, labels=labels, zero_division=0)
    macro = precision_recall_fscore_support(y_true, y_pred, labels=labels, average="macro", zero_division=0)
    weighted = precision_recall_fscore_support(y_true, y_pred, labels=labels, average="weighted", zero_division=0)
    cm = confusion_matrix(y_true, y_pred, labels=labels)
    return {
        "samples": len(y_true),
        "accuracy": _r(accuracy_score(y_true, y_pred)),
        "macro": {"precision": _r(macro[0]), "recall": _r(macro[1]), "f1": _r(macro[2])},
        "weighted": {"precision": _r(weighted[0]), "recall": _r(weighted[1]), "f1": _r(weighted[2])},
        "per_intent": {
            lab: {"precision": _r(p[i]), "recall": _r(r[i]), "f1": _r(f[i]), "support": int(s[i])}
            for i, lab in enumerate(labels)
        },
        "confusion_matrix": {"labels": list(labels), "matrix": cm.tolist()},
        "classification_report": classification_report(y_true, y_pred, labels=labels, zero_division=0),
    }


def threshold_curve(proba, y_true, classes, start=0.30, stop=0.95, step=0.01):
    """For each candidate threshold: share of questions accepted (coverage) and accuracy of the accepted ones.

    `proba` must come from data the model did NOT train on (cross-validation or a held-out set).
    """
    classes = np.asarray(classes)
    top = proba.max(axis=1)
    pred = classes[proba.argmax(axis=1)]
    y_true = np.asarray(list(y_true))
    rows = []
    t = start
    while t <= stop + 1e-9:
        mask = top >= t
        n = int(mask.sum())
        acc = float((pred[mask] == y_true[mask]).mean()) if n else None
        rows.append({"threshold": _r(t, 2), "coverage": _r(n / float(len(top))), "accepted_accuracy": _r(acc) if acc is not None else None})
        t += step
    return rows


def choose_threshold(curve):
    """Lowest threshold whose accepted predictions reach TARGET_ACCEPTED_ACCURACY while still covering
    at least MIN_COVERAGE of the validation questions. Returns (threshold, reason)."""
    for row in curve:
        if row["accepted_accuracy"] is not None and row["coverage"] >= config.MIN_COVERAGE \
                and row["accepted_accuracy"] >= config.TARGET_ACCEPTED_ACCURACY:
            return row["threshold"], "lowest threshold with accepted accuracy >= %.2f and coverage >= %.2f on validation data" % (
                config.TARGET_ACCEPTED_ACCURACY, config.MIN_COVERAGE)
    # target not reachable: take the threshold with the best accepted accuracy that keeps the minimum coverage
    ok = [r for r in curve if r["accepted_accuracy"] is not None and r["coverage"] >= config.MIN_COVERAGE]
    if ok:
        best = max(ok, key=lambda r: (r["accepted_accuracy"], -r["threshold"]))
        return best["threshold"], "target accuracy not reachable; best accepted accuracy with coverage >= %.2f" % config.MIN_COVERAGE
    return config.DEFAULT_THRESHOLD, "default (validation data too small to tune)"


def at_threshold(proba, y_true, classes, threshold):
    """Coverage and accepted-accuracy on a labelled set at one threshold."""
    classes = np.asarray(classes)
    top = proba.max(axis=1)
    pred = classes[proba.argmax(axis=1)]
    y_true = np.asarray(list(y_true))
    mask = top >= threshold
    n = int(mask.sum())
    return {
        "threshold": _r(threshold, 3),
        "samples": int(len(top)),
        "accepted": n,
        "coverage": _r(n / float(len(top))) if len(top) else 0.0,
        "accepted_accuracy": _r((pred[mask] == y_true[mask]).mean()) if n else None,
        "mean_confidence_correct": _r(top[pred == y_true].mean()) if (pred == y_true).any() else None,
        "mean_confidence_wrong": _r(top[pred != y_true].mean()) if (pred != y_true).any() else None,
    }
