<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PduLoggerService
{
    public static function formatUtcToLocal(?string $ts): string
    {
        if (!$ts) {
            return '';
        }
        try {
            $dt = Carbon::createFromFormat('Y-m-d H:i:s', trim($ts), 'UTC');
            return $dt->addMinutes((int) config('jasmin.tz_offset_minutes', 330))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return (string) $ts;
        }
    }

    public function recordPduEvent(
        string $cid,
        string $direction,
        string $command,
        array $payload,
        string $sequenceNumber = '',
        string $commandStatus = '',
        string $rawHex = '',
        ?string $eventTime = null,
        ?string $fingerprint = null
    ): void {
        $command = trim($command);
        if (in_array($command, ['enquire_link', 'enquire_link_resp'], true)) {
            return;
        }
        if (isset($payload['password'])) {
            $payload['password'] = '********';
        }
        if (isset($payload['fields']) && is_array($payload['fields']) && isset($payload['fields']['password'])) {
            $payload['fields']['password'] = '********';
        }

        $safeHex = str_starts_with($command, 'bind_') ? 'REDACTED_BIND_PDU' : $rawHex;
        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $fp = $fingerprint ?? hash('sha256', "{$cid}|{$direction}|{$command}|{$sequenceNumber}|" . ($eventTime ?? '') . "|{$payloadJson}");

        DB::table('smpp_pdu_logs')->insertOrIgnore([
            'cid' => $cid,
            'direction' => $direction,
            'command' => $command,
            'sequence_number' => $sequenceNumber,
            'command_status' => $commandStatus,
            'payload_json' => $payloadJson,
            'raw_hex' => $safeHex,
            'event_time' => $eventTime ?? gmdate('Y-m-d H:i:s'),
            'log_fingerprint' => $fp,
        ]);
    }

    private function cleanValue(string $key, string $val): string
    {
        $val = trim($val);
        if (strtolower($key) === 'password') {
            return '********';
        }
        if (str_starts_with($val, "b'") && str_ends_with($val, "'") && strlen($val) >= 3) {
            return substr($val, 2, -1);
        }
        return $val;
    }

    private function parseLogFile(string $path, string $cid): array
    {
        if (!is_readable($path)) {
            return [];
        }
        $lines = @file($path, FILE_IGNORE_NEW_LINES) ?: [];
        $events = [];
        $recentHex = [];
        $n = count($lines);
        $i = 0;

        while ($i < $n) {
            $line = $lines[$i];
            if (preg_match("/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\s+\w+\s+\d+\s+(Sending data|Received data)\s+\[b'([0-9a-fA-F]+)'\]/", $line, $mHex)) {
                $dir = $mHex[2] === 'Sending data' ? 'OUTGOING' : 'INCOMING';
                $recentHex["{$dir}|{$mHex[1]}"] = $mHex[3];
                $i++;
                continue;
            }

            if (preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\s+\w+\s+\d+\s+(Sending PDU:|Complete PDU dump:)\s+PDU\s+\[(.*)$/', $line, $mPdu)) {
                $ts = $mPdu[1];
                $direction = $mPdu[2] === 'Sending PDU:' ? 'OUTGOING' : 'INCOMING';
                $headerRest = $mPdu[3];

                $command = 'unknown';
                $seq = '';
                $status = '';
                if (preg_match('/command:\s*CommandId\.([^,\]]+),\s*seq(?:uence)?_number:\s*(\d+),\s*command_status:\s*CommandStatus\.([^\],\s]+)/', $headerRest, $mHdr)) {
                    $command = trim($mHdr[1]);
                    $seq = trim($mHdr[2]);
                    $status = trim($mHdr[3]);
                }

                $fields = [];
                $j = $i + 1;
                while ($j < $n) {
                    $sub = trim($lines[$j]);
                    if ($sub === ']') {
                        break;
                    }
                    if (preg_match('/^([A-Za-z0-9_]+):\s*(.*)$/', $sub, $mField)) {
                        $fields[$mField[1]] = $this->cleanValue($mField[1], $mField[2]);
                    }
                    $j++;
                }

                ksort($fields);
                $rawHex = $recentHex["{$direction}|{$ts}"] ?? '';
                $payload = [
                    'cid' => $cid,
                    'direction' => $direction,
                    'command' => $command,
                    'sequence_number' => $seq,
                    'command_status' => $status,
                    'fields' => empty($fields) ? new \stdClass() : $fields,
                ];
                $fp = hash('sha256', "{$cid}|{$ts}|{$direction}|{$command}|{$seq}|{$status}|" . json_encode($fields));

                if (!in_array($command, ['enquire_link', 'enquire_link_resp'], true)) {
                    $events[] = [
                        'cid' => $cid,
                        'direction' => $direction,
                        'command' => $command,
                        'sequence_number' => $seq,
                        'command_status' => $status,
                        'payload' => $payload,
                        'raw_hex' => $rawHex,
                        'event_time' => $ts,
                        'fingerprint' => $fp,
                    ];
                }
                $i = $j + 1;
                continue;
            }
            $i++;
        }

        return $events;
    }

    public function syncJasminPduLogs(?string $cid = null): int
    {
        $logDir = rtrim((string) config('jasmin.log_dir'), '/');
        if (!is_dir($logDir)) {
            return 0;
        }

        $row = DB::table('pdu_sync_state')->where('id', 1)->first();
        $cutoff = $row ? (string) $row->last_synced_at : '';

        $files = $cid ? ["{$logDir}/default-{$cid}.log"] : (glob("{$logDir}/default-*.log") ?: []);
        sort($files);

        $allEvents = [];
        foreach ($files as $path) {
            if (!is_file($path)) {
                continue;
            }
            $base = basename($path, '.log');
            $fileCid = str_starts_with($base, 'default-') ? substr($base, 8) : $base;
            if (str_starts_with($fileCid, '_')) {
                continue;
            }
            foreach ($this->parseLogFile($path, $fileCid) as $ev) {
                if ($cutoff !== '' && $ev['event_time'] < $cutoff) {
                    continue;
                }
                $allEvents[] = $ev;
            }
        }

        if (empty($allEvents)) {
            return 0;
        }

        $recent = array_slice($allEvents, -300);
        $maxTs = max(array_column($recent, 'event_time'));

        foreach ($recent as $ev) {
            $safeHex = str_starts_with($ev['command'], 'bind_') ? 'REDACTED_BIND_PDU' : $ev['raw_hex'];
            DB::table('smpp_pdu_logs')->insertOrIgnore([
                'cid' => $ev['cid'],
                'direction' => $ev['direction'],
                'command' => $ev['command'],
                'sequence_number' => $ev['sequence_number'],
                'command_status' => $ev['command_status'],
                'payload_json' => json_encode($ev['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'raw_hex' => $safeHex,
                'event_time' => $ev['event_time'],
                'log_fingerprint' => $ev['fingerprint'],
            ]);
        }

        DB::table('pdu_sync_state')
            ->where('id', 1)
            ->update(['last_synced_at' => DB::raw("GREATEST(last_synced_at, '" . addslashes($maxTs) . "')")]);

        return count($recent);
    }

    public function listPduLogs(
        ?string $cid = null,
        ?string $command = null,
        int $page = 1,
        int $perPage = 15,
        ?string $fromDate = null,
        ?string $toDate = null
    ): array {
        $this->syncJasminPduLogs($cid);

        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $query = DB::table('smpp_pdu_logs')
            ->select(['id', 'cid', 'direction', 'command', 'sequence_number', 'command_status', 'payload_json', 'raw_hex', 'event_time']);

        if ($cid) {
            $query->where('cid', $cid);
        }
        if ($command) {
            $query->where('command', 'like', "%{$command}%");
        }
        if ($fromDate || $toDate) {
            $offsetMin = (int) config('jasmin.tz_offset_minutes', 330);
            $startUtc = $fromDate
                ? Carbon::createFromFormat('Y-m-d H:i:s', trim($fromDate) . ' 00:00:00', 'UTC')->subMinutes($offsetMin)->format('Y-m-d H:i:s')
                : '1970-01-01 00:00:00';
            $endUtc = $toDate
                ? Carbon::createFromFormat('Y-m-d H:i:s', trim($toDate) . ' 23:59:59', 'UTC')->subMinutes($offsetMin)->format('Y-m-d H:i:s')
                : '2099-12-31 23:59:59';
            $query->whereBetween('event_time', [$startUtc, $endUtc]);
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        if ($page > $lastPage) {
            $page = $lastPage;
        }
        $offset = ($page - 1) * $perPage;

        $rows = $query->orderByDesc('event_time')->orderByDesc('id')->offset($offset)->limit($perPage)->get();

        $pdus = $rows->map(function ($r) {
            $payload = is_string($r->payload_json) ? json_decode($r->payload_json, true) : $r->payload_json;
            return [
                'id' => $r->id,
                'cid' => $r->cid,
                'direction' => $r->direction,
                'command' => $r->command,
                'sequence_number' => $r->sequence_number,
                'command_status' => $r->command_status,
                'payload_json' => $payload,
                'raw_hex' => $r->raw_hex,
                'event_time' => self::formatUtcToLocal($r->event_time),
            ];
        })->all();

        return [
            'pdus' => $pdus,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        ];
    }
}
