<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// The PHP client against the core's C++ robotraconteur_test_server (port of the client tests the
// TypeScript port runs, robotraconteur_typescript test/common/ClientTests.ts, for the members this client
// supports).

declare(strict_types=1);

require __DIR__ . '/../support/harness.php';
require __DIR__ . '/../support/TestServer.php';
require __DIR__ . '/../support/ServiceTestClient.php';
require dirname(__DIR__, 2) . '/build/generated/autoload.php';

use RobotRaconteur\RobotRaconteur;
use RobotRaconteur\ServiceStub;

const S1 = 'RobotRaconteurTestService';
const S2 = 'RobotRaconteurTestService2';
const S3 = 'RobotRaconteurTestService3';
const AUTH = 'RobotRaconteurTestService_auth';

function with_client(string $service, callable $f): callable
{
    return static function () use ($service, $f) {
        $r = RobotRaconteur::connect(TestServer::url($service));
        try {
            $f($r);
        } finally {
            RobotRaconteur::disconnect($r);
        }
    };
}

$server = new TestServer();
try {
    $only = getenv('RRTEST_ONLY') ?: '';
    $tests = [
        'ServiceTestClient TestProperties' => with_client(S1, 'TestProperties'),
        'ServiceTestClient TestFunctions' => with_client(S1, 'TestFunctions'),
        'ServiceTestClient TestObjRefs' => with_client(S1, 'TestObjRefs'),
        'ServiceTestClient2 TestComplex' => with_client(S2, 'TestComplex'),
        'ServiceTestClient2 TestBools' => with_client(S2, 'TestBools'),
    ];
    foreach ($tests as $name => $t) {
        if ($only === '' || str_contains($name, $only)) {
            rr_run($name, $t);
        }
    }
} finally {
    $server->stop();
}
rr_test_summary();
