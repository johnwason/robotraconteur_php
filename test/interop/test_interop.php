<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// The PHP client against the core's C++ robotraconteur_test_server (the tests are in
// test/support/ClientTests.php).

declare(strict_types=1);

require __DIR__ . '/../support/harness.php';
require __DIR__ . '/../support/TestServer.php';
require __DIR__ . '/../support/ClientTests.php';
require __DIR__ . '/../support/WebSocketProxy.php';
require dirname(__DIR__, 2) . '/build/generated/autoload.php';

use RobotRaconteur\RobotRaconteur;

/** Tests of the WebSocket transport itself, through the nginx proxy */
function websocket_transport_tests(WebSocketProxy $p): array
{
    $ca = ['ssl' => ['cafile' => $p->caFile], 'timeout' => 5];
    $https = 'rr+wss://localhost:' . $p->httpsPort();
    $read = static function (string $url, array $o) {
        $r = RobotRaconteur::connect($url, $o);
        try {
            check_eq($r->d1, 12.345);
        } finally {
            RobotRaconteur::disconnect($r);
        }
    };
    return [
        'ws: the test CA is needed' => static fn () => check_throws(\RobotRaconteur\ConnectionException::class,
            fn () => RobotRaconteur::connect("$https/robotraconteur?service=" . S1, ['timeout' => 5])),
        'ws: the host name is verified' => static fn () => check_throws(\RobotRaconteur\ConnectionException::class,
            fn () => RobotRaconteur::connect('rr+wss://127.0.0.1:' . $p->httpsPort() . '/robotraconteur?service=' . S1, $ca)),
        'ws: verification can be turned off explicitly' => static fn () => $read('rr+wss://127.0.0.1:' . $p->httpsPort()
            . '/robotraconteur?service=' . S1, ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]),
        'ws: a wrong path is a 404' => static function () use ($https, $ca) {
            $e = check_throws(\RobotRaconteur\ConnectionException::class, fn () => RobotRaconteur::connect("$https/nope?service=" . S1, $ca));
            check(str_contains((string) $e?->getMessage(), 'HTTP 404'), (string) $e?->getMessage());
        },
        'ws: a redirect is reported' => static function () use ($https, $ca) {
            $e = check_throws(\RobotRaconteur\ConnectionException::class, fn () => RobotRaconteur::connect("$https/moved?service=" . S1, $ca));
            check(str_contains((string) $e?->getMessage(), 'redirect to https://localhost'), (string) $e?->getMessage());
        },
        'ws: rr+wss to plain HTTP fails' => static fn () => check_throws(\RobotRaconteur\ConnectionException::class,
            fn () => RobotRaconteur::connect('rr+wss://localhost:' . $p->httpPort() . '/robotraconteur?service=' . S1, $ca)),
        'ws: rr+ws to the core port at /' => static fn () => $read('rr+ws://localhost:' . RR_TEST_PORT . '/?service=' . S1, []),
        // The core serves WebSocket only at "/" (websocket_stream.hpp)
        'ws: the core refuses other paths' => static function () {
            $e = check_throws(\RobotRaconteur\ConnectionException::class,
                fn () => RobotRaconteur::connect('rr+ws://localhost:' . RR_TEST_PORT . '/some/path?service=' . S1));
            check(str_contains((string) $e?->getMessage(), 'HTTP 404'), (string) $e?->getMessage());
        },
        'ws: many short connections' => static function () use ($https, $ca, $read) {
            for ($i = 0; $i < 50; $i++) {
                $read("$https/robotraconteur?service=" . S1, $ca);
            }
        },
    ];
}

$server = new TestServer();
$proxy = null;
try {
    $only = getenv('RRTEST_ONLY') ?: '';
    $transports = ['tcp' => ['rr+tcp://localhost:' . RR_TEST_PORT, []], 'ws' => ['rr+ws://localhost:' . RR_TEST_PORT, []]];
    if (WebSocketProxy::available()) {
        $proxy = new WebSocketProxy(RR_TEST_PORT);
        $transports['ws-proxy'] = ['rr+ws://localhost:' . $proxy->httpPort() . WebSocketProxy::PATH, []];
        $transports['wss-proxy'] = ['rr+wss://localhost:' . $proxy->httpsPort() . WebSocketProxy::PATH, ['ssl' => ['cafile' => $proxy->caFile]]];
    } else {
        fwrite(STDERR, "nginx or openssl missing: rr+wss tests skipped\n");
    }
    $only_transport = getenv('RRTEST_TRANSPORT') ?: '';
    foreach ($transports as $tname => [$base, $options]) {
        if ($only_transport !== '' && $only_transport !== $tname) {
            continue;
        }
        rr_test_transport($base, $options);
        foreach (rr_client_tests() as $name => $t) {
            if ($only === '' || str_contains("$tname $name", $only)) {
                rr_run("$tname: $name", $t);
            }
        }
    }
    rr_test_transport('rr+tcp://localhost:' . RR_TEST_PORT);
    if ($proxy !== null) {
        foreach (websocket_transport_tests($proxy) as $name => $t) {
            if ($only === '' || str_contains($name, $only)) {
                rr_run($name, $t);
            }
        }
    }
} finally {
    $proxy?->stop();
    $server->stop();
}
rr_test_summary();
