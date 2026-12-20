<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// The TCP transport (raw rr+tcp, robotraconteur_standards draft/tcp_transport.md and
// basic_stream_protocol.md; rr+ws and rr+wss through WebSocket.php) and the client endpoint
// (draft/object_protocol.md). Synchronous: a request is sent
// and messages are read until its reply arrives. Messages that are not the reply are answered when the
// protocol needs an answer (connection tests, capability checks, callbacks), or dropped (events, wire and
// pipe packets). Ported from robotraconteur_typescript src/StreamTransport.ts and src/Client.ts.

declare(strict_types=1);

namespace RobotRaconteur;

/** The parts of a connection URL */
final class ConnectionUrl
{
    public function __construct(
        public string $scheme,
        public string $host,
        public int $port,
        public NodeID $nodeid,
        public string $nodename,
        public string $service,
        /** HTTP path of a WebSocket URL ("/" otherwise) */
        public string $path = '/'
    ) {
    }

    public function isWebSocket(): bool
    {
        return $this->scheme === 'rr+ws' || $this->scheme === 'rr+wss';
    }

    /** The Host header value: the host, with the port when it is not the scheme's default */
    public function hostHeader(): string
    {
        $host = str_contains($this->host, ':') && $this->host[0] !== '[' ? '[' . $this->host . ']' : $this->host;
        $default = $this->scheme === 'rr+wss' ? 443 : 80;
        return $this->port === $default ? $host : "$host:{$this->port}";
    }

    private static function urlError(): ConnectionException
    {
        return new ConnectionException('Invalid connection URL');
    }

    private static function urlNodeID(string $s): NodeID
    {
        try {
            return new NodeID($s);
        } catch (RobotRaconteurException) {
            throw self::urlError();
        }
    }

    /** Parse a connection URL (port of robotraconteur_typescript src/Transport.ts parseConnectionUrl) */
    public static function parse(string $url): self
    {
        if (!preg_match('~^([^:\s]+)://(?:((?:\[[A-Fa-f0-9:]+(?:%\w*)?\])|(?:[^\[\]:/?\s]+))(?::([^:/?\s]+))?|/)(?:/([^?\s]*))?\??(\S*)$~', $url, $m)) {
            throw self::urlError();
        }
        $scheme = $m[1];
        $host = $m[2] ?? '';
        if (in_array($scheme, ['rrs+tcp', 'rrs+ws', 'rrs+wss'], true)) {
            throw new ConnectionException("Unsupported transport \"$scheme\": Robot Raconteur TLS is not supported; use rr+wss for TLS");
        }
        if (!in_array($scheme, ['rr+tcp', 'tcp', 'rr+ws', 'rr+wss'], true)) {
            throw new ConnectionException("Unsupported transport \"$scheme\": this client supports rr+tcp, rr+ws and rr+wss");
        }
        if ($host === '') {
            throw self::urlError();
        }
        $port = ['rr+ws' => 80, 'rr+wss' => 443][$scheme] ?? 48653;
        if (($m[3] ?? '') !== '') {
            if (!preg_match('/^\d{1,5}$/', $m[3]) || (int) $m[3] > 65535) {
                throw self::urlError();
            }
            $port = (int) $m[3];
        }
        $path = $m[4] ?? '';
        $query = $m[5] ?? '';

        if ($scheme === 'tcp') {
            $parts = array_values(array_filter(explode('/', $path), static fn ($x) => $x !== ''));
            if ($query !== '' || count($parts) !== 2) {
                throw self::urlError();
            }
            $is_id = preg_match('/[{\[]/', $parts[0]) === 1;
            return new self($scheme, $host, $port, $is_id ? self::urlNodeID($parts[0]) : NodeID::any(),
                $is_id ? '' : $parts[0], $parts[1]);
        }
        $ws = $scheme === 'rr+ws' || $scheme === 'rr+wss';
        if ($path !== '' && (!$ws || !preg_match('#^[A-Za-z0-9._~!$&\'()*+,;=:@%/-]*$#', $path))) {
            throw self::urlError();
        }
        $params = [];
        foreach (explode('&', $query) as $q) {
            if ($q === '') {
                continue;
            }
            $kv = explode('=', $q);
            if (count($kv) !== 2 || $kv[0] === '' || $kv[1] === '' || preg_match('/%(?![0-9A-Fa-f]{2})/', $kv[1])) {
                throw self::urlError();
            }
            $params[$kv[0]] = rawurldecode($kv[1]);
        }
        $service = $params['service'] ?? '';
        if (trim($service) === '') {
            throw self::urlError();
        }
        $nodename = $params['nodename'] ?? '';
        if ($nodename !== '' && !preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]*$/', $nodename)) {
            throw self::urlError();
        }
        $nodeid = isset($params['nodeid']) ? self::urlNodeID($params['nodeid']) : NodeID::any();
        return new self($scheme, $host, $port, $nodeid, $nodename, $service, '/' . $path);
    }
}

