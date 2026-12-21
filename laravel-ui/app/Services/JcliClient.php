<?php

namespace App\Services;

use RuntimeException;

class JcliClient
{
    private string $host;
    private int $port;
    private string $username;
    private string $password;
    private float $timeout;
    private $sock = null;

    public function __construct(
        ?string $host = null,
        ?int $port = null,
        ?string $username = null,
        ?string $password = null,
        float $timeout = 5.0
    ) {
        $this->host = $host ?? config('jasmin.jcli_host');
        $this->port = $port ?? config('jasmin.jcli_port');
        $this->username = $username ?? config('jasmin.jcli_user');
        $this->password = $password ?? config('jasmin.jcli_password');
        $this->timeout = $timeout;
    }

    public function __destruct()
    {
        $this->close();
    }

    public static function stripTelnetAndAnsi(string $data): string
    {
        $out = '';
        $len = strlen($data);
        $i = 0;
        while ($i < $len) {
            $b = ord($data[$i]);
            if ($b === 255) { // Telnet IAC
                if ($i + 1 < $len) {
                    $cmd = ord($data[$i + 1]);
                    if (in_array($cmd, [251, 252, 253, 254], true) && $i + 2 < $len) {
                        $i += 3;
                        continue;
                    }
                    if ($cmd === 250) { // SB ... SE
                        $j = $i + 2;
                        while ($j + 1 < $len && !(ord($data[$j]) === 255 && ord($data[$j + 1]) === 240)) {
                            $j++;
                        }
                        $i = $j + 2;
                        continue;
                    }
                    $i += 2;
                    continue;
                }
            }
            $out .= $data[$i];
            $i++;
        }

        $out = preg_replace('/\x1b\[[0-9;?]*[A-Za-z]|\x1b[c=>]/', '', $out) ?? $out;
        return str_replace("\r", '', $out);
    }

    private function readUntil(array $markers, float $timeout = 4.0): string
    {
        if (!$this->sock) {
            throw new RuntimeException('Not connected to JCLI');
        }
        $deadline = microtime(true) + $timeout;
        $buf = '';
        stream_set_timeout($this->sock, 0, 250000);

        while (microtime(true) < $deadline) {
            $chunk = @fread($this->sock, 4096);
            if ($chunk === '' || $chunk === false) {
                $decoded = self::stripTelnetAndAnsi($buf);
                foreach ($markers as $m) {
                    if (str_contains($decoded, $m)) {
                        return $decoded;
                    }
                }
                if (feof($this->sock)) {
                    break;
                }
                continue;
            }
            $buf .= $chunk;
            $decoded = self::stripTelnetAndAnsi($buf);
            foreach ($markers as $m) {
                if (str_contains($decoded, $m)) {
                    return $decoded;
                }
            }
        }

        return self::stripTelnetAndAnsi($buf);
    }

    public function connect(): self
    {
        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client(
            "tcp://{$this->host}:{$this->port}",
            $errno,
            $errstr,
            $this->timeout
        );
        if (!$sock) {
            throw new RuntimeException("Failed to connect to SMPP Gateway JCLI at {$this->host}:{$this->port}: {$errstr} ({$errno})");
        }
        $this->sock = $sock;

        $banner = $this->readUntil(['Authentication required.', 'Username:', 'jcli :']);
        if (str_contains($banner, 'jcli :')) {
            return $this;
        }

        fwrite($this->sock, $this->username . "\r\n");
        $resp = $this->readUntil(['Password:', 'Authentication failed', 'jcli :']);
        if (!str_contains($resp, 'Password:') && !str_contains($resp, 'jcli :')) {
            throw new RuntimeException('Unexpected JCLI username prompt response: ' . trim($resp));
        }

        fwrite($this->sock, $this->password . "\r\n");
        $authResp = $this->readUntil(['jcli :', 'Authentication failed', 'Incorrect']);
        if (!str_contains($authResp, 'jcli :')) {
            throw new RuntimeException('JCLI authentication failed');
        }

        return $this;
    }

    public function execute(string $command, string $prompt = 'jcli :'): string
    {
        if (!$this->sock) {
            throw new RuntimeException('Not connected to JCLI');
        }
        fwrite($this->sock, $command . "\r\n");
        $raw = $this->readUntil([$prompt, '> ']);
        $lines = explode("\n", $raw);
        if (!empty($lines) && trim($lines[0]) === trim($command)) {
            array_shift($lines);
        }
        if (!empty($lines) && in_array(trim(end($lines)), ['jcli :', '>'], true)) {
            array_pop($lines);
        }
        return trim(implode("\n", $lines));
    }

    public function executeInteractive(string $initialCmd, array $lines): string
    {
        if (!$this->sock) {
            throw new RuntimeException('Not connected to JCLI');
        }
        fwrite($this->sock, $initialCmd . "\r\n");
        $out = $this->readUntil(['> ', 'jcli :']);
        if (str_contains($out, 'jcli :') && !str_contains($out, '>')) {
            return $out;
        }
        foreach ($lines as $line) {
            fwrite($this->sock, $line . "\r\n");
            $resp = $this->readUntil(['> ', 'jcli :']);
            $out .= "\n" . $resp;
            if (str_contains($resp, 'jcli :') && !str_ends_with(rtrim($resp), '>')) {
                break;
            }
        }
        return trim($out);
    }

    public function persist(): string
    {
        return $this->execute('persist');
    }

    public function close(): void
    {
        if ($this->sock) {
            @fwrite($this->sock, "quit\r\n");
            @fclose($this->sock);
            $this->sock = null;
        }
    }
}
