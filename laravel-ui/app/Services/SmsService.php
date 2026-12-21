<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class SmsService
{
    public function __construct(private readonly ConnectorService $connectors) {}

    public function validateRecipient(string $number): string
    {
        $cleaned = str_replace([' ', '-'], '', trim($number));
        if (!preg_match('/^\+?[0-9]{7,15}$/', $cleaned)) {
            throw new InvalidArgumentException("Invalid recipient mobile number '{$number}'. Expected 7-15 digits (optional leading +).");
        }
        return $cleaned;
    }

    public function validateSender(string $senderId): string
    {
        $cleaned = trim($senderId);
        if (!preg_match('/^[A-Za-z0-9_+.-]{1,15}$/', $cleaned)) {
            throw new InvalidArgumentException("Invalid Sender ID '{$senderId}'. Use 1-15 alphanumeric characters (or +, -, _, .).");
        }
        return $cleaned;
    }

    public function ensureApiUserAndGroup(): void
    {
        $gid = 'smpp_testers';
        $uid = (string) config('jasmin.api_user');
        $pwd = (string) config('jasmin.api_password');

        $jcli = (new JcliClient())->connect();
        try {
            $groups = $jcli->execute('group -l');
            if (!str_contains($groups, $gid)) {
                $resp = $jcli->executeInteractive('group -a', ["gid {$gid}", 'ok']);
                if (!str_contains($resp, 'Successfully added') && !str_contains($resp, 'already exists')) {
                    throw new RuntimeException("Failed to create SMPP Gateway group [{$gid}]: {$resp}");
                }
            }

            $users = $jcli->execute('user -l');
            if (!str_contains($users, $uid)) {
                $resp = $jcli->executeInteractive('user -a', [
                    "uid {$uid}",
                    "gid {$gid}",
                    "username {$uid}",
                    "password {$pwd}",
                    'ok',
                ]);
                if (!str_contains($resp, 'Successfully added') && !str_contains($resp, 'already exists')) {
                    throw new RuntimeException("Failed to create SMPP Gateway user [{$uid}]: {$resp}");
                }
            }
            $jcli->persist();
        } finally {
            $jcli->close();
        }
    }

    public function setDefaultMtRoute(string $cid, int $order = 0): string
    {
        $cid = $this->connectors->validateCid($cid);
        $jcli = (new JcliClient())->connect();
        try {
            $existing = $jcli->execute('mtrouter -l');
            if (str_contains($existing, "#{$order} ") || str_contains($existing, "#{$order}\t")) {
                $jcli->execute("mtrouter -r {$order}");
            }
            $resp = $jcli->executeInteractive('mtrouter -a', [
                'type DefaultRoute',
                "connector smppc({$cid})",
                'rate 0.00',
                'ok',
            ]);
            if (!str_contains($resp, 'Successfully added')) {
                throw new RuntimeException("Failed to configure MT route for [{$cid}]: {$resp}");
            }
            $jcli->persist();
            return $resp;
        } finally {
            $jcli->close();
        }
    }

    public function sendTestSms(
        string $cid,
        string $senderId,
        string $recipient,
        string $content,
        ?string $dlrUrl = null,
        ?string $scheduleDeliveryTime = null,
        ?int $validityPeriod = null
    ): array {
        $cid = $this->connectors->validateCid($cid);
        $senderId = $this->validateSender($senderId);
        $recipient = $this->validateRecipient($recipient);
        $content = trim($content);
        if ($content === '') {
            throw new InvalidArgumentException('Message content cannot be empty.');
        }

        $sdt = $this->formatScheduleDeliveryTime($scheduleDeliveryTime);
        if ($validityPeriod !== null && $validityPeriod <= 0) {
            throw new InvalidArgumentException('Validity period must be a positive integer (minutes).');
        }

        $this->ensureApiUserAndGroup();
        $this->setDefaultMtRoute($cid);

        $callbackHost = config('jasmin.dlr_callback_host');
        $callbackPort = config('jasmin.dlr_callback_port');
        $callbackUrl = $dlrUrl ?: "http://{$callbackHost}:{$callbackPort}/api/dlr";

        $httpHost = config('jasmin.http_host');
        $httpPort = config('jasmin.http_port');

        $statusText = 'ERROR';
        $responseBody = '';
        $messageId = null;

        $query = [
            'username' => config('jasmin.api_user'),
            'password' => config('jasmin.api_password'),
            'from' => $senderId,
            'to' => $recipient,
            'content' => $content,
            'dlr' => 'yes',
            'dlr-level' => '2',
            'dlr-method' => 'POST',
            'dlr-url' => $callbackUrl,
        ];
        if ($sdt !== '') {
            $query['sdt'] = $sdt;
        }
        if ($validityPeriod !== null) {
            $query['validity-period'] = (string) $validityPeriod;
        }

        try {
            $response = Http::timeout(10)->get("http://{$httpHost}:{$httpPort}/send", $query);
            $responseBody = trim($response->body());
        } catch (\Throwable $e) {
            $responseBody = 'HTTP connection error: ' . $e->getMessage();
        }

        if (preg_match('/Success\s+"([^"]+)"/', $responseBody, $m)) {
            $statusText = 'SUBMITTED';
            $messageId = $m[1];
        } elseif (str_starts_with($responseBody, 'Success')) {
            $statusText = 'SUBMITTED';
            $messageId = trim(str_replace('Success', '', $responseBody), " \"");
        } else {
            $statusText = 'FAILED';
        }

        DB::statement(
            'INSERT INTO sms_messages (message_id, cid, sender_id, recipient, content, submit_status, submit_response, submitted_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
            [$messageId, $cid, $senderId, $recipient, $content, $statusText, $responseBody]
        );

        return [
            'cid' => $cid,
            'sender_id' => $senderId,
            'recipient' => $recipient,
            'schedule_delivery_time' => $sdt !== '' ? $sdt : null,
            'validity_period' => $validityPeriod,
            'submit_status' => $statusText,
            'message_id' => $messageId,
            'submit_response' => $responseBody,
        ];
    }

    public function recordDlr(array $payload): array
    {
        $messageId = trim((string) ($payload['id'] ?? $payload['id_smsc'] ?? ''));
        $deliveryStatus = trim((string) ($payload['stat'] ?? $payload['message_status'] ?? 'UNKNOWN'));
        $errorCode = trim((string) ($payload['err'] ?? ''));
        $subdate = trim((string) ($payload['subdate'] ?? ''));
        $donedate = trim((string) ($payload['donedate'] ?? ''));
        $recipient = trim((string) ($payload['to'] ?? $payload['dst_addr'] ?? ''));

        if ($recipient === '' && $messageId !== '') {
            $row = DB::table('sms_messages')
                ->where('message_id', $messageId)
                ->orderByDesc('id')
                ->first(['recipient', 'submitted_at']);
            if ($row) {
                $recipient = (string) $row->recipient;
                if ($subdate === '') {
                    $subdate = (string) $row->submitted_at;
                }
            }
        }

        DB::statement(
            "INSERT INTO dlr_events (message_id, recipient, delivery_status, error_code, raw_payload, submitted_at, delivered_at)
             VALUES (?, ?, ?, ?, ?, ?, COALESCE(NULLIF(?, ''), DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:%i:%s')))",
            [$messageId, $recipient, $deliveryStatus, $errorCode, json_encode($payload, JSON_UNESCAPED_UNICODE), $subdate, $donedate]
        );

        return [
            'message_id' => $messageId,
            'recipient' => $recipient,
            'delivery_status' => $deliveryStatus,
            'error_code' => $errorCode,
            'submitted_at' => $subdate,
            'delivered_at' => $donedate,
        ];
    }

    private function formatDlrTimestamp(?string $ts): ?string
    {
        if (!$ts) {
            return $ts;
        }
        $raw = trim($ts);
        foreach (['ymdHis', 'ymdHi'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, $raw)->format('Y-m-d H:i:s');
            } catch (\Throwable) {
                continue;
            }
        }
        return PduLoggerService::formatUtcToLocal($raw);
    }

    private function istDateRangeToUtc(?string $fromDate, ?string $toDate): ?array
    {
        if (!$fromDate && !$toDate) {
            return null;
        }
        $offset = (int) config('jasmin.tz_offset_minutes', 330);
        $startUtc = $fromDate
            ? Carbon::createFromFormat('Y-m-d H:i:s', trim($fromDate) . ' 00:00:00', 'UTC')->subMinutes($offset)->format('Y-m-d H:i:s')
            : '1970-01-01 00:00:00';
        $endUtc = $toDate
            ? Carbon::createFromFormat('Y-m-d H:i:s', trim($toDate) . ' 23:59:59', 'UTC')->subMinutes($offset)->format('Y-m-d H:i:s')
            : '2099-12-31 23:59:59';
        return [$startUtc, $endUtc];
    }

    public function listSmsHistory(int $page = 1, int $perPage = 15, ?string $fromDate = null, ?string $toDate = null): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $range = $this->istDateRangeToUtc($fromDate, $toDate);

        $whereSql = '';
        $bindings = [];
        if ($range) {
            $whereSql = 'WHERE m.submitted_at BETWEEN ? AND ?';
            $bindings = $range;
        }

        $countRow = DB::selectOne("SELECT COUNT(*) AS cnt FROM sms_messages m {$whereSql}", $bindings);
        $total = (int) ($countRow->cnt ?? 0);
        $lastPage = max(1, (int) ceil($total / $perPage));
        if ($page > $lastPage) {
            $page = $lastPage;
        }
        $offset = ($page - 1) * $perPage;

        $rows = DB::select(
            "SELECT m.*, p.host AS smsc_host, p.port AS smsc_port,
                    d.delivery_status, d.error_code, d.delivered_at
             FROM sms_messages m
             LEFT JOIN providers p ON p.cid = m.cid
             LEFT JOIN dlr_events d ON d.id = (
                 SELECT id FROM dlr_events WHERE message_id = m.message_id ORDER BY id DESC LIMIT 1
             )
             {$whereSql}
             ORDER BY m.id DESC
             LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        $messages = array_map(function ($r) {
            $item = (array) $r;
            $item['submitted_at'] = PduLoggerService::formatUtcToLocal($item['submitted_at'] ?? null);
            $item['delivered_at'] = $this->formatDlrTimestamp($item['delivered_at'] ?? null);
            return $item;
        }, $rows);

        return [
            'messages' => $messages,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        ];
    }

    public function getRelatedPduPayloads(int $smsRowId): array
    {
        $sms = DB::table('sms_messages')->where('id', $smsRowId)->first();
        if (!$sms) {
            throw new RuntimeException("SMS record #{$smsRowId} not found.");
        }

        $dlr = $sms->message_id
            ? DB::table('dlr_events')->where('message_id', $sms->message_id)->orderByDesc('id')->first()
            : null;

        $smscMsgId = null;
        if ($dlr && !empty($dlr->raw_payload)) {
            $raw = json_decode((string) $dlr->raw_payload, true);
            if (is_array($raw)) {
                $smscMsgId = $raw['id_smsc'] ?? $raw['connector'] ?? null;
            }
        }

        $subDt = Carbon::createFromFormat('Y-m-d H:i:s', (string) $sms->submitted_at, 'UTC');
        $winStart = $subDt->copy()->subSeconds(10)->format('Y-m-d H:i:s');
        $winEnd = $subDt->copy()->addMinutes(5)->format('Y-m-d H:i:s');

        $rows = DB::table('smpp_pdu_logs')
            ->where('cid', $sms->cid)
            ->whereBetween('event_time', [$winStart, $winEnd])
            ->whereIn('command', ['submit_sm', 'submit_sm_resp', 'deliver_sm', 'deliver_sm_resp'])
            ->orderBy('event_time')
            ->orderBy('id')
            ->get();

        $matched = [];
        $matchedSeqs = [];
        foreach ($rows as $r) {
            $payload = is_string($r->payload_json) ? json_decode($r->payload_json, true) : (array) $r->payload_json;
            $fields = is_array($payload['fields'] ?? null) ? $payload['fields'] : [];
            $dst = (string) ($fields['destination_addr'] ?? '');
            $src = (string) ($fields['source_addr'] ?? '');
            $mid = (string) ($fields['message_id'] ?? '');
            $shortMsg = (string) ($fields['short_message'] ?? '');

            $isMatch = ($dst === $sms->recipient)
                || ($src === $sms->recipient)
                || ($smscMsgId && ($mid === (string) $smscMsgId || str_contains($shortMsg, "id:{$smscMsgId}")));

            if ($isMatch) {
                $matchedSeqs["{$r->command}|{$r->sequence_number}"] = true;
                $matched[] = [
                    'id' => $r->id,
                    'direction' => $r->direction,
                    'command' => $r->command,
                    'sequence_number' => $r->sequence_number,
                    'command_status' => $r->command_status,
                    'event_time_ist' => PduLoggerService::formatUtcToLocal((string) $r->event_time),
                    'raw_hex' => $r->raw_hex,
                    'payload' => $payload,
                ];
            } elseif ($r->command === 'submit_sm_resp' && isset($matchedSeqs["submit_sm|{$r->sequence_number}"])) {
                $matched[] = [
                    'id' => $r->id,
                    'direction' => $r->direction,
                    'command' => $r->command,
                    'sequence_number' => $r->sequence_number,
                    'command_status' => $r->command_status,
                    'event_time_ist' => PduLoggerService::formatUtcToLocal((string) $r->event_time),
                    'raw_hex' => $r->raw_hex,
                    'payload' => $payload,
                ];
            } elseif ($r->command === 'deliver_sm_resp' && isset($matchedSeqs["deliver_sm|{$r->sequence_number}"])) {
                $matched[] = [
                    'id' => $r->id,
                    'direction' => $r->direction,
                    'command' => $r->command,
                    'sequence_number' => $r->sequence_number,
                    'command_status' => $r->command_status,
                    'event_time_ist' => PduLoggerService::formatUtcToLocal((string) $r->event_time),
                    'raw_hex' => $r->raw_hex,
                    'payload' => $payload,
                ];
            }
        }

        return [
            'sms' => [
                'id' => $sms->id,
                'message_id' => $sms->message_id,
                'smsc_message_id' => $smscMsgId,
                'cid' => $sms->cid,
                'sender_id' => $sms->sender_id,
                'recipient' => $sms->recipient,
                'content' => $sms->content,
                'submit_status' => $sms->submit_status,
                'delivery_status' => $dlr->delivery_status ?? 'PENDING',
                'error_code' => $dlr->error_code ?? null,
                'submitted_at_ist' => PduLoggerService::formatUtcToLocal((string) $sms->submitted_at),
            ],
            'pdus' => $matched,
        ];
    }

    public function listDlrEvents(int $limit = 50): array
    {
        $rows = DB::table('dlr_events')->orderByDesc('id')->limit($limit)->get();
        return $rows->map(function ($r) {
            $item = (array) $r;
            if (!empty($item['created_at'])) {
                $item['created_at'] = PduLoggerService::formatUtcToLocal((string) $item['created_at']);
            }
            return $item;
        })->all();
    }

    /**
     * Converts a datetime-local value (or raw 16-char SMPP time) to SMPP v3.4 format (YYMMDDhhmmsstnnp).
     */
    private function formatScheduleDeliveryTime(?string $input): string
    {
        $raw = $input !== null ? trim($input) : '';
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^\d{15}[+\-R]$/', $raw)) {
            return $raw;
        }

        $tz = new \DateTimeZone((string) config('app.timezone', 'Asia/Kolkata'));
        foreach (['Y-m-d h:i A', 'Y-m-d g:i A', 'Y-m-d h:i:s A', 'Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $fmt) {
            $dt = \DateTimeImmutable::createFromFormat($fmt, $raw, $tz);
            if ($dt !== false) {
                $offsetSeconds = $dt->getOffset();
                $quarters = str_pad((string) intdiv(abs($offsetSeconds), 900), 2, '0', STR_PAD_LEFT);
                $sign = $offsetSeconds >= 0 ? '+' : '-';
                return $dt->format('ymdHis') . '0' . $quarters . $sign;
            }
        }

        throw new InvalidArgumentException('Invalid schedule_delivery_time. Select a valid date/time or use 16-char SMPP format.');
    }
}
