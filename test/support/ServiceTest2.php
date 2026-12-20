<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Port of the fill and verify functions of the core's Python ServiceTest2.py, from robotraconteur_typescript
// test/common/ServiceTest2.ts. Pods and namedarrays are sent as plain objects; received ones are the
// generated classes.

declare(strict_types=1);

require_once __DIR__ . '/ServiceTestUtil.php';

use RobotRaconteur\MultiDimArray;
use RobotRaconteur\VarValue;

const T3 = 'com.robotraconteur.testing.TestService3';

final class ServiceTest2_test_sequence_gen
{
    private static ?array $doubles = null;
    private static ?array $uint32s = null;
    private int $counter;
    private int $step;

    public function __construct(int $seed)
    {
        self::$doubles ??= tv('seq.double_constants', 'double');
        self::$uint32s ??= tv('seq.uint32_constants', 'uint32');
        $this->counter = $seed % 7823;
        $this->step = ($seed % 17) + 7;
    }

    public function get_double(): float
    {
        $this->counter += $this->step;
        return self::$doubles[$this->counter % count(self::$doubles)];
    }

    public function get_uint32(): int
    {
        $this->counter += $this->step;
        return self::$uint32s[$this->counter % count(self::$uint32s)];
    }

    public function get_int8(): int
    {
        $this->counter += $this->step;
        return ($this->counter % 0xff) - 128;
    }
}

function st2_gen(int $seed): ServiceTest2_test_sequence_gen
{
    return new ServiceTest2_test_sequence_gen($seed);
}

function st2_repeat(int $n, callable $f): array
{
    $o = [];
    for ($i = 0; $i < $n; $i++) {
        $o[] = $f();
    }
    return $o;
}

function st2_eq(mixed $a, mixed $b, string $where): void
{
    if ($a === $b || (is_numeric($a) && is_numeric($b) && $a == $b)) {
        check(true);
    } else {
        rr_fail("$where: " . var_export($a, true) . ' != ' . var_export($b, true));
    }
}

function create_double_array(ServiceTest2_test_sequence_gen $gen, int $len): array
{
    return st2_repeat($len, fn () => $gen->get_double());
}

function verify_double_array(ServiceTest2_test_sequence_gen $gen, mixed $a, int $len): void
{
    $flat = $a instanceof MultiDimArray ? $a->data : $a;
    st2_eq(count($flat), $len, 'double array length');
    foreach ($flat as $d) {
        st2_eq($d, $gen->get_double(), 'double array');
    }
}

function create_int8_array(ServiceTest2_test_sequence_gen $gen, int $len): array
{
    return st2_repeat($len, fn () => $gen->get_int8());
}

function verify_int8_array(ServiceTest2_test_sequence_gen $gen, array $a, int $len): void
{
    st2_eq(count($a), $len, 'int8 array length');
    foreach ($a as $d) {
        st2_eq($d, $gen->get_int8(), 'int8 array');
    }
}

function ServiceTest2_fill_transform(int $seed): object
{
    $gen = st2_gen($seed);
    $d = fn () => $gen->get_double();
    return (object) [
        'rotation' => (object) ['q0' => $d(), 'q1' => $d(), 'q2' => $d(), 'q3' => $d()],
        'translation' => (object) ['x' => $d(), 'y' => $d(), 'z' => $d()],
    ];
}

function ServiceTest2_verify_transform(object $s, int $seed): void
{
    $gen = st2_gen($seed);
    foreach ([$s->rotation->q0, $s->rotation->q1, $s->rotation->q2, $s->rotation->q3, $s->translation->x, $s->translation->y, $s->translation->z] as $x) {
        st2_eq($x, $gen->get_double(), 'transform');
    }
}

function ServiceTest2_create_transform_array(int $len, int $seed): array
{
    $gen = st2_gen($seed);
    return st2_repeat($len, fn () => ServiceTest2_fill_transform($gen->get_uint32()));
}

function ServiceTest2_verify_transform_array(array $v, int $len, int $seed): void
{
    $gen = st2_gen($seed);
    st2_eq(count($v), $len, 'transform array length');
    foreach ($v as $x) {
        ServiceTest2_verify_transform($x, $gen->get_uint32());
    }
}

