<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Exceptions, one per core exception type (RobotRaconteurCore/include/RobotRaconteur/Error.h). Generated
// exception types of a service definition extend RobotRaconteurRemoteException.

declare(strict_types=1);

namespace RobotRaconteur;

/** The base of every Robot Raconteur error */
class RobotRaconteurException extends \RuntimeException
{
    public const ERROR_CODE = 16;
    public const ERROR_NAME = 'RobotRaconteur.UnknownError';

    /** @param mixed $errorParam a VarValue or null */
    public function __construct(
        string $message = '',
        public string $errorName = '',
        public int $errorCode = 0,
        public string $errorSubName = '',
        public mixed $errorParam = null,
        ?\Throwable $previous = null
    ) {
        if ($this->errorName === '') {
            $this->errorName = static::ERROR_NAME;
        }
        if ($this->errorCode === 0) {
            $this->errorCode = static::ERROR_CODE;
        }
        parent::__construct($message, 0, $previous);
    }
}

/** An error from the service that is not one of the standard errors, or a service definition exception */
class RobotRaconteurRemoteException extends RobotRaconteurException
{
    public const ERROR_CODE = 100;
    public const ERROR_NAME = 'RobotRaconteur.RemoteError';
}

class UnknownException extends RobotRaconteurException
{
    public const ERROR_CODE = 16;
    public const ERROR_NAME = 'RobotRaconteur.UnknownError';
}

class ConnectionException extends RobotRaconteurException
{
    public const ERROR_CODE = 1;
    public const ERROR_NAME = 'RobotRaconteur.ConnectionError';
}

class ProtocolException extends RobotRaconteurException
{
    public const ERROR_CODE = 2;
    public const ERROR_NAME = 'RobotRaconteur.ProtocolError';
}

class ServiceNotFoundException extends RobotRaconteurException
{
    public const ERROR_CODE = 3;
    public const ERROR_NAME = 'RobotRaconteur.ServiceNotFound';
}

class ObjectNotFoundException extends RobotRaconteurException
{
    public const ERROR_CODE = 4;
    public const ERROR_NAME = 'RobotRaconteur.ObjectNotFound';
}

class InvalidEndpointException extends RobotRaconteurException
{
    public const ERROR_CODE = 5;
    public const ERROR_NAME = 'RobotRaconteur.InvalidEndpoint';
}

class EndpointCommunicationFatalException extends RobotRaconteurException
{
    public const ERROR_CODE = 6;
    public const ERROR_NAME = 'RobotRaconteur.EndpointCommunicationFatalError';
}

class NodeNotFoundException extends RobotRaconteurException
{
    public const ERROR_CODE = 7;
    public const ERROR_NAME = 'RobotRaconteur.NodeNotFound';
}

class ServiceException extends RobotRaconteurException
{
    public const ERROR_CODE = 8;
    public const ERROR_NAME = 'RobotRaconteur.ServiceError';
}

class MemberNotFoundException extends RobotRaconteurException
{
    public const ERROR_CODE = 9;
    public const ERROR_NAME = 'RobotRaconteur.MemberNotFound';
}

class MemberFormatMismatchException extends RobotRaconteurException
{
    public const ERROR_CODE = 10;
    public const ERROR_NAME = 'RobotRaconteur.MemberFormatMismatch';
}

class DataTypeMismatchException extends RobotRaconteurException
{
    public const ERROR_CODE = 11;
    public const ERROR_NAME = 'RobotRaconteur.DataTypeMismatch';
}

class DataTypeException extends RobotRaconteurException
{
    public const ERROR_CODE = 12;
    public const ERROR_NAME = 'RobotRaconteur.DataTypeError';
}

class DataSerializationException extends RobotRaconteurException
{
    public const ERROR_CODE = 13;
    public const ERROR_NAME = 'RobotRaconteur.DataSerializationError';
}

class MessageEntryNotFoundException extends RobotRaconteurException
{
    public const ERROR_CODE = 14;
    public const ERROR_NAME = 'RobotRaconteur.MessageEntryNotFound';
}

