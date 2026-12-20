<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Packs PHP values into message elements and back, by type string, with the named types from the
// generated factories (TypeRegistry). Ported from robotraconteur_typescript src/Pack.ts; the element layouts
// are robotraconteur_standards draft/value_types.md and the core's RobotRaconteurNode::PackAnyType.

declare(strict_types=1);

namespace RobotRaconteur;

final class Pack
{
    private static function err(string $msg): DataTypeException
    {
        return new DataTypeException($msg);
    }

    private static function isList(mixed $v): bool
    {
        return is_array($v) && array_is_list($v);
    }

    /** A field of a structure, pod or namedarray value given as an object or an array */
    private static function field(mixed $v, string $name): mixed
    {
        if (is_array($v)) {
            return $v[$name] ?? null;
        }
        if (is_object($v)) {
            return $v->$name ?? null;
        }
        throw self::err('Expected object or array for named type value');
    }

    private static function verifyLength(int $count, TypeDef $t, string $name): void
    {
        $len = $t->lengths[0] ?? 0;
        if ($len !== 0 && ($t->varLength ? $count > $len : $count !== $len)) {
            throw self::err("Array dimension mismatch for $name");
        }
    }

    /** @param int[] $dims */
    private static function verifyDims(array $dims, TypeDef $t, string $name): void
    {
        if ($t->varLength) {
            return;
        }
        $len = $t->lengths;
        if (count($len) === 1) {
            // The core treats [N,] as a multidimensional array with N elements in all
            if (array_product($dims) !== $len[0]) {
                throw self::err("Array dimension mismatch for $name");
            }
            return;
        }
        if (array_values($dims) !== $len) {
            throw self::err("Array dimension mismatch for $name");
        }
    }

    private static function toMultiDim(mixed $v, TypeDef $t, string $name): MultiDimArray
    {
        if (!$v instanceof MultiDimArray) {
            throw self::err("Expected MultiDimArray for $name");
        }
        foreach ($v->dims as $d) {
            if (!is_int($d) || $d < 0 || $d > 0xffffffff) {
                throw self::err("Invalid dims for $name");
            }
        }
        if (!self::isList($v->data)) {
            throw self::err("Expected a list for the data of $name");
        }
        self::verifyDims($v->dims, $t, $name);
        if (array_product($v->dims) !== count($v->data)) {
            throw self::err("Array dimension mismatch for $name");
        }
        return $v;
    }

    private static function dimsElement(array $dims): MessageElement
    {
        return new MessageElement('dims', DataTypes::UINT32, Numeric::pack('uint32', array_values($dims), 'dims'));
    }

    // ---------------------------------------------------------------- pack

    public static function pack(string $name, string|TypeDef $type, mixed $v, TypeRegistry $reg): MessageElement
    {
        $t = $type instanceof TypeDef ? $type : TypeDef::parse($type);
        if ($t->container !== '') {
            return self::packContainer($name, $t, $v, $reg);
        }
        $base = $t->base;
        if ($base === 'varvalue') {
            return self::packVarValue($name, $v, $reg);
        }
        if ($base === 'string') {
            if (!is_string($v)) {
                throw self::err("Expected string for $name");
            }
            return MessageElement::string($name, $v);
        }
        if (isset(DataTypes::PRIMITIVES[$base])) {
            return self::packNumeric($name, $t, $v);
        }
        if ($base === 'varobject') {
            throw self::err("Cannot pack object type for $name");
        }
        [$kind, , $info] = $reg->get($base);
        return match ($kind) {
            'enum' => self::packEnum($name, $v, $info, $base),
            'struct' => self::packStructure($name, $v, $base, $info, $reg),
            'pod' => self::packPod($name, $t, $v, $base, $reg),
            'namedarray' => self::packNamedArray($name, $t, $v, $base, $reg),
            default => throw self::err("Cannot pack object type: $base"),
        };
    }

    private static function packEnum(string $name, mixed $v, array $values, string $q): MessageElement
    {
        if (is_string($v)) {
            $v = $values[$v] ?? throw self::err("Invalid value $v of enum $q for $name");
        }
        return new MessageElement($name, DataTypes::INT32, Numeric::pack('int32', [$v], $name));
    }

