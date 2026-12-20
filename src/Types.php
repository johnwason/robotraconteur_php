<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace RobotRaconteur;

/**
 * A type as written in a service definition, parsed from its text ("double[3]", "com.x.Pose{list}",
 * "uint8[*]", "string{int32}"). Generated code names every type by its qualified name. This parses type
 * strings only, not service definitions; results are cached.
 */
final class TypeDef
{
    public const ARRAY_NONE = 0;
    public const ARRAY_ARRAY = 1;
    public const ARRAY_MULTIDIM = 2;

    /** @var array<string, TypeDef> */
    private static array $cache = [];

    /**
     * @param int[] $lengths fixed or maximum dimensions, empty if unconstrained
     */
    private function __construct(
        public readonly string $text,
        public readonly string $base,
        public readonly int $array,
        public readonly array $lengths,
        public readonly bool $varLength,
        public readonly string $container
    ) {
    }

    public static function parse(string $s): self
    {
        if (isset(self::$cache[$s])) {
            return self::$cache[$s];
        }
        if (!preg_match('/^([A-Za-z_][A-Za-z0-9_.]*)(?:\[([^\]]*)\])?(?:\{(list|int32|string|generator)\})?$/', $s, $m)) {
            throw new DataTypeException("Invalid type: $s");
        }
        $base = $m[1];
        $dims = $m[2] ?? null;
        $has_dims = isset($m[2]) && preg_match('/\[/', $s) === 1;
        $container = match ($m[3] ?? '') {
            'list' => 'list',
            'int32' => 'map_int32',
            'string' => 'map_string',
            'generator' => 'generator',
            default => '',
        };
        $array = self::ARRAY_NONE;
        $lengths = [];
        $var = false;
        if ($has_dims) {
            if ($dims === '') {
                $array = self::ARRAY_ARRAY;
                $var = true;
            } elseif ($dims === '*') {
                $array = self::ARRAY_MULTIDIM;
                $var = true;
            } elseif (preg_match('/^(\d+)(-?)$/', $dims, $d)) {
                $array = self::ARRAY_ARRAY;
                $lengths = [(int) $d[1]];
                $var = $d[2] === '-';
            } elseif (preg_match('/^\d+(,\d+)+$/', $dims) || preg_match('/^\d+,$/', $dims)) {
                $array = self::ARRAY_MULTIDIM;
                $lengths = array_map('intval', array_values(array_filter(explode(',', $dims), static fn ($x) => $x !== '')));
            } else {
                throw new DataTypeException("Invalid type: $s");
            }
        }
        return self::$cache[$s] = new self($s, $base, $array, $lengths, $var, $container);
    }

    /** The same type without its container */
    public function item(): self
    {
        if ($this->container === '') {
            return $this;
        }
        return self::parse(substr($this->text, 0, (int) strrpos($this->text, '{')));
    }

    /** The same type without its array */
    public function scalar(): self
    {
        return self::parse($this->base);
    }

    public function isPrimitive(): bool
    {
        return isset(DataTypes::PRIMITIVES[$this->base]);
    }
}

/**
 * The named types the client knows: the generated ServiceFactory classes registered with it. Entries:
 * - 'struct' | 'pod' | 'namedarray' => [kind, class, [field => type]]
 * - 'enum' => ['enum', null, [name => value]]
 * - 'object' => ['object', stub class, null]
 */
final class TypeRegistry
{
    /** @var array<string, array{0: string, 1: ?string, 2: ?array}> */
    private array $types = [];
    /** @var array<string, class-string<RobotRaconteurException>> */
    public array $exceptions = [];
    /** @var array<string, string> service definition name => factory class */
    private array $services = [];
    /** @var array<string, array{0: string, 1: int, 2: array}> */
    private array $layouts = [];

    private static ?TypeRegistry $default = null;

    /** The process-wide registry. Generated autoload.php files register their factories here. */
    public static function default(): self
    {
        return self::$default ??= new self();
    }

    /** @param class-string $factory a generated ServiceFactory class */
    public function register(string $factory): void
    {
        $name = $factory::SERVICE_NAME;
        if (isset($this->services[$name])) {
            return;
        }
        $this->services[$name] = $factory;
        foreach ($factory::TYPES as $q => $t) {
            $this->types[$q] = $t;
        }
        foreach ($factory::EXCEPTIONS as $q => $c) {
            $this->exceptions[$q] = $c;
        }
    }

    public function hasService(string $name): bool
    {
        return isset($this->services[$name]);
    }

    /** @return array{0: string, 1: ?string, 2: ?array} */
    public function get(string $qualified): array
    {
        return $this->types[$qualified]
            ?? throw new DataTypeException("Unknown type $qualified (generate and register its service definition)");
    }

    public function find(string $qualified): ?array
    {
        return $this->types[$qualified] ?? null;
    }

    /** The qualified type of a generated value class */
    public function typeOfClass(string $class): ?string
    {
        return defined("$class::RR_TYPE") ? constant("$class::RR_TYPE") : null;
    }

    /**
     * The flat layout of a namedarray: [element numeric type, elements per namedarray (a complex number counts once),
     * fields as [name, offset, count, prim or null, nested qualified type or null, is array]]
     *
     * @return array{0: string, 1: int, 2: array}
     */
    public function namedArrayLayout(string $q): array
    {
        if (isset($this->layouts[$q])) {
            return $this->layouts[$q];
        }
        [$kind, , $fields] = $this->get($q);
        if ($kind !== 'namedarray') {
            throw new DataTypeException("$q is not a namedarray");
        }
        $offset = 0;
        $prim = null;
        $out = [];
        foreach ($fields as $name => $ts) {
            $t = TypeDef::parse($ts);
            $is_array = $t->array === TypeDef::ARRAY_ARRAY;
            $count = $is_array ? $t->lengths[0] : 1;
            if ($t->isPrimitive()) {
                $prim = $t->base;
                $out[] = [$name, $offset, $count, $t->base, null, $is_array];
                $offset += $count;
            } else {
                [$p, $len] = $this->namedArrayLayout($t->base);
                $prim = $p;
                $out[] = [$name, $offset, $count, null, $t->base, $is_array];
                $offset += $len * $count;
            }
        }
        if ($prim === null) {
            throw new DataTypeException("Named array has no fields: $q");
        }
        return $this->layouts[$q] = [$prim, $offset, $out];
    }
}
