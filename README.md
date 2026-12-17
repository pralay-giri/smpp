# Local SMPP Testing Environment (Jasmin SMS Gateway)

Reusable local SMPP v3.4 testing environment using **Jasmin SMS Gateway**, **Redis**, **RabbitMQ**, **MySQL 8.0**, **phpMyAdmin**, and a containerized **Python Web UI & CLI** running on Docker Engine in Ubuntu WSL2.

## Architecture

```
Browser (http://127.0.0.1:18080)       phpMyAdmin (http://127.0.0.1:18082)
        |                                       |
        v                                       v
smpp_ui (Python Web UI + DLR :8081) -----> mysql (MySQL 8.0 :13306)
        |  JCLI (jasmin:8990) & HTTP API (jasmin:1401)
        v
Jasmin SMS Gateway (Redis + RabbitMQ)
        |  SMPP v3.4 Client Bind (TRX / TX / RX)
        v
Third-Party SMS Provider (SMSC)
```

## Quick Start

```bash
cp .env.example .env
docker compose up -d
docker compose ps
```

### Services & Ports (Localhost Only)

| Service | Container | Host Port / URL | Purpose |
|---|---|---|---|
| **SMPP Web UI** | `smpp_test_ui` | `http://127.0.0.1:18080` | Web console & DLR webhook (`:8081` internal) |
| **phpMyAdmin** | `smpp_phpmyadmin` | `http://127.0.0.1:18082` | MySQL database browser |
| **MySQL 8.0** | `smpp_mysql` | `127.0.0.1:13306` | Stores `providers`, `sms_messages`, `dlr_events` |
| **Jasmin JCLI** | `smpp_test_jasmin` | `127.0.0.1:18990` | Jasmin management console |
| **Jasmin HTTP API** | `smpp_test_jasmin` | `127.0.0.1:11401` | Jasmin `/send` HTTP endpoint |
| **Redis** | `smpp_test_redis` | internal `6379` | Jasmin state & DLR correlation |
| **RabbitMQ** | `smpp_test_rabbitmq` | internal `5672` | Jasmin AMQP message broker |

## Environment Configuration (`.env`)

Copy `.env.example` to `.env` (`.env` is gitignored):

- `JASMIN_JCLI_HOST`, `JASMIN_JCLI_PORT` (`18990`), `JASMIN_JCLI_USER`, `JASMIN_JCLI_PASSWORD`
- `JASMIN_HTTP_HOST`, `JASMIN_HTTP_PORT` (`11401`), `JASMIN_API_USER`, `JASMIN_API_PASSWORD`
- `WEB_UI_HOST` (`127.0.0.1`), `WEB_UI_PORT` (`18080`), `DLR_CALLBACK_PORT` (`8081`), `TZ_OFFSET_MINUTES` (`330` for IST `+05:30`)
- `MYSQL_HOST`, `MYSQL_PORT` (`13306`), `MYSQL_DATABASE` (`jasmin_smpp`), `MYSQL_USER`, `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD`, `PHPMYADMIN_PORT` (`18082`)

## Web UI Features (`http://127.0.0.1:18080`)

Responsive 5-tab console with loading spinners, disabled button states during requests, and toast alert notifications:

1. **Connectors**
   - Add and edit third-party SMPP connectors (`cid`, `provider_name`, `host`, `port`, `username`, `password`, `systype`, `default_sender_id`, `bind_mode` `TRX`/`TX`/`RX`, `submit_throughput`, `bind_timeout`).
   - Start, Stop, Test Bind, Edit, or Remove connectors.
   - Displays live Jasmin service state (`started`/`stopped`) and SMPP session state (`BOUND_TRX`, `BOUND_TX`, `BOUND_RX`, `NONE`).
2. **Connection & Bind Test**
   - **Test TCP Connectivity:** Checks DNS resolution, TCP reachability, and latency (ms).
   - **Test SMPP Bind (Direct):** Sends an SMPP v3.4 `bind_*` + `unbind` probe to distinguish TCP failures from authentication errors (`ESME_ROK`, `ESME_RINVPASWD`, `ESME_RINVSYSID`, `ESME_RBINDFAIL`).
3. **Send SMS & DLR**
   - Select a bound connector; **Sender ID** is auto-filled from the connector's `Default Sender ID` (read-only).
   - Sends test SMS via Jasmin HTTP `/send` (`dlr=yes`, `dlr-level=2`) and captures `submit_sm` status & `message_id`.
   - **SMS & DLR History** table displays `Message ID`, `CID`, `SMSC (IP:Port)`, `Sender`, `Recipient`, `Message`, `Submit`, `DLR Status`, `Err`, `Submitted (IST)`, and `Delivered (IST)`.
4. **Connection Logs**
   - Reads Jasmin logs from `logs/jasmin/`, redacts passwords (`********`), and filters by connector and category (`TCP Errors`, `Auth / Bind Failures`, `Disconnects`, `Submit Errors`, `DLR Events`).
5. **Docs & Guide**
   - Built-in architecture diagram, workflow steps, SMPP/DLR status reference, and quick commands.

## MySQL Database (`jasmin_smpp`)