class MessageElementNotFoundException extends RobotRaconteurException
{
    public const ERROR_CODE = 15;
    public const ERROR_NAME = 'RobotRaconteur.MessageElementNotFound';
}

class InvalidOperationException extends RobotRaconteurException
{
    public const ERROR_CODE = 17;
    public const ERROR_NAME = 'RobotRaconteur.InvalidOperation';
}

class InvalidArgumentException extends RobotRaconteurException
{
    public const ERROR_CODE = 18;
    public const ERROR_NAME = 'RobotRaconteur.InvalidArgument';
}

class OperationFailedException extends RobotRaconteurException
{
    public const ERROR_CODE = 19;
    public const ERROR_NAME = 'RobotRaconteur.OperationFailed';
}

class NullValueException extends RobotRaconteurException
{
    public const ERROR_CODE = 20;
    public const ERROR_NAME = 'RobotRaconteur.NullValue';
}

class InternalErrorException extends RobotRaconteurException
{
    public const ERROR_CODE = 21;
    public const ERROR_NAME = 'RobotRaconteur.InternalError';
}

class SystemResourcePermissionDeniedException extends RobotRaconteurException
{
    public const ERROR_CODE = 22;
    public const ERROR_NAME = 'RobotRaconteur.SystemResourcePermissionDenied';
}

class OutOfSystemResourceException extends RobotRaconteurException
{
    public const ERROR_CODE = 23;
    public const ERROR_NAME = 'RobotRaconteur.OutOfSystemResource';
}

class SystemResourceException extends RobotRaconteurException
{
    public const ERROR_CODE = 24;
    public const ERROR_NAME = 'RobotRaconteur.SystemResourceError';
}

class ResourceNotFoundException extends RobotRaconteurException
{
    public const ERROR_CODE = 25;
    public const ERROR_NAME = 'RobotRaconteur.ResourceNotFound';
}

class IOException extends RobotRaconteurException
{
    public const ERROR_CODE = 26;
    public const ERROR_NAME = 'RobotRaconteur.IOError';
}

class BufferLimitViolationException extends RobotRaconteurException
{
    public const ERROR_CODE = 27;
    public const ERROR_NAME = 'RobotRaconteur.BufferLimitViolation';
}

class ServiceDefinitionException extends RobotRaconteurException
{
    public const ERROR_CODE = 28;
    public const ERROR_NAME = 'RobotRaconteur.ServiceDefinitionError';
}

class OutOfRangeException extends RobotRaconteurException
{
    public const ERROR_CODE = 29;
    public const ERROR_NAME = 'RobotRaconteur.OutOfRange';
}

class KeyNotFoundException extends RobotRaconteurException
{
    public const ERROR_CODE = 30;
    public const ERROR_NAME = 'RobotRaconteur.KeyNotFound';
}

class InvalidConfigurationException extends RobotRaconteurException
{
    public const ERROR_CODE = 31;
    public const ERROR_NAME = 'RobotRaconteur.InvalidConfiguration';
}

class InvalidStateException extends RobotRaconteurException
{
    public const ERROR_CODE = 32;
    public const ERROR_NAME = 'RobotRaconteur.InvalidState';
}

class RequestTimeoutException extends RobotRaconteurException
{
    public const ERROR_CODE = 101;
    public const ERROR_NAME = 'RobotRaconteur.RequestTimeout';
}

class ReadOnlyMemberException extends RobotRaconteurException
{
    public const ERROR_CODE = 102;
    public const ERROR_NAME = 'RobotRaconteur.ReadOnlyMember';
}

class WriteOnlyMemberException extends RobotRaconteurException
{
    public const ERROR_CODE = 103;
    public const ERROR_NAME = 'RobotRaconteur.WriteOnlyMember';
}

class NotImplementedException extends RobotRaconteurException
{
    public const ERROR_CODE = 104;
    public const ERROR_NAME = 'RobotRaconteur.NotImplementedError';
}

class MemberBusyException extends RobotRaconteurException
{
    public const ERROR_CODE = 105;
    public const ERROR_NAME = 'RobotRaconteur.MemberBusy';
}

