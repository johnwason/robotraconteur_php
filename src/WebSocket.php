<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// WebSocket client framing (RFC 6455) for rr+ws and rr+wss. Robot Raconteur carries its byte stream in binary
// frames with the subprotocol "robotraconteur.robotraconteur.com"; message boundaries need not match frame
// boundaries (core RobotRaconteurCore/src/websocket_stream.hpp). The service can be the core's TCP port, which
// also accepts WebSocket upgrades, or a web server that hosts Robot Raconteur at a path (such as ASP.NET).

declare(strict_types=1);

namespace RobotRaconteur;

/** The client side of a WebSocket: handshake request and response, frame encoding and decoding */
final class WebSocket
{
    public const PROTOCOL = 'robotraconteur.robotraconteur.com';
    private const GUID = '258EAFA5-E914-47DA-95CA-C5AB0DC85B11';
    /** Largest handshake response accepted */
    public const MAX_HANDSHAKE = 16384;

    public const OP_CONTINUATION = 0x0;
    public const OP_TEXT = 0x1;
    public const OP_BINARY = 0x2;
    public const OP_CLOSE = 0x8;
    public const OP_PING = 0x9;
    public const OP_PONG = 0xA;

    private string $key;
    private string $in = '';
    private bool $handshakeDone = false;
    /** The service sent a close frame */
    public bool $closeReceived = false;
    /** We sent a close frame */
    public bool $closeSent = false;
    /** Opcode of the data message being received in fragments, or null */
    private ?int $fragmentOpcode = null;

    public function __construct(private int $maxFrame = TcpConnection::MAX_MESSAGE_SIZE)
    {
        $this->key = base64_encode(random_bytes(16));
    }

    /** The HTTP upgrade request for a path on a host ("host" or "host:port", as the Host header) */
    public function handshakeRequest(string $hostHeader, string $path): string
    {
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        if (preg_match('/[\x00-\x20\x7f]/', $path . $hostHeader)) {
            throw new ConnectionException('Invalid WebSocket URL');
        }
        return "GET $path HTTP/1.1\r\n"
            . "Host: $hostHeader\r\n"
            . "Upgrade: websocket\r\n"
            . "Connection: Upgrade\r\n"
            . "Sec-WebSocket-Key: {$this->key}\r\n"
            . 'Sec-WebSocket-Protocol: ' . self::PROTOCOL . "\r\n"
            . "Sec-WebSocket-Version: 13\r\n"
            . 'User-Agent: RobotRaconteurPHP/' . ClientContext::CLIENT_VERSION . "\r\n"
            . "\r\n";
    }

    public function expectedAccept(): string
    {
        return base64_encode(sha1($this->key . self::GUID, true));
    }

    /**
     * Feed bytes of the handshake response. Returns null until the headers are complete, then the bytes after
     * them (the start of the frame stream). Throws ConnectionException if the server refuses the upgrade.
     */
    public function feedHandshake(string $data): ?string
    {
        $this->in .= $data;
        $end = strpos($this->in, "\r\n\r\n");
        if ($end === false) {
            if (strlen($this->in) > self::MAX_HANDSHAKE) {
                throw new ConnectionException('WebSocket handshake response too long');
            }
            return null;
        }
        $head = substr($this->in, 0, $end);
        $rest = (string) substr($this->in, $end + 4);
        $this->in = '';
        $lines = explode("\r\n", $head);
        $status = array_shift($lines);
        if (!preg_match('~^HTTP/1\.1\s+(\d{3})(?:\s+(.*))?$~', $status, $m)) {
            throw new ConnectionException('WebSocket upgrade failed: invalid HTTP response');
        }
        $headers = [];
        foreach ($lines as $line) {
            $i = strpos($line, ':');
            if ($i === false) {
                throw new ConnectionException('WebSocket upgrade failed: invalid HTTP header');
            }
            $name = strtolower(trim(substr($line, 0, $i)));
            $value = trim(substr($line, $i + 1));
            $headers[$name] = isset($headers[$name]) ? $headers[$name] . ', ' . $value : $value;
        }
        if ($m[1] !== '101') {
            $msg = "WebSocket upgrade refused: HTTP {$m[1]}" . (($m[2] ?? '') !== '' ? " {$m[2]}" : '');
            if (isset($headers['location'])) {
                $msg .= " (redirect to {$headers['location']})";
            }
            throw new ConnectionException($msg);
        }
        $tokens = static fn (string $v) => array_map('trim', explode(',', strtolower($v)));
        if (!in_array('websocket', $tokens($headers['upgrade'] ?? ''), true)
            || !in_array('upgrade', $tokens($headers['connection'] ?? ''), true)) {
            throw new ConnectionException('WebSocket upgrade failed: missing Upgrade or Connection header');
        }
        if (($headers['sec-websocket-accept'] ?? '') !== $this->expectedAccept()) {
            throw new ConnectionException('WebSocket upgrade failed: wrong Sec-WebSocket-Accept');
        }
        // As the core: a protocol header, if present, must be ours
        if (isset($headers['sec-websocket-protocol']) && strtolower($headers['sec-websocket-protocol']) !== self::PROTOCOL) {
            throw new ConnectionException('WebSocket upgrade failed: the server chose subprotocol ' . $headers['sec-websocket-protocol']);
        }
        $this->handshakeDone = true;
        return $rest;
    }