/** One TCP connection carrying Robot Raconteur messages */
final class TcpConnection
{
    /** Largest message accepted, as the core's default */
    public const MAX_MESSAGE_SIZE = 12 * 1024 * 1024;

    /** @var resource|null */
    private $sock;
    private string $buf = '';
    /** Set for rr+ws and rr+wss */
    private ?WebSocket $ws = null;
    public NodeID $remoteNodeID;
    public string $remoteNodeName = '';
    public bool $useCombinedConnection = false;

    private function __construct()
    {
        $this->remoteNodeID = NodeID::any();
    }

    /**
     * Connect, and for rr+ws and rr+wss do the WebSocket upgrade, then CreateConnection.
     *
     * @param array<string, mixed> $ssl stream context "ssl" options for rr+wss (such as cafile); the peer is
     *   verified unless these turn it off
     */
    public static function open(ConnectionUrl $u, NodeID $localNodeID, float $timeout, array $ssl = []): self
    {
        $c = new self();
        $deadline = microtime(true) + $timeout;
        $host = str_contains($u->host, ':') && $u->host[0] !== '[' ? '[' . $u->host . ']' : $u->host;
        $opts = ['socket' => ['tcp_nodelay' => true]];
        $transport = 'tcp';
        if ($u->scheme === 'rr+wss') {
            $transport = 'tls';
            $opts['ssl'] = $ssl + [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'peer_name' => trim($u->host, '[]'),
                'SNI_enabled' => true,
            ];
        }
        $errno = 0;
        $errstr = '';
        // TLS failures are reported only as warnings, the cause ("certificate verify failed") in an early one
        $warnings = [];
        set_error_handler(static function (int $no, string $msg) use (&$warnings): bool {
            $warnings[] = preg_replace('/^stream_socket_client\(\): /', '', $msg);
            return true;
        });
        try {
            $s = stream_socket_client("$transport://$host:{$u->port}", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT,
                stream_context_create($opts));
        } finally {
            restore_error_handler();
        }
        if ($s === false) {
            $why = array_values(array_unique(array_filter([...$warnings, $errstr], static fn ($w) => $w !== '' && !str_contains($w, 'Unknown error'))));
            throw new ConnectionException("Could not connect to $host:{$u->port}: " . ($why ? implode('; ', $why) : 'unknown error'));
        }
        stream_set_blocking($s, false);
        $c->sock = $s;
        try {
            if ($u->isWebSocket()) {
                $c->webSocketHandshake($u, $deadline);
            }
            $c->createConnection($u, $localNodeID, $deadline);
        } catch (\Throwable $e) {
            $c->close();
            throw $e;
        }
        return $c;
    }

    private function webSocketHandshake(ConnectionUrl $u, float $deadline): void
    {
        $ws = new WebSocket();
        $this->writeRaw($ws->handshakeRequest($u->hostHeader(), $u->path), $deadline);
        while (true) {
            $chunk = $this->readRaw($deadline);
            $rest = $ws->feedHandshake($chunk);
            if ($rest !== null) {
                break;
            }
        }
        $this->ws = $ws;
        if ($rest !== '') {
            $this->takeWebSocketBytes($rest, $deadline);
        }
    }

