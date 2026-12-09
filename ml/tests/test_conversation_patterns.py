"""The small-talk patterns shared with PHP (data/conversation_patterns.json)."""
import json
import re

import config
from services.preprocess import clean_text

CFG = json.loads((config.DATA_DIR / "conversation_patterns.json").read_text(encoding="utf-8"))


def kind(msg):
    t = clean_text(msg)
    if not t or len(t.split()) > 12:
        return ""
    for k in CFG["order"]:
        if re.search(CFG["patterns"][k], t, re.I):
            return k
    return ""


def test_patterns_compile_and_cover_every_kind():
    assert set(CFG["order"]) == set(CFG["patterns"]) == {"goodbye", "not_resolved", "bot_identity", "thanks"}


def test_examples():
    cases = {
        "thank you so much": "thanks", "cheers": "thanks", "goodbye": "goodbye", "that is all for now": "goodbye",
        "i already did that": "not_resolved", "that is not what i asked": "not_resolved",
        "are you a robot": "bot_identity", "how are you": "bot_identity",
    }
    for text, expected in cases.items():
        assert kind(text) == expected, text


def test_real_questions_are_not_small_talk():
    for text in ("how do i pay my fees", "when does registration close", "where is the library"):
        assert kind(text) == "", text
