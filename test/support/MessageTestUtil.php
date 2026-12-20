<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Port of robotraconteur_typescript test/common/MessageTestUtil.ts (itself from RobotRaconteurWeb
// MessageTestUtil.cs and LFSRSeqGen.cs; the same sequences as the core's tests).

declare(strict_types=1);

use RobotRaconteur\DataTypes;
use RobotRaconteur\Message;
use RobotRaconteur\MessageElement;
use RobotRaconteur\MessageEntry;
use RobotRaconteur\NodeID;
use RobotRaconteur\Numeric;

final class LFSRSeqGen
{
    private const CHARS = " !\"#$%&'()*+,-./0123456789:;<=>?@ABCDEFGHIJKLMNOPQRSTUVWXYZ[\\]^_`abcdefghijklmnopqrstuvwxyz{|}~";
    private const M = 0xffffffff;

    public int $lfsr;

    private static function step(int $l): int
    {
        $bit = ($l ^ ($l >> 1) ^ ($l >> 21) ^ ($l >> 31)) & 1;
        return (($l >> 1) | ($bit << 31)) & self::M;
    }

    public function __construct(int $seed, ?string $key = null)
    {
        $this->lfsr = $key === null ? $seed & self::M : self::initKey($seed & self::M, $key);
    }

    private static function initKey(int $seed, string $key): int
    {
        for ($i = 0; $i < 128; $i++) {
            $seed = self::step($seed);
        }
        $h = self::step($seed);
        for ($i = 0, $n = strlen($key); $i < $n; $i++) {
            $h = ($h + ord($key[$i])) & self::M;
            $h = ($h + ($h << 10)) & self::M;
            $h = ($h ^ ($h >> 6)) & self::M;
        }
        $h = ($h + ($h << 3)) & self::M;
        $h = ($h ^ ($h >> 11)) & self::M;
        $h = ($h + ($h << 15)) & self::M;
        for ($i = 0; $i < 128; $i++) {
            $h = self::step($h);
        }
        return self::step($h);
    }

    public function next(): int
    {
        return $this->lfsr = self::step($this->lfsr);
    }

    /** 64 bits, as a signed int with the same bits */
    public function next2(): int
    {
        $a = $this->next();
        return ($a << 32) | $this->next();
    }

    public function nextUInt8(): int
    {
        return $this->next() & 0xff;
    }

    public function nextUInt16(): int
    {
        return $this->next() & 0xffff;
    }

    public function nextUInt32(): int
    {
        return $this->next();
    }

    public function nextLen(int $max): int
    {
        $l = $this->next();
        return $max < 32 ? $l % $max : 8 + ($l % ($max - 8));
    }

    public function nextDist(int $min, int $max): int
    {
        return ($this->next() % ($max - $min + 1)) + $min;
    }

    public function nextStringVarLen(int $max): string
    {
        $len = $this->nextLen($max);
        $s = '';
        for ($i = 0; $i < $len; $i++) {
            $s .= self::CHARS[$this->next() % strlen(self::CHARS)];
        }
        return $s;
    }

    /** Raw little-endian element data of a random array of the type (or a string) */
    public function nextArrayByTypeVarLen(int $type, int $max): string
    {
        if ($type === DataTypes::STRING) {
            return $this->nextStringVarLen($max);
        }
        $len = $this->nextLen($max);
        $v = [];
        switch ($type) {
            case DataTypes::DOUBLE:
            case DataTypes::INT64:
            case DataTypes::UINT64:
                for ($i = 0; $i < $len; $i++) {
                    $v[] = $this->next2();
                }
                return $len ? pack('q*', ...$v) : '';
            case DataTypes::SINGLE:
            case DataTypes::INT32:
            case DataTypes::UINT32:
                for ($i = 0; $i < $len; $i++) {
                    $v[] = $this->next();
                }
                return $len ? pack('V*', ...$v) : '';
            case DataTypes::INT8:
            case DataTypes::UINT8:
                for ($i = 0; $i < $len; $i++) {
                    $v[] = $this->next() & 0xff;
                }
                return $len ? pack('C*', ...$v) : '';
            case DataTypes::INT16:
            case DataTypes::UINT16:
                for ($i = 0; $i < $len; $i++) {
                    $v[] = $this->next() & 0xffff;
                }
                return $len ? pack('v*', ...$v) : '';
        }
        throw new RuntimeException('Unexpected data type');
    }
}

final class MessageTestUtil
{
    /** @return MessageElement[] */
    private static function nested(LFSRSeqGen $rng, int $count, int $depth): array
    {
        $v = [];
        for ($i = 0; $i < $count; $i++) {
            $v[] = self::randomElement($rng, $depth);
        }
        return $v;
    }

    private static function randomElement(LFSRSeqGen $rng, int $depth): MessageElement
    {
        if ($rng->nextDist(0, 1) === 0 || $depth > 2) {
            $type = $rng->nextDist(0, 11);
        } else {
            $type = [DataTypes::STRUCTURE, DataTypes::VECTOR, DataTypes::DICTIONARY, DataTypes::MULTIDIMARRAY, DataTypes::LIST][$rng->nextDist(0, 4)];
        }
        $name = $rng->nextStringVarLen(128);
        $rng->nextStringVarLen(128); // the element type name, which the core clears for numeric and string elements
        $meta = $rng->nextStringVarLen(128);
        if ($type === DataTypes::VOID) {
            $e = new MessageElement($name, $type, null);
        } elseif ($type <= DataTypes::STRING) {
            $e = new MessageElement($name, $type, $rng->nextArrayByTypeVarLen($type, 256));
        } elseif ($type === DataTypes::MULTIDIMARRAY) {
            $e = MessageElement::nested($name, $type, '', self::nested($rng, min($rng->nextDist(1, 8), 4), 10));
        } else {
            $n = $rng->nextDist(1, 8);
            $struct_name = $type === DataTypes::STRUCTURE ? $rng->nextStringVarLen(128) : '';
            $e = MessageElement::nested($name, $type, $struct_name, self::nested($rng, $n, $depth + 1));
        }
        $e->metaData = $meta;
        return $e;
    }

    public static function randomMessage(LFSRSeqGen $rng): Message
    {
        $m = new Message();
        $h = $m->header;
        $b = '';
        for ($i = 0; $i < 16; $i++) {
            $b .= chr($rng->nextUInt8());
        }
        $h->senderNodeID = new NodeID($b);
        $b = '';
        for ($i = 0; $i < 16; $i++) {
            $b .= chr($rng->nextUInt8());
        }
        $h->receiverNodeID = new NodeID($b);
        $h->senderNodeName = $rng->nextStringVarLen(64);
        $h->receiverNodeName = $rng->nextStringVarLen(64);
        $h->senderEndpoint = $rng->nextUInt32();
        $h->receiverEndpoint = $rng->nextUInt32();
        $h->metaData = $rng->nextStringVarLen(256);
        $h->messageID = $rng->nextUInt16();
        $h->messageResID = $rng->nextUInt16();

        $count = $rng->nextDist(1, 4);
        $large = $rng->nextDist(1, 4);
        for ($i = 0; $i < $count; $i++) {
            $e = new MessageEntry($rng->nextDist(101, 120), '');
            $e->servicePath = $rng->nextStringVarLen(256);
            $e->requestID = $rng->nextUInt32();
            $e->error = $rng->nextDist(1, 10);
            $e->metaData = $rng->nextStringVarLen(256);
            if ($large === 1 && $i === 0) {
                $n = $rng->nextDist(512 * 1024, 1024 * 1024);
                $a = [];
                for ($j = 0; $j < $n; $j++) {
                    $a[] = $rng->nextUInt32();
                }
                $el = self::randomElement($rng, 10);
                $el->type = DataTypes::UINT32;
                $el->data = pack('V*', ...$a);
                $el->typeName = '';
                $e->add($el);
            } else {
                foreach (self::nested($rng, $rng->nextDist(0, 16), 0) as $x) {
                    $e->add($x);
                }
            }
            $m->entries[] = $e;
        }
        return $m;
    }

    private static function entry(int $type, string $member, string $path, int $id): MessageEntry
    {
        $e = new MessageEntry($type, $member);
        $e->servicePath = $path;
        $e->requestID = $id;
        return $e;
    }

    private static function el(string $name, string $prim, array $v): MessageElement
    {
        return new MessageElement($name, DataTypes::PRIMITIVES[$prim][0], Numeric::pack($prim, $v));
    }

    public static function testMessage(): Message
    {
        $e1 = self::entry(1111, 'testprimitives', 'aservicepath', 134576);
        $e1->metaData = 'md';
        foreach ([
            self::el('v1', 'double', [1.0, 2.0, 3.0, 4.0, 5.0, 7.45, 8.9832]),
            self::el('v2', 'single', [1.0, 2.0, 34.0]),
            self::el('v3', 'int8', [1, -2, 3, 127]),
            self::el('v4', 'uint8', [1, 2, 3, 4, 5]),
            self::el('v5', 'int16', [1, 2, 3, -4, 5, 19746, 9870]),
            self::el('v6', 'uint16', [1, 2, 3, 4, 5, 19746, 9870]),
            self::el('v7', 'int32', [1, 2, 3, -4, 5, 19746, 9870, 2045323432]),
            self::el('v8', 'uint32', [1, 2, 3, 4, 5, 19746, 9870, 345323432]),
            self::el('v9', 'int64', [1, 2, 3, 4, 5, -19746, 9870, 9111111222345323432]),
            self::el('v10', 'uint64', [1, 2, 3, 4, 5, 19746, 9870, '12111111222345323432']),
            MessageElement::string('v11', 'This is a test string'),
            self::el('v12', 'uint32', range(0, 1024 * 1024 - 1)),
        ] as $x) {
            $e1->add($x);
        }
        $vector = static fn (string $name) => MessageElement::nested($name, DataTypes::VECTOR, '', [
            self::el('0', 'double', [1.0, 2.0]), self::el('1', 'double', [1000.0, -2000.1]),
        ]);
        $e2 = self::entry(1121, 'testavector', 'aservicepath.o2', 4563);
        $e2->add($vector('testavector'));
        $e3 = self::entry(1122, 'testadictionary', 'aservicepath.o3', 4567);
        $e3->add(MessageElement::nested('testavector', DataTypes::DICTIONARY, '', [
            self::el('val1', 'single', [1.0, 2.0]), self::el('val2', 'single', [1000.0, -2000.1]),
        ]));
        $e4 = self::entry(1131, 'testnamedarray', 'aservicepath.o4', 4568);
        $e4->add(MessageElement::nested('teststruct', DataTypes::STRUCTURE, 'RobotRaconteurTestService.TestStruct', [
            self::el('field1', 'int64', [1, 2, 3, 4, 5, -19746, 9870, 345323432]), $vector('field2'),
        ]));
        $rng = new LFSRSeqGen(7238);
        $real = [];
        for ($i = 0; $i < 125; $i++) {
            $real[] = ($rng->nextUInt32() / 4294967296 - 0.5) * 1e5;
        }
        $md = static fn (string $name, array $dims) => MessageElement::nested($name, DataTypes::MULTIDIMARRAY, '', [
            self::el('dims', 'uint32', $dims), self::el('array', 'double', $real),
        ]);
        $e5 = self::entry(1141, 'testamultidimarray', 'aservicepath.o5', 4569);
        $e5->add($md('ar1', [5, 5, 5]));
        $e5->add($md('ar2', [25, 5]));
        $e6 = self::entry(1141, 'testalist', 'aservicepath.o6', 459);
        $e6->add(MessageElement::nested('testalist', DataTypes::LIST, '', [
            self::el('val1', 'single', [1.0, 3.0]), self::el('val2', 'single', [1003.0, -2000.1]),
        ]));
        $m = new Message();
        $h = $m->header;
        $h->receiverEndpoint = 1023;
        $h->senderEndpoint = 9876;
        $h->senderNodeID = NodeID::newUnique();
        $h->receiverNodeID = NodeID::newUnique();
        $h->senderNodeName = 'Sender';
        $h->receiverNodeName = 'Recv';
        $h->metaData = 'meta';
        array_push($m->entries, $e1, $e2, $e3, $e4, $e5, $e6);
        return $m;
    }
}
