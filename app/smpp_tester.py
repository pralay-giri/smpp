"""TCP connectivity, SMPP v3.4 bind testing, and Jasmin log monitoring."""

import re
import socket
import struct
import time
from pathlib import Path
from typing import Any

from app.config import settings
from app.connectors import list_connectors, start_connector, stop_connector, validate_cid, validate_host, validate_port
from app.pdu_logger import record_pdu_event

# SMPP v3.4 command IDs
CMD_BIND_RECEIVER = 0x00000001
CMD_BIND_TRANSMITTER = 0x00000002
CMD_BIND_TRANSCEIVER = 0x00000009
CMD_UNBIND = 0x00000006

BIND_CMD_MAP = {
    "RX": CMD_BIND_RECEIVER,
    "RECEIVER": CMD_BIND_RECEIVER,
    "TX": CMD_BIND_TRANSMITTER,
    "TRANSMITTER": CMD_BIND_TRANSMITTER,
    "TRX": CMD_BIND_TRANSCEIVER,
    "TRANSCEIVER": CMD_BIND_TRANSCEIVER,
}

SMPP_STATUS_CODES = {
    0x00000000: ("ESME_ROK", "No Error (Bind succeeded)"),
    0x00000001: ("ESME_RINVMSGLEN", "Message Length is invalid"),
    0x00000002: ("ESME_RINVCMDLEN", "Command Length is invalid"),
    0x00000003: ("ESME_RINVCMDID", "Invalid Command ID"),
    0x00000004: ("ESME_RINVBNDSTS", "Incorrect BIND Status for given command"),
    0x00000005: ("ESME_RALYBND", "ESME Already in Bound State"),
    0x0000000D: ("ESME_RBINDFAIL", "Bind Failed (check credentials or IP whitelist)"),
    0x0000000E: ("ESME_RINVPASWD", "Invalid Password"),
    0x0000000F: ("ESME_RINVSYSID", "Invalid System ID"),
    0x00000014: ("ESME_RMSGQFUL", "Message Queue Full"),
    0x00000015: ("ESME_RINVSERTYP", "Invalid Service Type"),
    0x00000058: ("ESME_RTHROTTLED", "Throttling error (exceeded allowed message limits)"),
    0x00000062: ("ESME_RINVEXPIRY", "Invalid message validity period"),
}

PASSWORD_LOG_RE = re.compile(r"(password\s*[:=]\s*)(\S+)", re.IGNORECASE)


def redact_sensitive(text: str) -> str:
    return PASSWORD_LOG_RE.sub(r"\1********", text)


def test_tcp(host: str, port: int, timeout: float = 5.0) -> dict[str, Any]:
    """Test raw TCP reachability to an SMSC host and port."""
    host = validate_host(host)
    port = validate_port(port)
    started = time.monotonic()
    resolved_ip = None
    try:
        resolved_ip = socket.gethostbyname(host)
    except socket.gaierror as exc:
        return {
            "host": host,
            "port": port,
            "resolved_ip": None,
            "tcp_reachable": False,
            "latency_ms": None,
            "error": f"DNS resolution failed: {exc}",
        }

    try:
        with socket.create_connection((host, port), timeout=timeout):
            latency_ms = round((time.monotonic() - started) * 1000, 2)
            return {
                "host": host,
                "port": port,
                "resolved_ip": resolved_ip,
                "tcp_reachable": True,
                "latency_ms": latency_ms,
                "error": None,
            }
    except socket.timeout:
        return {
            "host": host,
            "port": port,
            "resolved_ip": resolved_ip,
            "tcp_reachable": False,
            "latency_ms": None,
            "error": f"TCP connection timed out after {timeout}s",
        }
    except OSError as exc:
        return {
            "host": host,
            "port": port,
            "resolved_ip": resolved_ip,
            "tcp_reachable": False,
            "latency_ms": None,
            "error": f"TCP connection failed: {exc}",
        }


def _pack_cstr(val: str) -> bytes:
    return val.encode("ascii", errors="replace") + b"\x00"


def _build_bind_pdu(
    command_id: int,
    sequence_number: int,
    system_id: str,
    password: str,
    system_type: str = "",
    interface_version: int = 0x34,
) -> bytes:
    body = (
        _pack_cstr(system_id)
        + _pack_cstr(password)
        + _pack_cstr(system_type)
        + struct.pack(">BBBB", interface_version, 0, 0, 0)
        + b"\x00"  # address_range
    )
    total_len = 16 + len(body)
    header = struct.pack(">IIII", total_len, command_id, 0, sequence_number)
    return header + body


