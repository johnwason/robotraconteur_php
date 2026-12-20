<?php
// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace RobotRaconteur;

/** 128-bit node identifier (16 bytes, as sent in message headers) */
final class NodeID
{
    public readonly string $bytes;

    /** @param string $id 16 raw bytes, or text as {xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx}, with or without braces and dashes */
    public function __construct(string $id)
    {
        if (strlen($id) === 16) {
            $this->bytes = $id;
            return;
        }
        $hex = str_replace(['{', '}', '-'], '', $id);
        if (!preg_match('/^[0-9a-fA-F]{32}$/', $hex)) {
            throw new InvalidArgumentException("Invalid NodeID: $id");
        }
        $this->bytes = (string) hex2bin($hex);
    }

    public static function any(): self
    {
        return new self(str_repeat("\0", 16));
    }

    /** A new random ID (version 4 UUID) */
    public static function newUnique(): self
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return new self($b);
    }

    public function isAny(): bool
    {
        return $this->bytes === str_repeat("\0", 16);
    }

    public function equals(NodeID $o): bool
    {
        return $this->bytes === $o->bytes;
    }

    public function __toString(): string
    {
        $h = bin2hex($this->bytes);
        return '{' . substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-'
            . substr($h, 20) . '}';
    }
}
