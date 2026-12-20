<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Message Format Version 2: ports of robotraconteur_typescript test/unit/Message.test.ts and
// PortedTests.test.ts.

declare(strict_types=1);

require __DIR__ . '/../support/harness.php';
require __DIR__ . '/../support/MessageTestUtil.php';

use RobotRaconteur\ConnectionException;
use RobotRaconteur\ConnectionUrl;
use RobotRaconteur\DataTypeException;
use RobotRaconteur\DataTypes;
use RobotRaconteur\Message;
use RobotRaconteur\MessageElement;
use RobotRaconteur\MessageEntry;
use RobotRaconteur\MessageEntryType;
use RobotRaconteur\NodeID;
use RobotRaconteur\Numeric;
use RobotRaconteur\ProtocolException;
use RobotRaconteur\RobotRaconteurException;
use RobotRaconteur\ServiceStub;

function sample(): Message
{
    $m = new Message();
    $m->header->senderNodeID = NodeID::newUnique();
    $m->header->receiverNodeID = NodeID::newUnique();
    $m->header->senderEndpoint = 0xdeadbeef;
    $m->header->receiverEndpoint = 12;
    $m->header->senderNodeName = 'sender';
    $m->header->receiverNodeName = 'réceiver';
    $m->header->metaData = 'meta';
    $m->header->messageID = 65000;
    $m->header->messageResID = 7;
    $e = new MessageEntry(MessageEntryType::FUNCTION_CALL_REQ, 'func');
    $e->servicePath = 'service.obj';
    $e->requestID = 0x80000001;
    $e->error = 109;
    $e->metaData = 'entry meta';
    $e->add(new MessageElement('d', DataTypes::DOUBLE, Numeric::pack('double', [1.5, -2.5e300])));
    $e->add(new MessageElement('s', DataTypes::SINGLE, Numeric::pack('single', [1.5])));
    $e->add(new MessageElement('i8', DataTypes::INT8, Numeric::pack('int8', [-128, 127])));
    $e->add(new MessageElement('u16', DataTypes::UINT16, Numeric::pack('uint16', [65535])));
    $e->add(new MessageElement('i64', DataTypes::INT64, Numeric::pack('int64', [-9007199254740993])));
    $e->add(new MessageElement('u64', DataTypes::UINT64, Numeric::pack('uint64', ['18446744073709551615'])));
    $e->add(new MessageElement('c', DataTypes::CDOUBLE, Numeric::pack('cdouble', [new RobotRaconteur\Complex(1, 2), new RobotRaconteur\Complex(3, 4)])));
    $e->add(new MessageElement('b', DataTypes::BOOL, Numeric::pack('bool', [true, false])));
    $e->add(MessageElement::string('str', 'héllo 😁'));
    $e->add(new MessageElement('v', DataTypes::VOID, null));
    $e->add(MessageElement::nested('st', DataTypes::STRUCTURE, 'a.b.c', [
        MessageElement::nested('in', DataTypes::LIST, '', [MessageElement::string('0', 'x')]),
    ]));
    $m->entries[] = $e;
    $m->entries[] = new MessageEntry(MessageEntryType::CONNECTION_TEST);
    return $m;
}

/** Structural round trip: deserialize(serialize(m)) serializes to the same bytes and has equal fields */
function roundTrip(Message $m): void
{
    $data = $m->serialize();
    $r = Message::deserialize($data);
    check($r->serialize() === $data, 'reserialized bytes differ');
    check_eq(serialize($r->header), serialize($m->header), 'header');
    check_eq(count($r->entries), count($m->entries), 'entry count');
}

rr_run('message round trip', function () {
    $m = sample();
    roundTrip($m);
    $r = Message::deserialize($m->serialize());
    $a = $m->entries[0];
    $b = $r->entries[0];
    foreach (['entryType', 'requestID', 'error', 'servicePath', 'memberName', 'metaData'] as $f) {
        check_eq($b->$f, $a->$f, $f);
    }
    check_eq($b->get('d')->numbers(), [1.5, -2.5e300]);
    check_eq($b->get('s')->numbers(), [1.5]);
    check_eq($b->get('i8')->numbers(), [-128, 127]);
    check_eq($b->get('u16')->numbers(), [65535]);
    check_eq($b->get('i64')->numbers(), [-9007199254740993]);
    check_eq($b->get('u64')->numbers(), ['18446744073709551615']);
    check_eq($b->get('c')->numbers(), [new RobotRaconteur\Complex(1, 2), new RobotRaconteur\Complex(3, 4)]);
    check_eq($b->get('b')->numbers(), [true, false]);
    check_eq($b->get('str')->stringValue(), 'héllo 😁');
    check($b->get('v')->data === null);
    $st = $b->get('st');
    check_eq($st->typeName, 'a.b.c');
    check_eq($st->nestedList(DataTypes::STRUCTURE)->get('in')->nestedList(DataTypes::LIST)->elements[0]->stringValue(), 'x');
    check_eq($m->header->receiverNodeName, $r->header->receiverNodeName);
});