Managed via **phpMyAdmin** (`http://127.0.0.1:18082`):

- `providers`: Connector metadata (`cid`, `provider_name`, `host`, `port`, `username`, `systype`, `bind_mode`, `default_sender_id`, `smpp_version`, `submit_throughput`, `bind_timeout`, timestamps). Passwords are **not** stored in MySQL.
- `sms_messages`: Submitted test SMS (`message_id`, `cid`, `sender_id`, `recipient`, `content`, `submit_status`, `submit_response`, `submitted_at`).
- `dlr_events`: Incoming delivery receipts (`message_id`, `recipient`, `delivery_status`, `error_code`, `raw_payload`, `submitted_at`, `delivered_at`).

## HTTP API Endpoints (`server.py`)

- `GET /` — Web UI (`static/index.html`)
- `GET /api/connectors` — List connectors merged with live Jasmin status
- `GET /api/connectors/<cid>` — Show connector config (password redacted)
- `POST /api/connectors` — Add connector (`smppccm -a` + `persist` + MySQL)
- `PUT /api/connectors/<cid>` — Update connector (`smppccm -u` + `persist` + MySQL)
- `DELETE /api/connectors/<cid>` — Stop & remove connector
- `POST /api/connectors/<cid>/start` | `/stop` — Start or stop connector
- `POST /api/test/tcp` — Run TCP reachability check
- `POST /api/test/bind` — Run Jasmin connector bind test (`cid`) or direct SMPP probe
- `POST /api/sms/send` — Ensure `DefaultRoute` & submit test SMS
- `GET /api/sms/history` — List SMS history joined with SMSC host/port and latest DLR (IST)
- `GET /api/dlrs` — List DLR events
- `GET|POST /api/dlr` — Jasmin DLR webhook receiver (port `8081` internal)
- `GET /api/logs` — Return redacted & categorized Jasmin logs

## CLI Commands (`cli.py`)

Run inside the `smpp_ui` container:

```bash
# Connector management
docker compose exec smpp_ui python3 cli.py list-connectors
docker compose exec smpp_ui python3 cli.py add-connector --cid airtel_test --provider "Airtel" --host smpp.example.com --port 2002 --username USER --password PASS --bind TRX
docker compose exec smpp_ui python3 cli.py show-connector --cid airtel_test
docker compose exec smpp_ui python3 cli.py start-connector --cid airtel_test
docker compose exec smpp_ui python3 cli.py stop-connector --cid airtel_test
docker compose exec smpp_ui python3 cli.py remove-connector --cid airtel_test

# Connection & bind testing
docker compose exec smpp_ui python3 cli.py test-tcp --host smpp.example.com --port 2002
docker compose exec smpp_ui python3 cli.py test-bind --cid airtel_test
docker compose exec smpp_ui python3 cli.py test-bind --host smpp.example.com --port 2002 --username USER --password PASS --bind TRX
docker compose exec smpp_ui python3 cli.py logs --cid airtel_test --lines 80

# SMS & DLR
docker compose exec smpp_ui python3 cli.py send-sms --cid airtel_test --sender MYBRAND --to 919876543210 --content "Test SMS"
docker compose exec smpp_ui python3 cli.py sms-history
docker compose exec smpp_ui python3 cli.py dlrs
```

## Module & Function Reference

- **[app/config.py](file:///home/pralay/projects/smpp_test/app/config.py)**: `load_dotenv()`, `Settings` (`settings`).
- **[app/db.py](file:///home/pralay/projects/smpp_test/app/db.py)**: `init_db()`, `get_conn()` (MySQL via `pymysql`).
- **[app/jcli_client.py](file:///home/pralay/projects/smpp_test/app/jcli_client.py)**: `JcliClient` (`connect`, `execute`, `execute_interactive`, `persist`, `close`).
- **[app/connectors.py](file:///home/pralay/projects/smpp_test/app/connectors.py)**: `validate_host()`, `validate_port()`, `normalize_bind_mode()`, `validate_cid()`, `add_connector()`, `update_connector()`, `start_connector()`, `stop_connector()`, `remove_connector()`, `list_connectors()`, `show_connector()`.
- **[app/smpp_tester.py](file:///home/pralay/projects/smpp_test/app/smpp_tester.py)**: `redact_sensitive()`, `test_tcp()`, `test_smpp_bind_direct()`, `test_jasmin_connector_bind()`, `read_connector_logs()`, `categorize_logs()`.
- **[app/sms_service.py](file:///home/pralay/projects/smpp_test/app/sms_service.py)**: `validate_recipient()`, `validate_sender()`, `ensure_api_user_and_group()`, `set_default_mt_route()`, `send_test_sms()`, `record_dlr()`, `list_sms_history()`, `list_dlr_events()`.

## Local Demo SMSC (Optional)

```bash
python3 tests/mock_smsc.py
```

Listens on port `2776` (`mockuser` / `mockpass`), accepts `submit_sm`, and returns `DELIVRD` receipts. Add it in the Web UI with Host `host.docker.internal` and Port `2776`.

## Rebuild After Code Changes

```bash
docker compose up -d --build
```
