import json

import config
from services import db, trainer


def ev(acc, f1):
    return {"accuracy": acc, "macro": {"f1": f1}, "weighted": {"f1": f1}}


def test_gate_rules():
    assert trainer._passes_gate(ev(0.9, 0.9), None, None) == []
    assert trainer._passes_gate(ev(0.5, 0.9), None, None)                       # accuracy too low
    assert trainer._passes_gate(ev(0.9, 0.5), None, None)                       # macro-F1 too low
    assert trainer._passes_gate(ev(0.8, 0.8), {}, ev(0.95, 0.95))               # clear regression vs the active model
    assert trainer._passes_gate(ev(0.9, 0.9), {}, ev(0.92, 0.92)) == []         # within tolerance


def test_rejected_model_never_replaces_active(trained_dir, monkeypatch):
    before = (trained_dir / config.METADATA_FILE).read_text()
    pipeline = trainer.build_pipeline({"char_features": False, "stop_words": None, "min_df": 1, "C": 1.0})
    meta = json.loads(before)
    meta["model_version"] = "9.9"
    bad_eval = {"accuracy": 0.2, "macro": {"f1": 0.1, "precision": 0.1, "recall": 0.1}, "weighted": {"f1": 0.1}}
    out = trainer.deploy(pipeline, meta, bad_eval, gate=True, log=lambda m: None)
    assert out["deployed"] is False and out["reasons"]
    assert (trained_dir / config.METADATA_FILE).read_text() == before            # active model untouched
    assert not (trained_dir / "staging").exists()
    versions = trainer.read_versions()
    assert versions[-1]["status"] == "rejected" and any(v["status"] == "active" for v in versions)
