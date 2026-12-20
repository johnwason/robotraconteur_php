<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Port of the core's Python ServiceTestClient2.py and ServiceTestClient3.py, from robotraconteur_typescript
// test/common/ServiceTestClient2.ts and ServiceTestClient3.ts, for the members this client supports (no
// streaming wires, pipes or memories).

declare(strict_types=1);

require_once __DIR__ . '/ServiceTest2.php';

use Com\Robotraconteur\Testing\TestService3\Constants as C3;
use Com\Robotraconteur\Testing\TestService3\testenum1;
use Com\Robotraconteur\Testing\TestService3\testroot3Stub;
use RobotRaconteur\GeneratorClient;
use RobotRaconteur\Pack;
use RobotRaconteur\RobotRaconteurException;
use RobotRaconteur\ServiceStub;
use RobotRaconteur\StopIterationException;
use RobotRaconteur\VarValue;

function TestWirePeekPoke(ServiceStub $r): void
{
    $v = $r->peekwire->peekInValue();
    check_eq($v->value, 56295674);
    check($v->timestamp->seconds > 0, 'timestamp seconds');
    check($v->timestamp->nanoseconds >= 0 && $v->timestamp->nanoseconds < 1000000000, 'timestamp nanoseconds');
    $r->pokewire->pokeOutValue(75738265);
    check_eq($r->pokewire->peekOutValue()->value, 75738265);
    check_throws(RobotRaconteur\ReadOnlyMemberException::class, fn () => $r->peekwire->pokeOutValue(1));
}

function TestEnums(ServiceStub $r): void
{
    check_eq($r->testenum1_prop, testenum1::anothervalue);
    $r->testenum1_prop = testenum1::hexval1;
    // A value name packs too
    $r->testenum1_prop = 'hexval1';
}

function st2_round_trip(ServiceStub $r, string $type, mixed $v): mixed
{
    $reg = $r->rrContext()->types;
    return Pack::unpack(Pack::pack('value', $type, $v, $reg), $type, $reg);
}

function TestPods(ServiceStub $r): void
{
    $s1 = ServiceTest2_fill_testpod1(563921043);
    ServiceTest2_verify_testpod1($s1, 563921043);
    ServiceTest2_verify_testpod1(st2_round_trip($r, T3 . '.testpod1', $s1), 563921043);
    $s3 = ServiceTest2_fill_teststruct3(858362);
    ServiceTest2_verify_teststruct3(st2_round_trip($r, T3 . '.teststruct3', $s3), 858362);
    $p1 = $r->testpod1_prop;
    check($p1 instanceof Com\Robotraconteur\Testing\TestService3\testpod1, 'generated pod class');
    ServiceTest2_verify_testpod1($p1, 563921043);
    $r->testpod1_prop = ServiceTest2_fill_testpod1(85932659);
    ServiceTest2_verify_testpod1($r->testpod1_func2(), 95836295);
    $r->testpod1_func1(ServiceTest2_fill_testpod1(29546592));
    // Reading teststruct3_prop is disabled in the core test
    $r->teststruct3_prop = ServiceTest2_fill_teststruct3(858362);
}

function TestGenerators(ServiceStub $r): void
{
    $range16 = range(0, 15);
    check_eq($r->gen_func1()->nextAll(), array_map('floatval', $range16));
    $g = $r->gen_func4();
    check($g instanceof GeneratorClient);
    for ($i = 0; $i < 3; $i++) {
        $g->next([]);
    }
    check_eq($g->next([2, 3, 4]), [5, 6, 7]);
    $g->abort();
    check_error_named('RobotRaconteur.OperationAborted', fn () => $g->next([]));
    $g2 = $r->gen_func4();
    $g2->next([2, 3, 4]);
    $g2->close();
    check_throws(StopIterationException::class, fn () => $g2->next([]));
    check_eq($r->gen_func2('gen_func2_a_param')->nextAll(), array_map(fn ($i) => [$i], $range16));
    // Ending early, then the generator is closed
    $g3 = $r->gen_func1();
    check_eq($g3->next(), 0.0);
    $g3->close();
    check_throws(StopIterationException::class, fn () => $g3->next());
}

