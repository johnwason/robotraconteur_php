<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// The base of generated object stubs. Each generated stub lists its members in RR_MEMBERS:
//   name => ['property', type, readable, writable]
//   name => ['function', return type, [param => type, ...]]
//   name => ['objref', type]        (type may be "varobject", "T[]", "T{int32}", "T{string}")
//   name => ['wire', type, readable, writable]
//   name => ['event'] | ['callback'] | ['pipe', type] | ['memory', type]   (not supported by this client)
// Request formats: robotraconteur_standards draft/object_protocol.md, ported from robotraconteur_typescript
// src/Client.ts (ServiceStub).

declare(strict_types=1);

namespace RobotRaconteur;

abstract class ServiceStub
{
    /** @var array<string, array> overridden by generated stubs */
    public const RR_MEMBERS = [];
    /** The qualified object type the stub was generated for */
    public const RR_TYPE = '';

    /** Set when the connection closes; requests through a released stub fail */
    public bool $rrReleased = false;

    public function __construct(
        private readonly ClientContext $rrContext,
        private readonly string $rrPath,
        private readonly string $rrObjectType
    ) {
    }

    public function rrContext(): ClientContext
    {
        return $this->rrContext;
    }

    public function rrPath(): string
    {
        return $this->rrPath;
    }

    /** The object type the service reported */
    public function rrObjectType(): string
    {
        return $this->rrObjectType;
    }

    private function rrMember(string $name, string $kind): array
    {
        $m = static::RR_MEMBERS[$name] ?? null;
        if ($m === null) {
            throw new MemberNotFoundException("Could not find member \"$name\" in " . static::RR_TYPE);
        }
        if ($m[0] !== $kind) {
            if (in_array($m[0], ['event', 'callback', 'pipe', 'memory'], true)) {
                throw new NotImplementedException("{$m[0]} members are not supported by the PHP client (\"$name\")");
            }
            throw new MemberNotFoundException("Could not find $kind member \"$name\" in " . static::RR_TYPE);
        }
        return $m;
    }

    private function rrRequest(int $type, string $name, array $elements = [], int $error = 0): MessageEntry
    {
        if ($this->rrReleased) {
            throw new ServiceException('Reference has been released');
        }
        $m = new MessageEntry($type, $name);
        $m->servicePath = $this->rrPath;
        $m->elements = $elements;
        $m->error = $error;
        return $this->rrContext->request($m);
    }

    private function rrPackElement(string $name, string $type, mixed $v): MessageElement
    {
        return Pack::pack($name, $type, $v, $this->rrContext->types);
    }

    private function rrUnpack(MessageElement $e, string $type): mixed
    {
        return Pack::unpack($e, $type, $this->rrContext->types);
    }

    public function rrGetProperty(string $name): mixed
    {
        $m = $this->rrMember($name, 'property');
        $ret = $this->rrRequest(MessageEntryType::PROPERTY_GET_REQ, $name);
        return $this->rrUnpack($ret->get('value'), $m[1]);
    }

    public function rrSetProperty(string $name, mixed $value): void
    {
        $m = $this->rrMember($name, 'property');
        $this->rrRequest(MessageEntryType::PROPERTY_SET_REQ, $name, [$this->rrPackElement('value', $m[1], $value)]);
    }

    /**
     * Call a function. Generator functions return a GeneratorClient.
     *
     * @param array $args in declaration order (a generator's parameter stream is not one of them)
     */
    public function rrCall(string $name, array $args): mixed
    {
        $m = $this->rrMember($name, 'function');
        $params = $m[2];
        $last_type = $params === [] ? null : end($params);
        $param_gen = $last_type !== null && str_ends_with($last_type, '{generator}');
        $ret_gen = str_ends_with($m[1], '{generator}');
        if ($param_gen) {
            array_pop($params);
        }
        if (count($args) !== count($params)) {
            throw new InvalidArgumentException("Function \"$name\" expects " . count($params) . ' parameters');
        }
        $elements = [];
        $i = 0;
        foreach ($params as $pname => $ptype) {
            $elements[] = $this->rrPackElement((string) $pname, $ptype, $args[$i++]);
        }
        $ret = $this->rrRequest(MessageEntryType::FUNCTION_CALL_REQ, $name, $elements);
        if ($ret_gen || $param_gen) {
            $index = $ret->get('index')->scalarValue();
            return new GeneratorClient(
                $this,
                $name,
                (int) $index,
                $ret_gen ? substr($m[1], 0, -11) : null,
                $param_gen ? substr((string) $last_type, 0, -11) : null
            );
        }
        if ($m[1] === 'void') {
            return null;
        }
        return $this->rrUnpack($ret->get('return'), $m[1]);
    }

