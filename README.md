# Local SMPP Testing Environment (Jasmin SMS Gateway)

Reusable local SMPP v3.4 testing environment using **Jasmin SMS Gateway**, **Redis**, and **RabbitMQ** running on Docker Engine in Ubuntu WSL2.

## Architecture

```
Third-party SMS Provider (SMSC)
        |
        | SMPP v3.4 (Client Bind: TRX / TX / RX)
        v
Local Jasmin SMS Gateway (Docker)
        |
        | JCLI (127.0.0.1:8990) & HTTP API (127.0.0.1:1401)
        v
Local Testing CLI & Web UI (127.0.0.1:8080)
```

## Phase 1: Start Infrastructure

```bash
cp .env.example .env
docker compose up -d
docker compose ps
```

## Phase 2: Manage SMPP Connectors (`smppccm`)

```bash
# Add a third-party SMPP connector
python3 cli.py add-connector \
  --cid airtel_test \
  --provider "Airtel" \
  --host smpp.example.com \
  --port 2775 \
  --username YOUR_SYSTEM_ID \
  --password YOUR_PASSWORD \
  --bind TRX \
  --throughput 10 \
  --timeout 30

# List connectors and live session state
python3 cli.py list-connectors

# Inspect connector config (password redacted)
python3 cli.py show-connector --cid airtel_test

# Start / Stop / Remove
python3 cli.py start-connector --cid airtel_test
python3 cli.py stop-connector --cid airtel_test
python3 cli.py remove-connector --cid airtel_test
```

## Phase 3: Test TCP Connectivity & SMPP Bind

```bash
# 1. Test raw TCP reachability
python3 cli.py test-tcp --host smpp.example.com --port 2775

# 2. Test SMPP v3.4 Bind directly (distinguishes TCP vs Auth errors)
python3 cli.py test-bind \
  --host smpp.example.com \
  --port 2775 \
  --username YOUR_SYSTEM_ID \
  --password YOUR_PASSWORD \
  --bind TRX

# 3. Start and verify a configured Jasmin connector
python3 cli.py test-bind --cid airtel_test

# 4. View categorized logs (passwords redacted)
python3 cli.py logs --cid airtel_test --lines 80
```

## Phase 4: Send Test SMS & Monitor DLR

```bash
python3 cli.py send-sms \
  --cid airtel_test \
  --sender MYBRAND \
  --to 919876543210 \
  --content "Test SMS via Jasmin"

python3 cli.py sms-history
python3 cli.py dlrs
```

## Phase 5: Local Web Testing Interface

```bash
python3 server.py
```

Open `http://127.0.0.1:8080` in your browser.
