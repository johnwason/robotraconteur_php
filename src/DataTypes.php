<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// Protocol constants: robotraconteur_standards draft/message_v2.md and draft/object_protocol.md, checked
// against the core (RobotRaconteurCore/include/RobotRaconteur/DataTypes.h and Message.h).

declare(strict_types=1);

namespace RobotRaconteur;

final class DataTypes
{
    public const VOID = 0;
    public const DOUBLE = 1;
    public const SINGLE = 2;
    public const INT8 = 3;
    public const UINT8 = 4;
    public const INT16 = 5;
    public const UINT16 = 6;
    public const INT32 = 7;
    public const UINT32 = 8;
    public const INT64 = 9;
    public const UINT64 = 10;
    public const STRING = 11;
    public const CDOUBLE = 12;
    public const CSINGLE = 13;
    public const BOOL = 14;
    public const STRUCTURE = 101;
    public const VECTOR = 102;          // map_int32
    public const DICTIONARY = 103;      // map_string
    public const OBJECT = 104;
    public const VARVALUE = 105;
    public const VAROBJECT = 106;
    public const LIST = 108;
    public const POD = 109;
    public const POD_ARRAY = 110;
    public const POD_MULTIDIMARRAY = 111;
    public const ENUM = 112;
    public const NAMEDTYPE = 113;
    public const NAMEDARRAY = 114;
    public const NAMEDARRAY_ARRAY = 115;
    public const NAMEDARRAY_MULTIDIMARRAY = 116;
    public const MULTIDIMARRAY = 117;

    /** Numeric types by name: [type code, bytes per element, pack format, values per element] */
    public const PRIMITIVES = [
        'double' => [1, 8, 'e', 1],
        'single' => [2, 4, 'g', 1],
        'int8' => [3, 1, 'c', 1],
        'uint8' => [4, 1, 'C', 1],
        'int16' => [5, 2, 's', 1],
        'uint16' => [6, 2, 'v', 1],
        'int32' => [7, 4, 'l', 1],
        'uint32' => [8, 4, 'V', 1],
        'int64' => [9, 8, 'q', 1],
        'uint64' => [10, 8, 'P', 1],
        'cdouble' => [12, 16, 'e', 2],
        'csingle' => [13, 8, 'g', 2],
        'bool' => [14, 1, 'C', 1],
    ];

    /** Numeric type names by type code */
    public const PRIMITIVE_NAMES = [
        1 => 'double', 2 => 'single', 3 => 'int8', 4 => 'uint8', 5 => 'int16', 6 => 'uint16', 7 => 'int32',
        8 => 'uint32', 9 => 'int64', 10 => 'uint64', 12 => 'cdouble', 13 => 'csingle', 14 => 'bool',
    ];

    /** Bytes per element of a numeric type code, or 0 if it is not numeric */
    public static function size(int $type): int
    {
        $n = self::PRIMITIVE_NAMES[$type] ?? null;
        return $n === null ? 0 : self::PRIMITIVES[$n][1];
    }
}

final class MessageEntryType
{
    public const NULL = 0;
    public const STREAM_OP = 1;
    public const STREAM_OP_RET = 2;
    public const STREAM_CHECK_CAPABILITY = 3;
    public const STREAM_CHECK_CAPABILITY_RET = 4;
    public const GET_SERVICE_DESC = 101;
    public const GET_SERVICE_DESC_RET = 102;
    public const OBJECT_TYPE_NAME = 103;
    public const OBJECT_TYPE_NAME_RET = 104;
    public const SERVICE_CLOSED = 105;
    public const SERVICE_CLOSED_RET = 106;
    public const CONNECT_CLIENT = 107;
    public const CONNECT_CLIENT_RET = 108;
    public const DISCONNECT_CLIENT = 109;
    public const DISCONNECT_CLIENT_RET = 110;
    public const CONNECTION_TEST = 111;
    public const CONNECTION_TEST_RET = 112;
    public const GET_SERVICE_ATTRIBUTES = 119;
    public const GET_SERVICE_ATTRIBUTES_RET = 120;
    public const CONNECT_CLIENT_COMBINED = 121;
    public const CONNECT_CLIENT_COMBINED_RET = 122;
    public const ENDPOINT_CHECK_CAPABILITY = 501;
    public const ENDPOINT_CHECK_CAPABILITY_RET = 502;
    public const SERVICE_CHECK_CAPABILITY_REQ = 1101;
    public const SERVICE_CHECK_CAPABILITY_RET = 1102;
    public const CLIENT_KEEP_ALIVE_REQ = 1105;
    public const CLIENT_KEEP_ALIVE_RET = 1106;
    public const CLIENT_SESSION_OP_REQ = 1107;
    public const CLIENT_SESSION_OP_RET = 1108;
    public const SERVICE_PATH_RELEASED_REQ = 1109;
    public const SERVICE_PATH_RELEASED_RET = 1110;
    public const PROPERTY_GET_REQ = 1111;
    public const PROPERTY_GET_RES = 1112;
    public const PROPERTY_SET_REQ = 1113;
    public const PROPERTY_SET_RES = 1114;
    public const FUNCTION_CALL_REQ = 1121;
    public const FUNCTION_CALL_RES = 1122;
    public const GENERATOR_NEXT_REQ = 1123;
    public const GENERATOR_NEXT_RES = 1124;
    public const EVENT_REQ = 1131;
    public const EVENT_RES = 1132;
    public const PIPE_PACKET = 1141;
    public const PIPE_PACKET_RET = 1142;
    public const CALLBACK_CALL_REQ = 1151;
    public const CALLBACK_CALL_RET = 1152;
    public const WIRE_PACKET = 1161;
    public const WIRE_PEEK_IN_VALUE_REQ = 1181;
    public const WIRE_PEEK_IN_VALUE_RET = 1182;
    public const WIRE_PEEK_OUT_VALUE_REQ = 1183;
    public const WIRE_PEEK_OUT_VALUE_RET = 1184;
    public const WIRE_POKE_OUT_VALUE_REQ = 1185;
    public const WIRE_POKE_OUT_VALUE_RET = 1186;
}

final class MessageErrorType
{
    public const NONE = 0;
    public const CONNECTION_ERROR = 1;
    public const PROTOCOL_ERROR = 2;
    public const INVALID_ENDPOINT = 5;
    public const SERVICE_ERROR = 8;
    public const MEMBER_NOT_FOUND = 9;
    public const DATA_TYPE_ERROR = 12;
    public const INVALID_OPERATION = 17;
    public const INVALID_ARGUMENT = 18;
    public const REMOTE_ERROR = 100;
    public const REQUEST_TIMEOUT = 101;
    public const ABORT_OPERATION = 107;
    public const STOP_ITERATION = 109;
}

/** Transport capability codes offered in CreateConnection (core TransportCapabilityCode) */
final class TransportCapability
{
    public const PAGE_MASK = 0xfff00000;
    public const MESSAGE2_BASIC_PAGE = 0x02000000;
    public const MESSAGE2_BASIC_ENABLE = 0x00000001;
    public const MESSAGE2_BASIC_CONNECT_COMBINED = 0x00000002;
}