    /** The CreateConnection stream operation (StreamTransport.ts createConnection; core ASIOStreamBaseTransport) */
    private function createConnection(ConnectionUrl $u, NodeID $localNodeID, float $deadline): void
    {
        $m = new Message();
        $m->header->senderNodeID = $localNodeID;
        $m->header->receiverNodeID = $u->nodeid;
        $m->header->receiverNodeName = $u->nodename;
        $e = new MessageEntry(MessageEntryType::STREAM_OP, 'CreateConnection');
        // Message Version 4 is not offered, so the service keeps to Message Version 2
        $caps = TransportCapability::MESSAGE2_BASIC_PAGE | TransportCapability::MESSAGE2_BASIC_ENABLE
            | TransportCapability::MESSAGE2_BASIC_CONNECT_COMBINED;
        $e->add(new MessageElement('capabilities', DataTypes::UINT32, Numeric::pack('uint32', [$caps])));
        $m->entries[] = $e;
        $this->send($m, $deadline);

        while (true) {
            $r = $this->receive($deadline);
            if (count($r->entries) === 1 && $r->entries[0]->entryType === MessageEntryType::STREAM_OP_RET) {
                break;
            }
            $this->answerTransportMessage($r, $localNodeID);
        }
        $re = $r->entries[0];
        if ($re->error !== 0 && $re->error !== MessageErrorType::PROTOCOL_ERROR) {
            throw Errors::create(
                $re->error,
                $re->find('errorname')?->stringValue() ?? 'RobotRaconteur.ConnectionError',
                $re->find('errorstring')?->stringValue() ?? 'Could not create connection'
            );
        }
        if (($u->nodename !== '' && $u->nodename !== $r->header->senderNodeName)
            || (!$u->nodeid->isAny() && !$u->nodeid->equals($r->header->senderNodeID))) {
            throw new ConnectionException('Invalid node connection');
        }
        $caps_ret = $re->find('capabilities');
        if ($caps_ret !== null && $caps_ret->type === DataTypes::UINT32) {
            foreach ($caps_ret->numbers() as $cap) {
                if (($cap & TransportCapability::PAGE_MASK) === TransportCapability::MESSAGE2_BASIC_PAGE) {
                    $this->useCombinedConnection = ($cap & TransportCapability::MESSAGE2_BASIC_CONNECT_COMBINED) !== 0;
                }
            }
        }
        $this->remoteNodeID = $r->header->senderNodeID;
        $this->remoteNodeName = $r->header->senderNodeName;
    }

    /**
     * Answer a transport-level message (connection test, stream capability check). Returns true if it was
     * one, so the caller does not route it.
     */
    public function answerTransportMessage(Message $m, NodeID $localNodeID): bool
    {
        if (count($m->entries) !== 1) {
            return false;
        }
        $e = $m->entries[0];
        switch ($e->entryType) {
            case MessageEntryType::CONNECTION_TEST:
                $r = new MessageEntry(MessageEntryType::CONNECTION_TEST_RET);
                break;
            case MessageEntryType::STREAM_CHECK_CAPABILITY:
                $r = new MessageEntry(MessageEntryType::STREAM_CHECK_CAPABILITY_RET, $e->memberName);
                $r->add(new MessageElement('return', DataTypes::UINT32, Numeric::pack('uint32', [0])));
                break;
            case MessageEntryType::CONNECTION_TEST_RET:
            case MessageEntryType::STREAM_OP:
            case MessageEntryType::STREAM_OP_RET:
                return true;
            default:
                return false;
        }
        $rm = new Message();
        $rm->header->senderNodeID = $localNodeID;
        $rm->header->receiverNodeID = $m->header->senderNodeID;
        $rm->entries[] = $r;
        $this->send($rm, microtime(true) + 5);
        return true;
    }

    public function isOpen(): bool
    {
        return $this->sock !== null;
    }

    public function send(Message $m, float $deadline): void
    {
        if ($this->sock === null) {
            throw new ConnectionException('Transport connection closed');
        }
        $data = $m->serialize();
        if (strlen($data) > self::MAX_MESSAGE_SIZE - 100) {
            throw new ProtocolException('Message larger than maximum message size');
        }
        if ($this->ws !== null) {
            $data = WebSocket::dataFrames($data);
        }
        $this->writeRaw($data, $deadline);
    }

