<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Message Format Version 2 (robotraconteur_standards draft/message_v2.md; core Message.cpp; ported from
// robotraconteur_typescript src/Message.ts). All values are little-endian. Numeric element data is kept as
// the raw little-endian bytes, and converted by Numeric.

declare(strict_types=1);

namespace RobotRaconteur;

/** The children of a nested message element (structure, list, map, pod, namedarray, multidimarray) */
final class MessageElementNestedList
{
    /** @param MessageElement[] $elements */
    public function __construct(public int $type, public string $typeName, public array $elements)
    {
    }

    public function find(string $name): ?MessageElement
    {
        foreach ($this->elements as $e) {
            if ($e->name === $name) {
                return $e;
            }
        }
        return null;
    }

    public function get(string $name): MessageElement
    {
        return $this->find($name) ?? throw new MessageElementNotFoundException("Message element not found: $name");
    }
}

final class MessageElement
{
    public string $metaData = '';

    /**
     * @param string|MessageElementNestedList|null $data raw little-endian bytes for numeric types, UTF-8 for
     *   strings, the children for nested types, null for void
     */
    public function __construct(
        public string $name,
        public int $type,
        public string|MessageElementNestedList|null $data,
        public string $typeName = ''
    ) {
    }

    public static function string(string $name, string $value): self
    {
        return new self($name, DataTypes::STRING, $value);
    }

    /** @param MessageElement[] $elements */
    public static function nested(string $name, int $type, string $typeName, array $elements): self
    {
        return new self($name, $type, new MessageElementNestedList($type, $typeName, $elements), $typeName);
    }

    public static function scalar(string $name, string $primitive, int|float|bool $v): self
    {
        return new self($name, DataTypes::PRIMITIVES[$primitive][0], Numeric::pack($primitive, [$v], $name));
    }

    public function nestedList(?int $expected = null): MessageElementNestedList
    {
        $d = $this->data;
        if (!$d instanceof MessageElementNestedList || ($expected !== null && $d->type !== $expected)) {
            throw new DataTypeException("Unexpected data type for message element {$this->name}");
        }
        return $d;
    }

    public function stringValue(): string
    {
        if ($this->type !== DataTypes::STRING || !is_string($this->data)) {
            throw new DataTypeException("Message element is not a string: {$this->name}");
        }
        return $this->data;
    }

    /** The values of a numeric element as a PHP list */
    public function numbers(): array
    {
        $n = DataTypes::PRIMITIVE_NAMES[$this->type] ?? null;
        if ($n === null || !is_string($this->data)) {
            throw new DataTypeException("Message element is not numeric: {$this->name}");
        }
        return Numeric::unpack($n, $this->data);
    }

    /** The single value of a numeric element */
    public function scalarValue(): int|float|string|bool|Complex
    {
        $a = $this->numbers();
        if (count($a) !== 1) {
            throw new DataTypeException("Expected scalar for message element {$this->name}");
        }
        return $a[0];
    }
}

final class MessageEntry
{
    public string $servicePath = '';
    public int $requestID = 0;
    public int $error = 0;
    public string $metaData = '';
    /** @var MessageElement[] */
    public array $elements = [];

    public function __construct(public int $entryType, public string $memberName = '')
    {
    }

    public function add(MessageElement $e): void
    {
        $this->elements[] = $e;
    }

    public function find(string $name): ?MessageElement
    {
        foreach ($this->elements as $e) {
            if ($e->name === $name) {
                return $e;
            }
        }
        return null;
    }

    public function get(string $name): MessageElement
    {
        return $this->find($name) ?? throw new MessageElementNotFoundException("Message element not found: $name");
    }
}

final class MessageHeader
{
    public NodeID $senderNodeID;
    public NodeID $receiverNodeID;
    public int $senderEndpoint = 0;
    public int $receiverEndpoint = 0;
    public string $senderNodeName = '';
    public string $receiverNodeName = '';
    public string $metaData = '';
    public int $messageID = 0;
    public int $messageResID = 0;

    public function __construct()
    {
        $this->senderNodeID = NodeID::any();
        $this->receiverNodeID = NodeID::any();
    }
}

final class Message
{
    public MessageHeader $header;
    /** @var MessageEntry[] */
    public array $entries = [];

    public function __construct()
    {
        $this->header = new MessageHeader();
    }

    /** The deepest nesting of element lists accepted when reading, as the core's MessageMaxNestingDepth */
    public const MAX_NESTING_DEPTH = 512;

    private const NESTED_TYPES = [
        DataTypes::STRUCTURE => true, DataTypes::VECTOR => true, DataTypes::DICTIONARY => true,
        DataTypes::MULTIDIMARRAY => true, DataTypes::LIST => true, DataTypes::POD => true,
        DataTypes::POD_ARRAY => true, DataTypes::POD_MULTIDIMARRAY => true, DataTypes::NAMEDARRAY_ARRAY => true,
        DataTypes::NAMEDARRAY_MULTIDIMARRAY => true,
    ];

    private static function str16(string $s): string
    {
        $n = strlen($s);
        if ($n > 0xffff) {
            throw new ProtocolException('Value exceeds maximum message field length');
        }
        return pack('v', $n) . $s;
    }

    private static function writeElement(MessageElement $e): string
    {
        $d = $e->data;
        if (is_string($d)) {
            if ($e->type === DataTypes::STRING) {
                $count = strlen($d);
            } else {
                $size = DataTypes::size($e->type);
                if ($size === 0) {
                    throw new DataTypeException("Invalid numeric message element type {$e->type}");
                }
                $count = intdiv(strlen($d), $size);
            }
            $body = $d;
            $typeName = '';
        } elseif ($d instanceof MessageElementNestedList) {
            $count = count($d->elements);
            $parts = [];
            foreach ($d->elements as $c) {
                $parts[] = self::writeElement($c);
            }
            $body = implode('', $parts);
            // As in the core, only nested element lists carry a type name
            $typeName = $d->typeName;
        } else {
            $count = 0;
            $body = '';
            $typeName = '';
        }
        $s = self::str16($e->name) . pack('v', $e->type) . self::str16($typeName) . self::str16($e->metaData)
            . pack('V', $count) . $body;
        return pack('V', strlen($s) + 4) . $s;
    }

    private static function writeEntry(MessageEntry $e): string
    {
        if (count($e->elements) > 0xffff) {
            throw new ProtocolException('Too many message elements');
        }
        $parts = [];
        foreach ($e->elements as $c) {
            $parts[] = self::writeElement($c);
        }
        $s = pack('vv', $e->entryType, 0) . self::str16($e->servicePath) . self::str16($e->memberName)
            . pack('Vv', $e->requestID, $e->error) . self::str16($e->metaData) . pack('v', count($e->elements))
            . implode('', $parts);
        return pack('V', strlen($s) + 4) . $s;
    }

    /** Serialize to Message Format Version 2 */
    public function serialize(): string
    {
        $h = $this->header;
        $hs = $h->senderNodeID->bytes . $h->receiverNodeID->bytes . pack('VV', $h->senderEndpoint, $h->receiverEndpoint)
            . self::str16($h->senderNodeName) . self::str16($h->receiverNodeName) . self::str16($h->metaData)
            . pack('vvv', count($this->entries), $h->messageID & 0xffff, $h->messageResID & 0xffff);
        $header_size = 12 + strlen($hs);
        if ($header_size > 0xffff) {
            throw new ProtocolException('Message header too long');
        }
        $parts = [];
        foreach ($this->entries as $e) {
            $parts[] = self::writeEntry($e);
        }
        $body = implode('', $parts);
        return 'RRAC' . pack('Vvv', $header_size + strlen($body), 2, $header_size) . $hs . $body;
    }

    // ---- reading ----

    private static function need(string $d, int $pos, int $n, int $end): void
    {
        if ($n < 0 || $pos + $n > $end) {
            throw new ProtocolException('Message field exceeds its bounds');
        }
    }

    private static function u16(string $d, int &$pos, int $end): int
    {
        self::need($d, $pos, 2, $end);
        $v = unpack('v', $d, $pos)[1];
        $pos += 2;
        return $v;
    }

    private static function u32(string $d, int &$pos, int $end): int
    {
        self::need($d, $pos, 4, $end);
        $v = unpack('V', $d, $pos)[1];
        $pos += 4;
        return $v;
    }

    private static function rstr16(string $d, int &$pos, int $end): string
    {
        $n = self::u16($d, $pos, $end);
        self::need($d, $pos, $n, $end);
        $s = substr($d, $pos, $n);
        $pos += $n;
        return $s;
    }

    private static function sectionEnd(string $d, int &$pos, int $limit): int
    {
        $start = $pos;
        $end = $start + self::u32($d, $pos, $limit);
        if ($end > $limit || $end < $pos) {
            throw new ProtocolException('Message section exceeds its bounds');
        }
        return $end;
    }

    private static function readElement(string $d, int &$pos, int $limit, int $depth): MessageElement
    {
        $end = self::sectionEnd($d, $pos, $limit);
        $name = self::rstr16($d, $pos, $end);
        $type = self::u16($d, $pos, $end);
        $typeName = self::rstr16($d, $pos, $end);
        $meta = self::rstr16($d, $pos, $end);
        $count = self::u32($d, $pos, $end);

        if ($type === DataTypes::STRING) {
            self::need($d, $pos, $count, $end);
            $data = substr($d, $pos, $count);
            $pos += $count;
        } elseif ($type >= DataTypes::STRUCTURE) {
            if (!isset(self::NESTED_TYPES[$type])) {
                throw new ProtocolException("Unknown message element data type: $type");
            }
            if ($depth >= self::MAX_NESTING_DEPTH) {
                throw new ProtocolException('Message element nesting depth exceeds maximum');
            }
            $children = [];
            for ($i = 0; $i < $count; $i++) {
                $children[] = self::readElement($d, $pos, $end, $depth + 1);
            }
            $data = new MessageElementNestedList($type, $typeName, $children);
        } elseif ($type !== DataTypes::VOID) {
            $size = DataTypes::size($type);
            if ($size === 0) {
                throw new ProtocolException("Unknown message element data type: $type");
            }
            $n = $count * $size;
            self::need($d, $pos, $n, $end);
            $data = substr($d, $pos, $n);
            $pos += $n;
        } else {
            $data = null;
        }
        if ($pos !== $end) {
            throw new ProtocolException('Error reading message element');
        }
        $e = new MessageElement($name, $type, $data, $typeName);
        $e->metaData = $meta;
        return $e;
    }

    private static function readEntry(string $d, int &$pos, int $limit): MessageEntry
    {
        $end = self::sectionEnd($d, $pos, $limit);
        $e = new MessageEntry(self::u16($d, $pos, $end));
        self::u16($d, $pos, $end);
        $e->servicePath = self::rstr16($d, $pos, $end);
        $e->memberName = self::rstr16($d, $pos, $end);
        $e->requestID = self::u32($d, $pos, $end);
        $e->error = self::u16($d, $pos, $end);
        $e->metaData = self::rstr16($d, $pos, $end);
        $count = self::u16($d, $pos, $end);
        for ($i = 0; $i < $count; $i++) {
            $e->elements[] = self::readElement($d, $pos, $end, 0);
        }
        if ($pos !== $end) {
            throw new ProtocolException('Error reading message entry');
        }
        return $e;
    }

    /** Deserialize one complete Message Format Version 2 message */
    public static function deserialize(string $d): self
    {
        $size = strlen($d);
        if ($size < 12 || substr($d, 0, 4) !== 'RRAC') {
            throw new ProtocolException('Invalid message magic');
        }
        $pos = 4;
        if (self::u32($d, $pos, $size) !== $size) {
            throw new ProtocolException('Invalid message length');
        }
        if (self::u16($d, $pos, $size) !== 2) {
            throw new ProtocolException('Unsupported message version');
        }
        $header_end = self::u16($d, $pos, $size);
        if ($header_end > $size) {
            throw new ProtocolException('Invalid message header length');
        }
        $m = new self();
        $h = $m->header;
        self::need($d, $pos, 32, $header_end);
        $h->senderNodeID = new NodeID(substr($d, $pos, 16));
        $h->receiverNodeID = new NodeID(substr($d, $pos + 16, 16));
        $pos += 32;
        $h->senderEndpoint = self::u32($d, $pos, $header_end);
        $h->receiverEndpoint = self::u32($d, $pos, $header_end);
        $h->senderNodeName = self::rstr16($d, $pos, $header_end);
        $h->receiverNodeName = self::rstr16($d, $pos, $header_end);
        $h->metaData = self::rstr16($d, $pos, $header_end);
        $count = self::u16($d, $pos, $header_end);
        $h->messageID = self::u16($d, $pos, $header_end);
        $h->messageResID = self::u16($d, $pos, $header_end);
        if ($pos !== $header_end) {
            throw new ProtocolException('Error reading message header');
        }
        for ($i = 0; $i < $count; $i++) {
            $m->entries[] = self::readEntry($d, $pos, $size);
        }
        if ($pos !== $size) {
            throw new ProtocolException('Error reading message');
        }
        return $m;
    }
}
