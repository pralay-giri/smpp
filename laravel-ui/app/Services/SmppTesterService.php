<?php

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

class SmppTesterService
{
    private const BIND_CMD_MAP = [
        'RX' => 0x00000001,
        'RECEIVER' => 0x00000001,
        'TX' => 0x00000002,
        'TRANSMITTER' => 0x00000002,
        'TRX' => 0x00000009,
        'TRANSCEIVER' => 0x00000009,
    ];

    private const SMPP_STATUS_CODES = [
        0x00000000 => ['ESME_ROK', 'No Error (Bind succeeded)'],
        0x00000001 => ['ESME_RINVMSGLEN', 'Message Length is invalid'],
        0x00000002 => ['ESME_RINVCMDLEN', 'Command Length is invalid'],
        0x00000003 => ['ESME_RINVCMDID', 'Invalid Command ID'],
        0x00000004 => ['ESME_RINVBNDSTS', 'Incorrect BIND Status for given command'],
        0x00000005 => ['ESME_RALYBND', 'ESME Already in Bound State'],
        0x0000000D => ['ESME_RBINDFAIL', 'Bind Failed (check credentials or IP whitelist)'],
        0x0000000E => ['ESME_RINVPASWD', 'Invalid Password'],
        0x0000000F => ['ESME_RINVSYSID', 'Invalid System ID'],
        0x00000014 => ['ESME_RMSGQFUL', 'Message Queue Full'],
        0x00000015 => ['ESME_RINVSERTYP', 'Invalid Service Type'],
        0x00000058 => ['ESME_RTHROTTLED', 'Throttling error (exceeded allowed message limits)'],
        0x00000062 => ['ESME_RINVEXPIRY', 'Invalid message validity period'],
    ];

    public function __construct(
        private readonly ConnectorService $connectors,
        private readonly PduLoggerService $pduLogger
    ) {}

    public function redactSensitive(string $text): string
    {
        return preg_replace('/(password\s*[:=]\s*)(\S+)/i', '$1********', $text) ?? $text;
    }

    public function testTcp(string $host, int|string $port, float $timeout = 5.0): array
    {
        $host = $this->connectors->validateHost($host);
        $port = $this->connectors->validatePort($port);
        $started = microtime(true);

        $resolvedIp = gethostbyname($host);
        if ($resolvedIp === $host && filter_var($host, FILTER_VALIDATE_IP) === false) {
            return [
                'host' => $host,
                'port' => $port,
                'resolved_ip' => null,
                'tcp_reachable' => false,
                'latency_ms' => null,
                'error' => "DNS resolution failed for {$host}",
            ];
        }

        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, $timeout);
        if (!$sock) {
            $errMsg = $errno === 110 || str_contains(strtolower($errstr), 'timed out')
                ? "TCP connection timed out after {$timeout}s"
                : "TCP connection failed: [{$errno}] {$errstr}";
            return [
                'host' => $host,
                'port' => $port,
                'resolved_ip' => $resolvedIp,
                'tcp_reachable' => false,
                'latency_ms' => null,
                'error' => $errMsg,
            ];
        }

        fclose($sock);
        $latencyMs = round((microtime(true) - $started) * 1000, 2);

