# Local SMPP Testing Environment (Jasmin SMS Gateway)

Reusable local SMPP v3.4 testing environment using **Jasmin SMS Gateway**, **Redis**, **RabbitMQ**, and a containerized **Python Web UI & CLI** running on Docker Engine in Ubuntu WSL2.

## Architecture

```
Browser (http://127.0.0.1:8080)
        |
        v
smpp_ui (Python Web UI + DLR Webhook on :8081)
        |  JCLI (jasmin:8990) & HTTP API (jasmin:1401)
        v
Local Jasmin SMS Gateway (Redis + RabbitMQ)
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

Open **`http://127.0.0.1:8080`** in your browser. All 4 services (`smpp_test_redis`, `smpp_test_rabbitmq`, `smpp_test_jasmin`, `smpp_test_ui`) start automatically.

## Web UI Tabs

1. **Connectors**: Add, start, stop, test bind, or remove third-party SMPP connectors (`smppccm`).
2. **Connection & Bind Test**: Test raw TCP reachability and direct SMPP v3.4 bind authentication (`ESME_ROK`, `ESME_RINVPASWD`, `ESME_RBINDFAIL`, etc.).
3. **Send SMS & DLR**: Send test SMS through any bound connector and monitor Delivery Receipts (`DELIVRD`, `REJECTD`, `UNDELIV`).
4. **Connection Logs**: View redacted Jasmin logs filtered by connector and error category.
5. **Docs & Guide**: Built-in reference for architecture, workflow, status codes, and commands.

## CLI Usage (Inside Container)

```bash
# List configured SMPP connectors
docker compose exec smpp_ui python3 cli.py list-connectors

# Add a connector
docker compose exec smpp_ui python3 cli.py add-connector \
  --cid airtel_test \
  --provider "Airtel" \
  --host smpp.example.com \
  --port 2775 \
  --username YOUR_SYSTEM_ID \
  --password YOUR_PASSWORD \
  --bind TRX \
  --throughput 10 \
  --timeout 30

# Test TCP & SMPP Bind
docker compose exec smpp_ui python3 cli.py test-tcp --host smpp.example.com --port 2775
docker compose exec smpp_ui python3 cli.py test-bind --cid airtel_test

# Send test SMS & check history/DLRs
docker compose exec smpp_ui python3 cli.py send-sms \
  --cid airtel_test \
  --sender MYBRAND \
  --to 919876543210 \
  --content "Test SMS via Jasmin"
docker compose exec smpp_ui python3 cli.py sms-history
docker compose exec smpp_ui python3 cli.py dlrs

# View logs (passwords redacted)
docker compose exec smpp_ui python3 cli.py logs --cid airtel_test --lines 80
```

## Local Demo SMSC (Optional)

To test SMS sending and DLR delivery locally without a live provider:

```bash
python3 tests/mock_smsc.py
```

Then add a connector in the Web UI with Host `host.docker.internal`, Port `2776`, Username `mockuser`, Password `mockpass`, Bind Mode `TRX`.

## Rebuild After Code Changes

```bash
docker compose up -d --build
```
