"""Symmetric encryption helper for storing SMPP connector passwords in MySQL."""

import base64
import hashlib
import os

from cryptography.fernet import Fernet, InvalidToken

from app.config import settings


def _get_fernet() -> Fernet:
    secret = os.getenv("APP_SECRET_KEY") or f"{settings.JCLI_PASSWORD}:{settings.MYSQL_PASSWORD}:smpp_gateway"
    digest = hashlib.sha256(secret.encode("utf-8")).digest()
    key = base64.urlsafe_b64encode(digest)
    return Fernet(key)


def encrypt_secret(plaintext: str) -> str:
    if not plaintext:
        return ""
    return _get_fernet().encrypt(plaintext.encode("utf-8")).decode("ascii")


def decrypt_secret(token: str) -> str:
    if not token:
        return ""
    try:
        return _get_fernet().decrypt(token.encode("ascii")).decode("utf-8")
    except InvalidToken as exc:
        raise RuntimeError("Stored connector password could not be decrypted; please edit and re-enter password.") from exc
