"""SMPP Connector Management using Jasmin's smppccm CLI."""

import ipaddress
import re
from typing import Any

from app.crypto import decrypt_secret, encrypt_secret
from app.db import get_conn
from app.jcli_client import JcliClient

CID_RE = re.compile(r"^[A-Za-z0-9_-]{2,32}$")
HOST_RE = re.compile(r"^[A-Za-z0-9.-]{1,253}$")

BIND_MODE_MAP = {
    "TRX": "transceiver",
    "TX": "transmitter",
    "RX": "receiver",
    "TRANSCEIVER": "transceiver",
    "TRANSMITTER": "transmitter",
    "RECEIVER": "receiver",
}


class ValidationError(ValueError):
    """Raised when connector input parameters fail validation."""


def validate_host(host: str) -> str:
    host = host.strip()
    if not host:
        raise ValidationError("SMSC hostname/IP is required.")
    try:
        ipaddress.ip_address(host)
        return host
    except ValueError:
        if HOST_RE.match(host):
            return host
        raise ValidationError(f"Invalid SMSC hostname/IP: {host}")


def validate_port(port: int | str) -> int:
    try:
        p = int(port)
    except (TypeError, ValueError) as exc:
        raise ValidationError(f"Invalid port: {port}") from exc
    if not (1 <= p <= 65535):
        raise ValidationError(f"Port must be between 1 and 65535, got {p}")
    return p


def normalize_bind_mode(bind_mode: str) -> str:
    key = bind_mode.strip().upper()
    if key not in BIND_MODE_MAP:
        raise ValidationError(f"Bind mode must be TRX, TX, or RX (got {bind_mode})")
    return BIND_MODE_MAP[key]


def validate_cid(cid: str) -> str:
    cid = cid.strip()
    if not CID_RE.match(cid):
        raise ValidationError("Connection ID must be 2-32 chars (letters, digits, _ or -).")
    return cid


