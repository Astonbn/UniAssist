import pytest

import config
from app import create_app
from services.predictor import Predictor

TOKEN = "test-token"
H = {"X-UniAssist-Token": TOKEN}


@pytest.fixture()
def client(predictor, monkeypatch):
    monkeypatch.setattr(config, "API_TOKEN", TOKEN)
    return create_app(predictor).test_client()


@pytest.fixture()
def empty_client(tmp_path, monkeypatch):
    monkeypatch.setattr(config, "API_TOKEN", TOKEN)
    return create_app(Predictor(models_dir=tmp_path)).test_client()


def test_health(client):
    r = client.get("/health").get_json()
    assert r["success"] and r["status"] == "ok" and r["model_loaded"] and r["model_version"]


def test_model_info(client):
    r = client.get("/model-info").get_json()
    assert r["trained"] and r["intent_count"] == 11 and r["dataset_size"] > 100 and 0 < r["confidence_threshold"] < 1
    assert r["evaluation"]["accuracy"] > 0.5


def test_evaluation_endpoint(client):
    r = client.get("/evaluation").get_json()
    assert r["success"] and "confusion_matrix" in r and "per_intent" in r


def test_predict_ok(client):
    r = client.post("/predict", json={"message": "How do I register for my semester?"}, headers=H)
    d = r.get_json()
    assert r.status_code == 200 and d["success"] and d["intent"] == "registration"
    assert set(d) >= {"intent", "confidence", "threshold", "accepted", "model_version", "top_predictions"}


@pytest.mark.parametrize("body", [{}, {"message": ""}, {"message": "   "}, {"message": 5}, {"message": ["a"]}, {"message": "x" * 301}, {"message": "???"}])
def test_predict_rejects_bad_input(client, body):
    r = client.post("/predict", json=body, headers=H)
    assert r.status_code == 400 and r.get_json()["success"] is False


def test_predict_rejects_non_json_and_oversize(client):
    assert client.post("/predict", data="message=hi", headers=H).status_code == 400
    assert client.post("/predict", data="x" * 20000, headers={**H, "Content-Type": "application/json"}).status_code == 413


def test_token_required(client):
    assert client.post("/predict", json={"message": "hello"}).status_code == 401
    assert client.post("/predict", json={"message": "hello"}, headers={"X-UniAssist-Token": "wrong"}).status_code == 401
    assert client.post("/train", json={"source": "csv"}).status_code == 401
    assert client.post("/reload").status_code == 401


def test_errors_are_json_and_generic(client):
    assert client.get("/nope").get_json()["success"] is False
    r = client.get("/predict")
    assert r.status_code == 405 and r.get_json()["success"] is False


def test_missing_model_is_reported_not_crashed(empty_client):
    h = empty_client.get("/health").get_json()
    assert h["status"] == "degraded" and h["model_loaded"] is False
    assert empty_client.post("/predict", json={"message": "hello"}, headers=H).status_code == 503
    assert empty_client.get("/evaluation").status_code == 404
    assert empty_client.get("/model-info").get_json()["trained"] is False


def test_train_endpoint_allow_list(client):
    for bad in ({"source": "../../etc/passwd"}, {"source": "rm -rf /"}, {"source": 5}):
        assert client.post("/train", json=bad, headers=H).status_code == 400
    assert client.get("/train-status").get_json()["state"] in ("idle", "running", "finished", "failed")
