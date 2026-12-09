"""
Train the UniAssist intent classifier (TF-IDF + Logistic Regression).

    python train_model.py                  # train from data/training_data.csv
    python train_model.py --source db      # train from APPROVED examples in MySQL (ml_training_examples)
    python train_model.py --source both    # CSV + approved database examples

Exit codes: 0 = model trained and deployed, 2 = dataset invalid / error, 3 = trained but rejected by the quality gate.
"""
import argparse
import logging
import sys

import config
from services import dataset_loader, trainer
from services.db import DatabaseUnavailable


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--source", choices=["csv", "db", "both"], default="csv")
    ap.add_argument("--notes", default="", help="short note stored with the model version")
    ap.add_argument("--no-gate", action="store_true", help="deploy even if the quality gate fails (first model only!)")
    args = ap.parse_args(argv)

    config.LOG_DIR.mkdir(parents=True, exist_ok=True)
    logging.basicConfig(filename=str(config.LOG_DIR / "training.log"), level=logging.INFO, format="%(asctime)s %(message)s")

    def log(msg):
        print(msg)
        logging.info(msg)

    try:
        out = trainer.run(source=args.source, notes=args.notes, gate=not args.no_gate, log=log)
    except (trainer.TrainingError, dataset_loader.DatasetError, DatabaseUnavailable) as exc:
        log("TRAINING STOPPED: %s" % exc)
        log("The previously active model (if any) was not changed.")
        return 2
    except Exception as exc:  # unexpected: never leave a half-written model behind
        logging.exception("Unexpected training failure")
        log("TRAINING FAILED: %s: %s" % (exc.__class__.__name__, exc))
        log("The previously active model (if any) was not changed. Details: logs/training.log")
        return 2

    print()
    print("Version %s | accuracy %.3f | macro-F1 %.3f | weighted-F1 %.3f | threshold %.2f"
          % (out["version"], out["accuracy"], out["macro_f1"], out["weighted_f1"], out["threshold"]))
    return 0 if out["deployed"] else 3


if __name__ == "__main__":
    sys.exit(main())
