<?php
declare(strict_types=1);
require __DIR__ . '/../support/harness.php';
require __DIR__ . '/../support/TestServer.php';
require dirname(__DIR__, 2) . '/build/generated/autoload.php';

use RobotRaconteur\RobotRaconteur;

$server = new TestServer();
try {
    rr_run('connect', function () {
        $c = RobotRaconteur::connect(TestServer::url('RobotRaconteurTestService'));
        echo get_class($c), ' ', $c->rrObjectType(), "\n";
        var_dump($c->d1);
        RobotRaconteur::disconnect($c);
        check(true);
    });
} finally {
    $server->stop();
}
rr_test_summary();
