"""Parse, redact, and store SMPP PDU payloads (bind, unbind, submit_sm, deliver_sm, etc.) as JSON in MySQL."""

import hashlib
import json
import re
from datetime import datetime, timedelta, timezone
from pathlib import Path
from typing import Any

from app.config import settings
from app.db import get_conn

PDU_START_RE = re.compile(
    r"^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\s+\w+\s+\d+\s+(Sending PDU:|Complete PDU dump:)\s+PDU\s+\[(.*)$"
)
DATA_HEX_RE = re.compile(
    r"^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\s+\w+\s+\d+\s+(Sending data|Received data)\s+\[b'([0-9a-fA-F]+)'\]"
)
HEADER_KV_RE = re.compile(r"command:\s*CommandId\.([^,\]]+),\s*seq(?:uence)?_number:\s*(\d+),\s*command_status:\s*CommandStatus\.([^\],\s]+)")
FIELD_KV_RE = re.compile(r"^([A-Za-z0-9_]+):\s*(.*)$")


def _clean_value(key: str, val: str) -> str:
    val = val.strip()
    if key.lower() == "password":
        return "********"
    if val.startswith("b'") and val.endswith("'") and len(val) >= 3:
        return val[2:-1]
    return val


def _format_utc_to_local(ts: Any) -> str:
    if not ts:
        return ""
    if isinstance(ts, datetime):
        dt = ts.replace(tzinfo=timezone.utc)
        return dt.astimezone(timezone(timedelta(minutes=settings.TZ_OFFSET_MINUTES))).strftime("%Y-%m-%d %H:%M:%S")
    try:
        dt = datetime.strptime(str(ts).strip(), "%Y-%m-%d %H:%M:%S").replace(tzinfo=timezone.utc)
        return dt.astimezone(timezone(timedelta(minutes=settings.TZ_OFFSET_MINUTES))).strftime("%Y-%m-%d %H:%M:%S")
    except ValueError:
        return str(ts)


def record_pdu_event(
    cid: str,
    direction: str,
    command: str,
    payload: dict[str, Any],
    sequence_number: str = "",
    command_status: str = "",
    raw_hex: str = "",
    event_time: str | None = None,
    fingerprint: str | None = None,
) -> None:
    """Insert an SMPP PDU event into MySQL smpp_pdu_logs."""
    safe_payload = dict(payload)
    if "password" in safe_payload:
        safe_payload["password"] = "********"
    if "fields" in safe_payload and isinstance(safe_payload["fields"], dict):
        if "password" in safe_payload["fields"]:
            safe_payload["fields"]["password"] = "********"

    # Never store raw hex for bind_* PDUs because it contains the plaintext password
    safe_hex = "REDACTED_BIND_PDU" if command.startswith("bind_") else raw_hex

    payload_str = json.dumps(safe_payload, ensure_ascii=False)
    fp = fingerprint or hashlib.sha256(
        f"{cid}|{direction}|{command}|{sequence_number}|{event_time or ''}|{payload_str}".encode("utf-8")
    ).hexdigest()

    with get_conn() as conn:
        with conn.cursor() as cur:
            if event_time:
                cur.execute(
                    """
                    INSERT IGNORE INTO smpp_pdu_logs
                        (cid, direction, command, sequence_number, command_status, payload_json, raw_hex, event_time, log_fingerprint)
                    VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s)
                    """,
                    (cid, direction, command, str(sequence_number), command_status, payload_str, safe_hex, event_time, fp),
                )
            else:
                cur.execute(
                    """
                    INSERT IGNORE INTO smpp_pdu_logs
                        (cid, direction, command, sequence_number, command_status, payload_json, raw_hex, event_time, log_fingerprint)
                    VALUES (%s, %s, %s, %s, %s, %s, %s, UTC_TIMESTAMP(), %s)
                    """,
                    (cid, direction, command, str(sequence_number), command_status, payload_str, safe_hex, fp),
                )


