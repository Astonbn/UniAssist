"""Loads the trained pipeline ONCE and turns a message into an intent prediction (no response text)."""
import json
import threading
from pathlib import Path

import joblib
import numpy as np

import config
from services.preprocess import clean_text


class ModelUnavailable(Exception):
    """No usable trained model (missing, corrupt or incompatible files)."""


class Predictor:
    def __init__(self, models_dir=None):
        # The directory is fixed by configuration - never taken from an API request.
        self.models_dir = Path(models_dir) if models_dir else config.MODELS_DIR
        self._lock = threading.Lock()
        self.pipeline = None
        self.metadata = None
        self.evaluation = None
        self.error = None
        self._vocab = frozenset()
        self.load()

    # ------------------------------------------------------------------ loading
    @property
    def available(self):
        return self.pipeline is not None

    def load(self):
        """(Re)load the active model. Returns True on success; keeps the old model if the new one is broken."""
        pipe_path = self.models_dir / config.PIPELINE_FILE
        meta_path = self.models_dir / config.METADATA_FILE
        eval_path = self.models_dir / config.EVALUATION_FILE
        try:
            if not pipe_path.is_file():
                raise ModelUnavailable("Model file not found. Train the model first (python train_model.py).")
            pipeline = joblib.load(pipe_path)
            if not hasattr(pipeline, "predict_proba") or not hasattr(pipeline, "classes_"):
                raise ModelUnavailable("The model file is not a valid classifier pipeline.")
            metadata = json.loads(meta_path.read_text(encoding="utf-8")) if meta_path.is_file() else {}
            evaluation = json.loads(eval_path.read_text(encoding="utf-8")) if eval_path.is_file() else None
        except ModelUnavailable as exc:
            self._set_error(str(exc))
            return False
        except Exception as exc:  # corrupt file, incompatible scikit-learn version, bad JSON ...
            self._set_error("The model could not be loaded (%s). Retrain the model." % exc.__class__.__name__)
            return False

        vocab = frozenset()
        try:
            feats = pipeline.named_steps["features"]
            word_vec = feats.transformer_list[0][1] if hasattr(feats, "transformer_list") else feats
            vocab = frozenset(word_vec.vocabulary_.keys())
        except Exception:
            pass
        with self._lock:
            self.pipeline, self.metadata, self.evaluation, self.error, self._vocab = pipeline, metadata, evaluation, None, vocab
        return True

    def _set_error(self, message):
        with self._lock:
            if self.pipeline is None:
                self.error = message
            else:  # keep serving the previous working model
                self.error = "Reload failed, still using the previous model: " + message

    # --------------------------------------------------------------- prediction
    @property
    def threshold(self):
        return config.resolve_threshold(self.metadata)

    @property
    def version(self):
        return (self.metadata or {}).get("model_version")

    def predict(self, message, top_k=3):
        """Return a dict with intent, confidence, accepted, top_predictions. Raises ModelUnavailable / ValueError."""
        if not self.available:
            raise ModelUnavailable(self.error or "Model not loaded.")
        if not isinstance(message, str):
            raise ValueError("message must be text")
        cleaned = clean_text(message)
        if cleaned == "":
            raise ValueError("message has no readable text")

        with self._lock:
            pipeline, vocab = self.pipeline, self._vocab
        proba = pipeline.predict_proba([message])[0]
        classes = pipeline.classes_
        order = np.argsort(proba)[::-1][:max(1, top_k)]
        top = [{"intent": str(classes[i]), "confidence": round(float(proba[i]), 4)} for i in order]
        threshold, source = self.threshold

        known = (not vocab) or any(tok in vocab for tok in cleaned.split(" "))
        accepted = bool(top[0]["confidence"] >= threshold and known)
        result = {
            "intent": top[0]["intent"],
            "confidence": top[0]["confidence"],
            "threshold": round(float(threshold), 4),
            "accepted": accepted,
            "model_version": self.version,
            "top_predictions": top,
        }
        if not known:
            result["reason"] = "no_known_terms"
        elif not accepted:
            result["reason"] = "below_threshold"
        return result
