# Local SMPP Testing Environment (Jasmin SMS Gateway + PHP/Laravel)

Reusable local SMPP v3.4 testing environment using **Jasmin SMS Gateway**, **Redis**, **RabbitMQ**, **MySQL 8.0**, **phpMyAdmin**, and a **PHP 8.4 / Laravel** Web UI & Artisan CLI running on Docker Engine in Ubuntu WSL2.

## Architecture

```
Browser (http://127.0.0.1:18080)       phpMyAdmin (http://127.0.0.1:18082)
        |                                       |
        v                                       v
smpp_ui (PHP 8.4 / Laravel + Apache :80) -> mysql (MySQL 8.0 :13306)
        |  JCLI (jasmin:8990) & HTTP API (jasmin:1401) [internal only]
        v
Jasmin SMS Gateway (Redis + RabbitMQ)
        |  SMPP v3.4 Client Bind (TRX / TX / RX)
        v
Third-Party SMS Provider (SMSC)
```

## Project Structure

- `laravel-ui/` — Active PHP 8.4 / Laravel Web UI, API, and Artisan CLI (`smpp_laravel_ui`)
- `python-ui/` — Legacy Python UI/CLI (commented out in `docker-compose.yml`)
- `docker-compose.yml` — Service orchestration (`mysql`, `phpmyadmin`, `redis`, `rabbitmq`, `jasmin`, `smpp_ui`)
- `.env.example` / `.env` — Port and credential configuration (`.env` is gitignored)
- `logs/jasmin/` — Jasmin gateway logs (mounted read-only into `smpp_ui`)
- `tests/mock_smsc.py` — Optional local SMPP v3.4 mock SMSC for offline testing

## Quick Start

```bash
cp .env.example .env
docker compose up -d
docker compose ps
```

## Ports (External Host vs. Internal Docker Network)

### External / Host Ports (Bound to `127.0.0.1` only)

| Service | Container | `.env` Variable | Host Port | Access URL |
|---|---|---|---|---|
| **Laravel Web UI** | `smpp_laravel_ui` | `WEB_UI_PORT` | `18080` | `http://127.0.0.1:18080` |
| **phpMyAdmin** | `smpp_phpmyadmin` | `PHPMYADMIN_PORT` | `18082` | `http://127.0.0.1:18082` |
| **MySQL 8.0** | `smpp_mysql` | `MYSQL_PORT` | `13306` | `127.0.0.1:13306` |

### Internal Docker Network Ports (Not Exposed on Host)

- `smpp_ui` (`smpp-ui`): `80` (Laravel Web UI & DLR webhook `http://smpp-ui:80/api/dlr`)
- `jasmin`: `8990` (JCLI), `1401` (HTTP `/send`), `2775` (SMPP server)
- `mysql`: `3306`
- `phpmyadmin`: `80`
- `redis`: `6379`
- `rabbitmq`: `5672`

## Web UI Features (`http://127.0.0.1:18080`)

Responsive 6-tab console with loading spinners, disabled button states during requests, and toast alert notifications:

1. **Connectors**
   - Add and edit third-party SMPP connectors (`cid`, `provider_name`, `host`, `port`, `username`, `password`, `systype`, `default_sender_id`, `bind_mode` `TRX`/`TX`/`RX`, `submit_throughput`, `bind_timeout`).
   - Passwords are encrypted in MySQL (`password_enc` via Laravel `Crypt`); clicking **Start**, **Test Bind**, or **Update Connector** automatically restores missing connectors into Jasmin.
2. **Connection & Bind Test**
   - **Test TCP Connectivity:** Checks DNS resolution, TCP reachability, and latency (ms).
   - **Test SMPP Bind (Direct):** Sends a raw SMPP v3.4 `bind_*` + `unbind` probe (`ESME_ROK`, `ESME_RINVPASWD`, `ESME_RINVSYSID`, `ESME_RBINDFAIL`).
3. **Send SMS & DLR**
   - **Sender ID** is auto-filled from the selected connector's `Default Sender ID` (read-only).
   - Submits test SMS via Jasmin HTTP `/send` (`dlr=yes`, `dlr-level=2`) and monitors `SMS & DLR History` (`Message ID`, `CID`, `SMSC IP:Port`, `Sender`, `Recipient`, `Message`, `Submit`, `DLR Status`, `Err`, `Submitted (IST)`, `Delivered (IST)`).
4. **Connection Logs**
   - Reads only important Jasmin logs (`default-*.log`, `messages.log`, `dlr-thrower.log`, `http-api.log`), redacts passwords, and categorizes into `TCP Errors`, `Auth / Bind Failures`, `Disconnects`, `Submit Errors`, and `DLR Events`.
5. **SMPP Payloads**
   - Displays outgoing and incoming SMPP PDUs (`bind_*`, `unbind*`, `submit_sm*`, `deliver_sm*` — `enquire_link` is excluded) stored as JSON in MySQL `smpp_pdu_logs`, with connector/command filters (showing provider names), **Show Log** modal, and **Copy** JSON buttons.
6. **Docs & Guide**
   - Built-in architecture, workflow, status code reference, and commands.

## MySQL Database (`jasmin_smpp`)

Viewable via **phpMyAdmin** (`http://127.0.0.1:18082`):

- `providers` — Connector config & encrypted `password_enc`
- `sms_messages` — Submitted test SMS history
- `dlr_events` — Delivery receipt callbacks & raw payloads
- `smpp_pdu_logs` — Structured JSON PDU logs (`bind`, `unbind`, `submit_sm`, `deliver_sm`)
- `pdu_sync_state` — Watermark timestamp so truncated logs are not re-imported

## Laravel Artisan CLI

```bash
docker compose exec smpp_ui php artisan smpp:cli list
docker compose exec smpp_ui php artisan smpp:cli test-tcp --host=smpp.example.com --port=2002
docker compose exec smpp_ui php artisan smpp:cli test-bind --cid=IOTIV_140
docker compose exec smpp_ui php artisan smpp:cli send --cid=IOTIV_140 --sender=BUZTES --to=919876543210 --content="Test SMS"
docker compose exec smpp_ui php artisan smpp:cli history
```

## Server Deployment

1. Upload `docker-compose.yml`, `.env.example` (copied to `.env`), and `laravel-ui/`.
2. Ensure writable Laravel directories: `chmod -R 775 laravel-ui/storage laravel-ui/bootstrap/cache`.
3. Export/import schema on a fresh server:
   ```bash
   docker exec smpp_mysql mysqldump -usmpp_user -psmpp_db_pass --no-data jasmin_smpp > schema.sql
   docker compose up -d --build
   docker exec -i smpp_mysql mysql -usmpp_user -psmpp_db_pass jasmin_smpp < schema.sql
   ```
