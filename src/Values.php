<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Value classes. See README.md, "Value types".

declare(strict_types=1);

namespace RobotRaconteur;

/** A cdouble or csingle value */
final class Complex
{
    public function __construct(public float $real = 0.0, public float $imag = 0.0)
    {
    }
}

/** A multidimensional array (T[*] and T[m,n]): dims and the elements in column-major order */
final class MultiDimArray
{
    /**
     * @param int[] $dims
     * @param array $data flat list, column-major
     */
    public function __construct(public array $dims, public array $data)
    {
    }
}

/** A value with its Robot Raconteur type, for varvalue */
final class VarValue
{
    /** @param string $type the type as written in a service definition, such as "double[]" or "com.example.Pose" */
    public function __construct(public mixed $data, public string $type)
    {
    }
}

/** A time from a wire packet: seconds and nanoseconds since the epoch, by the sender's clock */
final class TimeSpec
{
    public function __construct(public int $seconds = 0, public int $nanoseconds = 0)
    {
    }

    public static function now(): self
    {
        $now = microtime(true);
        $s = (int) floor($now);
        return new self($s, (int) round(($now - $s) * 1e9) % 1000000000);
    }
}

/** A value read from a wire, with the time its sender gave it */
final class WireValue
{
    public function __construct(public mixed $value, public TimeSpec $timestamp)
    {
    }
}

/**
 * Base of generated structure, pod and namedarray classes. Fields are public properties. The constructor
 * takes the fields as an array: new Pose(['position' => ..., 'orientation' => ...]).
 */
abstract class NamedValue
{
    /** @param array<string, mixed> $fields */
    public function __construct(array $fields = [])
    {
        foreach ($fields as $k => $v) {
            if (!property_exists($this, (string) $k)) {
                throw new InvalidArgumentException(static::class . " has no field $k");
            }
            $this->$k = $v;
        }
    }

    /** @return array<string, mixed> the fields */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}

abstract class Structure extends NamedValue
{
}

abstract class Pod extends NamedValue
{
}

abstract class NamedArray extends NamedValue
{
}
