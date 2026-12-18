#!/usr/bin/env python3
"""Local Web UI & DLR Callback Server for Jasmin SMPP Testing Environment."""

import json
import threading
import urllib.parse
from http import HTTPStatus
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any

from app import connectors, pdu_logger, smpp_tester, sms_service
from app.config import settings

STATIC_DIR = Path(__file__).resolve().parent / "static"


class SmppUiHandler(BaseHTTPRequestHandler):
    def _send_json(self, data: Any, status: int = HTTPStatus.OK) -> None:
        payload = json.dumps(data).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)

    def _read_body_json(self) -> dict[str, Any]:
        length = int(self.headers.get("Content-Length", 0))
        if length <= 0:
            return {}
        raw = self.rfile.read(length).decode("utf-8", errors="replace")
        content_type = self.headers.get("Content-Type", "")
        if "application/json" in content_type:
            return json.loads(raw)
        return {k: v[0] for k, v in urllib.parse.parse_qs(raw).items()}

    def do_GET(self) -> None:
        parsed = urllib.parse.urlparse(self.path)
        path = parsed.path
        qs = urllib.parse.parse_qs(parsed.query)

        try:
            if path == "/" or path == "/index.html":
                html = (STATIC_DIR / "index.html").read_bytes()
                self.send_response(HTTPStatus.OK)
                self.send_header("Content-Type", "text/html; charset=utf-8")
                self.send_header("Content-Length", str(len(html)))
                self.end_headers()
                self.wfile.write(html)
                return

            if path == "/api/connectors":
                self._send_json({"connectors": connectors.list_connectors()})
                return

            if path.startswith("/api/connectors/"):
                cid = path.split("/", 3)[3]
                self._send_json({"connector": connectors.show_connector(cid)})
                return

            if path == "/api/sms/history":
                self._send_json({"messages": sms_service.list_sms_history()})
                return

            if path == "/api/dlrs":
                self._send_json({"dlrs": sms_service.list_dlr_events()})
                return

            if path == "/api/dlr":
                # Jasmin may also send DLR via GET if configured
                flat = {k: v[0] for k, v in qs.items()}
                rec = sms_service.record_dlr(flat)
                self.send_response(HTTPStatus.OK)
                self.end_headers()
                self.wfile.write(b"ACK/Jasmin")
                return

            if path == "/api/logs":
                cid = qs.get("cid", [None])[0] or None
                lines_count = int(qs.get("lines", ["100"])[0])
                lines = smpp_tester.read_connector_logs(cid, lines=lines_count)
                self._send_json({"lines": lines, "categorized": smpp_tester.categorize_logs(lines)})
                return

            if path == "/api/pdu-logs":
                cid = qs.get("cid", [None])[0] or None
                command = qs.get("command", [None])[0] or None
                limit = int(qs.get("limit", ["100"])[0])
                self._send_json({"pdus": pdu_logger.list_pdu_logs(cid=cid, command=command, limit=limit)})
                return

            self._send_json({"error": "Not found"}, status=HTTPStatus.NOT_FOUND)
        except Exception as exc:
            self._send_json({"error": str(exc)}, status=HTTPStatus.BAD_REQUEST)

    def do_POST(self) -> None:
        parsed = urllib.parse.urlparse(self.path)
        path = parsed.path

        try:
            if path == "/api/dlr":
                data = self._read_body_json()
                sms_service.record_dlr(data)
                self.send_response(HTTPStatus.OK)
                self.end_headers()
                self.wfile.write(b"ACK/Jasmin")
                return

            data = self._read_body_json()

            if path == "/api/connectors":
                res = connectors.add_connector(
                    cid=data["cid"],
                    provider_name=data.get("provider_name", data["cid"]),
                    host=data["host"],
                    port=int(data["port"]),
                    username=data["username"],
                    password=data["password"],
                    bind_mode=data.get("bind_mode", "TRX"),
                    systype=data.get("systype", ""),
                    default_sender_id=data.get("default_sender_id", ""),
                    submit_throughput=int(data.get("submit_throughput", 10)),
                    bind_timeout=int(data.get("bind_timeout", 30)),
                )
                self._send_json(res, status=HTTPStatus.CREATED)
                return

            if path.startswith("/api/connectors/") and path.endswith("/start"):
                cid = path.split("/")[3]
                self._send_json({"message": connectors.start_connector(cid)})
                return

            if path.startswith("/api/connectors/") and path.endswith("/stop"):
                cid = path.split("/")[3]
                self._send_json({"message": connectors.stop_connector(cid)})
                return

            if path == "/api/test/tcp":
                res = smpp_tester.test_tcp(data["host"], int(data["port"]), float(data.get("timeout", 5)))
                self._send_json(res)
                return

            if path == "/api/test/bind":
                if data.get("cid"):
                    res = smpp_tester.test_jasmin_connector_bind(data["cid"])
                else:
                    res = smpp_tester.test_smpp_bind_direct(
                        host=data["host"],
                        port=int(data["port"]),
                        username=data["username"],
                        password=data["password"],
                        bind_mode=data.get("bind_mode", "TRX"),
                        systype=data.get("systype", ""),
                    )
                self._send_json(res)
                return

            if path == "/api/sms/send":
                res = sms_service.send_test_sms(
                    cid=data["cid"],
                    sender_id=data["sender_id"],
                    recipient=data["recipient"],
                    content=data["content"],
                )
                self._send_json(res)
                return

            self._send_json({"error": "Not found"}, status=HTTPStatus.NOT_FOUND)
        except Exception as exc:
            self._send_json({"error": str(exc)}, status=HTTPStatus.BAD_REQUEST)

    def do_PUT(self) -> None:
        parsed = urllib.parse.urlparse(self.path)
        path = parsed.path
        try:
            if path.startswith("/api/connectors/"):
                cid = path.split("/", 3)[3]
                data = self._read_body_json()
                res = connectors.update_connector(
                    cid,
                    provider_name=data.get("provider_name"),
                    host=data.get("host"),
                    port=data.get("port"),
                    username=data.get("username"),
                    password=data.get("password") or None,
                    bind_mode=data.get("bind_mode"),
                    systype=data.get("systype"),
                    default_sender_id=data.get("default_sender_id"),
                    submit_throughput=data.get("submit_throughput"),
                    bind_timeout=data.get("bind_timeout"),
                )
                self._send_json(res)
                return
            self._send_json({"error": "Not found"}, status=HTTPStatus.NOT_FOUND)
        except Exception as exc:
            self._send_json({"error": str(exc)}, status=HTTPStatus.BAD_REQUEST)

    def do_DELETE(self) -> None:
        parsed = urllib.parse.urlparse(self.path)
        path = parsed.path
        try:
            if path.startswith("/api/connectors/"):
                cid = path.split("/", 3)[3]
                msg = connectors.remove_connector(cid)
                self._send_json({"message": msg})
                return
            self._send_json({"error": "Not found"}, status=HTTPStatus.NOT_FOUND)
        except Exception as exc:
            self._send_json({"error": str(exc)}, status=HTTPStatus.BAD_REQUEST)

    def log_message(self, format: str, *args: Any) -> None:
        # Suppress noisy default stderr request logging
        return


