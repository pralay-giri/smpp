"""Configuration loader reading from .env without external dependencies."""

import os
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent.parent


def load_dotenv(env_path: Path | None = None) -> dict[str, str]:
    path = env_path or (BASE_DIR / ".env")
    values: dict[str, str] = {}
    if not path.exists():
        return values
    for raw_line in path.read_text(encoding="utf-8").splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, val = line.split("=", 1)
        key = key.strip()
        val = val.strip().strip('"').strip("'")
        values[key] = val
        os.environ.setdefault(key, val)
    return values


load_dotenv()


class Settings:
    JCLI_HOST: str = os.getenv("JASMIN_JCLI_HOST", "127.0.0.1")
    JCLI_PORT: int = int(os.getenv("JASMIN_JCLI_PORT", "8990"))
    JCLI_USER: str = os.getenv("JASMIN_JCLI_USER", "jcliadmin")
    JCLI_PASSWORD: str = os.getenv("JASMIN_JCLI_PASSWORD", "jclipwd")

    HTTP_HOST: str = os.getenv("JASMIN_HTTP_HOST", "127.0.0.1")
    HTTP_PORT: int = int(os.getenv("JASMIN_HTTP_PORT", "1401"))

    API_USER: str = os.getenv("JASMIN_API_USER", "smpp_tester")
    API_PASSWORD: str = os.getenv("JASMIN_API_PASSWORD", "smpp_tester_pwd")

    WEB_UI_HOST: str = os.getenv("WEB_UI_HOST", "127.0.0.1")
    WEB_UI_PORT: int = int(os.getenv("WEB_UI_PORT", "8080"))
    DLR_CALLBACK_HOST: str = os.getenv("DLR_CALLBACK_HOST", "host.docker.internal")
    DLR_CALLBACK_PORT: int = int(os.getenv("DLR_CALLBACK_PORT", "8081"))
    TZ_OFFSET_MINUTES: int = int(os.getenv("TZ_OFFSET_MINUTES", "330"))

    MYSQL_HOST: str = os.getenv("MYSQL_HOST", "127.0.0.1")
    MYSQL_PORT: int = int(os.getenv("MYSQL_PORT", "3306"))
    MYSQL_DATABASE: str = os.getenv("MYSQL_DATABASE", "jasmin_smpp")
    MYSQL_USER: str = os.getenv("MYSQL_USER", "smpp_user")
    MYSQL_PASSWORD: str = os.getenv("MYSQL_PASSWORD", "smpp_db_pass")

    JASMIN_LOG_DIR: Path = BASE_DIR / "logs" / "jasmin"


settings = Settings()