    private static function packContainer(string $name, TypeDef $t, mixed $v, TypeRegistry $reg): MessageElement
    {
        if ($t->container === 'generator') {
            throw self::err("Generators cannot be packed as values ($name)");
        }
        if ($v === null) {
            return new MessageElement($name, DataTypes::VOID, null);
        }
        if (!is_array($v)) {
            throw self::err("Expected array for $name");
        }
        $item = $t->item();
        $out = [];
        if ($t->container === 'list') {
            if (!array_is_list($v)) {
                throw self::err("Expected a list for $name");
            }
            foreach ($v as $i => $x) {
                $out[] = self::pack((string) $i, $item, $x, $reg);
            }
            return MessageElement::nested($name, DataTypes::LIST, '', $out);
        }
        if ($t->container === 'map_int32') {
            foreach ($v as $k => $x) {
                if (is_string($k) && preg_match('/^-?\d+$/', $k)) {
                    $k = (int) $k;
                }
                if (!is_int($k) || $k < -2147483648 || $k > 2147483647) {
                    throw self::err("Invalid int32 map key for $name");
                }
                $out[] = self::pack((string) $k, $item, $x, $reg);
            }
            return MessageElement::nested($name, DataTypes::VECTOR, '', $out);
        }
        foreach ($v as $k => $x) {
            // PHP turns decimal string keys into ints; they are still string keys
            $out[] = self::pack((string) $k, $item, $x, $reg);
        }
        return MessageElement::nested($name, DataTypes::DICTIONARY, '', $out);
    }

    private static function packNumeric(string $name, TypeDef $t, mixed $v): MessageElement
    {
        $p = $t->base;
        $code = DataTypes::PRIMITIVES[$p][0];
        if ($t->array === TypeDef::ARRAY_MULTIDIM) {
            $m = self::toMultiDim($v, $t, $name);
            return MessageElement::nested($name, DataTypes::MULTIDIMARRAY, '', [
                self::dimsElement($m->dims),
                new MessageElement('array', $code, Numeric::pack($p, $m->data, $name)),
            ]);
        }
        if ($t->array === TypeDef::ARRAY_ARRAY) {
            if (!self::isList($v)) {
                throw self::err("Expected a list for $name");
            }
            self::verifyLength(count($v), $t, $name);
            return new MessageElement($name, $code, Numeric::pack($p, $v, $name));
        }
        if (is_array($v)) {
            throw self::err("Expected scalar for $name");
        }
        return new MessageElement($name, $code, Numeric::pack($p, [$v], $name));
    }

    /** @return MessageElement[] the fields of a structure or pod */
    private static function packFields(mixed $v, string $q, string $kind, array $fields, TypeRegistry $reg): array
    {
        if (!is_object($v) && !is_array($v)) {
            throw self::err("Expected object for $q");
        }
        $out = [];
        foreach ($fields as $fname => $ts) {
            $ft = TypeDef::parse($ts);
            $fv = self::field($v, $fname);
            try {
                if ($kind === 'pod' && $ft->array === TypeDef::ARRAY_MULTIDIM) {
                    // Fixed multidimensional pod fields are sent flattened, since the dimensions are known
                    $m = self::toMultiDim($fv, $ft, $fname);
                    $flat = TypeDef::parse($ft->base . '[' . array_product($ft->lengths) . ']');
                    $out[] = self::pack($fname, $flat, $m->data, $reg);
                } else {
                    $out[] = self::pack($fname, $ft, $fv, $reg);
                }
            } catch (DataTypeException $e) {
                $short = substr($q, (int) strrpos($q, '.') + 1);
                throw new DataTypeException($e->getMessage() . " (in $short.$fname)", previous: $e);
            }
        }
        return $out;
    }

    private static function packStructure(string $name, mixed $v, string $q, array $fields, TypeRegistry $reg): MessageElement
    {
        if ($v === null) {
            return new MessageElement($name, DataTypes::VOID, null);
        }
        return MessageElement::nested($name, DataTypes::STRUCTURE, $q, self::packFields($v, $q, 'struct', $fields, $reg));
    }

