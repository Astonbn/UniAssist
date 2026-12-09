"""Shared fixtures. Tests never touch the real model, the real database or the network:
models are trained into a temporary folder from the real starter CSV (with a reduced search grid so it is fast)."""
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import config  # noqa: E402
from services import db, trainer  # noqa: E402

FAST_GRID = {"char_features": [True], "stop_words": [None], "min_df": [1], "C": [20.0]}


@pytest.fixture(scope="session")
def trained_dir(tmp_path_factory):
    """A freshly trained model (real training code, real dataset) in a temp folder."""
    mp = pytest.MonkeyPatch()
    d = tmp_path_factory.mktemp("models")
    mp.setattr(config, "MODELS_DIR", d)
    mp.setattr(config, "STAGING_DIR", d / "staging")
    mp.setattr(config, "ARCHIVE_DIR", d / "archive")
    mp.setattr(trainer, "GRID", FAST_GRID)
    mp.setattr(db, "record_version", lambda *a, **k: False)   # never write to MySQL from tests
    out = trainer.run(source="csv", log=lambda m: None)
    assert out["deployed"], out
    yield d
    mp.undo()


@pytest.fixture()
def predictor(trained_dir):
    from services.predictor import Predictor
    return Predictor(models_dir=trained_dir)
