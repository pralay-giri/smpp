"""MySQL storage for provider metadata, SMS history, and DLR events."""

from contextlib import contextmanager
from typing import Iterator

import pymysql
from pymysql.cursors import DictCursor

from app.config import settings

_SCHEMA_INITIALIZED = False


def _connect() -> pymysql.connections.Connection:
    return pymysql.connect(
        host=settings.MYSQL_HOST,
        port=settings.MYSQL_PORT,
        user=settings.MYSQL_USER,
        password=settings.MYSQL_PASSWORD,
        database=settings.MYSQL_DATABASE,
        charset="utf8mb4",
        cursorclass=DictCursor,
        autocommit=False,
    )


def init_db() -> None:
    global _SCHEMA_INITIALIZED
    if _SCHEMA_INITIALIZED:
        return
    conn = _connect()
    try:
        with conn.cursor() as cur:
            cur.execute(
                """
                CREATE TABLE IF NOT EXISTS providers (
                    cid VARCHAR(64) PRIMARY KEY,
                    provider_name VARCHAR(128) NOT NULL,
                    host VARCHAR(255) NOT NULL,
                    port INT NOT NULL,
                    username VARCHAR(128) NOT NULL,
                    systype VARCHAR(64) DEFAULT '',
                    bind_mode VARCHAR(32) NOT NULL DEFAULT 'transceiver',
                    default_sender_id VARCHAR(32) DEFAULT '',
                    smpp_version VARCHAR(16) NOT NULL DEFAULT '3.4',
                    submit_throughput INT NOT NULL DEFAULT 10,
                    bind_timeout INT NOT NULL DEFAULT 30,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                """
            )
            cur.execute(
                """
                CREATE TABLE IF NOT EXISTS sms_messages (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    message_id VARCHAR(128),
                    cid VARCHAR(64) NOT NULL,
                    sender_id VARCHAR(32) NOT NULL,
                    recipient VARCHAR(32) NOT NULL,
                    content TEXT NOT NULL,
                    submit_status VARCHAR(32) NOT NULL,
                    submit_response TEXT,
                    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_sms_msgid (message_id),
                    INDEX idx_sms_cid (cid)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                """
            )
            cur.execute(
                """
                CREATE TABLE IF NOT EXISTS dlr_events (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    message_id VARCHAR(128),
                    recipient VARCHAR(32),
                    delivery_status VARCHAR(32),
                    error_code VARCHAR(32),
                    raw_payload TEXT,
                    submitted_at VARCHAR(64),
                    delivered_at VARCHAR(64),
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_dlr_msgid (message_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                """
            )
            cur.execute("SHOW COLUMNS FROM providers LIKE 'default_sender_id'")
            if not cur.fetchone():
                cur.execute("ALTER TABLE providers ADD COLUMN default_sender_id VARCHAR(32) DEFAULT '' AFTER bind_mode")
        conn.commit()
        _SCHEMA_INITIALIZED = True
    finally:
        conn.close()


@contextmanager
def get_conn() -> Iterator[pymysql.connections.Connection]:
    init_db()
    conn = _connect()
    try:
        yield conn
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()