    private function writeRaw(string $data, float $deadline): void
    {
        if ($this->sock === null) {
            throw new ConnectionException('Transport connection closed');
        }
        while ($data !== '') {
            $n = @fwrite($this->sock, $data);
            if ($n === false) {
                $this->close();
                throw new ConnectionException('Transport connection closed');
            }
            if ($n > 0) {
                $data = substr($data, $n);
                continue;
            }
            $this->wait(false, $deadline);
        }
    }

    /** Wait until the socket can be read (or written), or throw at the deadline */
    private function wait(bool $read, float $deadline): void
    {
        $left = $deadline - microtime(true);
        if ($left <= 0) {
            throw new RequestTimeoutException('Request timed out');
        }
        $r = $read ? [$this->sock] : null;
        $w = $read ? null : [$this->sock];
        $x = null;
        $sec = (int) floor($left);
        $n = @stream_select($r, $w, $x, $sec, (int) (($left - $sec) * 1e6));
        if ($n === false) {
            $this->close();
            throw new ConnectionException('Transport connection failed');
        }
        if ($n === 0 && microtime(true) >= $deadline) {
            throw new RequestTimeoutException('Request timed out');
        }
    }

    /** Read the next complete message, or throw RequestTimeoutException at the deadline */
    public function receive(float $deadline): Message
    {
        while (true) {
            if (strlen($this->buf) >= 8) {
                if (substr($this->buf, 0, 4) !== 'RRAC') {
                    $this->close();
                    throw new ProtocolException('Invalid message magic');
                }
                $size = unpack('V', $this->buf, 4)[1];
                if ($size < 16 || $size > self::MAX_MESSAGE_SIZE) {
                    $this->close();
                    throw new ProtocolException('Invalid message size');
                }
                if (strlen($this->buf) >= $size) {
                    $data = substr($this->buf, 0, $size);
                    $this->buf = (string) substr($this->buf, $size);
                    try {
                        return Message::deserialize($data);
                    } catch (RobotRaconteurException $e) {
                        $this->close();
                        throw $e;
                    }
                }
            }
            if ($this->ws !== null && $this->ws->closeReceived) {
                $this->close();
                throw new ConnectionException('Transport connection closed by the service');
            }
            $chunk = $this->readRaw($deadline);
            if ($this->ws !== null) {
                $this->takeWebSocketBytes($chunk, $deadline);
            } else {
                $this->buf .= $chunk;
            }
        }
    }

    /** Decode WebSocket frames into the message buffer, and send what the frames need in reply */
    private function takeWebSocketBytes(string $chunk, float $deadline): void
    {
        try {
            [$data, $replies] = $this->ws->feed($chunk);
        } catch (RobotRaconteurException $e) {
            $this->close();
            throw $e;
        }
        $this->buf .= $data;
        if ($replies !== '') {
            try {
                $this->writeRaw($replies, max($deadline, microtime(true) + 1.0));
            } catch (ConnectionException) {
                // The service may close before our close reply; any unread data is still in the buffer
            }
        }
    }

    /** Read what bytes are available, waiting until some are, or throw at the deadline */
    private function readRaw(float $deadline): string
    {
        while (true) {
            if ($this->sock === null) {
                throw new ConnectionException('Transport connection closed');
            }
            $chunk = @fread($this->sock, 65536);
            if ($chunk === false || ($chunk === '' && feof($this->sock))) {
                $this->close();
                throw new ConnectionException('Transport connection closed');
            }
            if ($chunk !== '') {
                return $chunk;
            }
            $this->wait(true, $deadline);
        }
    }

    public function close(): void
    {
        if ($this->sock !== null) {
            if ($this->ws !== null && !$this->ws->closeSent && !$this->ws->closeReceived) {
                // Best effort: a close frame, then the socket
                @fwrite($this->sock, $this->ws->closeFrame(1000));
            }
            @fclose($this->sock);
            $this->sock = null;
        }
        $this->buf = '';
    }
}

/**
 * A connection to one service. Created by RobotRaconteur::connect, which returns the root object's stub;
 * reach this with $stub->rrContext().
 */
final class ClientContext
{
    public const CLIENT_VERSION = '1.4.0';