class ValueNotSetException extends RobotRaconteurException
{
    public const ERROR_CODE = 106;
    public const ERROR_NAME = 'RobotRaconteur.ValueNotSet';
}

class AuthenticationException extends RobotRaconteurException
{
    public const ERROR_CODE = 150;
    public const ERROR_NAME = 'RobotRaconteur.AuthenticationError';
}

class ObjectLockedException extends RobotRaconteurException
{
    public const ERROR_CODE = 151;
    public const ERROR_NAME = 'RobotRaconteur.ObjectLockedError';
}

class PermissionDeniedException extends RobotRaconteurException
{
    public const ERROR_CODE = 152;
    public const ERROR_NAME = 'RobotRaconteur.PermissionDenied';
}

class AbortOperationException extends RobotRaconteurException
{
    public const ERROR_CODE = 107;
    public const ERROR_NAME = 'RobotRaconteur.AbortOperation';
}

class OperationAbortedException extends RobotRaconteurException
{
    public const ERROR_CODE = 108;
    public const ERROR_NAME = 'RobotRaconteur.OperationAborted';
}

class StopIterationException extends RobotRaconteurException
{
    public const ERROR_CODE = 109;
    public const ERROR_NAME = 'RobotRaconteur.StopIteration';
}

class OperationTimeoutException extends RobotRaconteurException
{
    public const ERROR_CODE = 110;
    public const ERROR_NAME = 'RobotRaconteur.OperationTimeout';
}

class OperationCancelledException extends RobotRaconteurException
{
    public const ERROR_CODE = 111;
    public const ERROR_NAME = 'RobotRaconteur.OperationCancelled';
}

/** Maps error replies to exception classes */
final class Errors
{
    /** Standard error classes by error name */
    public const BY_NAME = [
        'RobotRaconteur.UnknownError' => UnknownException::class,
        'RobotRaconteur.ConnectionError' => ConnectionException::class,
        'RobotRaconteur.ProtocolError' => ProtocolException::class,
        'RobotRaconteur.ServiceNotFound' => ServiceNotFoundException::class,
        'RobotRaconteur.ObjectNotFound' => ObjectNotFoundException::class,
        'RobotRaconteur.InvalidEndpoint' => InvalidEndpointException::class,
        'RobotRaconteur.EndpointCommunicationFatalError' => EndpointCommunicationFatalException::class,
        'RobotRaconteur.NodeNotFound' => NodeNotFoundException::class,
        'RobotRaconteur.ServiceError' => ServiceException::class,
        'RobotRaconteur.MemberNotFound' => MemberNotFoundException::class,
        'RobotRaconteur.MemberFormatMismatch' => MemberFormatMismatchException::class,
        'RobotRaconteur.DataTypeMismatch' => DataTypeMismatchException::class,
        'RobotRaconteur.DataTypeError' => DataTypeException::class,
        'RobotRaconteur.DataSerializationError' => DataSerializationException::class,
        'RobotRaconteur.MessageEntryNotFound' => MessageEntryNotFoundException::class,
        'RobotRaconteur.MessageElementNotFound' => MessageElementNotFoundException::class,
        'RobotRaconteur.InvalidOperation' => InvalidOperationException::class,
        'RobotRaconteur.InvalidArgument' => InvalidArgumentException::class,
        'RobotRaconteur.OperationFailed' => OperationFailedException::class,
        'RobotRaconteur.NullValue' => NullValueException::class,
        'RobotRaconteur.InternalError' => InternalErrorException::class,
        'RobotRaconteur.SystemResourcePermissionDenied' => SystemResourcePermissionDeniedException::class,
        'RobotRaconteur.OutOfSystemResource' => OutOfSystemResourceException::class,
        'RobotRaconteur.SystemResourceError' => SystemResourceException::class,
        'RobotRaconteur.ResourceNotFound' => ResourceNotFoundException::class,
        'RobotRaconteur.IOError' => IOException::class,
        'RobotRaconteur.BufferLimitViolation' => BufferLimitViolationException::class,
        'RobotRaconteur.ServiceDefinitionError' => ServiceDefinitionException::class,
        'RobotRaconteur.OutOfRange' => OutOfRangeException::class,
        'RobotRaconteur.KeyNotFound' => KeyNotFoundException::class,
        'RobotRaconteur.InvalidConfiguration' => InvalidConfigurationException::class,
        'RobotRaconteur.InvalidState' => InvalidStateException::class,
        'RobotRaconteur.RequestTimeout' => RequestTimeoutException::class,
        'RobotRaconteur.ReadOnlyMember' => ReadOnlyMemberException::class,
        'RobotRaconteur.WriteOnlyMember' => WriteOnlyMemberException::class,
        'RobotRaconteur.NotImplementedError' => NotImplementedException::class,
        'RobotRaconteur.MemberBusy' => MemberBusyException::class,
        'RobotRaconteur.ValueNotSet' => ValueNotSetException::class,
        'RobotRaconteur.AuthenticationError' => AuthenticationException::class,
        'RobotRaconteur.ObjectLockedError' => ObjectLockedException::class,
        'RobotRaconteur.PermissionDenied' => PermissionDeniedException::class,
        'RobotRaconteur.AbortOperation' => AbortOperationException::class,
        'RobotRaconteur.OperationAborted' => OperationAbortedException::class,
        'RobotRaconteur.StopIteration' => StopIterationException::class,
        'RobotRaconteur.OperationTimeout' => OperationTimeoutException::class,
        'RobotRaconteur.OperationCancelled' => OperationCancelledException::class,
        'RobotRaconteur.RemoteError' => RobotRaconteurRemoteException::class,
    ];

