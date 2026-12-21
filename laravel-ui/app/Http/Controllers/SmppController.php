<?php

namespace App\Http\Controllers;

use App\Services\ConnectorService;
use App\Services\PduLoggerService;
use App\Services\SmppTesterService;
use App\Services\SmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SmppController extends Controller
{
    public function __construct(
        private readonly ConnectorService $connectors,
        private readonly SmppTesterService $tester,
        private readonly SmsService $sms,
        private readonly PduLoggerService $pduLogger
    ) {}

    public function listConnectors(): JsonResponse
    {
        return response()->json(['connectors' => $this->connectors->listConnectors()]);
    }

    public function showConnector(string $cid): JsonResponse
    {
        return response()->json(['connector' => $this->connectors->showConnector($cid)]);
    }

    public function addConnector(Request $request): JsonResponse
    {
        $data = $request->all();
        $res = $this->connectors->addConnector(
            cid: (string) ($data['cid'] ?? ''),
            providerName: (string) ($data['provider_name'] ?? ($data['cid'] ?? '')),
            host: (string) ($data['host'] ?? ''),
            port: $data['port'] ?? 0,
            username: (string) ($data['username'] ?? ''),
            password: (string) ($data['password'] ?? ''),
            bindMode: (string) ($data['bind_mode'] ?? 'TRX'),
            systype: (string) ($data['systype'] ?? ''),
            defaultSenderId: (string) ($data['default_sender_id'] ?? ''),
            submitThroughput: (int) ($data['submit_throughput'] ?? 10),
            bindTimeout: (int) ($data['bind_timeout'] ?? 30),
        );
        return response()->json($res, 201);
    }

    public function updateConnector(Request $request, string $cid): JsonResponse
    {
        $res = $this->connectors->updateConnector($cid, $request->all());
        return response()->json($res);
    }

    public function removeConnector(string $cid): JsonResponse
    {
        return response()->json(['message' => $this->connectors->removeConnector($cid)]);
    }

    public function startConnector(string $cid): JsonResponse
    {
        return response()->json(['message' => $this->connectors->startConnector($cid)]);
    }

    public function stopConnector(string $cid): JsonResponse
    {
        return response()->json(['message' => $this->connectors->stopConnector($cid)]);
    }

    public function testTcp(Request $request): JsonResponse
    {
        $res = $this->tester->testTcp(
            (string) $request->input('host', ''),
            $request->input('port', 0),
            (float) $request->input('timeout', 5.0)
        );
        return response()->json($res);
    }

    public function testBind(Request $request): JsonResponse
    {
        if ($request->filled('cid')) {
            return response()->json($this->tester->testJasminConnectorBind((string) $request->input('cid')));
        }
        $res = $this->tester->testSmppBindDirect(
            host: (string) $request->input('host', ''),
            port: $request->input('port', 0),
            username: (string) $request->input('username', ''),
            password: (string) $request->input('password', ''),
            bindMode: (string) $request->input('bind_mode', 'TRX'),
            systype: (string) $request->input('systype', ''),
        );
        return response()->json($res);
    }

    public function sendSms(Request $request): JsonResponse
    {
        $sdt = $request->input('schedule_delivery_time');
        $vpRaw = $request->input('validity_period');
        $vp = ($vpRaw !== null && $vpRaw !== '') ? (int) $vpRaw : null;

        $res = $this->sms->sendTestSms(
            cid: (string) $request->input('cid', ''),
            senderId: (string) $request->input('sender_id', ''),
            recipient: (string) $request->input('recipient', ''),
            content: (string) $request->input('content', ''),
            scheduleDeliveryTime: $sdt !== null && $sdt !== '' ? (string) $sdt : null,
            validityPeriod: $vp,
        );
        return response()->json($res);
    }

    public function smsHistory(Request $request): JsonResponse
    {
        $page = (int) $request->query('page', 1);
        $perPage = (int) $request->query('per_page', 15);
        $from = $request->query('from') ?: null;
        $to = $request->query('to') ?: null;
        return response()->json($this->sms->listSmsHistory($page, $perPage, $from, $to));
    }

    public function smsPayloads(int $id): JsonResponse
    {
        return response()->json($this->sms->getRelatedPduPayloads($id));
    }

    public function dlrs(): JsonResponse
    {
        return response()->json(['dlrs' => $this->sms->listDlrEvents()]);
    }

    public function dlrCallback(Request $request): Response
    {
        $this->sms->recordDlr($request->all());
        return response('ACK/Jasmin', 200);
    }

    public function logs(Request $request): JsonResponse
    {
        $cid = $request->query('cid') ?: null;
        $linesCount = (int) $request->query('lines', 100);
        $lines = $this->tester->readConnectorLogs($cid, $linesCount);
        return response()->json([
            'lines' => $lines,
            'categorized' => $this->tester->categorizeLogs($lines),
        ]);
    }

    public function pduLogs(Request $request): JsonResponse
    {
        $cid = $request->query('cid') ?: null;
        $command = $request->query('command') ?: null;
        $page = (int) $request->query('page', 1);
        $perPage = (int) $request->query('per_page', 15);
        $from = $request->query('from') ?: null;
        $to = $request->query('to') ?: null;
        return response()->json($this->pduLogger->listPduLogs($cid, $command, $page, $perPage, $from, $to));
    }
}