def test_smpp_bind_direct(
    host: str,
    port: int,
    username: str,
    password: str,
    bind_mode: str = "TRX",
    systype: str = "",
    timeout: float = 10.0,
) -> dict[str, Any]:
    """Perform a direct SMPP v3.4 bind + unbind probe to distinguish TCP vs Auth."""
    tcp_res = test_tcp(host, port, timeout=min(timeout, 5.0))
    if not tcp_res["tcp_reachable"]:
        return {
            "tcp_reachable": False,
            "bind_success": False,
            "bind_status": "UNREACHABLE",
            "bind_mode": bind_mode.upper(),
            "provider_response": None,
            "error": tcp_res["error"],
            "latency_ms": tcp_res["latency_ms"],
        }

    cmd_id = BIND_CMD_MAP.get(bind_mode.strip().upper())
    if not cmd_id:
        raise ValueError(f"Unsupported bind mode: {bind_mode}")

    pdu = _build_bind_pdu(cmd_id, 1, username, password, systype)
    bind_name = f"bind_{bind_mode.strip().lower()}"
    record_pdu_event(
        cid=f"direct:{host}:{port}",
        direction="OUTGOING",
        command=bind_name,
        sequence_number="1",
        command_status="ESME_ROK",
        payload={"host": host, "port": port, "system_id": username, "password": "********", "bind_mode": bind_mode.upper(), "system_type": systype},
    )
    try:
        with socket.create_connection((host, port), timeout=timeout) as sock:
            sock.settimeout(timeout)
            sock.sendall(pdu)
            hdr = sock.recv(16)
            if len(hdr) < 16:
                return {
                    "tcp_reachable": True,
                    "bind_success": False,
                    "bind_status": "FAILED",
                    "bind_mode": bind_mode.upper(),
                    "provider_response": "Incomplete SMPP header received",
                    "error": "SMSC closed connection or sent invalid SMPP response",
                    "latency_ms": tcp_res["latency_ms"],
                }
            resp_len, resp_cmd_id, cmd_status, _seq = struct.unpack(">IIII", hdr)
            remaining = max(0, resp_len - 16)
            body = sock.recv(remaining) if remaining else b""
            smsc_id = body.split(b"\x00", 1)[0].decode("ascii", errors="replace") if body else ""

            code_name, code_desc = SMPP_STATUS_CODES.get(
                cmd_status, (f"0x{cmd_status:08X}", "Provider-specific SMPP error")
            )
            record_pdu_event(
                cid=f"direct:{host}:{port}",
                direction="INCOMING",
                command=f"{bind_name}_resp",
                sequence_number=str(_seq),
                command_status=code_name,
                payload={"host": host, "port": port, "system_id": smsc_id, "status_hex": f"0x{cmd_status:08X}", "description": code_desc},
            )
            if cmd_status == 0:
                # Send polite unbind
                unbind_pdu = struct.pack(">IIII", 16, CMD_UNBIND, 0, 2)
                try:
                    sock.sendall(unbind_pdu)
                    record_pdu_event(
                        cid=f"direct:{host}:{port}",
                        direction="OUTGOING",
                        command="unbind",
                        sequence_number="2",
                        command_status="ESME_ROK",
                        payload={"host": host, "port": port},
                    )
                except OSError:
                    pass
                return {
                    "tcp_reachable": True,
                    "bind_success": True,
                    "bind_status": f"BOUND_{bind_mode.upper()}",
                    "bind_mode": bind_mode.upper(),
                    "provider_response": f"{code_name} (0x{cmd_status:08X})" + (f" [system_id={smsc_id}]" if smsc_id else ""),
                    "error": None,
                    "latency_ms": tcp_res["latency_ms"],
                }
            return {
                "tcp_reachable": True,
                "bind_success": False,
                "bind_status": "FAILED",
                "bind_mode": bind_mode.upper(),
                "provider_response": f"{code_name} (0x{cmd_status:08X})",
                "error": code_desc,
                "latency_ms": tcp_res["latency_ms"],
            }
    except socket.timeout:
        return {
            "tcp_reachable": True,
            "bind_success": False,
            "bind_status": "TIMEOUT",
            "bind_mode": bind_mode.upper(),
            "provider_response": None,
            "error": f"TCP connected, but SMSC did not respond to bind_pdu within {timeout}s",
            "latency_ms": tcp_res["latency_ms"],
        }
    except OSError as exc:
        return {
            "tcp_reachable": True,
            "bind_success": False,
            "bind_status": "ERROR",
            "bind_mode": bind_mode.upper(),
            "provider_response": None,
            "error": str(exc),
            "latency_ms": tcp_res["latency_ms"],
        }


