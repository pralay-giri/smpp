"""Telnet-based client for Jasmin JCLI management console."""

import re
import socket
import time
from typing import Iterable

from app.config import settings

ANSI_RE = re.compile(r"\x1b\[[0-9;?]*[A-Za-z]|\x1b[c=>]")


def _strip_telnet_and_ansi(data: bytes) -> str:
    """Remove Telnet IAC sequences and ANSI terminal escapes."""
    out = bytearray()
    i = 0
    n = len(data)
    while i < n:
        b = data[i]
        if b == 255:  # IAC
            if i + 1 < n:
                cmd = data[i + 1]
                if cmd in (251, 252, 253, 254) and i + 2 < n:  # WILL/WONT/DO/DONT
                    i += 3
                    continue
                if cmd == 250:  # SB ... SE
                    j = i + 2
                    while j + 1 < n and not (data[j] == 255 and data[j + 1] == 240):
                        j += 1
                    i = j + 2
                    continue
                i += 2
                continue
        out.append(b)
        i += 1
    text = out.decode("utf-8", errors="replace")
    text = ANSI_RE.sub("", text)
    return text.replace("\r", "")


class JcliError(RuntimeError):
    """Raised when JCLI connection, authentication, or command execution fails."""


class JcliClient:
    """Context-managed client for Jasmin JCLI."""

    def __init__(
        self,
        host: str | None = None,
        port: int | None = None,
        username: str | None = None,
        password: str | None = None,
        timeout: float = 5.0,
    ) -> None:
        self.host = host or settings.JCLI_HOST
        self.port = port or settings.JCLI_PORT
        self.username = username or settings.JCLI_USER
        self.password = password or settings.JCLI_PASSWORD
        self.timeout = timeout
        self._sock: socket.socket | None = None

    def __enter__(self) -> "JcliClient":
        self.connect()
        return self

    def __exit__(self, exc_type, exc_val, exc_tb) -> None:
        self.close()

    def _read_until(self, markers: tuple[str, ...], timeout: float = 4.0) -> str:
        if not self._sock:
            raise JcliError("Not connected to JCLI")
        deadline = time.monotonic() + timeout
        buf = b""
        self._sock.settimeout(0.25)
        while time.monotonic() < deadline:
            try:
                chunk = self._sock.recv(4096)
                if not chunk:
                    break
                buf += chunk
                decoded = _strip_telnet_and_ansi(buf)
                if any(m in decoded for m in markers):
                    return decoded
            except socket.timeout:
                decoded = _strip_telnet_and_ansi(buf)
                if any(m in decoded for m in markers):
                    return decoded
        return _strip_telnet_and_ansi(buf)

    def connect(self) -> None:
        try:
            self._sock = socket.create_connection((self.host, self.port), timeout=self.timeout)
        except OSError as exc:
            raise JcliError(f"Failed to connect to Jasmin JCLI at {self.host}:{self.port}: {exc}") from exc

        banner = self._read_until(("Authentication required.", "Username:", "jcli :"))
        if "jcli :" in banner:
            return

        self._sock.sendall((self.username + "\r\n").encode("utf-8"))
        resp = self._read_until(("Password:", "Authentication failed", "jcli :"))
        if "Password:" not in resp and "jcli :" not in resp:
            raise JcliError(f"Unexpected JCLI username prompt response: {resp.strip()}")

        self._sock.sendall((self.password + "\r\n").encode("utf-8"))
        auth_resp = self._read_until(("jcli :", "Authentication failed", "Incorrect"))
        if "jcli :" not in auth_resp:
            raise JcliError("JCLI authentication failed")

    def execute(self, command: str, prompt: str = "jcli :") -> str:
        if not self._sock:
            raise JcliError("Not connected to JCLI")
        self._sock.sendall((command + "\r\n").encode("utf-8"))
        raw = self._read_until((prompt, "> "))
        lines = raw.splitlines()
        # Drop echoed command on first line and trailing prompt
        if lines and lines[0].strip() == command.strip():
            lines = lines[1:]
        if lines and lines[-1].strip() in ("jcli :", ">"):
            lines = lines[:-1]
        return "\n".join(lines).strip()

    def execute_interactive(self, initial_cmd: str, lines: Iterable[str]) -> str:
        """Run an interactive JCLI command (e.g. smppccm -a, mtrouter -a)."""
        if not self._sock:
            raise JcliError("Not connected to JCLI")
        self._sock.sendall((initial_cmd + "\r\n").encode("utf-8"))
        out = self._read_until(("> ", "jcli :"))
        if "jcli :" in out and ">" not in out:
            return out
        for line in lines:
            self._sock.sendall((line + "\r\n").encode("utf-8"))
            resp = self._read_until(("> ", "jcli :"))
            out += "\n" + resp
            if "jcli :" in resp and not resp.rstrip().endswith(">"):
                break
        return out.strip()

    def persist(self) -> str:
        return self.execute("persist")

    def close(self) -> None:
        if self._sock:
            try:
                self._sock.sendall(b"quit\r\n")
            except OSError:
                pass
            try:
                self._sock.close()
            finally:
                self._sock = None
