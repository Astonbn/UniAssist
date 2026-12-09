"""
UniAssist ML service (Flask REST API).

    python app.py          # starts on http://127.0.0.1:5001

Endpoints
    POST /predict       classify a message into an intent              (token required)
    GET  /health        service + model status
    GET  /model-info    version, training date, dataset size, threshold
    GET  /evaluation    stored evaluation metrics (real numbers from training)
    GET  /versions      model version history
    POST /train         start a controlled training job in the background (token required)
    GET  /train-status  progress of the training job
    POST /reload        reload the active model from disk               (token required)

The service only classifies. It never writes answers: PHP looks the answer up in MySQL.
"""
import hmac
import logging
import threading
from datetime import datetime, timezone

from flask import Flask, jsonify, request

import config
from services import dataset_loader, trainer
from services.db import DatabaseUnavailable
from services.predictor import ModelUnavailable, Predictor

log = logging.getLogger("uniassist.ml")


def _json_error(message, status):
    return jsonify({"success": False, "error": message}), status


class TrainingJob:
    """At most one training job at a time; runs in a background thread; reports progress."""

    def __init__(self):
        self._lock = threading.Lock()
        self.state = "idle"   # idle | running | finished | failed
        self.message = ""
        self.started = None
        self.finished = None
        self.lines = []
        self.result = None

    def snapshot(self):
        with self._lock:
            return {"state": self.state, "message": self.message, "started": self.started, "finished": self.finished,
                    "log": self.lines[-25:], "result": self.result}

    def start(self, source, predictor):
        with self._lock:
            if self.state == "running":
                return False
            self.state, self.message, self.lines, self.result = "running", "Training started", [], None
            self.started, self.finished = datetime.now(timezone.utc).isoformat(timespec="seconds"), None
        threading.Thread(target=self._run, args=(source, predictor), daemon=True).start()
        return True

    def _log(self, line):
        with self._lock:
            self.lines.append(line)
        log.info(line)

    def _run(self, source, predictor):
        try:
            out = trainer.run(source=source, notes="trained from the admin dashboard", log=self._log)
            if out["deployed"]:
                predictor.load()
                state, msg = "finished", "Model %s trained and activated." % out["version"]
            else:
                state, msg = "failed", "Model %s was rejected by the quality gate; the active model was not changed." % out["version"]
            result = out
        except (trainer.TrainingError, dataset_loader.DatasetError, DatabaseUnavailable) as exc:
            state, msg, result = "failed", "Training stopped: %s" % exc, None
        except Exception:
            log.exception("Training job crashed")
            state, msg, result = "failed", "Training failed unexpectedly. See logs/training.log on the server.", None
        with self._lock:
            self.state, self.message, self.result = state, msg, result
            self.finished = datetime.now(timezone.utc).isoformat(timespec="seconds")