    private static function packPodArray(string $name, array $items, string $q, TypeRegistry $reg): MessageElement
    {
        $fields = $reg->get($q)[2];
        $out = [];
        foreach ($items as $i => $x) {
            if ($x === null) {
                throw self::err("Expected pod for $name");
            }
            $out[] = MessageElement::nested((string) $i, DataTypes::POD, '', self::packFields($x, $q, 'pod', $fields, $reg));
        }
        return MessageElement::nested($name, DataTypes::POD_ARRAY, $q, $out);
    }

    private static function packPod(string $name, TypeDef $t, mixed $v, string $q, TypeRegistry $reg): MessageElement
    {
        if ($v === null) {
            throw self::err("Expected pod for $name");
        }
        if ($t->array === TypeDef::ARRAY_MULTIDIM) {
            $m = self::toMultiDim($v, $t, $name);
            return MessageElement::nested($name, DataTypes::POD_MULTIDIMARRAY, $q, [
                self::dimsElement($m->dims), self::packPodArray('array', $m->data, $q, $reg),
            ]);
        }
        if ($t->array === TypeDef::ARRAY_ARRAY) {
            if (!self::isList($v)) {
                throw self::err("Expected a list for $name");
            }
            self::verifyLength(count($v), $t, $name);
            return self::packPodArray($name, $v, $q, $reg);
        }
        return self::packPodArray($name, [$v], $q, $reg);
    }

    private static function writeNamedArray(array $layout, mixed $v, array &$flat, int $base, TypeRegistry $reg): void
    {
        if (!is_object($v) && !is_array($v)) {
            throw self::err('Expected object for named array');
        }
        foreach ($layout[2] as [$fname, $offset, $count, $prim, $nested, $is_array]) {
            $at = $base + $offset;
            $fv = self::field($v, $fname);
            if ($fv === null) {
                throw self::err("Missing named array field: $fname");
            }
            if ($nested !== null) {
                $nl = $reg->namedArrayLayout($nested);
                if (!$is_array) {
                    self::writeNamedArray($nl, $fv, $flat, $at, $reg);
                    continue;
                }
                if (!self::isList($fv) || count($fv) !== $count) {
                    throw self::err("Array dimension mismatch for field: $fname");
                }
                foreach ($fv as $i => $x) {
                    self::writeNamedArray($nl, $x, $flat, $at + $i * $nl[1], $reg);
                }
                continue;
            }
            if ($is_array) {
                if (!self::isList($fv) || count($fv) !== $count) {
                    throw self::err("Array dimension mismatch for field: $fname");
                }
                foreach ($fv as $i => $x) {
                    $flat[$at + $i] = $x;
                }
            } else {
                if (is_array($fv)) {
                    throw self::err("Expected scalar for field: $fname");
                }
                $flat[$at] = $fv;
            }
        }
    }

    private static function packNamedArrayItems(string $name, array $items, string $q, TypeRegistry $reg): MessageElement
    {
        $l = $reg->namedArrayLayout($q);
        $flat = [];
        foreach ($items as $i => $x) {
            self::writeNamedArray($l, $x, $flat, $i * $l[1], $reg);
        }
        ksort($flat);
        $prim = $l[0];
        return MessageElement::nested($name, DataTypes::NAMEDARRAY_ARRAY, $q, [
            new MessageElement('array', DataTypes::PRIMITIVES[$prim][0], Numeric::pack($prim, array_values($flat), $name)),
        ]);
    }

    private static function packNamedArray(string $name, TypeDef $t, mixed $v, string $q, TypeRegistry $reg): MessageElement
    {
        if ($v === null) {
            throw self::err("Expected named array for $name");
        }
        if ($t->array === TypeDef::ARRAY_MULTIDIM) {
            $m = self::toMultiDim($v, $t, $name);
            return MessageElement::nested($name, DataTypes::NAMEDARRAY_MULTIDIMARRAY, $q, [
                self::dimsElement($m->dims), self::packNamedArrayItems('array', $m->data, $q, $reg),
            ]);
        }
        if ($t->array === TypeDef::ARRAY_ARRAY) {
            if (!self::isList($v)) {
                throw self::err("Expected a list for $name");
            }
            self::verifyLength(count($v), $t, $name);
            return self::packNamedArrayItems($name, $v, $q, $reg);
        }
        return self::packNamedArrayItems($name, [$v], $q, $reg);
    }