function ServiceTest2_create_transform_multidimarray(int $m, int $n, int $seed): MultiDimArray
{
    return md(ServiceTest2_create_transform_array($m * $n, $seed), [$m, $n]);
}

function ServiceTest2_verify_transform_multidimarray(MultiDimArray $v, int $m, int $n, int $seed): void
{
    check_eq($v->dims, [$m, $n], 'transform multidimarray dims');
    ServiceTest2_verify_transform_array($v->data, $m * $n, $seed);
}

function ServiceTest2_fill_testpod2(int $seed): object
{
    $gen = st2_gen($seed);
    $o = new stdClass();
    $o->i1 = $gen->get_int8();
    $o->i2 = create_int8_array($gen, 15);
    $o->i3 = create_int8_array($gen, $gen->get_uint32() % 15);
    return $o;
}

function ServiceTest2_verify_testpod2(object $s, int $seed): void
{
    $gen = st2_gen($seed);
    st2_eq($s->i1, $gen->get_int8(), 'testpod2.i1');
    verify_int8_array($gen, $s->i2, 15);
    verify_int8_array($gen, $s->i3, $gen->get_uint32() % 15);
}

function create_testpod2_array(ServiceTest2_test_sequence_gen $gen, int $len): array
{
    return st2_repeat($len, fn () => ServiceTest2_fill_testpod2($gen->get_uint32()));
}

function verify_testpod2_array(ServiceTest2_test_sequence_gen $gen, array $v, int $len): void
{
    st2_eq(count($v), $len, 'testpod2 array length');
    foreach ($v as $x) {
        ServiceTest2_verify_testpod2($x, $gen->get_uint32());
    }
}

function ServiceTest2_fill_testpod1(int $seed): object
{
    $gen = st2_gen($seed);
    $s = new stdClass();
    $s->d1 = $gen->get_double();
    $s->d2 = create_double_array($gen, 6);
    $s->d3 = create_double_array($gen, $gen->get_uint32() % 6);
    $s->d4 = md(create_double_array($gen, 9), [3, 3]);
    $s->s1 = ServiceTest2_fill_testpod2($gen->get_uint32());
    $s->s2 = create_testpod2_array($gen, 8);
    $s->s3 = create_testpod2_array($gen, $gen->get_uint32() % 9);
    $s->s4 = md(create_testpod2_array($gen, 8), [2, 4]);
    $s->t1 = ServiceTest2_fill_transform($gen->get_uint32());
    $s->t2 = st2_repeat(4, fn () => ServiceTest2_fill_transform($gen->get_uint32()));
    $s->t3 = st2_repeat($gen->get_uint32() % 15, fn () => ServiceTest2_fill_transform($gen->get_uint32()));
    $s->t4 = md(st2_repeat(8, fn () => ServiceTest2_fill_transform($gen->get_uint32())), [2, 4]);
    return $s;
}

function ServiceTest2_verify_testpod1(object $s, int $seed): void
{
    $gen = st2_gen($seed);
    st2_eq($s->d1, $gen->get_double(), 'testpod1.d1');
    verify_double_array($gen, $s->d2, 6);
    verify_double_array($gen, $s->d3, $gen->get_uint32() % 6);
    verify_double_array($gen, $s->d4, 9);
    ServiceTest2_verify_testpod2($s->s1, $gen->get_uint32());
    verify_testpod2_array($gen, $s->s2, 8);
    verify_testpod2_array($gen, $s->s3, $gen->get_uint32() % 9);
    verify_testpod2_array($gen, $s->s4->data, 8);
    ServiceTest2_verify_transform($s->t1, $gen->get_uint32());
    for ($i = 0; $i < 4; $i++) {
        ServiceTest2_verify_transform($s->t2[$i], $gen->get_uint32());
    }
    $t3_len = $gen->get_uint32() % 15;
    st2_eq(count($s->t3), $t3_len, 'testpod1.t3 length');
    for ($i = 0; $i < $t3_len; $i++) {
        ServiceTest2_verify_transform($s->t3[$i], $gen->get_uint32());
    }
    for ($i = 0; $i < 8; $i++) {
        ServiceTest2_verify_transform($s->t4->data[$i], $gen->get_uint32());
    }
}

function ServiceTest2_create_testpod1_array(int $len, int $seed): array
{
    $gen = st2_gen($seed);
    return st2_repeat($len, fn () => ServiceTest2_fill_testpod1($gen->get_uint32()));
}

