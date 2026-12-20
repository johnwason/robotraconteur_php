<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// WebSocket client: URL parsing for rr+ws/rr+wss, the handshake, and frame encoding and decoding.

declare(strict_types=1);

require __DIR__ . '/../support/harness.php';

use RobotRaconteur\ConnectionException;
use RobotRaconteur\ConnectionUrl;
use RobotRaconteur\ProtocolException;
use RobotRaconteur\WebSocket;

/** A server frame (unmasked unless $mask is given) */
function server_frame(int $op, string $payload, bool $fin = true, ?string $mask = null): string
{
    $n = strlen($payload);
    $h = chr(($fin ? 0x80 : 0) | $op);
    $m = $mask !== null ? 0x80 : 0;
    if ($n < 126) {
        $h .= chr($m | $n);
    } elseif ($n < 65536) {
        $h .= chr($m | 126) . pack('n', $n);
    } else {
        $h .= chr($m | 127) . pack('J', $n);
    }
    if ($mask !== null) {
        return $h . $mask . ($payload ^ substr(str_repeat($mask, intdiv($n, 4) + 1), 0, $n));
    }
    return $h . $payload;
}

/** Decode a client frame: [fin, opcode, payload]; checks it is masked */
function decode_client_frame(string $f): array
{
    $b1 = ord($f[1]);
    check(($b1 & 0x80) !== 0, 'client frames are masked');
    $len = $b1 & 0x7f;
    $pos = 2;
    if ($len === 126) {
        $len = unpack('n', $f, 2)[1];
        $pos = 4;
    } elseif ($len === 127) {
        $len = unpack('J', $f, 2)[1];
        $pos = 10;
    }
    $mask = substr($f, $pos, 4);
    $p = substr($f, $pos + 4);
    check_eq(strlen($p), $len, 'frame length');
    return [(ord($f[0]) & 0x80) !== 0, ord($f[0]) & 0x0f, $len ? $p ^ substr(str_repeat($mask, intdiv($len, 4) + 1), 0, $len) : ''];
}

function handshaken(): WebSocket
{
    $ws = new WebSocket();
    $ws->handshakeRequest('h', '/');
    $ws->feedHandshake("HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: "
        . $ws->expectedAccept() . "\r\n\r\n");
    return $ws;
}

rr_run('URLs', function () {
    $u = ConnectionUrl::parse('rr+wss://wstest2.example.com/robotraconteur?service=testobj');
    check_eq([$u->scheme, $u->host, $u->port, $u->path, $u->service, $u->hostHeader()],
        ['rr+wss', 'wstest2.example.com', 443, '/robotraconteur', 'testobj', 'wstest2.example.com']);
    $u = ConnectionUrl::parse('rr+ws://example.com?service=s');
    check_eq([$u->port, $u->path, $u->hostHeader()], [80, '/', 'example.com']);
    $u = ConnectionUrl::parse('rr+ws://example.com:8080/a/b%20c?service=s&nodename=n1');
    check_eq([$u->port, $u->path, $u->hostHeader(), $u->nodename], [8080, '/a/b%20c', 'example.com:8080', 'n1']);
    $u = ConnectionUrl::parse('rr+wss://[::1]:9443/rr?service=s');
    check_eq([$u->host, $u->port, $u->hostHeader()], ['[::1]', 9443, '[::1]:9443']);
    $u = ConnectionUrl::parse('rr+tcp://localhost:22222?service=s');
    check_eq([$u->path, $u->isWebSocket()], ['/', false]);
    check_throws(ConnectionException::class, fn () => ConnectionUrl::parse('rr+tcp://localhost:22222/path?service=s'), 'path on rr+tcp');
    check_throws(ConnectionException::class, fn () => ConnectionUrl::parse('rr+ws://h/a b?service=s'), 'space in path');
    check_throws(ConnectionException::class, fn () => ConnectionUrl::parse('rr+ws://h/a"b?service=s'), 'quote in path');
    $e = check_throws(ConnectionException::class, fn () => ConnectionUrl::parse('rrs+wss://h/x?service=s'));
    check(str_contains((string) $e?->getMessage(), 'use rr+wss'), 'rrs+ message');
    check_throws(ConnectionException::class, fn () => ConnectionUrl::parse('http://h/x?service=s'));
});

