<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Reader for the core's test vector blob, test/data/test_vectors.bin (format: the core's
// test/data/TEST_VECTORS_FORMAT.md; port of robotraconteur_typescript test/common/TestVectors.ts).

declare(strict_types=1);

final class TestVectors
{
    private const TYPES = [
        'double' => [1, 8, 'e'], 'single' => [2, 4, 'g'], 'int8' => [3, 1, 'c'], 'uint8' => [4, 1, 'C'],
        'int16' => [5, 2, 's'], 'uint16' => [6, 2, 'v'], 'int32' => [7, 4, 'l'], 'uint32' => [8, 4, 'V'],
        'int64' => [9, 8, 'q'], 'uint64' => [10, 8, 'P'],
    ];

    private static ?string $blob = null;
    /** @var array<string, array{0: int, 1: int, 2: int}> name => [type code, count, offset] */
    private static array $index = [];

    /** Set to read the blob from another place (the WordPress test plugin bundles a copy) */
    public static ?string $file = null;

    public static function path(): string
    {
        if (self::$file !== null) {
            return self::$file;
        }
        $src = getenv('RR_SOURCE_DIR') ?: dirname(__DIR__, 3) . '/robotraconteur';
        return "$src/test/data/test_vectors.bin";
    }

    private static function load(): string
    {
        if (self::$blob !== null) {
            return self::$blob;
        }
        $b = file_get_contents(self::path());
        if ($b === false || strlen($b) < 24 || substr($b, 0, 8) !== 'RRTVECTS') {
            throw new RuntimeException('Invalid test vector blob ' . self::path());
        }
        $h = unpack('Vver/Vesize/Vcount/Vsize', $b, 8);
        if ($h['ver'] !== 1 || $h['esize'] !== 64 || $h['size'] !== strlen($b)) {
            throw new RuntimeException('Invalid or unsupported test vector blob');
        }
        for ($i = 0; $i < $h['count']; $i++) {
            $e = 24 + $i * 64;
            $name = rtrim(substr($b, $e, 48), "\0");
            $f = unpack('Vtype/Vn/Voffset', $b, $e + 48);
            self::$index[$name] = [$f['type'], $f['n'], $f['offset']];
        }
        return self::$blob = $b;
    }

    /** The named vector as a list; the type must match the blob's */
    public static function get(string $name, string $type): array
    {
        $b = self::load();
        [$code, $size, $fmt] = self::TYPES[$type] ?? throw new RuntimeException("Unknown test vector type $type");
        $e = self::$index[$name] ?? throw new RuntimeException("Test vector not found: $name");
        if ($e[0] !== $code) {
            throw new RuntimeException("Test vector type mismatch: $name");
        }
        if ($e[1] === 0) {
            return [];
        }
        $v = array_values(unpack("$fmt{$e[1]}", $b, $e[2]));
        if ($type === 'uint64') {
            foreach ($v as $i => $x) {
                if ($x < 0) {
                    $v[$i] = sprintf('%u', $x);
                }
            }
        }
        return $v;
    }
}