function TestConstants(ServiceStub $r): void
{
    check_eq(testenum1::anothervalue, $r->testenum1_prop);
    check(str_starts_with(C3::strconst, "This is a\n \"string constant\" \\/\x08\x0c \r\u{00FF} tabme\ttabme\n smile! \u{1F601}"), 'strconst');
    check_eq(C3::int32const, 3856384);
    check_eq(C3::int32hexconst, 0x082bc7);
    check_eq(C3::int32hexconst2, -0x7264c17);
    check_eq(C3::int32const_array, [182476, 56483, -2947]);
    check_eq(C3::int32hexconst_array, [0x8274ec, -1, 0xABCDEF, 0xabcdef, 0x012345, 0x6789]);
    check_eq(C3::doubleconst_array, [1.5847, 3.14, -548e3, 3452.67e2, 485e-21]);
    check_eq(C3::structconst['field1'], C3::strconst);
    check_eq(C3::structconst['field2'], C3::int32const_array);
    check_eq(C3::structconst2['field3'], C3::structconst);
    check_eq(C3::structconst2['field4'], C3::int32const);
    check_eq(testroot3Stub::unknown_modifier_hello, 'hello world!');
}

function TestNamedArrays(ServiceStub $r): void
{
    $r->testnamedarray1 = ServiceTest2_fill_transform(3956378)->translation;
    $a1_2 = ServiceTest2_fill_transform(74637);
    $a1_2->translation = $r->testnamedarray1;
    ServiceTest2_verify_transform($a1_2, 74637);
    $r->testnamedarray2 = ServiceTest2_fill_transform(827635);
    $t = $r->testnamedarray2;
    check($t instanceof Com\Robotraconteur\Testing\TestService3\transform, 'generated namedarray class');
    ServiceTest2_verify_transform($t, 1294);
    $r->testnamedarray3 = ServiceTest2_create_transform_array(6, 19274);
    ServiceTest2_verify_transform_array($r->testnamedarray3, 8, 837512);
    $r->testnamedarray4 = ServiceTest2_create_transform_multidimarray(5, 2, 6385);
    ServiceTest2_verify_transform_multidimarray($r->testnamedarray4, 7, 2, 66134);
    $r->testnamedarray5 = ServiceTest2_create_transform_multidimarray(3, 2, 7732);
    ServiceTest2_verify_transform_multidimarray($r->testnamedarray5, 3, 2, 773142);
    // Fixed dimensions are checked before sending
    check_throws(RobotRaconteur\DataTypeException::class, fn () => $r->testnamedarray5 = ServiceTest2_create_transform_multidimarray(2, 2, 7732));
}

function TestNoLock(ServiceStub $r): void
{
    $o5 = $r->get_nolock_test();
    check_error_named('RobotRaconteur.ObjectLockedError', fn () => $o5->p1);
    $o5->p2;
    $o5->p2 = 0;
    $o5->p3;
    check_error_named('RobotRaconteur.ObjectLockedError', fn () => $o5->p3 = 0);
    check_error_named('RobotRaconteur.ObjectLockedError', fn () => $o5->f1());
    $o5->f2();
    check(true);
}

function TestExceptionParams(ServiceStub $r): void
{
    $e = check_throws(RobotRaconteurException::class, fn () => $r->test_exception_params1());
    if ($e instanceof RobotRaconteurException) {
        check($e instanceof RobotRaconteur\InvalidOperationException, 'InvalidOperationException');
        check_eq($e->errorName, 'RobotRaconteur.InvalidOperation');
        check_eq($e->getMessage(), 'test error');
        check_eq($e->errorSubName, 'my_error');
        check($e->errorParam instanceof VarValue);
        $p = $e->errorParam->data;
        check_eq(count($p), 2);
        check_eq($p['param1']->data, [10]);
        check_eq($p['param2']->data, '20');
    }
    $e = check_throws(RobotRaconteurException::class, fn () => $r->test_exception_params2());
    if ($e instanceof RobotRaconteurException) {
        check($e instanceof Com\Robotraconteur\Testing\TestService3\test_exception4, 'generated exception class');
        check_eq($e->errorName, T3 . '.test_exception4');
        check_eq($e->getMessage(), 'test error2');
        check_eq($e->errorSubName, 'my_error2');
        $p = $e->errorParam->data;
        check_eq(count($p), 2);
        check_eq($p['param1']->data, [30]);
        check_eq($p['param2']->data, '40');
    }
}

function TestProperties3(ServiceStub $r): void
{
    $r->d1;
    $r->d1 = 3.0819;
    $e = check_throws(RobotRaconteur\InvalidArgumentException::class, fn () => $r->err);
    check_eq($e?->getMessage(), 'Test message 1');
    check_error_named('RobotRaconteur.InvalidOperation', fn () => $r->err = 100);
}

function TestFunctions3(ServiceStub $r): void
{
    $r->f1();
    $r->f2(247);
    check_eq($r->f3(1, 2), 3);
    check_error_named('RobotRaconteur.InvalidOperation', fn () => $r->err_func());
    check_error_named('com.robotraconteur.testing.TestService5.asynctestexp', fn () => $r->err_func2());
}