def test_jasmin_connector_bind(cid: str, wait_seconds: float = 3.0) -> dict[str, Any]:
    """Start a Jasmin connector, inspect its live session status, and parse recent logs."""
    cid = validate_cid(cid)
    connectors_before = {c["cid"]: c for c in list_connectors()}
    meta = connectors_before.get(cid)
    if not meta:
        raise ValueError(f"Connector [{cid}] not found")

    tcp_res = test_tcp(meta["host"], int(meta["port"]), timeout=4.0) if meta.get("host") and meta.get("port") else None
    if meta.get("service") == "started" and not str(meta.get("session", "")).startswith("BOUND_"):
        stop_connector(cid)
        time.sleep(0.5)
    start_resp = start_connector(cid)
    time.sleep(wait_seconds)

    connectors_after = {c["cid"]: c for c in list_connectors()}
    live = connectors_after.get(cid, {})
    session = live.get("session", "NONE")
    service = live.get("service", "unknown")
    bound = session.startswith("BOUND_")

    recent_logs = read_connector_logs(cid, lines=25)
    error_lines = [
        l for l in recent_logs
        if any(k in l.lower() for k in ("error", "fail", "refused", "timeout", "unbind", "invalid", "exception"))
    ]

    return {
        "cid": cid,
        "provider_name": live.get("provider_name", cid),
        "tcp_reachable": tcp_res["tcp_reachable"] if tcp_res else None,
        "tcp_error": tcp_res["error"] if tcp_res else None,
        "service": service,
        "bind_status": session,
        "bind_mode": live.get("bind_mode", ""),
        "bind_success": bound,
        "provider_response": start_resp,
        "error": error_lines[-1] if (not bound and error_lines) else (None if bound else "Connector did not reach BOUND state; check logs"),
        "recent_logs": recent_logs[-10:],
    }


def read_connector_logs(cid: str | None = None, lines: int = 100) -> list[str]:
    """Read and redact Jasmin connector or general logs."""
    log_dir: Path = settings.JASMIN_LOG_DIR
    if not log_dir.exists():
        return []

    target_files: list[Path] = []
    if cid:
        cid = validate_cid(cid)
        candidate = log_dir / f"default-{cid}.log"
        if candidate.exists():
            target_files.append(candidate)
    else:
        target_files = sorted(log_dir.glob("*.log"))

    collected: list[str] = []
    for path in target_files:
        try:
            content = path.read_text(encoding="utf-8", errors="replace").splitlines()
            for line in content[-lines:]:
                collected.append(f"[{path.name}] {redact_sensitive(line)}")
        except OSError:
            continue
    return collected[-lines:]


def categorize_logs(lines: list[str]) -> dict[str, list[str]]:
    """Group log lines into connection, auth/bind, disconnect, submit, and DLR categories."""
    categories: dict[str, list[str]] = {
        "tcp_errors": [],
        "auth_bind_failures": [],
        "disconnects": [],
        "submit_errors": [],
        "dlr_events": [],
    }
    for line in lines:
        low = line.lower()
        if any(k in low for k in ("connection refused", "timed out", "gaierror", "connectionlost", "tcp")):
            categories["tcp_errors"].append(line)
        if any(k in low for k in ("rinvpaswd", "rinvsysid", "rbindfail", "authentication", "bind fail")):
            categories["auth_bind_failures"].append(line)
        if any(k in low for k in ("unbind", "disconnect", "stopped", "connection lost")):
            categories["disconnects"].append(line)
        if any(k in low for k in ("submit_sm", "submit error", "throttled", "rinvdstadr", "rinvsrcadr")):
            categories["submit_errors"].append(line)
        if any(k in low for k in ("deliver_sm", "dlr", "receipt")):
            categories["dlr_events"].append(line)
    return categories
