<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// The PHP client against the core's C++ robotraconteur_test_server (the tests are in
// test/support/ClientTests.php).

declare(strict_types=1);

require __DIR__ . '/../support/harness.php';
require __DIR__ . '/../support/TestServer.php';
require __DIR__ . '/../support/ClientTests.php';
require dirname(__DIR__, 2) . '/build/generated/autoload.php';

$server = new TestServer();
try {
    $only = getenv('RRTEST_ONLY') ?: '';
    foreach (rr_client_tests() as $name => $t) {
        if ($only === '' || str_contains($name, $only)) {
            rr_run($name, $t);
        }
    }
} finally {
    $server->stop();
}
rr_test_summary();