        return [
            'host' => $host,
            'port' => $port,
            'resolved_ip' => $resolvedIp,
            'tcp_reachable' => true,
            'latency_ms' => $latencyMs,
            'error' => null,
        ];
    }

    public function testSmppBindDirect(
        string $host,
        int|string $port,
        string $username,
        string $password,
        string $bindMode = 'TRX',
        string $systype = '',
        float $timeout = 10.0
    ): array {
        $tcpRes = $this->testTcp($host, $port, min($timeout, 5.0));
        $modeUpper = strtoupper(trim($bindMode));

        if (!$tcpRes['tcp_reachable']) {
            return [
                'tcp_reachable' => false,
                'bind_success' => false,
                'bind_status' => 'UNREACHABLE',
                'bind_mode' => $modeUpper,
                'provider_response' => null,
                'error' => $tcpRes['error'],
                'latency_ms' => $tcpRes['latency_ms'],
            ];
        }

        $cmdId = self::BIND_CMD_MAP[$modeUpper] ?? null;
        if (!$cmdId) {
            throw new InvalidArgumentException("Unsupported bind mode: {$bindMode}");
        }

        $body = $username . "\0" . $password . "\0" . $systype . "\0" . pack('CCCC', 0x34, 0, 0, 0) . "\0";
        $pdu = pack('NNNN', 16 + strlen($body), $cmdId, 0, 1) . $body;
        $bindName = 'bind_' . strtolower($modeUpper);

        $this->pduLogger->recordPduEvent(
            cid: "direct:{$host}:{$port}",
            direction: 'OUTGOING',
            command: $bindName,
            payload: ['host' => $host, 'port' => (int) $port, 'system_id' => $username, 'password' => '********', 'bind_mode' => $modeUpper, 'system_type' => $systype],
            sequenceNumber: '1',
            commandStatus: 'ESME_ROK'
        );

        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, $timeout);
        if (!$sock) {
            return [
                'tcp_reachable' => true,
                'bind_success' => false,
                'bind_status' => 'ERROR',
                'bind_mode' => $modeUpper,
                'provider_response' => null,
                'error' => $errstr,
                'latency_ms' => $tcpRes['latency_ms'],
            ];
        }

        stream_set_timeout($sock, (int) $timeout);
        fwrite($sock, $pdu);
        $hdr = fread($sock, 16);

        if ($hdr === false || strlen($hdr) < 16) {
            $meta = stream_get_meta_data($sock);
            fclose($sock);
            if (!empty($meta['timed_out'])) {
                return [
                    'tcp_reachable' => true,
                    'bind_success' => false,
                    'bind_status' => 'TIMEOUT',
                    'bind_mode' => $modeUpper,
                    'provider_response' => null,
                    'error' => "TCP connected, but SMSC did not respond to bind_pdu within {$timeout}s",
                    'latency_ms' => $tcpRes['latency_ms'],
                ];
            }
            return [
                'tcp_reachable' => true,
                'bind_success' => false,
                'bind_status' => 'FAILED',
                'bind_mode' => $modeUpper,
                'provider_response' => 'Incomplete SMPP header received',
                'error' => 'SMSC closed connection or sent invalid SMPP response',
                'latency_ms' => $tcpRes['latency_ms'],
            ];
        }

        $unpacked = unpack('Nlen/Ncmd/Nstatus/Nseq', $hdr);
        $remaining = max(0, $unpacked['len'] - 16);
        $respBody = $remaining > 0 ? (fread($sock, $remaining) ?: '') : '';
        $smscId = $respBody !== '' ? explode("\0", $respBody, 2)[0] : '';
        $cmdStatus = $unpacked['status'];

        [$codeName, $codeDesc] = self::SMPP_STATUS_CODES[$cmdStatus] ?? [
            sprintf('0x%08X', $cmdStatus),
            'Provider-specific SMPP error',
        ];

        $this->pduLogger->recordPduEvent(
            cid: "direct:{$host}:{$port}",
            direction: 'INCOMING',
            command: "{$bindName}_resp",
            payload: ['host' => $host, 'port' => (int) $port, 'system_id' => $smscId, 'status_hex' => sprintf('0x%08X', $cmdStatus), 'description' => $codeDesc],
            sequenceNumber: (string) $unpacked['seq'],
            commandStatus: $codeName
        );

        if ($cmdStatus === 0) {
            @fwrite($sock, pack('NNNN', 16, 0x00000006, 0, 2)); // unbind
            $this->pduLogger->recordPduEvent(
                cid: "direct:{$host}:{$port}",
                direction: 'OUTGOING',
                command: 'unbind',
                payload: ['host' => $host, 'port' => (int) $port],
                sequenceNumber: '2',
                commandStatus: 'ESME_ROK'
            );
            fclose($sock);

            return [
                'tcp_reachable' => true,
                'bind_success' => true,
                'bind_status' => "BOUND_{$modeUpper}",
                'bind_mode' => $modeUpper,
                'provider_response' => sprintf('%s (0x%08X)', $codeName, $cmdStatus) . ($smscId !== '' ? " [system_id={$smscId}]" : ''),
                'error' => null,
                'latency_ms' => $tcpRes['latency_ms'],
            ];
        }

        fclose($sock);
        return [
            'tcp_reachable' => true,
            'bind_success' => false,
            'bind_status' => 'FAILED',
            'bind_mode' => $modeUpper,
            'provider_response' => sprintf('%s (0x%08X)', $codeName, $cmdStatus),
            'error' => $codeDesc,
            'latency_ms' => $tcpRes['latency_ms'],
        ];
    }

    public function testJasminConnectorBind(string $cid, int $waitSeconds = 3): array
    {
        $cid = $this->connectors->validateCid($cid);
        $before = collect($this->connectors->listConnectors())->keyBy('cid');
        $meta = $before->get($cid);
        if (!$meta) {
            throw new RuntimeException("Connector [{$cid}] not found");
        }

        $tcpRes = (!empty($meta['host']) && !empty($meta['port']))
            ? $this->testTcp($meta['host'], $meta['port'], 4.0)
            : null;

        if (($meta['service'] ?? '') === 'started' && !str_starts_with((string) ($meta['session'] ?? ''), 'BOUND_')) {
            $this->connectors->stopConnector($cid);
            usleep(500000);
        }

        $startResp = $this->connectors->startConnector($cid);
        sleep($waitSeconds);

        $after = collect($this->connectors->listConnectors())->keyBy('cid');
        $live = $after->get($cid, []);
        $session = $live['session'] ?? 'NONE';
        $service = $live['service'] ?? 'unknown';
        $bound = str_starts_with($session, 'BOUND_');

        $recentLogs = $this->readConnectorLogs($cid, 25);
        $errorLines = array_values(array_filter($recentLogs, function ($l) {
            $low = strtolower($l);
            foreach (['error', 'fail', 'refused', 'timeout', 'unbind', 'invalid', 'exception'] as $kw) {
                if (str_contains($low, $kw)) {
                    return true;
                }
            }
            return false;
        }));

        return [
            'cid' => $cid,
            'provider_name' => $live['provider_name'] ?? $cid,
            'tcp_reachable' => $tcpRes['tcp_reachable'] ?? null,
            'tcp_error' => $tcpRes['error'] ?? null,
            'service' => $service,
            'bind_status' => $session,
            'bind_mode' => $live['bind_mode'] ?? '',
            'bind_success' => $bound,
            'provider_response' => $startResp,
            'error' => (!$bound && !empty($errorLines)) ? end($errorLines) : ($bound ? null : 'Connector did not reach BOUND state; check logs'),
            'recent_logs' => array_slice($recentLogs, -10),
        ];
    }

    public function readConnectorLogs(?string $cid = null, int $lines = 100): array
    {
        $logDir = rtrim((string) config('jasmin.log_dir'), '/');
        if (!is_dir($logDir)) {
            return [];
        }

        $files = [];
        if ($cid) {
            $cid = $this->connectors->validateCid($cid);
            $candidate = "{$logDir}/default-{$cid}.log";
            if (is_file($candidate)) {
                $files[] = $candidate;
            }
        } else {
            $connectorLogs = array_filter(
                glob("{$logDir}/default-*.log") ?: [],
                fn (string $p) => !str_starts_with(basename($p), 'default-_')
            );
            $important = array_filter([
                "{$logDir}/messages.log",
                "{$logDir}/dlr-thrower.log",
                "{$logDir}/http-api.log",
            ], 'is_file');
            $files = array_merge(array_values($connectorLogs), array_values($important));
            sort($files);
        }

        $collected = [];
        foreach ($files as $path) {
            $content = @file($path, FILE_IGNORE_NEW_LINES) ?: [];
            foreach (array_slice($content, -$lines) as $line) {
                $collected[] = '[' . basename($path) . '] ' . $this->redactSensitive($line);
            }
        }

        return array_slice($collected, -$lines);
    }

    public function categorizeLogs(array $lines): array
    {
        $categories = [
            'tcp_errors' => [],
            'auth_bind_failures' => [],
            'disconnects' => [],
            'submit_errors' => [],
            'dlr_events' => [],
        ];

        foreach ($lines as $line) {
            $low = strtolower($line);
            foreach (['connection refused', 'timed out', 'gaierror', 'connectionlost', 'tcp'] as $kw) {
                if (str_contains($low, $kw)) {
                    $categories['tcp_errors'][] = $line;
                    break;
                }
            }
            foreach (['rinvpaswd', 'rinvsysid', 'rbindfail', 'authentication', 'bind fail'] as $kw) {
                if (str_contains($low, $kw)) {
                    $categories['auth_bind_failures'][] = $line;
                    break;
                }
            }
            foreach (['unbind', 'disconnect', 'stopped', 'connection lost'] as $kw) {
                if (str_contains($low, $kw)) {
                    $categories['disconnects'][] = $line;
                    break;
                }
            }
            foreach (['submit_sm', 'submit error', 'throttled', 'rinvdstadr', 'rinvsrcadr'] as $kw) {
                if (str_contains($low, $kw)) {
                    $categories['submit_errors'][] = $line;
                    break;
                }
            }
            foreach (['deliver_sm', 'dlr', 'receipt'] as $kw) {
                if (str_contains($low, $kw)) {
                    $categories['dlr_events'][] = $line;
                    break;
                }
            }
        }

        return $categories;
    }
}