function ServiceTest2_verify_testpod1_array(array $v, int $len, int $seed): void
{
    $gen = st2_gen($seed);
    st2_eq(count($v), $len, 'testpod1 array length');
    foreach ($v as $x) {
        ServiceTest2_verify_testpod1($x, $gen->get_uint32());
    }
}

function ServiceTest2_create_testpod1_multidimarray(int $m, int $n, int $seed): MultiDimArray
{
    return md(ServiceTest2_create_testpod1_array($m * $n, $seed), [$m, $n]);
}

function ServiceTest2_verify_testpod1_multidimarray(MultiDimArray $v, int $m, int $n, int $seed): void
{
    check_eq($v->dims, [$m, $n], 'testpod1 multidimarray dims');
    ServiceTest2_verify_testpod1_array($v->data, $m * $n, $seed);
}

function ServiceTest2_fill_teststruct3(int $seed): object
{
    $gen = st2_gen($seed);
    $u = fn () => $gen->get_uint32();
    $pod = T3 . '.testpod1';
    $transform = T3 . '.transform';
    $o = new stdClass();
    $o->s1 = ServiceTest2_fill_testpod1($u());
    $s2_seed = $u();
    $o->s2 = ServiceTest2_create_testpod1_array($s2_seed % 17, $s2_seed);
    $o->s3 = ServiceTest2_create_testpod1_array(11, $u());
    $s4_seed = $u();
    $o->s4 = ServiceTest2_create_testpod1_array($s4_seed % 16, $s4_seed);
    $o->s5 = ServiceTest2_create_testpod1_multidimarray(3, 3, $u());
    $s6_seed = $u();
    $o->s6 = ServiceTest2_create_testpod1_multidimarray($s6_seed % 6, $s6_seed % 3, $s6_seed);
    $o->s7 = [ServiceTest2_fill_testpod1($u())];
    $o->s8 = [ServiceTest2_create_testpod1_array(2, $u()), ServiceTest2_create_testpod1_array(4, $u())];
    $o->s9 = [ServiceTest2_create_testpod1_multidimarray(2, 3, $u()), ServiceTest2_create_testpod1_multidimarray(4, 5, $u())];
    $o->s10 = new VarValue([ServiceTest2_fill_testpod1($u())], "{$pod}[]");
    $o->s11 = new VarValue(ServiceTest2_create_testpod1_array(3, $u()), "{$pod}[]");
    $o->s12 = new VarValue(ServiceTest2_create_testpod1_multidimarray(2, 2, $u()), "{$pod}[*]");
    $o->s13 = new VarValue([[ServiceTest2_fill_testpod1($u())]], "{$pod}[]{list}");
    $o->s14 = new VarValue([ServiceTest2_create_testpod1_array(3, $u()), ServiceTest2_create_testpod1_array(5, $u())], "{$pod}[]{list}");
    $o->s15 = new VarValue([ServiceTest2_create_testpod1_multidimarray(7, 2, $u()), ServiceTest2_create_testpod1_multidimarray(5, 1, $u())], "{$pod}[*]{list}");
    $o->t1 = ServiceTest2_fill_transform($u());
    $o->t2 = ServiceTest2_create_transform_array(4, $u());
    $o->t3 = ServiceTest2_create_transform_multidimarray(2, 4, $u());
    $o->t4 = new VarValue(ServiceTest2_create_transform_array(10, $u()), "{$transform}[]");
    $o->t5 = new VarValue(ServiceTest2_create_transform_multidimarray(6, 5, $u()), "{$transform}[*]");
    $o->t6 = [ServiceTest2_fill_transform($u())];
    $o->t7 = [ServiceTest2_create_transform_array(4, $u()), ServiceTest2_create_transform_array(4, $u())];
    $o->t8 = [ServiceTest2_create_transform_multidimarray(2, 4, $u()), ServiceTest2_create_transform_multidimarray(2, 4, $u())];
    $o->t9 = new VarValue([ServiceTest2_fill_transform($u())], "{$transform}{list}");
    $o->t10 = new VarValue([ServiceTest2_create_transform_array(3, $u()), ServiceTest2_create_transform_array(5, $u())], "{$transform}[]{list}");
    $o->t11 = new VarValue([ServiceTest2_create_transform_multidimarray(7, 2, $u()), ServiceTest2_create_transform_multidimarray(5, 1, $u())], "{$transform}[*]{list}");
    return $o;
}