    /** The varvalue type of a PHP value that is not a VarValue */
    public static function inferType(mixed $v, TypeRegistry $reg): string
    {
        if (is_string($v)) {
            return 'string';
        }
        if (is_float($v)) {
            return 'double[]';
        }
        if (is_int($v)) {
            return ($v >= -2147483648 && $v <= 2147483647) ? 'int32[]' : 'int64[]';
        }
        if (is_bool($v)) {
            return 'bool[]';
        }
        if ($v instanceof Complex) {
            return 'cdouble[]';
        }
        if ($v instanceof NamedValue) {
            $q = $reg->typeOfClass($v::class) ?? throw self::err('Unknown value class ' . $v::class);
            return $v instanceof Structure ? $q : $q . '[]';
        }
        if (is_array($v)) {
            if (!array_is_list($v)) {
                return 'varvalue{string}';
            }
            if ($v === []) {
                return 'varvalue{list}';
            }
            $float = false;
            $big = false;
            foreach ($v as $x) {
                if (is_float($x)) {
                    $float = true;
                } elseif (is_int($x)) {
                    $big = $big || $x < -2147483648 || $x > 2147483647;
                } else {
                    return 'varvalue{list}';
                }
            }
            return $float ? 'double[]' : ($big ? 'int64[]' : 'int32[]');
        }
        throw self::err('Cannot infer the varvalue type of ' . get_debug_type($v) . '; use a VarValue');
    }

    private static function packVarValue(string $name, mixed $v, TypeRegistry $reg): MessageElement
    {
        if ($v === null) {
            return new MessageElement($name, DataTypes::VOID, null);
        }
        if (!$v instanceof VarValue) {
            $type = self::inferType($v, $reg);
            $t = TypeDef::parse($type);
            if ($t->array === TypeDef::ARRAY_ARRAY && !is_array($v)) {
                $v = [$v];
            }
            $v = new VarValue($v, $type);
        }
        return self::pack($name, $v->type, $v->data, $reg);
    }

    // ---------------------------------------------------------------- unpack

    public static function unpack(MessageElement $e, string|TypeDef $type, TypeRegistry $reg): mixed
    {
        $t = $type instanceof TypeDef ? $type : TypeDef::parse($type);
        if ($t->container !== '') {
            return self::unpackContainer($e, $t, $reg);
        }
        $base = $t->base;
        if ($base === 'varvalue') {
            return self::unpackVarValue($e, $reg);
        }
        if ($e->type === DataTypes::VOID) {
            return null;
        }
        if ($base === 'string') {
            return $e->stringValue();
        }
        if (isset(DataTypes::PRIMITIVES[$base])) {
            return self::unpackNumeric($e, $t);
        }
        [$kind, $class, $info] = $reg->get($base);
        switch ($kind) {
            case 'enum':
                if ($e->type !== DataTypes::INT32) {
                    throw self::err("Invalid enum value for {$e->name}");
                }
                return $e->scalarValue();
            case 'struct':
                return self::unpackFields($e->nestedList(DataTypes::STRUCTURE), $base, $class, 'struct', $info, $reg);
            case 'pod':
                return self::unpackPod($e, $t, $base, $reg);
            case 'namedarray':
                return self::unpackNamedArray($e, $t, $base, $reg);
        }
        throw self::err("Cannot unpack object type: $base");
    }