rr_run('handshake request', function () {
    $ws = new WebSocket();
    $r = $ws->handshakeRequest('example.com:8080', '/robotraconteur');
    check(str_starts_with($r, "GET /robotraconteur HTTP/1.1\r\nHost: example.com:8080\r\n"), $r);
    check(str_ends_with($r, "\r\n\r\n"));
    foreach (["Upgrade: websocket\r\n", "Connection: Upgrade\r\n", "Sec-WebSocket-Version: 13\r\n",
              "Sec-WebSocket-Protocol: robotraconteur.robotraconteur.com\r\n"] as $h) {
        check(str_contains($r, $h), $h);
    }
    preg_match('/Sec-WebSocket-Key: (\S+)/', $r, $m);
    check_eq(strlen(base64_decode($m[1], true)), 16, 'key is 16 random bytes');
    // RFC 6455 section 1.3 example
    $p = new ReflectionProperty(WebSocket::class, 'key');
    $p->setValue($ws, 'dGhlIHNhbXBsZSBub25jZQ==');
    check_eq($ws->expectedAccept(), 's3pPLMBiTxaQ9kYGzzhZRbK+xOo=');
    check_throws(ConnectionException::class, fn () => (new WebSocket())->handshakeRequest("h\r\nX: y", '/'));
});

rr_run('handshake response', function () {
    $ok = static fn (WebSocket $ws, string $extra = '') => "HTTP/1.1 101 Switching Protocols\r\nupgrade: WebSocket\r\n"
        . "Connection: keep-alive, Upgrade\r\nSec-WebSocket-Accept: {$ws->expectedAccept()}\r\n$extra\r\n";
    $ws = new WebSocket();
    $resp = $ok($ws, "Sec-WebSocket-Protocol: robotraconteur.robotraconteur.com\r\nServer: Kestrel\r\n") . "\x82\x01A";
    // Arrives in pieces; bytes after the headers are the frame stream
    check_eq($ws->feedHandshake(substr($resp, 0, 20)), null);
    check_eq($ws->feedHandshake(substr($resp, 20)), "\x82\x01A");
    check_eq($ws->feed('')[0], '');

    $refused = static function (string $resp, string $want) {
        $ws = new WebSocket();
        $e = check_throws(ConnectionException::class, fn () => $ws->feedHandshake(str_replace('ACCEPT', $ws->expectedAccept(), $resp)));
        check(str_contains((string) $e?->getMessage(), $want), (string) $e?->getMessage() . " (want $want)");
    };
    $refused("HTTP/1.1 404 Not Found\r\nContent-Length: 0\r\n\r\n", 'HTTP 404 Not Found');
    $refused("HTTP/1.1 302 Found\r\nLocation: https://login.example.com/\r\n\r\n", 'redirect to https://login.example.com/');
    $refused("HTTP/1.1 400\r\n\r\n", 'HTTP 400');
    $refused("HTTP/1.0 101 Switching Protocols\r\n\r\n", 'invalid HTTP response');
    $refused("HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: wrong\r\n\r\n", 'Sec-WebSocket-Accept');
    $refused("HTTP/1.1 101 Switching Protocols\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: ACCEPT\r\n\r\n", 'Upgrade or Connection');
    $refused("HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: ACCEPT\r\n"
        . "Sec-WebSocket-Protocol: chat\r\n\r\n", 'subprotocol chat');
    $refused("HTTP/1.1 101 Switching Protocols\r\nbad header\r\n\r\n", 'invalid HTTP header');
    $ws = new WebSocket();
    check_throws(ConnectionException::class, fn () => $ws->feedHandshake(str_repeat('x', WebSocket::MAX_HANDSHAKE + 1)), 'too long');
});