    public readonly NodeID $nodeID;
    public readonly int $localEndpoint;
    public int $remoteEndpoint = 0;
    public NodeID $remoteNodeID;
    public string $remoteNodeName = '';
    public string $serviceName = '';
    /** @var array<string, mixed> service attributes from the connect reply */
    public array $attributes = [];
    /** Request timeout in seconds */
    public float $requestTimeout = 15.0;
    /** @var array<string, mixed> TLS stream context options for rr+wss (RobotRaconteur::connect option "ssl") */
    public array $ssl = [];

    private ?TcpConnection $conn = null;
    private int $requestNumber = 0;
    private int $messageNumber = 0;
    /** @var \WeakReference<ServiceStub>[] */
    private array $stubs = [];

    public function __construct(public readonly TypeRegistry $types)
    {
        $this->nodeID = NodeID::newUnique();
        $this->localEndpoint = random_int(1, 0xffffffff);
        $this->remoteNodeID = NodeID::any();
    }

    /** Connect and return the stub of the service's root object */
    public function connect(string $url, ?string $username, ?array $credentials, float $timeout): ServiceStub
    {
        $u = ConnectionUrl::parse($url);
        $this->serviceName = $u->service;
        $this->remoteNodeID = $u->nodeid;
        $this->remoteNodeName = $u->nodename;
        $this->conn = TcpConnection::open($u, $this->nodeID, $timeout, $this->ssl);
        try {
            $type = $this->conn->useCombinedConnection
                ? $this->connectCombined($username, $credentials, $timeout)
                : $this->connectSeparate($username, $credentials, $timeout);
            return $this->stubFor($this->serviceName, $type, null);
        } catch (\Throwable $e) {
            $this->shutdown();
            throw $e;
        }
    }

    private function newEntry(int $type, string $member = ''): MessageEntry
    {
        $e = new MessageEntry($type, $member);
        $e->servicePath = $this->serviceName;
        return $e;
    }

    /**
     * ConnectClientCombined without service definitions: the generated code already has them
     * (robotraconteur_standards draft/object_protocol.md; the core reads "returnservicedefs",
     * RobotRaconteurNode.cpp)
     */
    private function connectCombined(?string $username, ?array $credentials, float $timeout): string
    {
        $e = $this->newEntry(MessageEntryType::CONNECT_CLIENT_COMBINED);
        $e->add(MessageElement::string('clientversion', self::CLIENT_VERSION));
        $e->add(MessageElement::string('returnservicedefs', 'false'));
        if ($username !== null && $username !== '') {
            $e->add(MessageElement::string('username', $username));
        }
        if ($credentials !== null) {
            $e->add(Pack::pack('credentials', 'varvalue{string}', $credentials, $this->types));
        }
        $ret = $this->request($e, $timeout);
        $type = $ret->get('objecttype')->stringValue();
        if ($type === '') {
            throw new ObjectNotFoundException('Could not find object type');
        }
        $a = $ret->find('attributes');
        if ($a !== null) {
            $this->attributes = Pack::unpack($a, 'varvalue{string}', $this->types) ?? [];
        }
        return $type;
    }

    /** For services without ConnectClientCombined: ObjectTypeName, ConnectClient, AuthenticateUser */
    private function connectSeparate(?string $username, ?array $credentials, float $timeout): string
    {
        $e = $this->newEntry(MessageEntryType::OBJECT_TYPE_NAME);
        $e->add(MessageElement::string('clientversion', self::CLIENT_VERSION));
        $type = $this->request($e, $timeout)->get('objecttype')->stringValue();
        if ($type === '') {
            throw new ObjectNotFoundException('Could not find object type');
        }
        $this->request($this->newEntry(MessageEntryType::CONNECT_CLIENT, 'registerclient'), $timeout);
        if ($username !== null && $username !== '') {
            $a = $this->newEntry(MessageEntryType::CLIENT_SESSION_OP_REQ, 'AuthenticateUser');
            $a->add(MessageElement::string('username', $username));
            if ($credentials !== null) {
                $a->add(Pack::pack('credentials', 'varvalue{string}', $credentials, $this->types));
            }
            $this->request($a, $timeout);
        }
        return $type;
    }

