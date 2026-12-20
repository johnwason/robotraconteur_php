<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// A small test harness with no dependencies. Each test file runs in its own process (scripts/test.sh) and
// ends with rr_test_summary(), which exits 1 on any failure.

declare(strict_types=1);

// The WordPress test plugin loads its own bundled copy of the runtime first
if (!class_exists(\RobotRaconteur\Message::class, false)) {
    require_once __DIR__ . '/../../src/autoload.php';
}

$GLOBALS['rr_test'] = ['pass' => 0, 'fail' => 0, 'group' => '', 'details' => []];

/** Reset the counts (the WordPress test plugin runs one group per request) */
function rr_test_reset(): void
{
    $GLOBALS['rr_test'] = ['pass' => 0, 'fail' => 0, 'group' => '', 'details' => []];
}

function rr_group(string $name): void
{
    $GLOBALS['rr_test']['group'] = $name;
}

function rr_fail(string $msg): void
{
    $GLOBALS['rr_test']['fail']++;
    $bt = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
    $where = '';
    foreach ($bt as $f) {
        if (isset($f['file']) && !str_ends_with($f['file'], 'harness.php')) {
            $where = basename($f['file']) . ':' . $f['line'];
            break;
        }
    }
    $line = "FAIL [{$GLOBALS['rr_test']['group']}] $where: $msg";
    if (count($GLOBALS['rr_test']['details']) < 100) {
        $GLOBALS['rr_test']['details'][] = $line;
    }
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "$line\n");
    }
}

function check(bool $cond, string $msg = 'check failed'): void
{
    if ($cond) {
        $GLOBALS['rr_test']['pass']++;
    } else {
        rr_fail($msg);
    }
}

/** Equal values, with floats compared within a relative tolerance when $tol > 0 */
function rr_equal(mixed $a, mixed $b, float $tol = 0.0): bool
{
    if (is_float($a) || is_float($b)) {
        if (!(is_int($a) || is_float($a)) || !(is_int($b) || is_float($b))) {
            return false;
        }
        if (is_nan((float) $a) && is_nan((float) $b)) {
            return true;
        }
        if ($tol === 0.0) {
            return (float) $a === (float) $b;
        }
        return abs($a - $b) <= $tol * max(1.0, abs($a), abs($b));
    }
    if (is_array($a) && is_array($b)) {
        if (count($a) !== count($b)) {
            return false;
        }
        foreach ($a as $k => $v) {
            if (!array_key_exists($k, $b) || !rr_equal($v, $b[$k], $tol)) {
                return false;
            }
        }
        return true;
    }
    if (is_object($a) && is_object($b)) {
        return $a::class === $b::class && rr_equal(get_object_vars($a), get_object_vars($b), $tol);
    }
    return $a === $b;
}

function check_eq(mixed $actual, mixed $expected, string $msg = '', float $tol = 0.0): void
{
    if (rr_equal($actual, $expected, $tol)) {
        $GLOBALS['rr_test']['pass']++;
        return;
    }
    $a = substr(var_export($actual, true), 0, 400);
    $e = substr(var_export($expected, true), 0, 400);
    rr_fail(($msg !== '' ? "$msg: " : '') . "got $a, expected $e");
}

/** The callable must throw an exception of the class; returns it */
function check_throws(string $class, callable $f, string $msg = ''): ?Throwable
{
    try {
        $f();
    } catch (Throwable $e) {
        if ($e instanceof $class) {
            $GLOBALS['rr_test']['pass']++;
            return $e;
        }
        rr_fail(($msg !== '' ? "$msg: " : '') . "expected $class, got " . $e::class . ': ' . $e->getMessage());
        return $e;
    }
    rr_fail(($msg !== '' ? "$msg: " : '') . "expected $class, nothing thrown");
    return null;
}

/** Run a test body; an uncaught exception counts as a failure */
function rr_run(string $group, callable $f): void
{
    rr_group($group);
    try {
        $f();
    } catch (Throwable $e) {
        rr_fail('uncaught ' . $e::class . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    }
}

function rr_test_summary(): never
{
    $t = $GLOBALS['rr_test'];
    echo basename($_SERVER['SCRIPT_NAME']) . ": {$t['pass']} passed, {$t['fail']} failed\n";
    exit($t['fail'] === 0 ? 0 : 1);
}