    /** @internal Advance or end a generator */
    public function rrGeneratorRequest(GeneratorClient $g, array $elements, int $error = 0): MessageEntry
    {
        return $this->rrRequest(MessageEntryType::GENERATOR_NEXT_REQ, $g->memberName, $elements, $error);
    }

    /** @internal */
    public function rrPackPublic(string $name, string $type, mixed $v): MessageElement
    {
        return $this->rrPackElement($name, $type, $v);
    }

    /** @internal */
    public function rrUnpackPublic(MessageElement $e, string $type): mixed
    {
        return $this->rrUnpack($e, $type);
    }

    /** Get the stub of an objref member; $index for array ("T[]") and map ("T{int32}", "T{string}") objrefs */
    public function rrGetObjRef(string $name, int|string|null $index = null): ServiceStub
    {
        $m = $this->rrMember($name, 'objref');
        $path = $this->rrPath . '.' . $name;
        if ($index !== null) {
            $path .= '[' . self::encodeIndex((string) $index) . ']';
        }
        $declared = preg_replace('/(\[\]|\{int32\}|\{string\})$/', '', $m[1]);
        return $this->rrContext->findObjRef($path, $declared === 'varobject' ? null : $declared);
    }

    /** Encode an objref index for a service path: only ASCII letters and digits stay as they are */
    public static function encodeIndex(string $index): string
    {
        $out = '';
        for ($i = 0, $n = strlen($index); $i < $n; $i++) {
            $c = $index[$i];
            $out .= ctype_alnum($c) ? $c : '%' . str_pad(dechex(ord($c)), 2, '0', STR_PAD_LEFT);
        }
        return $out;
    }

    /** A wire member, for peek and poke */
    public function rrWire(string $name): WireClient
    {
        $m = $this->rrMember($name, 'wire');
        return new WireClient($this, $name, $m[1], (bool) $m[2], (bool) $m[3]);
    }

    /** @internal */
    public function rrWireRequest(int $type, string $name, array $elements = []): MessageEntry
    {
        return $this->rrRequest($type, $name, $elements);
    }

    // ---- object locks (ClientSessionOpReq) ----

    /** Lock this object for the user ("user") or for this client connection ("client") */
    public function rrRequestObjectLock(string $flags = 'user'): string
    {
        $op = match ($flags) {
            'user' => 'RequestObjectLock',
            'client' => 'RequestClientObjectLock',
            default => throw new InvalidArgumentException("Unknown object lock flags: $flags"),
        };
        return $this->rrContext->lockOp($this, $op);
    }

    public function rrReleaseObjectLock(): string
    {
        return $this->rrContext->lockOp($this, 'ReleaseObjectLock');
    }

    /** Take the monitor lock of this object; timeout in milliseconds (-1: wait without limit) */
    public function rrMonitorEnter(int $timeout = -1): void
    {
        $r = $this->rrContext->lockOp($this, 'MonitorEnter', [MessageElement::scalar('timeout', 'int32', $timeout)]);
        while ($r === 'Continue') {
            $r = $this->rrContext->lockOp($this, 'MonitorContinueEnter');
        }
        if ($r !== 'OK') {
            throw new ProtocolException('Unknown monitor lock return code');
        }
    }

    public function rrMonitorExit(): void
    {
        $this->rrContext->lockOp($this, 'MonitorExit');
    }

    // ---- member access by name ----

    public function __get(string $name): mixed
    {
        $m = static::RR_MEMBERS[$name] ?? null;
        return match ($m[0] ?? null) {
            'property' => $this->rrGetProperty($name),
            'wire' => $this->rrWire($name),
            'objref' => $this->rrGetObjRef($name),
            default => $this->rrMember($name, 'property'),
        };
    }

    public function __set(string $name, mixed $value): void
    {
        $this->rrSetProperty($name, $value);
    }

    public function __isset(string $name): bool
    {
        return isset(static::RR_MEMBERS[$name]);
    }

    public function __call(string $name, array $args): mixed
    {
        return $this->rrCall($name, $args);
    }
}

/** A wire member, read and written without connecting it: PeekInValue, PeekOutValue, PokeOutValue */
final class WireClient
{
    public function __construct(
        private ServiceStub $stub,
        public readonly string $memberName,
        public readonly string $type,
        public readonly bool $readable,
        public readonly bool $writable
    ) {
    }

    private function peek(int $type): WireValue
    {
        $ret = $this->stub->rrWireRequest($type, $this->memberName);
        $ts = $ret->get('packettime')->nestedList(DataTypes::STRUCTURE);
        return new WireValue(
            $this->stub->rrUnpackPublic($ret->get('packet'), $this->type),
            new TimeSpec((int) $ts->get('seconds')->scalarValue(), (int) $ts->get('nanoseconds')->scalarValue())
        );
    }

