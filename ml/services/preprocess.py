"""Text preprocessing shared by training and prediction (one implementation, never duplicated)."""
import re

_APOSTROPHES = "'’‘`"
_NON_WORD = re.compile(r"[\W_]+")   # anything that is not a letter or digit (Unicode aware, like the PHP matcher)
_SPACES = re.compile(r"\s+")


def clean_text(text):
    """Lowercase, remove apostrophes, turn other punctuation into spaces, collapse whitespace.

    Deliberately light: no stemming and no stop-word removal here, so words such as
    'when', 'where', 'who' and 'how' (which carry the meaning of a question) are kept.
    """
    if not isinstance(text, str):
        return ""
    text = text.lower()
    for ch in _APOSTROPHES:
        text = text.replace(ch, "")
    text = _NON_WORD.sub(" ", text)
    return _SPACES.sub(" ", text).strip()


_PREFIXES = ("please tell me ", "i would like to know ", "can you explain ")
_SUFFIXES = (" for students", " at the university", " and where to get help", " what should i do", " please")


def group_key(text):
    """Key that is identical for template variants of the same question.

    'Please tell me, how do I register?' and 'How do I register for ...  please' share a key.
    Used (a) to keep variants of one question on the SAME side of a train/test split, which
    prevents data leakage, and (b) to limit how many near-identical variants are trained on.
    """
    t = clean_text(text)
    changed = True
    while changed:
        changed = False
        for p in _PREFIXES:
            if t.startswith(p):
                t = t[len(p):]
                changed = True
        for s in _SUFFIXES:
            if t.endswith(s):
                t = t[: -len(s)]
                changed = True
    return t.strip()