    private static function unpackContainer(MessageElement $e, TypeDef $t, TypeRegistry $reg): ?array
    {
        if ($e->type === DataTypes::VOID) {
            return null;
        }
        $item = $t->item();
        $out = [];
        if ($t->container === 'list') {
            foreach ($e->nestedList(DataTypes::LIST)->elements as $i => $x) {
                if ($x->name !== (string) $i) {
                    throw self::err('Error in list format');
                }
                $out[] = self::unpack($x, $item, $reg);
            }
            return $out;
        }
        if ($t->container === 'map_int32') {
            foreach ($e->nestedList(DataTypes::VECTOR)->elements as $x) {
                if (!preg_match('/^-?\d+$/', $x->name)) {
                    throw self::err('Invalid int32 map key');
                }
                $out[(int) $x->name] = self::unpack($x, $item, $reg);
            }
            return $out;
        }
        foreach ($e->nestedList(DataTypes::DICTIONARY)->elements as $x) {
            $out[$x->name] = self::unpack($x, $item, $reg);
        }
        return $out;
    }

    private static function unpackNumeric(MessageElement $e, TypeDef $t): mixed
    {
        $p = $t->base;
        $code = DataTypes::PRIMITIVES[$p][0];
        if ($t->array === TypeDef::ARRAY_MULTIDIM) {
            $l = $e->nestedList(DataTypes::MULTIDIMARRAY);
            $a = $l->get('array');
            if ($a->type !== $code) {
                throw self::err("Unexpected data type for {$e->name}");
            }
            $data = $a->numbers();
            $dims = self::unpackDims($l, count($data), $t);
            return new MultiDimArray($dims, $data);
        }
        if ($e->type !== $code) {
            throw self::err("Unexpected data type for {$e->name}");
        }
        $a = $e->numbers();
        if ($t->array === TypeDef::ARRAY_ARRAY) {
            self::verifyLength(count($a), $t, $e->name);
            return $a;
        }
        if (count($a) !== 1) {
            throw self::err("Invalid scalar for {$e->name}");
        }
        return $a[0];
    }

    /** @return int[] */
    private static function unpackDims(MessageElementNestedList $l, int $count, TypeDef $t): array
    {
        $d = $l->get('dims');
        if ($d->type !== DataTypes::UINT32) {
            throw self::err('Unexpected data type for dims');
        }
        $dims = $d->numbers();
        if (array_product($dims) !== $count) {
            throw self::err('Array dimension mismatch');
        }
        self::verifyDims($dims, $t, 'dims');
        return $dims;
    }

    private static function unpackFields(MessageElementNestedList $l, string $q, ?string $class, string $kind, array $fields, TypeRegistry $reg): object
    {
        $o = $class !== null ? new $class() : new \stdClass();
        foreach ($fields as $fname => $ts) {
            $ft = TypeDef::parse($ts);
            $fe = $l->find($fname);
            if ($fe !== null && $kind === 'pod' && $ft->array === TypeDef::ARRAY_MULTIDIM) {
                $flat = TypeDef::parse($ft->base . '[' . array_product($ft->lengths) . ']');
                $o->$fname = new MultiDimArray($ft->lengths, self::unpack($fe, $flat, $reg));
                continue;
            }
            $o->$fname = $fe !== null ? self::unpack($fe, $ft, $reg) : null;
        }
        return $o;
    }

    private static function unpackPodArray(MessageElement $e, string $q, TypeRegistry $reg): array
    {
        [, $class, $fields] = $reg->get($q);
        $out = [];
        foreach ($e->nestedList(DataTypes::POD_ARRAY)->elements as $x) {
            $out[] = self::unpackFields($x->nestedList(DataTypes::POD), $q, $class, 'pod', $fields, $reg);
        }
        return $out;
    }

    private static function unpackPod(MessageElement $e, TypeDef $t, string $q, TypeRegistry $reg): mixed
    {
        if ($t->array === TypeDef::ARRAY_MULTIDIM) {
            $l = $e->nestedList(DataTypes::POD_MULTIDIMARRAY);
            $items = self::unpackPodArray($l->get('array'), $q, $reg);
            return new MultiDimArray(self::unpackDims($l, count($items), $t), $items);
        }
        $items = self::unpackPodArray($e, $q, $reg);
        if ($t->array === TypeDef::ARRAY_ARRAY) {
            self::verifyLength(count($items), $t, $e->name);
            return $items;
        }
        if (count($items) !== 1) {
            throw self::err('Invalid pod scalar');
        }
        return $items[0];
    }