def add_connector(
    cid: str,
    provider_name: str,
    host: str,
    port: int,
    username: str,
    password: str,
    bind_mode: str = "TRX",
    systype: str = "",
    default_sender_id: str = "",
    submit_throughput: int = 10,
    bind_timeout: int = 30,
) -> dict[str, Any]:
    cid = validate_cid(cid)
    provider_name = provider_name.strip() or cid
    host = validate_host(host)
    port = validate_port(port)
    username = username.strip()
    if not username:
        raise ValidationError("System ID / Username is required.")
    if not password:
        raise ValidationError("Password is required.")
    bind_jasmin = normalize_bind_mode(bind_mode)
    throughput = max(1, int(submit_throughput))
    timeout = max(5, int(bind_timeout))

    lines = [
        f"cid {cid}",
        f"host {host}",
        f"port {port}",
        f"username {username}",
        f"password {password}",
        f"bind {bind_jasmin}",
        f"submit_throughput {throughput}",
        f"bind_to {timeout}",
        "con_fail_retry no",
        "con_loss_retry no",
        "loglevel 10",
    ]
    if systype.strip():
        lines.append(f"systype {systype.strip()}")
    lines.append("ok")

    with JcliClient() as jcli:
        resp = jcli.execute_interactive("smppccm -a", lines)
        if "Successfully added connector" not in resp:
            raise RuntimeError(f"Failed to add connector [{cid}]: {resp}")
        jcli.persist()

    enc_pwd = encrypt_secret(password)
    with get_conn() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                INSERT INTO providers (cid, provider_name, host, port, username, systype, bind_mode, default_sender_id, password_enc, smpp_version, submit_throughput, bind_timeout)
                VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, '3.4', %s, %s)
                ON DUPLICATE KEY UPDATE
                    provider_name=VALUES(provider_name),
                    host=VALUES(host),
                    port=VALUES(port),
                    username=VALUES(username),
                    systype=VALUES(systype),
                    bind_mode=VALUES(bind_mode),
                    default_sender_id=VALUES(default_sender_id),
                    password_enc=VALUES(password_enc),
                    submit_throughput=VALUES(submit_throughput),
                    bind_timeout=VALUES(bind_timeout),
                    updated_at=UTC_TIMESTAMP()
                """,
                (cid, provider_name, host, port, username, systype.strip(), bind_jasmin, default_sender_id.strip(), enc_pwd, throughput, timeout),
            )

    return {"cid": cid, "provider_name": provider_name, "host": host, "port": port, "bind_mode": bind_jasmin}


def update_connector(cid: str, **fields: Any) -> dict[str, Any]:
    cid = validate_cid(cid)
    lines: list[str] = []
    db_updates: dict[str, Any] = {}

    if "host" in fields and fields["host"]:
        val = validate_host(fields["host"])
        lines.append(f"host {val}")
        db_updates["host"] = val
    if "port" in fields and fields["port"] is not None:
        val = validate_port(fields["port"])
        lines.append(f"port {val}")
        db_updates["port"] = val
    if "username" in fields and fields["username"]:
        val = str(fields["username"]).strip()
        lines.append(f"username {val}")
        db_updates["username"] = val
    if "password" in fields and fields["password"]:
        lines.append(f"password {fields['password']}")
        db_updates["password_enc"] = encrypt_secret(fields["password"])
    if "bind_mode" in fields and fields["bind_mode"]:
        val = normalize_bind_mode(fields["bind_mode"])
        lines.append(f"bind {val}")
        db_updates["bind_mode"] = val
    if "systype" in fields and fields["systype"] is not None:
        val = str(fields["systype"]).strip()
        lines.append(f"systype {val}")
        db_updates["systype"] = val
    if "submit_throughput" in fields and fields["submit_throughput"] is not None:
        val = max(1, int(fields["submit_throughput"]))
        lines.append(f"submit_throughput {val}")
        db_updates["submit_throughput"] = val
    if "bind_timeout" in fields and fields["bind_timeout"] is not None:
        val = max(5, int(fields["bind_timeout"]))
        lines.append(f"bind_to {val}")
        db_updates["bind_timeout"] = val
    if "provider_name" in fields and fields["provider_name"]:
        db_updates["provider_name"] = str(fields["provider_name"]).strip()
    if "default_sender_id" in fields and fields["default_sender_id"] is not None:
        db_updates["default_sender_id"] = str(fields["default_sender_id"]).strip()

    if db_updates:
        set_clause = ", ".join(f"{k}=%s" for k in db_updates)
        params = list(db_updates.values()) + [cid]
        with get_conn() as conn:
            with conn.cursor() as cur:
                cur.execute(f"UPDATE providers SET {set_clause}, updated_at=UTC_TIMESTAMP() WHERE cid=%s", params)

    if lines:
        lines.append("ok")
        with JcliClient() as jcli:
            resp = jcli.execute_interactive(f"smppccm -u {cid}", lines)
            if "Unknown connector" in resp:
                ensure_connector_in_jasmin(cid)
                return {"cid": cid, "updated": list(db_updates.keys()), "restored": True}
            if "Successfully updated" not in resp:
                raise RuntimeError(f"Failed to update connector [{cid}]: {resp}")
            jcli.persist()

    return {"cid": cid, "updated": list(db_updates.keys())}


def ensure_connector_in_jasmin(cid: str) -> bool:
    """If connector exists in MySQL but is missing in Jasmin, re-create it automatically."""
    cid = validate_cid(cid)
    with JcliClient() as jcli:
        raw = jcli.execute("smppccm -l")
        if f"#{cid} " in raw or f"#{cid}\t" in raw or f"#{cid}\n" in raw:
            return False

    with get_conn() as conn:
        with conn.cursor() as cur:
            cur.execute("SELECT * FROM providers WHERE cid=%s", (cid,))
            row = cur.fetchone()
    if not row:
        raise ValueError(f"Connector [{cid}] not found in MySQL or Jasmin.")

    password = decrypt_secret(row.get("password_enc") or "")
    if not password:
        raise RuntimeError(
            f"Connector [{cid}] is missing in Jasmin and has no saved password yet. Click Edit and save its password once."
        )

    lines = [
        f"cid {cid}",
        f"host {row['host']}",
        f"port {row['port']}",
        f"username {row['username']}",
        f"password {password}",
        f"bind {row['bind_mode'] or 'transceiver'}",
        f"submit_throughput {row['submit_throughput'] or 10}",
        f"bind_to {row['bind_timeout'] or 30}",
        "con_fail_retry no",
        "con_loss_retry no",
        "loglevel 10",
    ]
    if row.get("systype"):
        lines.append(f"systype {row['systype']}")
    lines.append("ok")

    with JcliClient() as jcli:
        resp = jcli.execute_interactive("smppccm -a", lines)
        if "Successfully added connector" not in resp:
            raise RuntimeError(f"Failed to restore connector [{cid}] in Jasmin: {resp}")
        jcli.persist()
    return True


def start_connector(cid: str) -> str:
    cid = validate_cid(cid)
    ensure_connector_in_jasmin(cid)
    with JcliClient() as jcli:
        resp = jcli.execute(f"smppccm -1 {cid}")
    return resp


def stop_connector(cid: str) -> str:
    cid = validate_cid(cid)
    with JcliClient() as jcli:
        resp = jcli.execute(f"smppccm -0 {cid}")
    return resp


def remove_connector(cid: str) -> str:
    cid = validate_cid(cid)
    with JcliClient() as jcli:
        jcli.execute(f"smppccm -0 {cid}")
        resp = jcli.execute(f"smppccm -r {cid}")
        jcli.persist()
    with get_conn() as conn:
        with conn.cursor() as cur:
            cur.execute("DELETE FROM providers WHERE cid=%s", (cid,))
    return resp


def list_connectors() -> list[dict[str, Any]]:
    with JcliClient() as jcli:
        raw = jcli.execute("smppccm -l")

    jcli_rows: dict[str, dict[str, Any]] = {}
    for line in raw.splitlines():
        line = line.strip()
        if not line.startswith("#") or line.startswith("#Connector"):
            continue
        parts = line[1:].split()
        if len(parts) >= 5:
            cid, service, session, starts, stops = parts[:5]
            jcli_rows[cid] = {
                "cid": cid,
                "service": service,
                "session": session,
                "starts": int(starts),
                "stops": int(stops),
            }

    with get_conn() as conn:
        with conn.cursor() as cur:
            cur.execute("SELECT * FROM providers")
            db_rows = {r["cid"]: dict(r) for r in cur.fetchall()}

    results: list[dict[str, Any]] = []
    all_cids = sorted(set(jcli_rows.keys()) | set(db_rows.keys()))
    for cid in all_cids:
        meta = db_rows.get(cid, {})
        live = jcli_rows.get(cid, {"service": "unknown", "session": "NONE", "starts": 0, "stops": 0})
        results.append(
            {
                "cid": cid,
                "provider_name": meta.get("provider_name", cid),
                "host": meta.get("host", ""),
                "port": meta.get("port", ""),
                "username": meta.get("username", ""),
                "systype": meta.get("systype", ""),
                "bind_mode": meta.get("bind_mode", ""),
                "default_sender_id": meta.get("default_sender_id", ""),
                "smpp_version": meta.get("smpp_version", "3.4"),
                "submit_throughput": meta.get("submit_throughput", ""),
                "bind_timeout": meta.get("bind_timeout", ""),
                "service": live["service"],
                "session": live["session"],
                "starts": live["starts"],
                "stops": live["stops"],
            }
        )
    return results


def show_connector(cid: str) -> dict[str, Any]:
    cid = validate_cid(cid)
    with JcliClient() as jcli:
        raw = jcli.execute(f"smppccm -s {cid}")

    details: dict[str, Any] = {}
    for line in raw.splitlines():
        line = line.strip()
        if not line or " " not in line:
            continue
        k, v = line.split(" ", 1)
        if k == "password":
            details[k] = "********"
        else:
            details[k] = v.strip()
    return details