class DlrOnlyHandler(BaseHTTPRequestHandler):
    """Dedicated DLR webhook handler reachable from Docker via host.docker.internal."""

    def do_GET(self) -> None:
        parsed = urllib.parse.urlparse(self.path)
        if parsed.path != "/api/dlr":
            self.send_response(HTTPStatus.NOT_FOUND)
            self.end_headers()
            return
        flat = {k: v[0] for k, v in urllib.parse.parse_qs(parsed.query).items()}
        sms_service.record_dlr(flat)
        self.send_response(HTTPStatus.OK)
        self.end_headers()
        self.wfile.write(b"ACK/Jasmin")

    def do_POST(self) -> None:
        parsed = urllib.parse.urlparse(self.path)
        if parsed.path != "/api/dlr":
            self.send_response(HTTPStatus.NOT_FOUND)
            self.end_headers()
            return
        length = int(self.headers.get("Content-Length", 0))
        raw = self.rfile.read(length).decode("utf-8", errors="replace") if length > 0 else ""
        data = json.loads(raw) if "application/json" in self.headers.get("Content-Type", "") else {
            k: v[0] for k, v in urllib.parse.parse_qs(raw).items()
        }
        sms_service.record_dlr(data)
        self.send_response(HTTPStatus.OK)
        self.end_headers()
        self.wfile.write(b"ACK/Jasmin")

    def log_message(self, format: str, *args: Any) -> None:
        return


def main() -> None:
    host = settings.WEB_UI_HOST
    port = settings.WEB_UI_PORT
    dlr_port = settings.DLR_CALLBACK_PORT

    if dlr_port != port:
        dlr_server = ThreadingHTTPServer(("0.0.0.0", dlr_port), DlrOnlyHandler)
        threading.Thread(target=dlr_server.serve_forever, daemon=True).start()
        print(f"DLR callback listener running on 0.0.0.0:{dlr_port}/api/dlr", flush=True)

    server = ThreadingHTTPServer((host, port), SmppUiHandler)
    print(f"Jasmin SMPP Testing UI running at http://{host}:{port}", flush=True)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        print("\nShutting down...")
        server.shutdown()


if __name__ == "__main__":
    main()