rr_run('client frames', function () {
    foreach ([0, 1, 125, 126, 65535, 65536, 200000] as $n) {
        $p = $n > 0 ? random_bytes($n) : '';
        [$fin, $op, $got] = decode_client_frame(WebSocket::frame(WebSocket::OP_BINARY, $p));
        check($fin && $op === WebSocket::OP_BINARY && $got === $p, "frame of $n bytes");
    }
    // Messages over 64 KB are sent as several complete binary frames of at most 65535 bytes
    $msg = random_bytes(200000);
    $frames = WebSocket::dataFrames($msg);
    $ws = handshaken();
    $joined = '';
    $sizes = [];
    while ($frames !== '') {
        $len = ord($frames[1]) & 0x7f;
        $total = 2 + 4 + ($len === 126 ? 2 + unpack('n', $frames, 2)[1] : $len);
        [$fin, $op, $p] = decode_client_frame(substr($frames, 0, $total));
        check($fin && $op === WebSocket::OP_BINARY, 'complete binary frame');
        $sizes[] = strlen($p);
        $joined .= $p;
        $frames = substr($frames, $total);
    }
    check_eq($sizes, [65535, 65535, 65535, 3395]);
    check($joined === $msg, 'frames join to the message');
    check_eq(WebSocket::dataFrames(''), '');
    [, $op, $p] = decode_client_frame($ws->closeFrame(1001));
    check_eq([$op, unpack('n', $p)[1], $ws->closeSent], [WebSocket::OP_CLOSE, 1001, true]);
});

rr_run('server frames', function () {
    $ws = handshaken();
    // Lengths of each size form, byte by byte
    $all = '';
    $want = '';
    foreach ([0, 5, 125, 126, 300, 65535, 65536, 70000] as $n) {
        $p = $n > 0 ? random_bytes($n) : '';
        $all .= server_frame(WebSocket::OP_BINARY, $p);
        $want .= $p;
    }
    $got = '';
    foreach (str_split($all, 997) as $piece) {
        [$d, $r] = $ws->feed($piece);
        $got .= $d;
        check_eq($r, '');
    }
    check($got === $want, 'data across frame and read boundaries');

    // A fragmented message with a ping in the middle: the ping is answered, data is joined
    $ws = handshaken();
    [$d, $r] = $ws->feed(server_frame(WebSocket::OP_BINARY, 'abc', false) . server_frame(WebSocket::OP_PING, 'pp')
        . server_frame(WebSocket::OP_CONTINUATION, 'def', false) . server_frame(WebSocket::OP_PONG, '')
        . server_frame(WebSocket::OP_CONTINUATION, 'ghi'));
    check_eq($d, 'abcdefghi');
    [, $op, $p] = decode_client_frame($r);
    check_eq([$op, $p], [WebSocket::OP_PONG, 'pp']);

    // Masked server frames are tolerated
    $ws = handshaken();
    check_eq($ws->feed(server_frame(WebSocket::OP_BINARY, 'hello world', true, "\x01\x02\x03\x04"))[0], 'hello world');

    // Close: answered once, then nothing more is read
    $ws = handshaken();
    [$d, $r] = $ws->feed(server_frame(WebSocket::OP_BINARY, 'last') . server_frame(WebSocket::OP_CLOSE, pack('n', 1000))
        . server_frame(WebSocket::OP_BINARY, 'after'));
    check_eq($d, 'last');
    check($ws->closeReceived && $ws->closeSent, 'close flags');
    check_eq(decode_client_frame($r)[1], WebSocket::OP_CLOSE);
    $ws = handshaken();
    $ws->closeFrame();
    check_eq($ws->feed(server_frame(WebSocket::OP_CLOSE, ''))[1], '', 'no second close frame');

    $bad = static function (string $bytes, string $what) {
        check_throws(ProtocolException::class, fn () => handshaken()->feed($bytes), $what);
    };
    $bad(server_frame(WebSocket::OP_TEXT, 'x'), 'text frame');
    $bad(server_frame(WebSocket::OP_CONTINUATION, 'x'), 'continuation without start');
    $bad(server_frame(WebSocket::OP_BINARY, 'x', false) . server_frame(WebSocket::OP_BINARY, 'y'), 'new message inside fragments');
    $bad("\xC2\x00", 'reserved bit');
    $bad(chr(0x83) . "\x00", 'unknown opcode');
    $bad(server_frame(WebSocket::OP_PING, 'x', false), 'fragmented ping');
    $bad(server_frame(WebSocket::OP_PING, str_repeat('x', 126)), 'long ping');
    $bad("\x82\x7f" . pack('J', 13 * 1024 * 1024), 'frame over the message limit');
    $bad("\x82\x7f\x80\x00\x00\x00\x00\x00\x00\x00", '64-bit length with the top bit set');
});

rr_test_summary();
