<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Numeric arrays <-> little-endian bytes. Values are checked: integers must fit the type exactly, and floats
// are only accepted for floating point types (or when they hold an integer exactly). uint64 values above
// PHP_INT_MAX are decimal strings.

declare(strict_types=1);

namespace RobotRaconteur;

final class Numeric
{
    private const INT_RANGES = [
        'int8' => [-128, 127], 'uint8' => [0, 255], 'int16' => [-32768, 32767], 'uint16' => [0, 65535],
        'int32' => [-2147483648, 2147483647], 'uint32' => [0, 4294967295], 'int64' => [PHP_INT_MIN, PHP_INT_MAX],
    ];

    private static ?bool $le = null;

    private static function checkHost(): void
    {
        if (self::$le === null) {
            if (PHP_INT_SIZE !== 8 || pack('S', 1) !== "\x01\x00") {
                throw new \RuntimeException('Robot Raconteur PHP needs a 64-bit little-endian host');
            }
            self::$le = true;
        }
    }

    private static function invalid(string $prim, mixed $x, string $where): DataTypeException
    {
        $s = is_scalar($x) ? var_export($x, true) : get_debug_type($x);
        return new DataTypeException("Invalid $prim value for $where: $s");
    }

    /** An integer of an integer type, checked */
    private static function toInt(mixed $x, string $prim, string $where): int
    {
        if (is_float($x) && floor($x) === $x && abs($x) < 9.2233720368547758e18) {
            $x = (int) $x;
        }
        if (!is_int($x)) {
            throw self::invalid($prim, $x, $where);
        }
        [$lo, $hi] = self::INT_RANGES[$prim];
        if ($x < $lo || $x > $hi) {
            throw self::invalid($prim, $x, $where);
        }
        return $x;
    }

    /** A uint64 as the signed int with the same bits */
    private static function toUint64Bits(mixed $x, string $where): int
    {
        if (is_float($x) && floor($x) === $x && $x >= 0 && $x < 9.2233720368547758e18) {
            $x = (int) $x;
        }
        if (is_int($x)) {
            if ($x < 0) {
                throw self::invalid('uint64', $x, $where);
            }
            return $x;
        }
        if (is_string($x) && preg_match('/^\d{1,20}$/', $x)) {
            // Decimal string to 64 bits, in two 32-bit halves
            $hi = 0;
            $lo = 0;
            for ($i = 0, $n = strlen($x); $i < $n; $i++) {
                $lo = $lo * 10 + (ord($x[$i]) - 48);
                $hi = $hi * 10 + ($lo >> 32);
                $lo &= 0xffffffff;
                if ($hi > 0xffffffff) {
                    throw self::invalid('uint64', $x, $where);
                }
            }
            return ($hi << 32) | $lo;
        }
        throw self::invalid('uint64', $x, $where);
    }

    private static function toFloat(mixed $x, string $prim, string $where): float
    {
        if (is_int($x)) {
            return (float) $x;
        }
        if (!is_float($x)) {
            throw self::invalid($prim, $x, $where);
        }
        if ($prim === 'single' && is_finite($x) && abs($x) > 3.4028234663852886e38) {
            throw self::invalid($prim, $x, $where);
        }
        return $x;
    }

    /**
     * Pack a list of values of a numeric type
     *
     * @param array $values for cdouble/csingle: Complex values, or real numbers (imaginary part 0)
     */
    public static function pack(string $prim, array $values, string $where = 'value'): string
    {
        self::checkHost();
        $info = DataTypes::PRIMITIVES[$prim] ?? throw new DataTypeException("Unknown numeric type $prim");
        $fmt = $info[2];
        $out = [];
        switch ($prim) {
            case 'double':
            case 'single':
                foreach ($values as $x) {
                    $out[] = self::toFloat($x, $prim, $where);
                }
                break;
            case 'cdouble':
            case 'csingle':
                $real = $prim === 'cdouble' ? 'double' : 'single';
                foreach ($values as $x) {
                    if ($x instanceof Complex) {
                        $out[] = self::toFloat($x->real, $real, $where);
                        $out[] = self::toFloat($x->imag, $real, $where);
                    } else {
                        $out[] = self::toFloat($x, $real, $where);
                        $out[] = 0.0;
                    }
                }
                break;
            case 'bool':
                foreach ($values as $x) {
                    if ($x === true || $x === 1) {
                        $out[] = 1;
                    } elseif ($x === false || $x === 0) {
                        $out[] = 0;
                    } else {
                        throw self::invalid($prim, $x, $where);
                    }
                }
                break;
            case 'uint64':
                $fmt = 'q';
                foreach ($values as $x) {
                    $out[] = self::toUint64Bits($x, $where);
                }
                break;
            default:
                foreach ($values as $x) {
                    $out[] = self::toInt($x, $prim, $where);
                }
        }
        return $out === [] ? '' : pack($fmt . '*', ...$out);
    }

    /** Unpack little-endian bytes of a numeric type to a list */
    public static function unpack(string $prim, string $bytes): array
    {
        self::checkHost();
        $info = DataTypes::PRIMITIVES[$prim] ?? throw new DataTypeException("Unknown numeric type $prim");
        if ($bytes === '') {
            return [];
        }
        if (strlen($bytes) % $info[1] !== 0) {
            throw new DataTypeException("Invalid $prim array length");
        }
        $a = array_values(unpack($info[2] . '*', $bytes));
        switch ($prim) {
            case 'single':
                // Round trip through float32, so the value printed is the single value
                return $a;
            case 'cdouble':
            case 'csingle':
                $o = [];
                for ($i = 0, $n = count($a); $i < $n; $i += 2) {
                    $o[] = new Complex($a[$i], $a[$i + 1]);
                }
                return $o;
            case 'bool':
                return array_map(static fn ($x) => $x !== 0, $a);
            case 'uint64':
                foreach ($a as $i => $x) {
                    if ($x < 0) {
                        $a[$i] = sprintf('%u', $x);
                    }
                }
                return $a;
        }
        return $a;
    }
}
