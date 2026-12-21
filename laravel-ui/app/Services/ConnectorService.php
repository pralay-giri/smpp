<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ConnectorService
{
    private const BIND_MAP = [
        'TRX' => 'transceiver',
        'TX' => 'transmitter',
        'RX' => 'receiver',
        'TRANSCEIVER' => 'transceiver',
        'TRANSMITTER' => 'transmitter',
        'RECEIVER' => 'receiver',
    ];

    public function validateCid(string $cid): string
    {
        $cid = trim($cid);
        if (!preg_match('/^[A-Za-z0-9_-]{2,32}$/', $cid)) {
            throw new InvalidArgumentException('Connection ID must be 2-32 chars (letters, digits, _ or -).');
        }
        return $cid;
    }

    public function validateHost(string $host): string
    {
        $host = trim($host);
        if ($host === '') {
            throw new InvalidArgumentException('SMSC hostname/IP is required.');
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false || preg_match('/^[A-Za-z0-9.-]{1,253}$/', $host)) {
            return $host;
        }
        throw new InvalidArgumentException("Invalid SMSC hostname/IP: {$host}");
    }

    public function validatePort(int|string $port): int
    {
        if (!is_numeric($port)) {
            throw new InvalidArgumentException("Invalid port: {$port}");
        }
        $p = (int) $port;
        if ($p < 1 || $p > 65535) {
            throw new InvalidArgumentException("Port must be between 1 and 65535, got {$p}");
        }
        return $p;
    }

    public function normalizeBindMode(string $mode): string
    {
        $key = strtoupper(trim($mode));
        if (!isset(self::BIND_MAP[$key])) {
            throw new InvalidArgumentException("Bind mode must be TRX, TX, or RX (got {$mode})");
        }
        return self::BIND_MAP[$key];
    }

    public function addConnector(
        string $cid,
        string $providerName,
        string $host,
        int|string $port,
        string $username,
        string $password,
        string $bindMode = 'TRX',
        string $systype = '',
        string $defaultSenderId = '',
        int $submitThroughput = 10,
        int $bindTimeout = 30
    ): array {
        $cid = $this->validateCid($cid);
        $providerName = trim($providerName) ?: $cid;
        $host = $this->validateHost($host);
        $port = $this->validatePort($port);
        $username = trim($username);
        if ($username === '') {
            throw new InvalidArgumentException('System ID / Username is required.');
        }
        if ($password === '') {
            throw new InvalidArgumentException('Password is required.');
        }
        $bindJasmin = $this->normalizeBindMode($bindMode);
        $throughput = max(1, $submitThroughput);
        $timeout = max(5, $bindTimeout);

        $lines = [
            "cid {$cid}",
            "host {$host}",
            "port {$port}",
            "username {$username}",
            "password {$password}",
            "bind {$bindJasmin}",
            "submit_throughput {$throughput}",
            "bind_to {$timeout}",
            'con_fail_retry no',
            'con_loss_retry no',
            'loglevel 10',
        ];
        if (trim($systype) !== '') {
            $lines[] = 'systype ' . trim($systype);
        }
        $lines[] = 'ok';

        $jcli = (new JcliClient())->connect();
        try {
            $resp = $jcli->executeInteractive('smppccm -a', $lines);
            if (!str_contains($resp, 'Successfully added connector')) {
                throw new RuntimeException("Failed to add connector [{$cid}]: {$resp}");
            }
            $jcli->persist();
        } finally {
            $jcli->close();
        }

        $encPwd = Crypt::encryptString($password);
        DB::statement(
            "INSERT INTO providers (cid, provider_name, host, port, username, systype, bind_mode, default_sender_id, password_enc, smpp_version, submit_throughput, bind_timeout, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, '3.4', ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE
                provider_name=VALUES(provider_name),
                host=VALUES(host),
                port=VALUES(port),
                username=VALUES(username),
                systype=VALUES(systype),
                bind_mode=VALUES(bind_mode),
                default_sender_id=VALUES(default_sender_id),
                password_enc=VALUES(password_enc),
                submit_throughput=VALUES(submit_throughput),
                bind_timeout=VALUES(bind_timeout),
                updated_at=UTC_TIMESTAMP()",
            [$cid, $providerName, $host, $port, $username, trim($systype), $bindJasmin, trim($defaultSenderId), $encPwd, $throughput, $timeout]
        );

        return ['cid' => $cid, 'provider_name' => $providerName, 'host' => $host, 'port' => $port, 'bind_mode' => $bindJasmin];
    }

    public function updateConnector(string $cid, array $fields): array
    {
        $cid = $this->validateCid($cid);
        $lines = [];
        $dbUpdates = [];

        if (!empty($fields['host'])) {
            $val = $this->validateHost((string) $fields['host']);
            $lines[] = "host {$val}";
            $dbUpdates['host'] = $val;
        }
        if (isset($fields['port']) && $fields['port'] !== '') {
            $val = $this->validatePort($fields['port']);
            $lines[] = "port {$val}";
            $dbUpdates['port'] = $val;
        }
        if (!empty($fields['username'])) {
            $val = trim((string) $fields['username']);
            $lines[] = "username {$val}";
            $dbUpdates['username'] = $val;
        }
        if (!empty($fields['password'])) {
            $lines[] = "password {$fields['password']}";
            $dbUpdates['password_enc'] = Crypt::encryptString((string) $fields['password']);
        }
        if (!empty($fields['bind_mode'])) {
            $val = $this->normalizeBindMode((string) $fields['bind_mode']);
            $lines[] = "bind {$val}";
            $dbUpdates['bind_mode'] = $val;
        }
        if (array_key_exists('systype', $fields) && $fields['systype'] !== null) {
            $val = trim((string) $fields['systype']);
            $lines[] = "systype {$val}";
            $dbUpdates['systype'] = $val;
        }
        if (isset($fields['submit_throughput']) && $fields['submit_throughput'] !== '') {
            $val = max(1, (int) $fields['submit_throughput']);
            $lines[] = "submit_throughput {$val}";
            $dbUpdates['submit_throughput'] = $val;
        }
        if (isset($fields['bind_timeout']) && $fields['bind_timeout'] !== '') {
            $val = max(5, (int) $fields['bind_timeout']);
            $lines[] = "bind_to {$val}";
            $dbUpdates['bind_timeout'] = $val;
        }
        if (!empty($fields['provider_name'])) {
            $dbUpdates['provider_name'] = trim((string) $fields['provider_name']);
        }
        if (array_key_exists('default_sender_id', $fields) && $fields['default_sender_id'] !== null) {
            $dbUpdates['default_sender_id'] = trim((string) $fields['default_sender_id']);
        }

        if (!empty($dbUpdates)) {
            $dbUpdates['updated_at'] = gmdate('Y-m-d H:i:s');
            DB::table('providers')->where('cid', $cid)->update($dbUpdates);
        }

        if (!empty($lines)) {
            $lines[] = 'ok';
            $jcli = (new JcliClient())->connect();
            try {
                $resp = $jcli->executeInteractive("smppccm -u {$cid}", $lines);
                if (str_contains($resp, 'Unknown connector')) {
                    $this->ensureConnectorInJasmin($cid);
                    return ['cid' => $cid, 'updated' => array_keys($dbUpdates), 'restored' => true];
                }
                if (!str_contains($resp, 'Successfully updated')) {
                    throw new RuntimeException("Failed to update connector [{$cid}]: {$resp}");
                }
                $jcli->persist();
            } finally {
                $jcli->close();
            }
        }

        return ['cid' => $cid, 'updated' => array_keys($dbUpdates)];
    }

    public function ensureConnectorInJasmin(string $cid): bool
    {
        $cid = $this->validateCid($cid);
        $jcli = (new JcliClient())->connect();
        try {
            $raw = $jcli->execute('smppccm -l');
            if (preg_match('/^#' . preg_quote($cid, '/') . '\b/m', $raw)) {
                return false;
            }
        } finally {
            $jcli->close();
        }

        $row = DB::table('providers')->where('cid', $cid)->first();
        if (!$row) {
            throw new RuntimeException("Connector [{$cid}] not found in MySQL or SMPP Gateway.");
        }

        if (empty($row->password_enc)) {
            throw new RuntimeException("Connector [{$cid}] is missing in SMPP Gateway and has no saved password yet. Click Edit and save its password once.");
        }

        try {
            $password = Crypt::decryptString($row->password_enc);
        } catch (\Throwable) {
            $password = $this->tryDecryptLegacyFernet($row->password_enc);
            if ($password === null) {
                throw new RuntimeException("Stored password for [{$cid}] could not be decrypted (different key). Click Edit and re-enter its password once.");
            }
            // Migrate legacy Python Fernet token to Laravel Crypt automatically
            DB::table('providers')->where('cid', $cid)->update([
                'password_enc' => Crypt::encryptString($password),
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }

        $lines = [
            "cid {$cid}",
            "host {$row->host}",
            "port {$row->port}",
            "username {$row->username}",
            "password {$password}",
            "bind " . ($row->bind_mode ?: 'transceiver'),
            "submit_throughput " . ($row->submit_throughput ?: 10),
            "bind_to " . ($row->bind_timeout ?: 30),
            'con_fail_retry no',
            'con_loss_retry no',
            'loglevel 10',
        ];
        if (!empty($row->systype)) {
            $lines[] = "systype {$row->systype}";
        }
        $lines[] = 'ok';

        $jcli = (new JcliClient())->connect();
        try {
            $resp = $jcli->executeInteractive('smppccm -a', $lines);
            if (!str_contains($resp, 'Successfully added connector')) {
                throw new RuntimeException("Failed to restore connector [{$cid}] in SMPP Gateway: {$resp}");
            }
            $jcli->persist();
        } finally {
            $jcli->close();
        }

        return true;
    }

    private function tryDecryptLegacyFernet(string $token): ?string
    {
        $b64 = strtr($token, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $raw = base64_decode($b64, true);
        if ($raw === false || strlen($raw) < 57 || ord($raw[0]) !== 0x80) {
            return null;
        }

        $iv = substr($raw, 9, 16);
        $cipher = substr($raw, 25, -32);
        $hmacGiven = substr($raw, -32);
        $signedPayload = substr($raw, 0, -32);

        $jcliPwd = (string) config('jasmin.jcli_password', 'jclipwd');
        $candidates = array_unique([(string) env('DB_PASSWORD', ''), 'smpp_db_pass']);

        foreach ($candidates as $dbPwd) {
            $keyBytes = hash('sha256', "{$jcliPwd}:{$dbPwd}:smpp_gateway", true);
            $signingKey = substr($keyBytes, 0, 16);
            $encKey = substr($keyBytes, 16, 16);
            $hmacCalc = hash_hmac('sha256', $signedPayload, $signingKey, true);
            if (!hash_equals($hmacCalc, $hmacGiven)) {
                continue;
            }
            $plain = openssl_decrypt($cipher, 'aes-128-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
            if ($plain !== false) {
                return $plain;
            }
        }

        return null;
    }

    public function startConnector(string $cid): string
    {
        $cid = $this->validateCid($cid);
        $this->ensureConnectorInJasmin($cid);
        $jcli = (new JcliClient())->connect();
        try {
            return $jcli->execute("smppccm -1 {$cid}");
        } finally {
            $jcli->close();
        }
    }

    public function stopConnector(string $cid): string
    {
        $cid = $this->validateCid($cid);
        $jcli = (new JcliClient())->connect();
        try {
            return $jcli->execute("smppccm -0 {$cid}");
        } finally {
            $jcli->close();
        }
    }

    public function removeConnector(string $cid): string
    {
        $cid = $this->validateCid($cid);
        $jcli = (new JcliClient())->connect();
        try {
            $jcli->execute("smppccm -0 {$cid}");
            $resp = $jcli->execute("smppccm -r {$cid}");
            $jcli->persist();
        } finally {
            $jcli->close();
        }
        DB::table('providers')->where('cid', $cid)->delete();
        return $resp;
    }

    public function listConnectors(): array
    {
        $jcli = (new JcliClient())->connect();
        try {
            $raw = $jcli->execute('smppccm -l');
        } finally {
            $jcli->close();
        }

        $jcliRows = [];
        foreach (explode("\n", $raw) as $line) {
            $line = trim($line);
            if (!str_starts_with($line, '#') || str_starts_with($line, '#Connector')) {
                continue;
            }
            $parts = preg_split('/\s+/', substr($line, 1));
            if (count($parts) >= 5) {
                [$cid, $service, $session, $starts, $stops] = array_slice($parts, 0, 5);
                $jcliRows[$cid] = [
                    'cid' => $cid,
                    'service' => $service,
                    'session' => $session,
                    'starts' => (int) $starts,
                    'stops' => (int) $stops,
                ];
            }
        }

        $dbRows = DB::table('providers')->get()->keyBy('cid');
        $allCids = array_unique(array_merge(array_keys($jcliRows), $dbRows->keys()->all()));
        sort($allCids);

        $results = [];
        foreach ($allCids as $cid) {
            $meta = $dbRows->get($cid);
            $live = $jcliRows[$cid] ?? ['service' => 'unknown', 'session' => 'NONE', 'starts' => 0, 'stops' => 0];
            $results[] = [
                'cid' => $cid,
                'provider_name' => $meta->provider_name ?? $cid,
                'host' => $meta->host ?? '',
                'port' => $meta->port ?? '',
                'username' => $meta->username ?? '',
                'systype' => $meta->systype ?? '',
                'bind_mode' => $meta->bind_mode ?? '',
                'default_sender_id' => $meta->default_sender_id ?? '',
                'smpp_version' => $meta->smpp_version ?? '3.4',
                'submit_throughput' => $meta->submit_throughput ?? '',
                'bind_timeout' => $meta->bind_timeout ?? '',
                'service' => $live['service'],
                'session' => $live['session'],
                'starts' => $live['starts'],
                'stops' => $live['stops'],
            ];
        }

        return $results;
    }

    public function showConnector(string $cid): array
    {
        $cid = $this->validateCid($cid);
        $jcli = (new JcliClient())->connect();
        try {
            $raw = $jcli->execute("smppccm -s {$cid}");
        } finally {
            $jcli->close();
        }

        $details = [];
        foreach (explode("\n", $raw) as $line) {
            $line = trim($line);
            if ($line === '' || !str_contains($line, ' ')) {
                continue;
            }
            [$k, $v] = explode(' ', $line, 2);
            $details[$k] = $k === 'password' ? '********' : trim($v);
        }

        return $details;
    }
}
