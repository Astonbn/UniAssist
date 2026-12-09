import json
import shutil

import pytest

import config
from services.predictor import ModelUnavailable, Predictor


def test_training_artifacts_and_real_metrics(trained_dir):
    for name in (config.PIPELINE_FILE, config.METADATA_FILE, config.EVALUATION_FILE, config.VERSIONS_FILE):
        assert (trained_dir / name).is_file()
    ev = json.loads((trained_dir / config.EVALUATION_FILE).read_text())
    meta = json.loads((trained_dir / config.METADATA_FILE).read_text())
    assert 0.5 < ev["accuracy"] <= 1.0 and ev["samples"] > 50
    assert set(ev["per_intent"]) == set(meta["intents"])
    assert sum(sum(r) for r in ev["confusion_matrix"]["matrix"]) == ev["samples"]
    assert meta["dataset"]["train_rows"] + meta["dataset"]["test_rows"] == meta["dataset"]["rows_used"]
    assert "TF-IDF" in meta["algorithm"] and "LogisticRegression" in meta["algorithm"]


def test_pipeline_contains_tfidf_and_logistic_regression(predictor):
    from sklearn.linear_model import LogisticRegression
    assert isinstance(predictor.pipeline.named_steps["clf"], LogisticRegression)
    assert "features" in predictor.pipeline.named_steps


@pytest.mark.parametrize("msg,intent", [
    ("How do I register for the semester?", "registration"),
    ("how much are the tuition fees", "tuition_fees"),
    ("what time does the library close", "library_services"),
    ("where is the examination timetable", "examinations"),
])
def test_prediction_intent_and_probabilities(predictor, msg, intent):
    r = predictor.predict(msg)
    assert r["intent"] == intent
    assert 0.0 <= r["confidence"] <= 1.0
    assert len(r["top_predictions"]) == 3
    confs = [t["confidence"] for t in r["top_predictions"]]
    assert confs == sorted(confs, reverse=True) and r["top_predictions"][0]["confidence"] == r["confidence"]
    assert r["accepted"] == (r["confidence"] >= r["threshold"])


def test_all_probabilities_sum_to_one(predictor):
    p = predictor.pipeline.predict_proba(["can i pay my fees late"])[0]
    assert abs(p.sum() - 1.0) < 1e-6


def test_unknown_words_are_never_accepted(predictor):
    r = predictor.predict("qwertyuiop asdfghjkl zxcvbnm")
    assert r["accepted"] is False


def test_invalid_messages(predictor):
    for bad in ("", "   ", "?!?!", None, 42):
        with pytest.raises(ValueError):
            predictor.predict(bad)


def test_missing_model(tmp_path):
    p = Predictor(models_dir=tmp_path)
    assert not p.available and "Train" in p.error
    with pytest.raises(ModelUnavailable):
        p.predict("hello")


def test_corrupt_model_file(tmp_path):
    (tmp_path / config.PIPELINE_FILE).write_bytes(b"this is not a model")
    p = Predictor(models_dir=tmp_path)
    assert not p.available and "could not be loaded" in p.error


def test_failed_reload_keeps_working_model(trained_dir, tmp_path):
    d = tmp_path / "m"
    shutil.copytree(trained_dir, d)
    p = Predictor(models_dir=d)
    assert p.available
    (d / config.PIPELINE_FILE).write_bytes(b"broken")
    assert p.load() is False
    assert p.available and p.predict("how do i register")["intent"] == "registration"


def test_threshold_resolution(monkeypatch):
    monkeypatch.setattr(config, "CONFIDENCE_THRESHOLD", "")
    assert config.resolve_threshold({"tuned_threshold": 0.77}) == (0.77, "tuned on validation data")
    assert config.resolve_threshold(None) == (config.DEFAULT_THRESHOLD, "default")
    monkeypatch.setattr(config, "CONFIDENCE_THRESHOLD", "0.5")
    assert config.resolve_threshold({"tuned_threshold": 0.77}) == (0.5, "configured")
    monkeypatch.setattr(config, "CONFIDENCE_THRESHOLD", "7")      # out of range: ignored
    assert config.resolve_threshold({"tuned_threshold": 0.77})[0] == 0.77