    /** Largest data frame sent: the spec allows 64 KB per frame; the core clips at the 16-bit length */
    public const MAX_SEND_FRAME = 65535;

    /**
     * Data as masked binary frames of at most MAX_SEND_FRAME bytes, each complete (FIN set), as the core sends
     * them (websocket_stream.hpp async_write_message; standards draft tcp_transport.md, WebSocket framing)
     */
    public static function dataFrames(string $data): string
    {
        $out = '';
        if ($data === '') {
            return $out; // str_split('') is [''] before PHP 8.2
        }
        foreach (str_split($data, self::MAX_SEND_FRAME) as $chunk) {
            $out .= self::frame(self::OP_BINARY, $chunk);
        }
        return $out;
    }

    /** A masked client frame */
    public static function frame(int $opcode, string $payload, bool $fin = true): string
    {
        $n = strlen($payload);
        $h = chr(($fin ? 0x80 : 0) | $opcode);
        if ($n < 126) {
            $h .= chr(0x80 | $n);
        } elseif ($n < 65536) {
            $h .= chr(0x80 | 126) . pack('n', $n);
        } else {
            $h .= chr(0x80 | 127) . pack('J', $n);
        }
        $mask = random_bytes(4);
        return $h . $mask . self::mask($payload, $mask);
    }

    private static function mask(string $data, string $mask): string
    {
        $n = strlen($data);
        if ($n === 0) {
            return '';
        }
        return $data ^ substr(str_repeat($mask, intdiv($n, 4) + 1), 0, $n);
    }

    public function closeFrame(int $code = 1000): string
    {
        $this->closeSent = true;
        return self::frame(self::OP_CLOSE, pack('n', $code));
    }

    /**
     * Feed received bytes. Returns [data, replies]: the payload bytes of data frames in order, and frames to send
     * back (pongs, and a close reply). After a close frame from the service, closeReceived is set.
     *
     * @return array{0: string, 1: string}
     */
    public function feed(string $bytes): array
    {
        if (!$this->handshakeDone) {
            throw new \LogicException('WebSocket handshake not done');
        }
        $this->in .= $bytes;
        $data = '';
        $replies = '';
        while (!$this->closeReceived) {
            $n = strlen($this->in);
            if ($n < 2) {
                break;
            }
            $b0 = ord($this->in[0]);
            $b1 = ord($this->in[1]);
            if (($b0 & 0x70) !== 0) {
                throw new ProtocolException('WebSocket frame with reserved bits set');
            }
            $opcode = $b0 & 0x0f;
            $fin = ($b0 & 0x80) !== 0;
            $masked = ($b1 & 0x80) !== 0;
            $len = $b1 & 0x7f;
            $pos = 2;
            if ($len === 126) {
                if ($n < 4) {
                    break;
                }
                $len = unpack('n', $this->in, 2)[1];
                $pos = 4;
            } elseif ($len === 127) {
                if ($n < 10) {
                    break;
                }
                $len = unpack('J', $this->in, 2)[1];
                $pos = 10;
                if ($len < 0) {
                    throw new ProtocolException('WebSocket frame too large');
                }
            }
            if ($len > $this->maxFrame) {
                throw new ProtocolException('WebSocket frame too large');
            }
            $maskKey = '';
            if ($masked) {
                // Servers must not mask; tolerated, as payload is still recoverable
                if ($n < $pos + 4) {
                    break;
                }
                $maskKey = substr($this->in, $pos, 4);
                $pos += 4;
            }
            if ($n < $pos + $len) {
                break;
            }
            $payload = (string) substr($this->in, $pos, $len);
            $this->in = (string) substr($this->in, $pos + $len);
            if ($masked) {
                $payload = self::mask($payload, $maskKey);
            }
            switch ($opcode) {
                case self::OP_BINARY:
                case self::OP_TEXT:
                    if ($this->fragmentOpcode !== null) {
                        throw new ProtocolException('WebSocket data frame inside a fragmented message');
                    }
                    if ($opcode === self::OP_TEXT) {
                        throw new ProtocolException('WebSocket text frame (Robot Raconteur uses binary frames)');
                    }
                    if (!$fin) {
                        $this->fragmentOpcode = $opcode;
                    }
                    $data .= $payload;
                    break;
                case self::OP_CONTINUATION:
                    if ($this->fragmentOpcode === null) {
                        throw new ProtocolException('WebSocket continuation frame without a message');
                    }
                    if ($fin) {
                        $this->fragmentOpcode = null;
                    }
                    $data .= $payload;
                    break;
                case self::OP_PING:
                    if (!$fin || $len > 125) {
                        throw new ProtocolException('Invalid WebSocket ping frame');
                    }
                    $replies .= self::frame(self::OP_PONG, $payload);
                    break;
                case self::OP_PONG:
                    break;
                case self::OP_CLOSE:
                    $this->closeReceived = true;
                    if (!$this->closeSent) {
                        $replies .= $this->closeFrame(1000);
                    }
                    break;
                default:
                    throw new ProtocolException("WebSocket frame with unknown opcode $opcode");
            }
        }
        return [$data, $replies];
    }
}
