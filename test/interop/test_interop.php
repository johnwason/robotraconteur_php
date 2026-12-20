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
require __DIR__ . '/../support/ServiceTestClient2.php';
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

function test_service_information(): void
{
    $r = RobotRaconteur::connect(TestServer::url(S1));
    check_eq($r->rrObjectType(), 'com.robotraconteur.testing.TestService1.testroot');
    check($r instanceof Com\Robotraconteur\Testing\TestService1\testrootStub);
    RobotRaconteur::disconnect($r);
    check_throws(\RobotRaconteur\RobotRaconteurException::class, fn () => $r->d1);
}

function test_attributes(ServiceStub $r): void
{
    $a = $r->rrContext()->attributes;
    check_eq(count($a), 2);
    check_eq($a['test']->data, 'This is a test attribute');
    check_eq($a['test2']->data, [42]);
}

function password(string $p): array
{
    return ['password' => new \RobotRaconteur\VarValue($p, 'string')];
}

function test_authentication(): void
{
    foreach ([['testuser1', 'testpass1'], ['testuser2', 'testpass2']] as [$user, $pass]) {
        $r = RobotRaconteur::connect(TestServer::url(AUTH), ['username' => $user, 'credentials' => password($pass)]);
        $r->func3(2.2, 3.3);
        RobotRaconteur::disconnect($r);
    }
    check_throws(\RobotRaconteur\AuthenticationException::class, function () {
        $r = RobotRaconteur::connect(TestServer::url(AUTH), ['username' => 'testuser2', 'credentials' => password('testpass1')]);
        $r->func3(2.2, 3.3);
    });
    check_throws(\RobotRaconteur\RobotRaconteurException::class, function () {
        $r = RobotRaconteur::connect(TestServer::url(AUTH));
        $r->func3(2.2, 3.3);
    });
}

/** Port of the core's TestObjectLock (from robotraconteur_typescript ClientTests.ts "object locks") */
function test_object_locks(): void
{
    $connect = static function (string $user, string $pass): array {
        $r = RobotRaconteur::connect(TestServer::url(AUTH), ['username' => $user, 'credentials' => password($pass)]);
        $o = $r->get_o1();
        return ['r' => $r, 'o' => $o, 'o2' => $o->get_o2_1()];
    };
    $use = static function (array $c): void {
        $c['r']->func3(2.2, 3.3);
        $c['o']->d1 = [1.0];
        $c['o2']->data = 'Hello world';
    };
    $locked = static fn (callable $f) => check_error_named('RobotRaconteur.ObjectLockedError', $f);

    $c1 = $connect('testuser1', 'testpass1');
    $c2 = $connect('testuser1', 'testpass1');
    $c3 = $connect('testuser2', 'testpass2');
    $use($c1);
    $use($c2);
    $use($c3);

    check_eq($c1['o']->rrRequestObjectLock('user'), 'OK');
    $use($c1);
    $use($c2);
    $c3['r']->func3(2.2, 3.3);
    $locked(fn () => $c3['o']->d1 = [1.0]);
    $locked(fn () => $c3['o2']->data = 'Hello world');

    check_eq($c1['o']->rrReleaseObjectLock(), 'OK');
    $use($c1);
    $use($c2);
    $use($c3);

    $c1['o']->rrRequestObjectLock();
    $locked(fn () => $c3['o']->d1 = [1.0]);
    $c2['o']->d1 = [1.0];
    RobotRaconteur::disconnect($c2['r']);
    $locked(fn () => $c3['o']->d1 = [1.0]);
    RobotRaconteur::disconnect($c1['r']);
    $c3['o']->d1 = [1.0];

    $c1 = $connect('testuser1', 'testpass1');
    $c4 = $connect('testuser1', 'testpass1');
    $c1['o']->rrRequestObjectLock('client');
    $c1['o']->d1 = [1.0];
    $locked(fn () => $c4['o']->d1 = [1.0]);
    $locked(fn () => $c3['o']->d1 = [1.0]);

    $c5 = $connect('testsuperuser', 'superpass1');
    $c5['o']->rrReleaseObjectLock();
    $c4['o']->d1 = [1.0];
    $c3['o']->d1 = [1.0];

    check_throws(\RobotRaconteur\InvalidArgumentException::class, fn () => $c1['o']->rrRequestObjectLock('other'));
    foreach ([$c1, $c3, $c4, $c5] as $c) {
        RobotRaconteur::disconnect($c['r']);
    }
}

