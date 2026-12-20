<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Helpers for the ported service test clients, with the semantics of robotraconteur_typescript
// test/common/TestUtil.ts.

declare(strict_types=1);

require_once __DIR__ . '/TestVectors.php';

use RobotRaconteur\Complex;
use RobotRaconteur\MultiDimArray;
use RobotRaconteur\RobotRaconteurException;

function tv(string $name, string $type): array
{
    return TestVectors::get($name, $type);
}

function md(array $data, array $dims): MultiDimArray
{
    return new MultiDimArray(array_values($dims), array_values($data));
}

/** Interleaved real and imaginary parts (as the test vectors store complex arrays) to Complex values */
function cpx(array $interleaved): array
{
    $o = [];
    for ($i = 0, $n = count($interleaved); $i < $n; $i += 2) {
        $o[] = new Complex((float) $interleaved[$i], (float) $interleaved[$i + 1]);
    }
    return $o;
}

function len(mixed $x): int
{
    return count($x);
}

function at(array $x, int|string $k): mixed
{
    if (!array_key_exists($k, $x)) {
        throw new RuntimeException("Key $k not found");
    }
    return $x[$k];
}

/** Python equality: exact, but ints, floats and bools compare loosely */
function eq(mixed $actual, mixed $expected): void
{
    if ((is_array($actual) || is_object($actual)) && (is_array($expected) || is_object($expected))) {
        check_eq($actual, $expected);
        return;
    }
    if ($actual == $expected && gettype($actual) !== 'string' || $actual === $expected) {
        check(true);
        return;
    }
    rr_fail(var_export($actual, true) . ' != ' . var_export($expected, true));
}

function rr_close(mixed $a, mixed $b, string $where, bool $exact): ?string
{
    if ($a instanceof MultiDimArray || $b instanceof MultiDimArray) {
        if (!($a instanceof MultiDimArray && $b instanceof MultiDimArray)) {
            return "$where: multidimensional array mismatch";
        }
        if (array_map('intval', $a->dims) !== array_map('intval', $b->dims)) {
            return "$where dims: " . json_encode($a->dims) . ' != ' . json_encode($b->dims);
        }
        return rr_close($a->data, $b->data, $where, $exact);
    }
    if (is_array($a) || is_array($b)) {
        if (!is_array($a) || !is_array($b)) {
            return "$where: array mismatch";
        }
        if (count($a) !== count($b)) {
            return "$where length: " . count($a) . ' != ' . count($b);
        }
        $a = array_values($a);
        $b = array_values($b);
        foreach ($a as $i => $x) {
            if (($e = rr_close($x, $b[$i], "{$where}[$i]", $exact)) !== null) {
                return $e;
            }
        }
        return null;
    }
    if ($a instanceof Complex || $b instanceof Complex) {
        if (!($a instanceof Complex && $b instanceof Complex)) {
            return "$where: complex mismatch";
        }
        return rr_close($a->real, $b->real, "$where.real", $exact) ?? rr_close($a->imag, $b->imag, "$where.imag", $exact);
    }
    if ((is_float($a) || is_int($a)) && (is_float($b) || is_int($b)) && !$exact) {
        if ($a != $b && abs($a - $b) > 1e-7 * abs($b)) {
            return "$where: $a != $b";
        }
        return null;
    }
    if ($a != $b || (is_string($a) !== is_string($b) && !is_numeric($a) && !is_numeric($b))) {
        return "$where: " . var_export($a, true) . ' != ' . var_export($b, true);
    }
    return null;
}

/** Arrays equal within a relative tolerance of 1e-7 */
function ca(mixed $actual, mixed $expected, string $where = 'value'): void
{
    $e = rr_close($actual, $expected, $where, false);
    $e === null ? check(true) : rr_fail($e);
}

/** Arrays exactly equal */
function cae(mixed $actual, mixed $expected, string $where = 'value'): void
{
    $e = rr_close($actual, $expected, $where, true);
    $e === null ? check(true) : rr_fail($e);
}

function check_error_named(string $name, callable $f): void
{
    $e = check_throws(RobotRaconteurException::class, $f);
    if ($e instanceof RobotRaconteurException) {
        check_eq($e->errorName, $name, 'error name');
    }
}