def _parse_log_file(path: Path, cid: str) -> list[dict[str, Any]]:
    """Parse Jasmin connector log file into structured PDU events."""
    try:
        lines = path.read_text(encoding="utf-8", errors="replace").splitlines()
    except OSError:
        return []

    events: list[dict[str, Any]] = []
    # Track recent raw hex by (direction, timestamp) to attach to PDU dump
    recent_hex: dict[str, str] = {}

    i = 0
    n = len(lines)
    while i < n:
        line = lines[i]
        m_hex = DATA_HEX_RE.match(line)
        if m_hex:
            ts, kind, hex_str = m_hex.groups()
            direction = "OUTGOING" if kind == "Sending data" else "INCOMING"
            recent_hex[f"{direction}|{ts}"] = hex_str
            i += 1
            continue

        m_pdu = PDU_START_RE.match(line)
        if m_pdu:
            ts, kind, header_rest = m_pdu.groups()
            direction = "OUTGOING" if kind == "Sending PDU:" else "INCOMING"
            m_hdr = HEADER_KV_RE.search(header_rest)
            command = m_hdr.group(1).strip() if m_hdr else "unknown"
            seq = m_hdr.group(2).strip() if m_hdr else ""
            status = m_hdr.group(3).strip() if m_hdr else ""

            fields: dict[str, str] = {}
            j = i + 1
            while j < n:
                sub = lines[j].strip()
                if sub == "]":
                    break
                m_f = FIELD_KV_RE.match(sub)
                if m_f:
                    k, v = m_f.groups()
                    fields[k] = _clean_value(k, v)
                j += 1

            raw_hex = recent_hex.get(f"{direction}|{ts}", "")
            payload = {
                "cid": cid,
                "direction": direction,
                "command": command,
                "sequence_number": seq,
                "command_status": status,
                "fields": fields,
            }
            fp = hashlib.sha256(
                f"{cid}|{ts}|{direction}|{command}|{seq}|{status}|{json.dumps(fields, sort_keys=True)}".encode("utf-8")
            ).hexdigest()
            events.append(
                {
                    "cid": cid,
                    "direction": direction,
                    "command": command,
                    "sequence_number": seq,
                    "command_status": status,
                    "payload": payload,
                    "raw_hex": raw_hex,
                    "event_time": ts,
                    "fingerprint": fp,
                }
            )
            i = j + 1
            continue

        i += 1

    return events


def sync_jasmin_pdu_logs(cid: str | None = None) -> int:
    """Sync only new PDU dumps (after pdu_sync_state.last_synced_at) into MySQL smpp_pdu_logs."""
    log_dir: Path = settings.JASMIN_LOG_DIR
    if not log_dir.exists():
        return 0

    with get_conn() as conn:
        with conn.cursor() as cur:
            cur.execute("SELECT last_synced_at FROM pdu_sync_state WHERE id = 1")
            row = cur.fetchone()
            cutoff = row["last_synced_at"] if row else None

    cutoff_str = cutoff.strftime("%Y-%m-%d %H:%M:%S") if isinstance(cutoff, datetime) else (str(cutoff) if cutoff else "")

    files = [log_dir / f"default-{cid}.log"] if cid else sorted(log_dir.glob("default-*.log"))
    all_events: list[dict[str, Any]] = []
    for path in files:
        if not path.exists():
            continue
        file_cid = path.stem.removeprefix("default-")
        if file_cid.startswith("_"):
            continue
        for ev in _parse_log_file(path, file_cid):
            if cutoff_str and ev["event_time"] < cutoff_str:
                continue
            all_events.append(ev)

    if not all_events:
        return 0

    recent = all_events[-300:]
    max_ts = max(ev["event_time"] for ev in recent)
    with get_conn() as conn:
        with conn.cursor() as cur:
            for ev in recent:
                safe_hex = "REDACTED_BIND_PDU" if ev["command"].startswith("bind_") else ev["raw_hex"]
                cur.execute(
                    """
                    INSERT IGNORE INTO smpp_pdu_logs
                        (cid, direction, command, sequence_number, command_status, payload_json, raw_hex, event_time, log_fingerprint)
                    VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s)
                    """,
                    (
                        ev["cid"],
                        ev["direction"],
                        ev["command"],
                        ev["sequence_number"],
                        ev["command_status"],
                        json.dumps(ev["payload"], ensure_ascii=False),
                        safe_hex,
                        ev["event_time"],
                        ev["fingerprint"],
                    ),
                )
            cur.execute(
                "UPDATE pdu_sync_state SET last_synced_at = GREATEST(last_synced_at, %s) WHERE id = 1",
                (max_ts,),
            )
    return len(recent)


def list_pdu_logs(cid: str | None = None, command: str | None = None, limit: int = 100) -> list[dict[str, Any]]:
    """Sync latest Jasmin PDU logs and return structured rows from MySQL."""
    sync_jasmin_pdu_logs(cid=cid)

    clauses: list[str] = []
    params: list[Any] = []
    if cid:
        clauses.append("cid = %s")
        params.append(cid)
    if command:
        clauses.append("command LIKE %s")
        params.append(f"%{command}%")

    where_sql = f"WHERE {' AND '.join(clauses)}" if clauses else ""
    params.append(int(limit))

    with get_conn() as conn:
        with conn.cursor() as cur:
            cur.execute(
                f"""
                SELECT id, cid, direction, command, sequence_number, command_status,
                       payload_json, raw_hex, event_time
                FROM smpp_pdu_logs
                {where_sql}
                ORDER BY event_time DESC, id DESC
                LIMIT %s
                """,
                params,
            )
            rows = cur.fetchall()

    results: list[dict[str, Any]] = []
    for r in rows:
        item = dict(r)
        if isinstance(item.get("payload_json"), str):
            try:
                item["payload_json"] = json.loads(item["payload_json"])
            except json.JSONDecodeError:
                pass
        item["event_time"] = _format_utc_to_local(item.get("event_time"))
        results.append(item)
    return results