function ServiceTest2_verify_teststruct3(?object $v, int $seed): void
{
    check($v !== null, 'teststruct3 is null');
    $gen = st2_gen($seed);
    $u = fn () => $gen->get_uint32();
    ServiceTest2_verify_testpod1($v->s1, $u());
    $s2_seed = $u();
    ServiceTest2_verify_testpod1_array($v->s2, $s2_seed % 17, $s2_seed);
    ServiceTest2_verify_testpod1_array($v->s3, 11, $u());
    $s4_seed = $u();
    ServiceTest2_verify_testpod1_array($v->s4, $s4_seed % 16, $s4_seed);
    ServiceTest2_verify_testpod1_multidimarray($v->s5, 3, 3, $u());
    $s6_seed = $u();
    ServiceTest2_verify_testpod1_multidimarray($v->s6, $s6_seed % 6, $s6_seed % 3, $s6_seed);
    st2_eq(count($v->s7), 1, 's7');
    ServiceTest2_verify_testpod1($v->s7[0], $u());
    st2_eq(count($v->s8), 2, 's8');
    ServiceTest2_verify_testpod1_array($v->s8[0], 2, $u());
    ServiceTest2_verify_testpod1_array($v->s8[1], 4, $u());
    st2_eq(count($v->s9), 2, 's9');
    ServiceTest2_verify_testpod1_multidimarray($v->s9[0], 2, 3, $u());
    ServiceTest2_verify_testpod1_multidimarray($v->s9[1], 4, 5, $u());
    ServiceTest2_verify_testpod1($v->s10->data[0], $u());
    ServiceTest2_verify_testpod1_array($v->s11->data, 3, $u());
    ServiceTest2_verify_testpod1_multidimarray($v->s12->data, 2, 2, $u());
    ServiceTest2_verify_testpod1($v->s13->data[0]->data[0], $u());
    st2_eq(count($v->s14->data), 2, 's14');
    ServiceTest2_verify_testpod1_array($v->s14->data[0]->data, 3, $u());
    ServiceTest2_verify_testpod1_array($v->s14->data[1]->data, 5, $u());
    st2_eq(count($v->s15->data), 2, 's15');
    ServiceTest2_verify_testpod1_multidimarray($v->s15->data[0]->data, 7, 2, $u());
    ServiceTest2_verify_testpod1_multidimarray($v->s15->data[1]->data, 5, 1, $u());
    ServiceTest2_verify_transform($v->t1, $u());
    ServiceTest2_verify_transform_array($v->t2, 4, $u());
    ServiceTest2_verify_transform_multidimarray($v->t3, 2, 4, $u());
    ServiceTest2_verify_transform_array($v->t4->data, 10, $u());
    ServiceTest2_verify_transform_multidimarray($v->t5->data, 6, 5, $u());
    st2_eq(count($v->t6), 1, 't6');
    ServiceTest2_verify_transform($v->t6[0], $u());
    st2_eq(count($v->t7), 2, 't7');
    ServiceTest2_verify_transform_array($v->t7[0], 4, $u());
    ServiceTest2_verify_transform_array($v->t7[1], 4, $u());
    st2_eq(count($v->t8), 2, 't8');
    ServiceTest2_verify_transform_multidimarray($v->t8[0], 2, 4, $u());
    ServiceTest2_verify_transform_multidimarray($v->t8[1], 2, 4, $u());
    st2_eq(count($v->t9->data), 1, 't9');
    ServiceTest2_verify_transform($v->t9->data[0]->data[0], $u());
    st2_eq(count($v->t10->data), 2, 't10');
    ServiceTest2_verify_transform_array($v->t10->data[0]->data, 3, $u());
    ServiceTest2_verify_transform_array($v->t10->data[1]->data, 5, $u());
    st2_eq(count($v->t11->data), 2, 't11');
    ServiceTest2_verify_transform_multidimarray($v->t11->data[0]->data, 7, 2, $u());
    ServiceTest2_verify_transform_multidimarray($v->t11->data[1]->data, 5, 1, $u());
}
