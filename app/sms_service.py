"""MT routing, HTTP API user setup, SMS sending, and DLR tracking."""

from datetime import datetime, timedelta, timezone
import re
import urllib.error
import urllib.parse
import urllib.request
from typing import Any

from app.config import settings
from app.connectors import validate_cid
from app.db import get_conn
from app.jcli_client import JcliClient

MOBILE_RE = re.compile(r"^\+?[0-9]{7,15}$")
SENDER_RE = re.compile(r"^[A-Za-z0-9_+.-]{1,15}$")


class SmsValidationError(ValueError):
    """Raised when SMS input fields fail validation."""


def validate_recipient(number: str) -> str:
    cleaned = number.strip().replace(" ", "").replace("-", "")
    if not MOBILE_RE.match(cleaned):
        raise SmsValidationError(
            f"Invalid recipient mobile number '{number}'. Expected 7-15 digits (optional leading +)."
        )
    return cleaned


def validate_sender(sender_id: str) -> str:
    cleaned = sender_id.strip()
    if not SENDER_RE.match(cleaned):
        raise SmsValidationError(
            f"Invalid Sender ID '{sender_id}'. Use 1-15 alphanumeric characters (or +, -, _, .)."
        )
    return cleaned


def ensure_api_user_and_group() -> None:
    """Ensure the local Jasmin HTTP API group and user exist."""
    gid = "smpp_testers"
    uid = settings.API_USER
    pwd = settings.API_PASSWORD

    with JcliClient() as jcli:
        groups = jcli.execute("group -l")
        if gid not in groups:
            resp = jcli.execute_interactive("group -a", [f"gid {gid}", "ok"])
            if "Successfully added" not in resp and "already exists" not in resp:
                raise RuntimeError(f"Failed to create Jasmin group [{gid}]: {resp}")

        users = jcli.execute("user -l")
        if uid not in users:
            resp = jcli.execute_interactive(
                "user -a",
                [
                    f"uid {uid}",
                    f"gid {gid}",
                    f"username {uid}",
                    f"password {pwd}",
                    "ok",
                ],
            )
            if "Successfully added" not in resp and "already exists" not in resp:
                raise RuntimeError(f"Failed to create Jasmin user [{uid}]: {resp}")
        jcli.persist()


def set_default_mt_route(cid: str, order: int = 0) -> str:
    """Configure a DefaultRoute in Jasmin mtrouter pointing to the selected SMPP connector."""
    cid = validate_cid(cid)
    with JcliClient() as jcli:
        existing = jcli.execute("mtrouter -l")
        if f"#{order} " in existing or f"#{order}\t" in existing:
            jcli.execute(f"mtrouter -r {order}")
        resp = jcli.execute_interactive(
            "mtrouter -a",
            [
                "type DefaultRoute",
                f"connector smppc({cid})",
                "rate 0.00",
                "ok",
            ],
        )
        if "Successfully added" not in resp:
            raise RuntimeError(f"Failed to configure MT route for [{cid}]: {resp}")
        jcli.persist()
        return resp