function test_monitor_lock(ServiceStub $r): void
{
    $o1 = $r->get_o1();
    $o1->rrMonitorEnter(1000);
    $o1->d1 = [1.0];
    $o1->rrMonitorExit();
    check(true);
}

function test_unsupported_members(ServiceStub $r): void
{
    check_throws(\RobotRaconteur\NotImplementedException::class, fn () => $r->ev1, 'event');
    check_throws(\RobotRaconteur\NotImplementedException::class, fn () => $r->p1, 'pipe');
    check_throws(\RobotRaconteur\NotImplementedException::class, fn () => $r->cb1, 'callback');
    check_throws(\RobotRaconteur\MemberNotFoundException::class, fn () => $r->no_such_member, 'unknown');
    // Events that arrive while waiting for a reply are dropped; the connection keeps working
    $r->func1();
    $r->func2(27.3, 98.23);
    check_eq($r->d1, 12.345);
    // Callbacks the service calls are answered with an error
    check_throws(\RobotRaconteur\RobotRaconteurException::class, fn () => $r->test_callbacks());
    check_eq($r->d1, 12.345);
}

function test_connection_errors(): void
{
    check_throws(\RobotRaconteur\ConnectionException::class, fn () => RobotRaconteur::connect('rr+tcp://localhost:1?service=x', ['timeout' => 2]));
    check_throws(\RobotRaconteur\ServiceNotFoundException::class, fn () => RobotRaconteur::connect(TestServer::url('no_such_service')));
    check_throws(\RobotRaconteur\NodeNotFoundException::class, fn () => RobotRaconteur::connect('rr+tcp://localhost:' . TestServer::PORT
        . '?service=' . S1 . '&nodeid={00112233-4455-6677-8899-aabbccddeeff}'));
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
        'ServiceTestClient2 TestWirePeekPoke' => with_client(S2, 'TestWirePeekPoke'),
        'ServiceTestClient2 TestEnums' => with_client(S2, 'TestEnums'),
        'ServiceTestClient2 TestPods' => with_client(S2, 'TestPods'),
        'ServiceTestClient2 TestGenerators' => with_client(S2, 'TestGenerators'),
        'ServiceTestClient2 TestConstants' => with_client(S2, 'TestConstants'),
        'ServiceTestClient2 TestNamedArrays' => with_client(S2, 'TestNamedArrays'),
        'ServiceTestClient2 TestNoLock' => with_client(S2, 'TestNoLock'),
        'ServiceTestClient2 TestExceptionParams' => with_client(S2, 'TestExceptionParams'),
        'ServiceTestClient3 TestProperties' => with_client(S3, 'TestProperties3'),
        'ServiceTestClient3 TestFunctions' => with_client(S3, 'TestFunctions3'),
        'service information' => 'test_service_information',
        'attributes' => with_client(S1, 'test_attributes'),
        'authentication' => 'test_authentication',
        'object locks' => 'test_object_locks',
        'object locks need a logged in user' => with_client(S1, fn ($r) => check_throws(\RobotRaconteur\RobotRaconteurException::class, fn () => $r->get_o1()->rrRequestObjectLock())),
        'monitor lock enter and exit' => with_client(S1, 'test_monitor_lock'),
        'unsupported members' => with_client(S1, 'test_unsupported_members'),
        'connection errors' => 'test_connection_errors',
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