    /** The stub of an object, by its path and type. $declared: the objref's declared type, a fallback */
    public function stubFor(string $path, string $type, ?string $declared): ServiceStub
    {
        $t = $this->types->find($type);
        if ($t === null || $t[0] !== 'object') {
            $t = $declared !== null ? $this->types->find($declared) : null;
            if ($t === null || $t[0] !== 'object') {
                throw new ServiceException("No generated stub for object type $type; generate and register its service definition");
            }
        }
        $class = $t[1];
        $stub = new $class($this, $path, $type);
        // Weakly, so the connection closes when the last stub is freed
        $this->stubs[] = \WeakReference::create($stub);
        if (count($this->stubs) > 64) {
            $this->stubs = array_values(array_filter($this->stubs, static fn ($w) => $w->get() !== null));
        }
        return $stub;
    }

    /**
     * The stub of an objref path. The service is asked for the object's type each time (ObjectTypeName), since
     * the object at a path can change after the service releases it.
     */
    public function findObjRef(string $path, ?string $declared): ServiceStub
    {
        $e = new MessageEntry(MessageEntryType::OBJECT_TYPE_NAME);
        $e->servicePath = $path;
        $e->add(MessageElement::string('clientversion', self::CLIENT_VERSION));
        $type = $this->request($e)->get('objecttype')->stringValue();
        if ($type === '') {
            throw new ObjectNotFoundException('Object type was not returned');
        }
        return $this->stubFor($path, $type, $declared);
    }

    /** Mark the stubs of a released path, and of the objects under it, released */
    private function releasePath(string $path): void
    {
        foreach ($this->stubs as $w) {
            $stub = $w->get();
            if ($stub !== null && ($stub->rrPath() === $path || str_starts_with($stub->rrPath(), $path . '.'))) {
                $stub->rrReleased = true;
            }
        }
    }

    public function isConnected(): bool
    {
        return $this->conn !== null && $this->conn->isOpen();
    }

    private function newMessage(MessageEntry $e): Message
    {
        $m = new Message();
        $m->entries[] = $e;
        $h = $m->header;
        if ($e->entryType <= 500) {
            $h->receiverNodeName = $this->remoteNodeName;
        }
        $h->senderEndpoint = $this->localEndpoint;
        $h->receiverEndpoint = $this->remoteEndpoint;
        $h->senderNodeID = $this->nodeID;
        $h->receiverNodeID = $this->remoteNodeID;
        $h->messageID = $this->messageNumber;
        $this->messageNumber = ($this->messageNumber + 1) & 0xffff;
        return $m;
    }

    private function connOrThrow(): TcpConnection
    {
        if ($this->conn === null || !$this->conn->isOpen()) {
            throw new ConnectionException('Client has been disconnected');
        }
        return $this->conn;
    }

    /** Send an entry without waiting for an answer */
    public function sendEntry(MessageEntry $e): void
    {
        $this->connOrThrow()->send($this->newMessage($e), microtime(true) + $this->requestTimeout);
    }

