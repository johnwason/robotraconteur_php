<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// nginx in front of the test server, as a web server hosting Robot Raconteur at a path would be:
//   http://localhost:18080/robotraconteur   -> WebSocket proxy to the test server (rr+ws with a path)
//   https://localhost:18443/robotraconteur  -> the same over TLS (rr+wss), with a certificate from a test CA
// Any other path is 404. The certificate is for "localhost" only, so 127.0.0.1 fails name verification.

declare(strict_types=1);

final class WebSocketProxy
{
    public const HTTP_PORT = 18080;
    public const HTTPS_PORT = 18443;
    public const PATH = '/robotraconteur';

    public string $dir;
    public string $caFile;
    /** @var resource|null */
    private $proc = null;

    private static function nginx(): string
    {
        return is_executable('/usr/sbin/nginx') ? '/usr/sbin/nginx' : trim((string) shell_exec('command -v nginx'));
    }

    public static function available(): bool
    {
        return self::nginx() !== '' && trim((string) shell_exec('command -v openssl')) !== '';
    }

    public function __construct(int $backendPort)
    {
        $this->dir = sys_get_temp_dir() . '/rrphp-wsproxy-' . getmypid();
        @mkdir($this->dir . '/tmp', 0700, true);
        $this->caFile = $this->dir . '/ca.pem';
        $this->makeCertificates();
        $d = $this->dir;
        $proxy = <<<CONF
            proxy_pass http://127.0.0.1:$backendPort/;
            proxy_http_version 1.1;
            proxy_set_header Upgrade \$http_upgrade;
            proxy_set_header Connection "upgrade";
            proxy_set_header Host \$host;
            proxy_read_timeout 600s;
            proxy_send_timeout 600s;
        CONF;
        file_put_contents("$d/nginx.conf", <<<CONF
        worker_processes 1;
        pid $d/nginx.pid;
        error_log $d/error.log;
        events { worker_connections 256; }
        http {
          access_log $d/access.log;
          client_body_temp_path $d/tmp/body;
          proxy_temp_path $d/tmp/proxy;
          fastcgi_temp_path $d/tmp/fastcgi;
          uwsgi_temp_path $d/tmp/uwsgi;
          scgi_temp_path $d/tmp/scgi;
          server {
            listen 127.0.0.1:{$this->httpPort()};
            location = /robotraconteur {
        $proxy
            }
            location / { return 404; }
          }
          server {
            listen 127.0.0.1:{$this->httpsPort()} ssl;
            ssl_certificate $d/server.pem;
            ssl_certificate_key $d/server.key;
            location = /robotraconteur {
        $proxy
            }
            location /moved { return 301 https://localhost:{$this->httpsPort()}/robotraconteur; }
            location / { return 404; }
          }
        }
        CONF);
        $this->proc = proc_open([self::nginx(), '-p', $d, '-c', "$d/nginx.conf", '-g', 'daemon off;'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$d/stdout.log", 'w'], 2 => ['file', "$d/stderr.log", 'w']], $pipes);
        $t = microtime(true) + 10;
        while (microtime(true) < $t) {
            $s = @fsockopen('127.0.0.1', self::HTTPS_PORT, $errno, $errstr, 0.2);
            if ($s !== false) {
                fclose($s);
                return;
            }
            usleep(50000);
        }
        $this->stop();
        throw new RuntimeException('nginx did not start: ' . @file_get_contents("$d/stderr.log") . @file_get_contents("$d/error.log"));
    }

    public function httpPort(): int
    {
        return self::HTTP_PORT;
    }

    public function httpsPort(): int
    {
        return self::HTTPS_PORT;
    }

    private function makeCertificates(): void
    {
        $d = $this->dir;
        $cmds = [
            "openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj '/CN=rrphp test CA' -keyout $d/ca.key -out $d/ca.pem"
                . " -addext basicConstraints=critical,CA:TRUE -addext keyUsage=critical,keyCertSign,cRLSign",
            "openssl req -newkey rsa:2048 -nodes -subj '/CN=localhost' -keyout $d/server.key -out $d/server.csr",
            "printf 'subjectAltName=DNS:localhost\\nbasicConstraints=CA:FALSE\\nextendedKeyUsage=serverAuth\\n' > $d/ext.cnf",
            "openssl x509 -req -in $d/server.csr -CA $d/ca.pem -CAkey $d/ca.key -CAcreateserial -days 2 -extfile $d/ext.cnf -out $d/server.pem",
        ];
        foreach ($cmds as $c) {
            exec("$c 2>&1", $out, $rc);
            if ($rc !== 0) {
                throw new RuntimeException("$c failed: " . implode("\n", $out));
            }
        }
    }

    public function stop(): void
    {
        if ($this->proc !== null) {
            proc_terminate($this->proc);
            proc_close($this->proc);
            $this->proc = null;
        }
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function __destruct()
    {
        $this->stop();
    }
}
