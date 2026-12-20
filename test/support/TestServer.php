<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Starts and stops the core's C++ robotraconteur_test_server, as robotraconteur_julia test/support/test_server.jl
// does: no discovery, TCP on localhost:22222 only.

declare(strict_types=1);

final class TestServer
{
    public const PORT = 22222;
    private const STARTED = 'Server started, press enter to quit';

    /** @var resource */
    private $proc;
    /** @var resource[] */
    private array $pipes = [];

    public static function url(string $service): string
    {
        return 'rr+tcp://localhost:' . self::PORT . "?service=$service";
    }

    public static function bin(): string
    {
        $dir = getenv('RR_TEST_BIN') ?: dirname(__DIR__, 2) . '/build/rr/test/out/bin';
        return "$dir/robotraconteur_test_server";
    }

    public function __construct()
    {
        $bin = self::bin();
        if (!is_file($bin)) {
            throw new RuntimeException("C++ test server not built: $bin (scripts/podman.sh build)");
        }
        $cmd = [$bin, '--robotraconteur-discovery-listening-enable=false', '--robotraconteur-discovery-announce-enable=false',
            '--robotraconteur-tcp-listen-localhost=true'];
        // WebSocket servers close TCP first, leaving the listening port in TIME_WAIT: without SO_REUSEADDR the
        // next test run could not bind it for a minute (core TcpTransport.cpp, StartServer)
        $env = getenv() + ['ROBOTRACONTEUR_TCP_SERVER_REUSEADDR' => 'true'];
        $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $this->pipes, null, $env);
        if ($p === false) {
            throw new RuntimeException('Could not start the C++ test server');
        }
        $this->proc = $p;
        $pid = proc_get_status($p)['pid'];
        $pidfile = getenv('RRPHP_TEST_PIDFILE');
        if ($pidfile) {
            file_put_contents($pidfile, "$pid\n", FILE_APPEND);
        }
        stream_set_blocking($this->pipes[1], false);
        stream_set_blocking($this->pipes[2], false);
        $deadline = microtime(true) + 30;
        $out = '';
        while (microtime(true) < $deadline) {
            $r = [$this->pipes[1]];
            $w = $x = null;
            if (@stream_select($r, $w, $x, 0, 200000) > 0) {
                $out .= (string) fread($this->pipes[1], 8192);
                if (str_contains($out, self::STARTED)) {
                    return;
                }
            }
            if (!proc_get_status($p)['running']) {
                break;
            }
        }
        $err = (string) stream_get_contents($this->pipes[2]);
        $this->stop();
        throw new RuntimeException("C++ test server did not start: $out $err");
    }

    public function stop(): void
    {
        if (!is_resource($this->proc)) {
            return;
        }
        @fwrite($this->pipes[0], "\n");
        @fflush($this->pipes[0]);
        $deadline = microtime(true) + 10;
        while (proc_get_status($this->proc)['running'] && microtime(true) < $deadline) {
            // Drain output so the server never blocks writing it
            @fread($this->pipes[1], 65536);
            @fread($this->pipes[2], 65536);
            usleep(50000);
        }
        if (proc_get_status($this->proc)['running']) {
            fwrite(STDERR, "C++ test server did not exit, killing it\n");
            proc_terminate($this->proc, 9);
        }
        foreach ($this->pipes as $pp) {
            @fclose($pp);
        }
        proc_close($this->proc);
    }
}