    /** The service's current value (wire in value) */
    public function peekInValue(): WireValue
    {
        if (!$this->readable) {
            throw new WriteOnlyMemberException("Wire \"{$this->memberName}\" is write only");
        }
        return $this->peek(MessageEntryType::WIRE_PEEK_IN_VALUE_REQ);
    }

    /** The value last sent to the service (wire out value) */
    public function peekOutValue(): WireValue
    {
        if (!$this->writable) {
            throw new ReadOnlyMemberException("Wire \"{$this->memberName}\" is read only");
        }
        return $this->peek(MessageEntryType::WIRE_PEEK_OUT_VALUE_REQ);
    }

    /** Send the service a value, without connecting the wire */
    public function pokeOutValue(mixed $value, ?TimeSpec $time = null): void
    {
        if (!$this->writable) {
            throw new ReadOnlyMemberException("Wire \"{$this->memberName}\" is read only");
        }
        $time ??= TimeSpec::now();
        $this->stub->rrWireRequest(MessageEntryType::WIRE_POKE_OUT_VALUE_REQ, $this->memberName, [
            MessageElement::nested('packettime', DataTypes::STRUCTURE, 'RobotRaconteur.TimeSpec', [
                MessageElement::scalar('seconds', 'int64', $time->seconds),
                MessageElement::scalar('nanoseconds', 'int32', $time->nanoseconds),
            ]),
            $this->stub->rrPackPublic('packet', $this->type, $value),
        ]);
    }
}

/** A generator returned by a generator function (GeneratorNextReq) */
final class GeneratorClient
{
    public function __construct(
        private ServiceStub $stub,
        public readonly string $memberName,
        public readonly int $index,
        public readonly ?string $returnType,
        public readonly ?string $paramType
    ) {
    }

    private function indexElement(): MessageElement
    {
        return MessageElement::scalar('index', 'int32', $this->index);
    }

    /** The next value; throws StopIterationException at the end */
    public function next(mixed $param = null): mixed
    {
        $elements = [$this->indexElement()];
        if ($this->paramType !== null) {
            $elements[] = $this->stub->rrPackPublic('parameter', $this->paramType, $param);
        }
        $ret = $this->stub->rrGeneratorRequest($this, $elements);
        if ($this->returnType === null || $this->returnType === 'void') {
            return null;
        }
        return $this->stub->rrUnpackPublic($ret->get('return'), $this->returnType);
    }

    /** Every remaining value, until the generator stops */
    public function nextAll(): array
    {
        $out = [];
        try {
            while (true) {
                $out[] = $this->next();
            }
        } catch (StopIterationException) {
        }
        return $out;
    }

    private function end(int $code, string $name): void
    {
        $this->stub->rrGeneratorRequest($this, [
            MessageElement::string('errorname', "RobotRaconteur.$name"),
            MessageElement::string('errorstring', "Generator $name"),
            $this->indexElement(),
        ], $code);
    }

    /** End the generator normally */
    public function close(): void
    {
        $this->end(MessageErrorType::STOP_ITERATION, 'StopIteration');
    }

    /** Abort the generator */
    public function abort(): void
    {
        $this->end(MessageErrorType::ABORT_OPERATION, 'AbortOperation');
    }
}

/** Connect to services */
final class RobotRaconteur
{
    /**
     * Connect to a service and return the stub of its root object. The service definitions must be generated
     * (rrphpgen) and registered: require the generated autoload.php.
     *
     * @param string $url such as "rr+tcp://192.168.1.10:2354?service=robot" or
     *   "rr+wss://example.com/robotraconteur?service=robot"
     * @param array{username?: string, credentials?: array, timeout?: float, requestTimeout?: float, registry?: TypeRegistry, ssl?: array} $options
     *   ssl: PHP stream context "ssl" options for rr+wss, such as ['cafile' => '/path/ca.pem']. The certificate and
     *   host name are verified unless these options turn it off.
     */
    public static function connect(string $url, array $options = []): ServiceStub
    {
        $ctx = new ClientContext($options['registry'] ?? TypeRegistry::default());
        if (isset($options['ssl'])) {
            $ctx->ssl = (array) $options['ssl'];
        }
        if (isset($options['requestTimeout'])) {
            $ctx->requestTimeout = (float) $options['requestTimeout'];
        }
        return $ctx->connect($url, $options['username'] ?? null, $options['credentials'] ?? null, (float) ($options['timeout'] ?? 5.0));
    }

    /** Disconnect the connection a stub belongs to */
    public static function disconnect(ServiceStub $stub): void
    {
        $stub->rrContext()->close();
    }
}
