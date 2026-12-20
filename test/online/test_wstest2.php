<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Opt-in online test (scripts/podman.sh online, which uses the network): the client against a Robot Raconteur
// service hosted inside an ASP.NET web server, wstest2.wasontech.com (service experimental.wstest, whose robdef
// scripts/test_online.sh pulls with RobotRaconteurGen and generates into build/online/generated).

declare(strict_types=1);

require __DIR__ . '/../support/harness.php';
require dirname(__DIR__, 2) . '/build/online/generated/autoload.php';

use RobotRaconteur\ConnectionException;
use RobotRaconteur\RobotRaconteur;

const HOST = 'wstest2.wasontech.com';

function wstest_url(string $scheme, string $service = 'testobj', string $path = '/robotraconteur'): string
{
    return "$scheme://" . HOST . "$path?service=$service";
}

foreach (['rr+wss', 'rr+ws'] as $scheme) {
    rr_run("$scheme: calls", function () use ($scheme) {
        $t = microtime(true);
        $c = RobotRaconteur::connect(wstest_url($scheme), ['timeout' => 15]);
        $connect_ms = (microtime(true) - $t) * 1000;
        try {
            check($c instanceof Experimental\Wstest\testobjStub, 'stub class');
            check_eq($c->rrObjectType(), 'experimental.wstest.testobj');
            check_eq($c->add_two_numbers(2, 4), 6.0);
            check_eq($c->add_two_numbers(-1.5, 0.25), -1.25);
            check_eq($c->add_two_numbers(1e308, 1e308), INF);
            $t = microtime(true);
            for ($i = 0; $i < 20; $i++) {
                check_eq($c->add_two_numbers($i, 0.5), $i + 0.5);
            }
            printf("%s: connect %.0f ms, %.1f ms per call\n", $scheme, $connect_ms, (microtime(true) - $t) * 1000 / 20);
        } finally {
            RobotRaconteur::disconnect($c);
        }
        check_throws(\RobotRaconteur\RobotRaconteurException::class, fn () => $c->add_two_numbers(1, 2), 'closed');
    });
    rr_run("$scheme: short connections", function () use ($scheme) {
        $t = microtime(true);
        for ($i = 0; $i < 10; $i++) {
            $c = RobotRaconteur::connect(wstest_url($scheme), ['timeout' => 15]);
            check_eq($c->add_two_numbers($i, $i), 2.0 * $i);
            RobotRaconteur::disconnect($c);
        }
        printf("%s: %.0f ms per connect, call, disconnect\n", $scheme, (microtime(true) - $t) * 100);
    });
    rr_run("$scheme: errors", function () use ($scheme) {
        check_throws(\RobotRaconteur\ServiceNotFoundException::class, fn () => RobotRaconteur::connect(wstest_url($scheme, 'no_such_service'), ['timeout' => 15]));
        $e = check_throws(ConnectionException::class, fn () => RobotRaconteur::connect(wstest_url($scheme, 'testobj', '/no_such_path'), ['timeout' => 15]));
        echo "$scheme wrong path: ", $e?->getMessage(), "\n";
    });
}

rr_run('rr+wss: certificate verification', function () {
    // A CA file that does not hold the site's issuer: the connection must fail
    $ca = tempnam(sys_get_temp_dir(), 'ca');
    exec('openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj "/CN=unrelated" -keyout /dev/null -out ' . escapeshellarg($ca) . ' 2>/dev/null');
    $e = check_throws(ConnectionException::class, fn () => RobotRaconteur::connect(wstest_url('rr+wss'), ['timeout' => 15, 'ssl' => ['cafile' => $ca, 'capath' => '/nonexistent']]));
    echo 'untrusted CA: ', $e?->getMessage(), "\n";
    check(str_contains((string) $e?->getMessage(), 'certificate verify failed'), 'the message names the cause');
    unlink($ca);
});

rr_test_summary();
