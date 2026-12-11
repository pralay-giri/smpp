#!/usr/bin/env python3
"""Lightweight SMPP v3.4 mock SMSC for local end-to-end testing of Jasmin."""

import socket
import struct
import threading
import time
import uuid

EXPECTED_USER = "mockuser"
EXPECTED_PASS = "mockpass"


def _read_cstr(data: bytes, offset: int) -> tuple[str, int]:
    end = data.index(b"\x00", offset)
    return data[offset:end].decode("ascii", errors="replace"), end + 1


def _recv_pdu(conn: socket.socket) -> tuple[int, int, int, bytes] | None:
    hdr = b""
    while len(hdr) < 16:
        chunk = conn.recv(16 - len(hdr))
        if not chunk:
            return None
        hdr += chunk
    length, cmd_id, status, seq = struct.unpack(">IIII", hdr)
    body = b""
    while len(body) < length - 16:
        chunk = conn.recv(length - 16 - len(body))
        if not chunk:
            return None
        body += chunk
    return cmd_id, status, seq, body


def _send_pdu(conn: socket.socket, cmd_id: int, status: int, seq: int, body: bytes = b"") -> None:
    hdr = struct.pack(">IIII", 16 + len(body), cmd_id, status, seq)
    conn.sendall(hdr + body)


def handle_client(conn: socket.socket) -> None:
    with conn:
        while True:
            pdu = _recv_pdu(conn)
            if not pdu:
                break
            cmd_id, _status, seq, body = pdu
            if cmd_id in (0x00000001, 0x00000002, 0x00000009):  # bind_*
                sys_id, off = _read_cstr(body, 0)
                pwd, _ = _read_cstr(body, off)
                resp_cmd = cmd_id | 0x80000000
                if sys_id != EXPECTED_USER:
                    _send_pdu(conn, resp_cmd, 0x0000000F, seq)  # ESME_RINVSYSID
                elif pwd != EXPECTED_PASS:
                    _send_pdu(conn, resp_cmd, 0x0000000E, seq)  # ESME_RINVPASWD
                else:
                    _send_pdu(conn, resp_cmd, 0x00000000, seq, b"MOCK_SMSC\x00")
            elif cmd_id == 0x00000015:  # enquire_link
                _send_pdu(conn, 0x80000015, 0, seq)
            elif cmd_id == 0x00000006:  # unbind
                _send_pdu(conn, 0x80000006, 0, seq)
                break
            elif cmd_id == 0x00000004:  # submit_sm
                msg_id = uuid.uuid4().hex[:12].upper()
                _send_pdu(conn, 0x80000004, 0, seq, msg_id.encode("ascii") + b"\x00")
                # Parse src & dst to send DLR back
                _, off = _read_cstr(body, 0)  # service_type
                off += 2  # src ton/npi
                src, off = _read_cstr(body, off)
                off += 2  # dst ton/npi
                dst, off = _read_cstr(body, off)
                # Send deliver_sm DLR after short delay
                def send_dlr(s=src, d=dst, mid=msg_id):
                    time.sleep(0.5)
                    receipt = (
                        f"id:{mid} sub:001 dlvrd:001 submit date:2612111010 "
                        f"done date:2612111010 stat:DELIVRD err:000 text:ok"
                    ).encode("ascii")
                    dlr_body = (
                        b"\x00"  # service_type
                        + struct.pack(">BB", 1, 1)
                        + d.encode("ascii") + b"\x00"
                        + struct.pack(">BB", 1, 1)
                        + s.encode("ascii") + b"\x00"
                        + struct.pack(">BBB", 0x04, 0, 0)  # esm_class=0x04 (DLR)
                        + struct.pack(">BBBBBBB", 0, 0, 0, 0, 0, 0, len(receipt))
                        + receipt
                    )
                    try:
                        _send_pdu(conn, 0x00000005, 0, 999, dlr_body)
                    except OSError:
                        pass
                threading.Thread(target=send_dlr, daemon=True).start()


def main() -> None:
    srv = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
    srv.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
    srv.bind(("0.0.0.0", 2776))
    srv.listen(5)
    print("Mock SMSC listening on 0.0.0.0:2776", flush=True)
    while True:
        c, _ = srv.accept()
        threading.Thread(target=handle_client, args=(c,), daemon=True).start()


if __name__ == "__main__":
    main()
