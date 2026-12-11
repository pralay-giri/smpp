"""SQLite storage for provider metadata, SMS test history, and DLR events."""

import sqlite3
from contextlib import contextmanager
from typing import Iterator

from app.config import settings


def init_db() -> None:
    settings.DATA_DIR.mkdir(parents=True, exist_ok=True)
    with sqlite3.connect(settings.DB_PATH) as conn:
        conn.executescript(
            """
            CREATE TABLE IF NOT EXISTS providers (
                cid TEXT PRIMARY KEY,
                provider_name TEXT NOT NULL,
                host TEXT NOT NULL,
                port INTEGER NOT NULL,
                username TEXT NOT NULL,
                systype TEXT DEFAULT '',
                bind_mode TEXT NOT NULL DEFAULT 'transceiver',
                smpp_version TEXT NOT NULL DEFAULT '3.4',
                submit_throughput INTEGER NOT NULL DEFAULT 10,
                bind_timeout INTEGER NOT NULL DEFAULT 30,
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now'))
            );

            CREATE TABLE IF NOT EXISTS sms_messages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                message_id TEXT,
                cid TEXT NOT NULL,
                sender_id TEXT NOT NULL,
                recipient TEXT NOT NULL,
                content TEXT NOT NULL,
                submit_status TEXT NOT NULL,
                submit_response TEXT,
                submitted_at TEXT NOT NULL DEFAULT (datetime('now'))
            );

            CREATE TABLE IF NOT EXISTS dlr_events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                message_id TEXT,
                recipient TEXT,
                delivery_status TEXT,
                error_code TEXT,
                raw_payload TEXT,
                submitted_at TEXT,
                delivered_at TEXT NOT NULL DEFAULT (datetime('now'))
            );
            """
        )
        conn.commit()


@contextmanager
def get_conn() -> Iterator[sqlite3.Connection]:
    init_db()
    conn = sqlite3.connect(settings.DB_PATH)
    conn.row_factory = sqlite3.Row
    try:
        yield conn
        conn.commit()
    finally:
        conn.close()
