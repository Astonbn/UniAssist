import pandas as pd
import pytest

import config
from services import dataset_loader, trainer
from services.preprocess import clean_text, group_key

INTENTS = {"a", "b"}


def make(rows):
    return pd.DataFrame(rows, columns=["text", "intent"])


def many(intent, n, prefix):
    return [("%s question number %d about topic %s" % (prefix, i, "xyz" * (i % 3)), intent) for i in range(n)]


def test_starter_csv_loads_and_validates():
    _, valid, _ = dataset_loader.load_intents()
    df = dataset_loader.load_csv()
    rep = dataset_loader.validate(df, valid)
    assert rep["errors"] == []
    assert set(rep["unique_questions_per_intent"]) == valid
    assert min(rep["unique_questions_per_intent"].values()) >= config.MIN_EXAMPLES_WARN


def test_missing_file_and_bad_columns(tmp_path):
    with pytest.raises(dataset_loader.DatasetError):
        dataset_loader.load_csv(tmp_path / "nope.csv")
    bad = tmp_path / "bad.csv"
    bad.write_text("foo,bar\n1,2\n")
    with pytest.raises(dataset_loader.DatasetError):
        dataset_loader.load_csv(bad)


def test_validation_detects_problems():
    rows = many("a", 12, "alpha") + many("b", 12, "beta")
    assert dataset_loader.validate(make(rows), INTENTS)["errors"] == []
    # empty text / label, unknown intent, too long
    errs = dataset_loader.validate(make(rows + [("", "a"), ("hello there", ""), ("hello again", "zzz"), ("x" * 301, "a")]), INTENTS)["errors"]
    text = " ".join(errs)
    assert "empty text" in text and "no intent label" in text and "Unknown intent" in text and "longer than" in text
    # conflicting labels for the same question
    errs = dataset_loader.validate(make(rows + [("Same question here", "a"), ("same question here?", "b")]), INTENTS)["errors"]
    assert any("more than one intent" in e for e in errs)
    # an intent with too few examples stops training
    errs = dataset_loader.validate(make(many("a", 12, "alpha") + many("b", 3, "beta")), INTENTS)["errors"]
    assert any("only 3 unique" in e for e in errs)
    # empty dataset
    assert dataset_loader.validate(make([]), INTENTS)["errors"]


def test_prepare_removes_duplicates_and_caps_template_variants():
    rows = [("How do I register?", "a"), ("how do i register", "a"),
            ("Please tell me, how do I register?", "a"), ("I would like to know, how do I register?", "a"),
            ("How do I register please?", "a")]
    d, info = dataset_loader.prepare(make(rows).assign(source="t"))
    assert info["exact_duplicates_dropped"] == 1
    assert len(d) == config.MAX_VARIANTS_PER_GROUP and d["group"].nunique() == 1


def test_preprocessing_is_light_and_consistent():
    assert clean_text("  What's   the FEE?!  ") == "whats the fee"
    assert clean_text(None) == ""
    assert "when" in clean_text("When is the deadline?").split()          # question words are kept
    assert group_key("Please tell me, how do I register for the semester?") == group_key("How do I register for the semester please?")


def test_split_is_stable_and_leak_free():
    keys = ["question %d" % i for i in range(300)]
    before = {k: trainer._hash_bucket(k) for k in keys}
    after = {k: trainer._hash_bucket(k) for k in keys + ["brand new question"]}
    assert all(before[k] == after[k] for k in keys)                       # adding data never moves old questions
    share = sum(1 for v in before.values() if v == 0) / float(len(keys))
    assert 0.1 < share < 0.3                                              # about 20% held out


def test_no_group_on_both_sides_for_real_dataset():
    _, valid, _ = dataset_loader.load_intents()
    d, _ = dataset_loader.prepare(dataset_loader.load_csv())
    test_groups = {g for g in d["group"] if trainer._hash_bucket(g) == 0}
    train_groups = {g for g in d["group"] if trainer._hash_bucket(g) != 0}
    assert test_groups and train_groups and not (test_groups & train_groups)