def send_test_sms(
    cid: str,
    sender_id: str,
    recipient: str,
    content: str,
    dlr_url: str | None = None,
) -> dict[str, Any]:
    """Ensure MT route to cid, then submit SMS via Jasmin HTTP /send API."""
    cid = validate_cid(cid)
    sender_id = validate_sender(sender_id)
    recipient = validate_recipient(recipient)
    content = content.strip()
    if not content:
        raise SmsValidationError("Message content cannot be empty.")

    ensure_api_user_and_group()
    set_default_mt_route(cid)

    callback_url = dlr_url or f"http://{settings.DLR_CALLBACK_HOST}:{settings.DLR_CALLBACK_PORT}/api/dlr"
    params = {
        "username": settings.API_USER,
        "password": settings.API_PASSWORD,
        "from": sender_id,
        "to": recipient,
        "content": content,
        "dlr": "yes",
        "dlr-level": "2",
        "dlr-method": "POST",
        "dlr-url": callback_url,
    }
    url = f"http://{settings.HTTP_HOST}:{settings.HTTP_PORT}/send?{urllib.parse.urlencode(params)}"

    status_text = "ERROR"
    response_body = ""
    message_id = None

    try:
        with urllib.request.urlopen(url, timeout=10) as resp:
            response_body = resp.read().decode("utf-8", errors="replace").strip()
    except urllib.error.HTTPError as exc:
        response_body = exc.read().decode("utf-8", errors="replace").strip()
    except urllib.error.URLError as exc:
        response_body = f"HTTP connection error: {exc.reason}"

    match = re.search(r'Success\s+"([^"]+)"', response_body)
    if match:
        status_text = "SUBMITTED"
        message_id = match.group(1)
    elif response_body.startswith("Success"):
        status_text = "SUBMITTED"
        message_id = response_body.replace("Success", "").strip(' "')
    else:
        status_text = "FAILED"

    with get_conn() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                INSERT INTO sms_messages (message_id, cid, sender_id, recipient, content, submit_status, submit_response, submitted_at)
                VALUES (%s, %s, %s, %s, %s, %s, %s, UTC_TIMESTAMP())
                """,
                (message_id, cid, sender_id, recipient, content, status_text, response_body),
            )

    return {
        "cid": cid,
        "sender_id": sender_id,
        "recipient": recipient,
        "submit_status": status_text,
        "message_id": message_id,
        "submit_response": response_body,
    }


def record_dlr(payload: dict[str, Any]) -> dict[str, Any]:
    """Persist an incoming DLR webhook callback from Jasmin."""
    message_id = str(payload.get("id") or payload.get("id_smsc") or "").strip()
    delivery_status = str(payload.get("stat") or payload.get("message_status") or "UNKNOWN").strip()
    error_code = str(payload.get("err") or "").strip()
    subdate = str(payload.get("subdate") or "").strip()
    donedate = str(payload.get("donedate") or "").strip()
    recipient = str(payload.get("to") or payload.get("dst_addr") or "").strip()

    with get_conn() as conn:
        with conn.cursor() as cur:
            if not recipient and message_id:
                cur.execute(
                    "SELECT recipient, submitted_at FROM sms_messages WHERE message_id=%s ORDER BY id DESC LIMIT 1",
                    (message_id,),
                )
                row = cur.fetchone()
                if row:
                    recipient = row["recipient"]
                    if not subdate:
                        subdate = str(row["submitted_at"])

            cur.execute(
                """
                INSERT INTO dlr_events (message_id, recipient, delivery_status, error_code, raw_payload, submitted_at, delivered_at)
                VALUES (%s, %s, %s, %s, %s, %s, COALESCE(NULLIF(%s, ''), DATE_FORMAT(UTC_TIMESTAMP(), '%%Y-%%m-%%d %%H:%%i:%%s')))
                """,
                (message_id, recipient, delivery_status, error_code, str(payload), subdate, donedate),
            )

    return {
        "message_id": message_id,
        "recipient": recipient,
        "delivery_status": delivery_status,
        "error_code": error_code,
        "submitted_at": subdate,
        "delivered_at": donedate,
    }


def _format_utc_to_local(ts: Any) -> str | None:
    if not ts:
        return ts
    if isinstance(ts, datetime):
        dt = ts.replace(tzinfo=timezone.utc)
        local_dt = dt.astimezone(timezone(timedelta(minutes=settings.TZ_OFFSET_MINUTES)))
        return local_dt.strftime("%Y-%m-%d %H:%M:%S")
    try:
        dt = datetime.strptime(str(ts).strip(), "%Y-%m-%d %H:%M:%S").replace(tzinfo=timezone.utc)
        local_dt = dt.astimezone(timezone(timedelta(minutes=settings.TZ_OFFSET_MINUTES)))
        return local_dt.strftime("%Y-%m-%d %H:%M:%S")
    except ValueError:
        return str(ts)


def _format_dlr_timestamp(ts: Any) -> str | None:
    if not ts:
        return ts
    raw = str(ts).strip()
    for fmt in ("%y%m%d%H%M%S", "%y%m%d%H%M"):
        try:
            return datetime.strptime(raw, fmt).strftime("%Y-%m-%d %H:%M:%S")
        except ValueError:
            continue
    return _format_utc_to_local(raw)


def list_sms_history(limit: int = 50) -> list[dict[str, Any]]:
    with get_conn() as conn:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT m.*, p.host AS smsc_host, p.port AS smsc_port,
                       d.delivery_status, d.error_code, d.delivered_at
                FROM sms_messages m
                LEFT JOIN providers p ON p.cid = m.cid
                LEFT JOIN dlr_events d ON d.id = (
                    SELECT id FROM dlr_events WHERE message_id = m.message_id ORDER BY id DESC LIMIT 1
                )
                ORDER BY m.id DESC
                LIMIT %s
                """,
                (int(limit),),
            )
            rows = cur.fetchall()
        results = []
        for r in rows:
            item = dict(r)
            item["submitted_at"] = _format_utc_to_local(item.get("submitted_at"))
            item["delivered_at"] = _format_dlr_timestamp(item.get("delivered_at"))
            results.append(item)
        return results


def list_dlr_events(limit: int = 50) -> list[dict[str, Any]]:
    with get_conn() as conn:
        with conn.cursor() as cur:
            cur.execute("SELECT * FROM dlr_events ORDER BY id DESC LIMIT %s", (int(limit),))
            rows = cur.fetchall()
        results = []
        for r in rows:
            item = dict(r)
            if isinstance(item.get("created_at"), datetime):
                item["created_at"] = _format_utc_to_local(item["created_at"])
            results.append(item)
        return results
