"""Minimal MySQL / MariaDB access for the trainer (reads approved examples, records model versions)."""
import config


class DatabaseUnavailable(Exception):
    pass


def _connect():
    try:
        import pymysql
    except ImportError:
        raise DatabaseUnavailable("PyMySQL is not installed. Run: pip install -r requirements.txt")
    try:
        return pymysql.connect(
            host=config.DB_HOST, port=config.DB_PORT, user=config.DB_USER, password=config.DB_PASS,
            database=config.DB_NAME, charset="utf8mb4", connect_timeout=5, autocommit=True,
        )
    except Exception as exc:
        raise DatabaseUnavailable("Cannot connect to MySQL (%s:%s, database %s): %s"
                                  % (config.DB_HOST, config.DB_PORT, config.DB_NAME, exc.__class__.__name__))


def fetch_approved_examples():
    """Only examples an administrator approved (is_approved = 1) and whose intent is active."""
    conn = _connect()
    try:
        with conn.cursor() as cur:
            cur.execute(
                "SELECT e.text, e.intent, e.source FROM ml_training_examples e "
                "JOIN ml_intents i ON i.intent_name = e.intent AND i.is_active = 1 "
                "WHERE e.is_approved = 1 ORDER BY e.id"
            )
            return [tuple(r) for r in cur.fetchall()]
    except DatabaseUnavailable:
        raise
    except Exception as exc:
        raise DatabaseUnavailable("Could not read ml_training_examples (did you import the ML migration?): %s" % exc.__class__.__name__)
    finally:
        conn.close()


def record_version(meta, evaluation, status):
    """Best-effort: store the version summary in ml_model_versions. Never raises."""
    try:
        conn = _connect()
    except DatabaseUnavailable:
        return False
    try:
        with conn.cursor() as cur:
            if status == "active":
                cur.execute("UPDATE ml_model_versions SET model_status = 'archived' WHERE model_status = 'active'")
            cur.execute(
                "INSERT INTO ml_model_versions (model_version, training_date, dataset_size, intent_count, accuracy, macro_f1, "
                "weighted_f1, confidence_threshold, model_status, notes) VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s)",
                (meta["model_version"], meta["trained_at"][:19].replace("T", " "), meta["dataset"]["rows_used"],
                 meta["dataset"]["intent_count"], evaluation["accuracy"], evaluation["macro"]["f1"],
                 evaluation["weighted"]["f1"], meta.get("tuned_threshold"), status, (meta.get("notes") or "")[:255]),
            )
        return True
    except Exception:
        return False
    finally:
        conn.close()