def create_app(predictor=None):
    app = Flask(__name__)
    app.config["MAX_CONTENT_LENGTH"] = config.MAX_REQUEST_BYTES
    app.config["JSON_SORT_KEYS"] = False
    app.json.sort_keys = False
    predictor = predictor if predictor is not None else Predictor()
    job = TrainingJob()
    app.extensions["predictor"] = predictor
    app.extensions["training_job"] = job

    def authorised():
        if not config.API_TOKEN:
            return True
        sent = request.headers.get("X-UniAssist-Token", "")
        return hmac.compare_digest(sent.encode("utf-8"), config.API_TOKEN.encode("utf-8"))

    @app.after_request
    def headers(resp):
        resp.headers["X-Content-Type-Options"] = "nosniff"
        resp.headers["Cache-Control"] = "no-store"
        return resp

    @app.errorhandler(404)
    def e404(_):
        return _json_error("Not found.", 404)

    @app.errorhandler(405)
    def e405(_):
        return _json_error("Method not allowed.", 405)

    @app.errorhandler(413)
    def e413(_):
        return _json_error("Request too large.", 413)

    @app.errorhandler(Exception)
    def e500(exc):
        log.exception("Unhandled error")
        return _json_error("Internal error.", 500)  # no details are exposed

    @app.get("/health")
    def health():
        thr, _ = predictor.threshold
        return jsonify({
            "success": True,
            "status": "ok" if predictor.available else "degraded",
            "model_loaded": predictor.available,
            "model_available": predictor.available,
            "model_version": predictor.version,
            "threshold": thr,
            "training_state": job.snapshot()["state"],
            "message": None if predictor.available else (predictor.error or "Model not loaded."),
        })

    @app.get("/model-info")
    def model_info():
        meta = predictor.metadata or {}
        thr, src = predictor.threshold
        ev = predictor.evaluation or {}
        return jsonify({
            "success": True,
            "trained": predictor.available,
            "model_version": meta.get("model_version"),
            "trained_at": meta.get("trained_at"),
            "algorithm": meta.get("algorithm"),
            "intent_count": (meta.get("dataset") or {}).get("intent_count"),
            "intents": meta.get("intents"),
            "dataset_size": (meta.get("dataset") or {}).get("rows_used"),
            "dataset": meta.get("dataset"),
            "confidence_threshold": thr,
            "threshold_source": src,
            "evaluation": {"accuracy": ev.get("accuracy"), "macro_f1": (ev.get("macro") or {}).get("f1"),
                           "weighted_f1": (ev.get("weighted") or {}).get("f1")} if ev else None,
            "message": None if predictor.available else predictor.error,
        })

    @app.get("/evaluation")
    def evaluation():
        if not predictor.evaluation:
            return _json_error("No evaluation results yet. Train the model first.", 404)
        out = dict(predictor.evaluation)
        out["success"] = True
        return jsonify(out)

    @app.get("/versions")
    def versions():
        return jsonify({"success": True, "versions": trainer.read_versions()})

    @app.post("/predict")
    def predict():
        if not authorised():
            return _json_error("Unauthorised.", 401)
        data = request.get_json(silent=True)
        if not isinstance(data, dict) or not isinstance(data.get("message"), str):
            return _json_error('A JSON body with a text "message" is required.', 400)
        message = data["message"].strip()
        if message == "":
            return _json_error("The message is empty.", 400)
        if len(message) > config.MAX_MESSAGE_LENGTH:
            return _json_error("The message is too long (maximum %d characters)." % config.MAX_MESSAGE_LENGTH, 400)
        try:
            result = predictor.predict(message)
        except ValueError as exc:
            return _json_error(str(exc), 400)
        except ModelUnavailable:
            return _json_error("The model is not available. Train the model first.", 503)
        except Exception:
            log.exception("Prediction failed")
            return _json_error("Prediction failed.", 500)
        out = {"success": True}
        out.update(result)
        return jsonify(out)

    @app.post("/train")
    def train_endpoint():
        if not authorised():
            return _json_error("Unauthorised.", 401)
        data = request.get_json(silent=True) or {}
        source = data.get("source", "db") if isinstance(data, dict) else "db"
        if source not in ("csv", "db", "both"):      # fixed allow-list: nothing from the request reaches a path or command
            return _json_error("source must be csv, db or both.", 400)
        if not job.start(source, predictor):
            return _json_error("A training job is already running.", 409)
        return jsonify({"success": True, "message": "Training started.", "state": "running"}), 202

    @app.get("/train-status")
    def train_status():
        out = job.snapshot()
        out["success"] = True
        return jsonify(out)

    @app.post("/reload")
    def reload_model():
        if not authorised():
            return _json_error("Unauthorised.", 401)
        ok = predictor.load()
        return jsonify({"success": ok, "model_version": predictor.version, "message": None if ok else predictor.error}), (200 if ok else 503)

    return app


if __name__ == "__main__":
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
    application = create_app()
    p = application.extensions["predictor"]
    if p.available:
        thr, src = p.threshold
        print("Model %s loaded. Confidence threshold %.2f (%s)." % (p.version, thr, src))
    else:
        print("WARNING: no trained model yet (%s). Run: python train_model.py" % p.error)
    if config.API_TOKEN == "change-this-ml-token":
        print("WARNING: the default API token is in use. Set UNIASSIST_ML_TOKEN and ML_API_TOKEN in config/ml.php.")
    print("UniAssist ML service listening on http://%s:%d" % (config.HOST, config.PORT))
    application.run(host=config.HOST, port=config.PORT, debug=False, threaded=True)