    /** Standard error classes by error code, for names this client does not know */
    public const BY_CODE = [
        16 => UnknownException::class,
        1 => ConnectionException::class,
        2 => ProtocolException::class,
        3 => ServiceNotFoundException::class,
        4 => ObjectNotFoundException::class,
        5 => InvalidEndpointException::class,
        6 => EndpointCommunicationFatalException::class,
        7 => NodeNotFoundException::class,
        8 => ServiceException::class,
        9 => MemberNotFoundException::class,
        10 => MemberFormatMismatchException::class,
        11 => DataTypeMismatchException::class,
        12 => DataTypeException::class,
        13 => DataSerializationException::class,
        14 => MessageEntryNotFoundException::class,
        15 => MessageElementNotFoundException::class,
        17 => InvalidOperationException::class,
        18 => InvalidArgumentException::class,
        19 => OperationFailedException::class,
        20 => NullValueException::class,
        21 => InternalErrorException::class,
        22 => SystemResourcePermissionDeniedException::class,
        23 => OutOfSystemResourceException::class,
        24 => SystemResourceException::class,
        25 => ResourceNotFoundException::class,
        26 => IOException::class,
        27 => BufferLimitViolationException::class,
        28 => ServiceDefinitionException::class,
        29 => OutOfRangeException::class,
        30 => KeyNotFoundException::class,
        31 => InvalidConfigurationException::class,
        32 => InvalidStateException::class,
        101 => RequestTimeoutException::class,
        102 => ReadOnlyMemberException::class,
        103 => WriteOnlyMemberException::class,
        104 => NotImplementedException::class,
        105 => MemberBusyException::class,
        106 => ValueNotSetException::class,
        150 => AuthenticationException::class,
        151 => ObjectLockedException::class,
        152 => PermissionDeniedException::class,
        107 => AbortOperationException::class,
        108 => OperationAbortedException::class,
        109 => StopIterationException::class,
        110 => OperationTimeoutException::class,
        111 => OperationCancelledException::class,
        100 => RobotRaconteurRemoteException::class,
    ];

    /**
     * The exception for an error reply. $types gives generated exception classes by qualified name.
     *
     * @param array<string, class-string<RobotRaconteurException>> $types
     */
    public static function create(int $code, string $name, string $message, string $sub = '', mixed $param = null, array $types = []): RobotRaconteurException
    {
        $cls = $types[$name] ?? self::BY_NAME[$name] ?? self::BY_CODE[$code] ?? RobotRaconteurRemoteException::class;
        return new $cls($message, $name, $code, $sub, $param);
    }
}