rr_run('message layout matches Message Version 2', function () {
    $m = new Message();
    $m->entries[] = new MessageEntry(MessageEntryType::CONNECTION_TEST);
    $d = $m->serialize();
    check_eq(substr($d, 0, 4), 'RRAC');
    check_eq(unpack('V', $d, 4)[1], strlen($d));
    check_eq(unpack('v', $d, 8)[1], 2);
    check_eq(unpack('v', $d, 10)[1], 64);
    check_eq(strlen($d), 64 + 22);
    check_eq(unpack('V', $d, 64)[1], 22);
    check_eq(unpack('v', $d, 68)[1], 111);
});

rr_run('type names are only written for nested elements', function () {
    $m = new Message();
    $e = new MessageEntry(MessageEntryType::CONNECTION_TEST);
    $el = new MessageElement('a', DataTypes::DOUBLE, Numeric::pack('double', [1.0]), 'not.written');
    $e->add($el);
    $m->entries[] = $e;
    check_eq(Message::deserialize($m->serialize())->entries[0]->elements[0]->typeName, '');
});

rr_run('deserialize rejects corrupted messages', function () {
    $good = sample()->serialize();
    $mutate = static fn (int $at, int $v) => substr_replace($good, pack('V', $v), $at, 4);
    check_throws(ProtocolException::class, fn () => Message::deserialize($mutate(0, 0)));
    check_throws(ProtocolException::class, fn () => Message::deserialize($mutate(4, strlen($good) + 1)));
    check_throws(ProtocolException::class, fn () => Message::deserialize(substr($good, 0, -1)));
    $first = unpack('v', $good, 10)[1];
    check_throws(ProtocolException::class, fn () => Message::deserialize($mutate($first, strlen($good))));
    // Flipped bytes either still parse or give a RobotRaconteurException, never a PHP error
    $bad = 0;
    for ($i = $first + 4; $i < strlen($good); $i += 7) {
        $c = $good;
        $c[$i] = chr(ord($c[$i]) ^ 0xff);
        try {
            Message::deserialize($c);
        } catch (RobotRaconteurException) {
        } catch (Throwable $e) {
            $bad++;
        }
    }
    check_eq($bad, 0, 'non-RR errors from corrupted messages');
});

rr_run('serialize rejects a header longer than 65535 bytes', function () {
    $m = sample();
    $m->header->senderNodeName = str_repeat('a', 30000);
    $m->header->metaData = str_repeat('b', 40000);
    check_throws(ProtocolException::class, fn () => $m->serialize());
});

rr_run('nesting depth limit 512, as the core', function () {
    $nested = static function (int $levels): string {
        $e = new MessageElement('v', DataTypes::INT32, Numeric::pack('int32', [1]));
        for ($i = 0; $i < $levels; $i++) {
            $e = MessageElement::nested('v', DataTypes::LIST, '', [$e]);
        }
        $m = new Message();
        $en = new MessageEntry(MessageEntryType::FUNCTION_CALL_REQ, 'f');
        $en->add($e);
        $m->entries[] = $en;
        return $m->serialize();
    };
    check_eq(count(Message::deserialize($nested(512))->entries[0]->elements), 1);
    check_throws(ProtocolException::class, fn () => Message::deserialize($nested(513)));
});

rr_run('unknown element types', function () {
    $m = new Message();
    $en = new MessageEntry(MessageEntryType::FUNCTION_CALL_REQ, 'f');
    $en->add(new MessageElement('v', DataTypes::INT32, Numeric::pack('int32', [1])));
    $m->entries[] = $en;
    $b = $m->serialize();
    $i = strpos($b, "\x01\x00v");
    $b[$i + 3] = chr(50);
    check_throws(ProtocolException::class, fn () => Message::deserialize($b));
    $en->elements = [new MessageElement('v', 50, Numeric::pack('int32', [1]))];
    check_throws(DataTypeException::class, fn () => $m->serialize());
});

