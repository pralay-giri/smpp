#!/usr/bin/env python3
"""CLI tool for managing and testing SMPP connectors via Jasmin SMS Gateway."""

import argparse
import json
import os
import sys

from app import connectors, smpp_tester, sms_service


def main() -> int:
    parser = argparse.ArgumentParser(description="Local SMPP Testing CLI (Jasmin)")
    sub = parser.add_subparsers(dest="command", required=True)

    # Connector management
    p_add = sub.add_parser("add-connector", help="Add a third-party SMPP connector")
    p_add.add_argument("--cid", required=True, help="Connector ID (e.g. airtel_test)")
    p_add.add_argument("--provider", required=True, help="Provider name (e.g. Airtel)")
    p_add.add_argument("--host", required=True, help="SMSC hostname or IP")
    p_add.add_argument("--port", type=int, required=True, help="SMSC port")
    p_add.add_argument("--username", required=True, help="SMPP System ID / Username")
    p_add.add_argument("--password", required=True, help="SMPP Password")
    p_add.add_argument("--bind", default="TRX", choices=["TRX", "TX", "RX"], help="Bind mode")
    p_add.add_argument("--systype", default="", help="Optional system_type")
    p_add.add_argument("--throughput", type=int, default=10, help="Submit throughput (SMS/sec)")
    p_add.add_argument("--timeout", type=int, default=30, help="Bind timeout (seconds)")

    p_list = sub.add_parser("list-connectors", help="List all SMPP connectors and status")

    p_show = sub.add_parser("show-connector", help="Show connector config (password redacted)")
    p_show.add_argument("--cid", required=True)

    p_start = sub.add_parser("start-connector", help="Start and bind an SMPP connector")
    p_start.add_argument("--cid", required=True)

    p_stop = sub.add_parser("stop-connector", help="Stop and unbind an SMPP connector")
    p_stop.add_argument("--cid", required=True)

    p_rm = sub.add_parser("remove-connector", help="Remove an SMPP connector")
    p_rm.add_argument("--cid", required=True)

    sub.add_parser("add-from-env", help="Add SMPP connector using SMPP_* variables from .env")

    # Phase 3: Connection & Bind testing
    p_tcp = sub.add_parser("test-tcp", help="Test TCP connectivity to an SMSC")
    p_tcp.add_argument("--host", required=True)
    p_tcp.add_argument("--port", type=int, required=True)
    p_tcp.add_argument("--timeout", type=float, default=5.0)

    p_bind = sub.add_parser("test-bind", help="Test SMPP bind authentication (direct or Jasmin)")
    p_bind.add_argument("--cid", help="Existing Jasmin connector ID to start and verify")
    p_bind.add_argument("--host", help="SMSC host for direct SMPP v3.4 probe")
    p_bind.add_argument("--port", type=int, help="SMSC port for direct SMPP v3.4 probe")
    p_bind.add_argument("--username", help="SMPP System ID for direct probe")
    p_bind.add_argument("--password", help="SMPP Password for direct probe")
    p_bind.add_argument("--bind", default="TRX", choices=["TRX", "TX", "RX"])
    p_bind.add_argument("--systype", default="")

    p_logs = sub.add_parser("logs", help="View categorized Jasmin logs (passwords redacted)")
    p_logs.add_argument("--cid", help="Optional connector ID")
    p_logs.add_argument("--lines", type=int, default=80)

    # Phase 4: SMS & DLR testing
    p_sms = sub.add_parser("send-sms", help="Send a test SMS via a selected SMPP connector")
    p_sms.add_argument("--cid", required=True, help="Connector ID")
    p_sms.add_argument("--sender", required=True, help="Sender ID")
    p_sms.add_argument("--to", required=True, help="Recipient mobile number")
    p_sms.add_argument("--content", required=True, help="Message text")
    p_sms.add_argument("--dlr-url", help="Optional DLR callback URL")

    sub.add_parser("dlrs", help="List received Delivery Receipts (DLR)")
    sub.add_parser("sms-history", help="List sent test SMS messages and DLR status")

    args = parser.parse_args()

    try:
        if args.command == "add-connector":
            res = connectors.add_connector(
                cid=args.cid,
                provider_name=args.provider,
                host=args.host,
                port=args.port,
                username=args.username,
                password=args.password,
                bind_mode=args.bind,
                systype=args.systype,
                submit_throughput=args.throughput,
                bind_timeout=args.timeout,
            )
            print(json.dumps(res, indent=2))
        elif args.command == "list-connectors":
            print(json.dumps(connectors.list_connectors(), indent=2))
        elif args.command == "show-connector":
            print(json.dumps(connectors.show_connector(args.cid), indent=2))
        elif args.command == "start-connector":
            print(connectors.start_connector(args.cid))
        elif args.command == "stop-connector":
            print(connectors.stop_connector(args.cid))
        elif args.command == "remove-connector":
            print(connectors.remove_connector(args.cid))
        elif args.command == "add-from-env":
            res = connectors.add_connector(
                cid=os.environ["SMPP_CID"],
                provider_name=os.getenv("SMPP_PROVIDER_NAME", os.environ["SMPP_CID"]),
                host=os.environ["SMPP_HOST"],
                port=int(os.environ["SMPP_PORT"]),
                username=os.environ["SMPP_USERNAME"],
                password=os.environ["SMPP_PASSWORD"],
                bind_mode=os.getenv("SMPP_BIND_MODE", "TRX"),
                systype=os.getenv("SMPP_SYSTYPE", ""),
                submit_throughput=int(os.getenv("SMPP_THROUGHPUT", "10")),
                bind_timeout=int(os.getenv("SMPP_TIMEOUT", "30")),
            )
            print(json.dumps(res, indent=2))
        elif args.command == "test-tcp":
            print(json.dumps(smpp_tester.test_tcp(args.host, args.port, args.timeout), indent=2))
        elif args.command == "test-bind":
            if args.cid:
                print(json.dumps(smpp_tester.test_jasmin_connector_bind(args.cid), indent=2))
            elif args.host and args.port and args.username and args.password:
                print(
                    json.dumps(
                        smpp_tester.test_smpp_bind_direct(
                            args.host, args.port, args.username, args.password, args.bind, args.systype
                        ),
                        indent=2,
                    )
                )
            else:
                raise ValueError("Provide either --cid or (--host, --port, --username, --password)")
        elif args.command == "logs":
            lines = smpp_tester.read_connector_logs(args.cid, args.lines)
            print(json.dumps({"lines": lines, "categorized": smpp_tester.categorize_logs(lines)}, indent=2))
        elif args.command == "send-sms":
            res = sms_service.send_test_sms(
                cid=args.cid,
                sender_id=args.sender,
                recipient=args.to,
                content=args.content,
                dlr_url=args.dlr_url,
            )
            print(json.dumps(res, indent=2))
        elif args.command == "dlrs":
            print(json.dumps(sms_service.list_dlr_events(), indent=2))
        elif args.command == "sms-history":
            print(json.dumps(sms_service.list_sms_history(), indent=2))
    except Exception as exc:
        print(f"ERROR: {exc}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