    private static function readNamedArray(string $q, array $layout, array $flat, int $base, TypeRegistry $reg): object
    {
        $class = $reg->get($q)[1];
        $o = $class !== null ? new $class() : new \stdClass();
        foreach ($layout[2] as [$fname, $offset, $count, $prim, $nested, $is_array]) {
            $at = $base + $offset;
            if ($nested !== null) {
                $nl = $reg->namedArrayLayout($nested);
                if ($is_array) {
                    $items = [];
                    for ($i = 0; $i < $count; $i++) {
                        $items[] = self::readNamedArray($nested, $nl, $flat, $at + $i * $nl[1], $reg);
                    }
                    $o->$fname = $items;
                } else {
                    $o->$fname = self::readNamedArray($nested, $nl, $flat, $at, $reg);
                }
                continue;
            }
            $o->$fname = $is_array ? array_slice($flat, $at, $count) : $flat[$at];
        }
        return $o;
    }

    private static function unpackNamedArrayItems(MessageElement $e, string $q, TypeRegistry $reg): array
    {
        $a = $e->nestedList(DataTypes::NAMEDARRAY_ARRAY)->get('array');
        $l = $reg->namedArrayLayout($q);
        if ($a->type !== DataTypes::PRIMITIVES[$l[0]][0]) {
            throw self::err("Unexpected data type for named array $q");
        }
        $flat = $a->numbers();
        if (count($flat) % $l[1] !== 0) {
            throw self::err('Invalid named array length');
        }
        $out = [];
        for ($i = 0, $n = count($flat); $i < $n; $i += $l[1]) {
            $out[] = self::readNamedArray($q, $l, $flat, $i, $reg);
        }
        return $out;
    }

    private static function unpackNamedArray(MessageElement $e, TypeDef $t, string $q, TypeRegistry $reg): mixed
    {
        if ($t->array === TypeDef::ARRAY_MULTIDIM) {
            $l = $e->nestedList(DataTypes::NAMEDARRAY_MULTIDIMARRAY);
            $items = self::unpackNamedArrayItems($l->get('array'), $q, $reg);
            return new MultiDimArray(self::unpackDims($l, count($items), $t), $items);
        }
        $items = self::unpackNamedArrayItems($e, $q, $reg);
        if ($t->array === TypeDef::ARRAY_ARRAY) {
            self::verifyLength(count($items), $t, $e->name);
            return $items;
        }
        if (count($items) !== 1) {
            throw self::err('Invalid named array scalar');
        }
        return $items[0];
    }

    /** The type of a received varvalue element, as TS varTypeString and the core's GetElementTypeString */
    public static function varType(MessageElement $e): ?string
    {
        $n = $e->typeName;
        switch ($e->type) {
            case DataTypes::VOID:
                return null;
            case DataTypes::STRING:
                return 'string';
            case DataTypes::STRUCTURE:
                return $n;
            case DataTypes::POD_ARRAY:
            case DataTypes::NAMEDARRAY_ARRAY:
                return $n . '[]';
            case DataTypes::POD_MULTIDIMARRAY:
            case DataTypes::NAMEDARRAY_MULTIDIMARRAY:
                return $n . '[*]';
            case DataTypes::LIST:
                return 'varvalue{list}';
            case DataTypes::VECTOR:
                return 'varvalue{int32}';
            case DataTypes::DICTIONARY:
                return 'varvalue{string}';
            case DataTypes::MULTIDIMARRAY:
                $a = $e->nestedList()->find('array');
                $p = $a !== null ? (DataTypes::PRIMITIVE_NAMES[$a->type] ?? null) : null;
                if ($p === null) {
                    throw self::err('Invalid varvalue multidimarray');
                }
                return $p . '[*]';
        }
        $p = DataTypes::PRIMITIVE_NAMES[$e->type] ?? throw self::err('Invalid varvalue data type');
        return $p . '[]';
    }

    private static function unpackVarValue(MessageElement $e, TypeRegistry $reg): ?VarValue
    {
        $type = self::varType($e);
        if ($type === null) {
            return null;
        }
        return new VarValue(self::unpack($e, $type, $reg), $type);
    }
}