rr_run('only the nested element types the core reads are accepted', function () {
    $message = static function (int $type): string {
        $m = new Message();
        $e = new MessageEntry(MessageEntryType::FUNCTION_CALL_REQ, 'f');
        $e->add(MessageElement::nested('x', $type, 't', [new MessageElement('a', DataTypes::INT32, Numeric::pack('int32', [1]))]));
        $m->entries[] = $e;
        return $m->serialize();
    };
    foreach ([101, 102, 103, 108, 109, 110, 111, 115, 116, 117] as $t) {
        $el = Message::deserialize($message($t))->entries[0]->elements[0];
        check_eq($el->type, $t);
        check_eq($el->typeName, 't');
    }
    foreach ([104, 105, 106, 107, 112, 113, 114, 118, 200, 1000, 65535] as $t) {
        check_throws(ProtocolException::class, fn () => Message::deserialize($message($t)), (string) $t);
    }
});

rr_run('NodeID', function () {
    $s = '{00112233-4455-6677-8899-aabbccddeeff}';
    $n = new NodeID($s);
    check_eq((string) $n, $s);
    check($n->equals(new NodeID('00112233-4455-6677-8899-AABBCCDDEEFF')));
    check(NodeID::any()->isAny());
    check(!$n->isAny());
    check_throws(RobotRaconteurException::class, fn () => new NodeID('bad'));
});

rr_run('connection URL parsing', function () {
    $u = ConnectionUrl::parse('rr+tcp://localhost:22223?nodename=my_node&service=svc%20a');
    check_eq([$u->scheme, $u->host, $u->port, $u->nodename, $u->service], ['rr+tcp', 'localhost', 22223, 'my_node', 'svc a']);
    check($u->nodeid->isAny());
    $v6 = ConnectionUrl::parse('rr+tcp://[::1]?service=s&nodeid={00112233-4455-6677-8899-aabbccddeeff}');
    check_eq([$v6->host, $v6->port], ['[::1]', 48653]);
    check(!$v6->nodeid->isAny());
    $old = ConnectionUrl::parse('tcp://localhost:48653/node/service');
    check_eq([$old->nodename, $old->service], ['node', 'service']);
    foreach (['nonsense', 'rr+tcp://localhost', 'rr+tcp://localhost?nodename=x', 'rr+tcp://localhost?service=s&nodename=1bad',
        'rr+tcp://localhost?service=a%zz', 'rr+tcp://localhost:1/?nodeid=x&service=s', 'rr+tcp://localhost?service=s&nodeid={0011}',
        'tcp://localhost:1/{x}/s', 'rr+tcp://localhost:99999?service=s'] as $bad) {
        $e = check_throws(ConnectionException::class, fn () => ConnectionUrl::parse($bad), $bad);
        check_eq($e?->getMessage(), 'Invalid connection URL', $bad);
    }
    foreach (['rrs+tcp://localhost?service=s', 'rr+local:///?service=s', 'rr+intra:///?service=s', 'https://h/?service=s'] as $u) {
        $e = check_throws(ConnectionException::class, fn () => ConnectionUrl::parse($u), "$u not supported");
        check(str_contains((string) $e?->getMessage(), 'Unsupported transport'), (string) $e?->getMessage());
    }
});

rr_run('MessageSerialization Test', function () {
    roundTrip(MessageTestUtil::testMessage());
});

rr_run('MessageSerialization RandomTest', function () {
    $rng = new LFSRSeqGen(35913226, 'message_serialization_random_test');
    for ($i = 0; $i < 100; $i++) {
        roundTrip(MessageTestUtil::randomMessage($rng));
    }
});

rr_run('LFSR sequence matches the core lfsr.py generator', function () {
    $g = new LFSRSeqGen(35913226, 'Hello World!');
    check_eq([$g->nextUInt32(), $g->nextUInt32(), $g->nextUInt32(), $g->nextUInt8(), $g->nextUInt16(), $g->nextLen(16),
        $g->nextLen(256), $g->nextDist(101, 120)], [1105658246, 552829123, 2423898209, 48, 28696, 12, 126, 116]);
    check_eq(sprintf('%u', $g->next2()), '14285953486140011392');
    check_eq(strlen($g->nextStringVarLen(1)), 0);
});

rr_run('EncodeServicePathIndex matches the core', function () {
    check_eq(ServiceStub::encodeIndex('alphaname1'), 'alphaname1');
    check_eq(ServiceStub::encodeIndex('gamma_with_special!%$moreWords()*.[]'), 'gamma%5fwith%5fspecial%21%25%24moreWords%28%29%2a%2e%5b%5d');
    check_eq(ServiceStub::encodeIndex("delta_index_with_special!%\$morewords()*.[]\n\t4927`\"?-"), 'delta%5findex%5fwith%5fspecial%21%25%24morewords%28%29%2a%2e%5b%5d%0a%094927%60%22%3f%2d');
    check_eq(ServiceStub::encodeIndex('café'), 'caf%c3%a9');
});

rr_test_summary();
