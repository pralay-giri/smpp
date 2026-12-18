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
                    throw new RuntimeException("Failed to create Jasmin group [{$gid}]: {$resp}");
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
                    throw new RuntimeException("Failed to create Jasmin user [{$uid}]: {$resp}");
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
        ?string $dlrUrl = null
    ): array {
        $cid = $this->connectors->validateCid($cid);
        $senderId = $this->validateSender($senderId);
        $recipient = $this->validateRecipient($recipient);
        $content = trim($content);
        if ($content === '') {
            throw new InvalidArgumentException('Message content cannot be empty.');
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

        try {
            $response = Http::timeout(10)->get("http://{$httpHost}:{$httpPort}/send", [
                'username' => config('jasmin.api_user'),
                'password' => config('jasmin.api_password'),
                'from' => $senderId,
                'to' => $recipient,
                'content' => $content,
                'dlr' => 'yes',
                'dlr-level' => '2',
                'dlr-method' => 'POST',
                'dlr-url' => $callbackUrl,
            ]);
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

    public function listSmsHistory(int $limit = 50): array
    {
        $rows = DB::select(
            "SELECT m.*, p.host AS smsc_host, p.port AS smsc_port,
                    d.delivery_status, d.error_code, d.delivered_at
             FROM sms_messages m
             LEFT JOIN providers p ON p.cid = m.cid
             LEFT JOIN dlr_events d ON d.id = (
                 SELECT id FROM dlr_events WHERE message_id = m.message_id ORDER BY id DESC LIMIT 1
             )
             ORDER BY m.id DESC
             LIMIT ?",
            [$limit]
        );

        return array_map(function ($r) {
            $item = (array) $r;
            $item['submitted_at'] = PduLoggerService::formatUtcToLocal($item['submitted_at'] ?? null);
            $item['delivered_at'] = $this->formatDlrTimestamp($item['delivered_at'] ?? null);
            return $item;
        }, $rows);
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
}