    /** Send a request and read messages until its reply; throws the reply's error */
    public function request(MessageEntry $e, ?float $timeout = null): MessageEntry
    {
        $conn = $this->connOrThrow();
        $this->requestNumber = $this->requestNumber >= 0xffffffff ? 1 : $this->requestNumber + 1;
        $id = $this->requestNumber;
        $e->requestID = $id;
        $deadline = microtime(true) + ($timeout ?? $this->requestTimeout);
        $conn->send($this->newMessage($e), $deadline);

        $want = $e->entryType + 1;
        while (true) {
            try {
                $m = $conn->receive($deadline);
            } catch (ConnectionException $ex) {
                $this->shutdown();
                throw $ex;
            }
            if ($conn->answerTransportMessage($m, $this->nodeID)) {
                continue;
            }
            $first = $m->entries[0] ?? null;
            if ($first !== null && $this->remoteEndpoint === 0
                && ($first->entryType === MessageEntryType::CONNECT_CLIENT_RET
                    || $first->entryType === MessageEntryType::CONNECT_CLIENT_COMBINED_RET)
                && ($this->remoteNodeID->isAny() || $this->remoteNodeID->equals($m->header->senderNodeID))) {
                // The service's identity, from the first connect reply
                $this->remoteEndpoint = $m->header->senderEndpoint;
                $this->remoteNodeID = $m->header->senderNodeID;
                $this->remoteNodeName = $m->header->senderNodeName;
            }
            $reply = null;
            foreach ($m->entries as $r) {
                if ($r->error === 5 /* InvalidEndpoint */) {
                    $this->shutdown();
                    throw new InvalidEndpointException('Invalid endpoint: the service closed the connection');
                }
                switch ($r->entryType) {
                    case MessageEntryType::SERVICE_PATH_RELEASED_REQ:
                        $this->releasePath($r->servicePath);
                        continue 2;
                    case MessageEntryType::SERVICE_CLOSED:
                        $this->shutdown();
                        throw new ConnectionException('Service closed');
                    case MessageEntryType::ENDPOINT_CHECK_CAPABILITY:
                        $a = new MessageEntry(MessageEntryType::ENDPOINT_CHECK_CAPABILITY_RET, $r->memberName);
                        $a->requestID = $r->requestID;
                        $a->add(new MessageElement('return', DataTypes::UINT32, Numeric::pack('uint32', [0])));
                        $this->sendEntry($a);
                        continue 2;
                    case MessageEntryType::CALLBACK_CALL_REQ:
                        $this->sendEntry($this->callbackNotSupported($r));
                        continue 2;
                }
                if ($r->entryType === $want && $r->requestID === $id) {
                    $reply = $r;
                }
                // Other replies (late ones for timed out requests), events and stream packets are dropped
            }
            if ($reply !== null) {
                if ($reply->error !== 0) {
                    throw $this->entryToError($reply);
                }
                return $reply;
            }
        }
    }

    private function callbackNotSupported(MessageEntry $r): MessageEntry
    {
        $a = new MessageEntry(MessageEntryType::CALLBACK_CALL_RET, $r->memberName);
        $a->servicePath = $r->servicePath;
        $a->requestID = $r->requestID;
        $a->error = MessageErrorType::INVALID_OPERATION;
        $a->add(MessageElement::string('errorname', 'RobotRaconteur.InvalidOperation'));
        $a->add(MessageElement::string('errorstring', 'Callbacks are not supported by the PHP client'));
        return $a;
    }

    public function entryToError(MessageEntry $e): RobotRaconteurException
    {
        $param = null;
        $p = $e->find('errorparam');
        if ($p !== null) {
            try {
                $param = Pack::unpack($p, 'varvalue', $this->types);
            } catch (RobotRaconteurException) {
                $param = null;
            }
        }
        return Errors::create(
            $e->error,
            $e->find('errorname')?->stringValue() ?? 'RobotRaconteur.RemoteError',
            $e->find('errorstring')?->stringValue() ?? '',
            $e->find('errorsubname')?->stringValue() ?? '',
            $param,
            $this->types->exceptions
        );
    }

    /** Disconnect from the service (DisconnectClient) and close the connection */
    public function close(float $timeout = 2.0): void
    {
        if ($this->conn === null) {
            return;
        }
        if ($this->conn->isOpen() && $this->remoteEndpoint !== 0) {
            try {
                $e = new MessageEntry(MessageEntryType::DISCONNECT_CLIENT);
                $e->add(MessageElement::string('servicename', $this->serviceName));
                $this->request($e, $timeout);
            } catch (RobotRaconteurException) {
                // The connection is closed regardless
            }
        }
        $this->shutdown();
    }

    private function shutdown(): void
    {
        $this->conn?->close();
        $this->conn = null;
        foreach ($this->stubs as $w) {
            $stub = $w->get();
            if ($stub !== null) {
                $stub->rrReleased = true;
            }
        }
        $this->stubs = [];
    }

    /**
     * Object lock operations (core ClientContext::RequestObjectLock, ReleaseObjectLock, MonitorEnter,
     * MonitorExit; ClientSessionOpReq)
     */
    public function lockOp(ServiceStub $stub, string $op, array $elements = []): string
    {
        $m = new MessageEntry(MessageEntryType::CLIENT_SESSION_OP_REQ, $op);
        $m->servicePath = $stub->rrPath();
        $m->elements = $elements;
        return $this->request($m)->find('return')?->stringValue() ?? '';
    }

    public function __destruct()
    {
        $this->close(1.0);
    }
}
