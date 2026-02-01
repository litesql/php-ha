<?php

declare(strict_types=1);

namespace LiteSQL\HA\Client;

use Google\Protobuf\Any;
use Google\Protobuf\BoolValue;
use Google\Protobuf\BytesValue;
use Google\Protobuf\DoubleValue;
use Google\Protobuf\FloatValue;
use Google\Protobuf\GPBEmpty;
use Google\Protobuf\Int32Value;
use Google\Protobuf\Int64Value;
use Google\Protobuf\StringValue;
use Google\Protobuf\Timestamp;
use Google\Protobuf\UInt32Value;
use Google\Protobuf\UInt64Value;
use DateTimeInterface;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Converter utilities for protobuf Any type conversion.
 */
class Converter
{
    private const TYPE_URL_PREFIX = 'type.googleapis.com/google.protobuf.';

    /**
     * Convert a PHP value to protobuf Any format.
     */
    public static function toAny(mixed $value): Any
    {
        $any = new Any();

        if ($value === null) {
            $any->pack(new GPBEmpty());
            return $any;
        }

        if (is_string($value)) {
            $wrapper = new StringValue();
            $wrapper->setValue($value);
            $any->pack($wrapper);
            return $any;
        }

        if (is_bool($value)) {
            $wrapper = new BoolValue();
            $wrapper->setValue($value);
            $any->pack($wrapper);
            return $any;
        }

        if (is_int($value)) {
            if ($value >= -2147483648 && $value <= 2147483647) {
                $wrapper = new Int32Value();
                $wrapper->setValue($value);
            } else {
                $wrapper = new Int64Value();
                $wrapper->setValue($value);
            }
            $any->pack($wrapper);
            return $any;
        }

        if (is_float($value)) {
            $wrapper = new DoubleValue();
            $wrapper->setValue($value);
            $any->pack($wrapper);
            return $any;
        }

        if ($value instanceof DateTimeInterface) {
            $timestamp = new Timestamp();
            $timestamp->fromDateTime($value);
            $any->pack($timestamp);
            return $any;
        }

        if (is_resource($value) && get_resource_type($value) === 'stream') {
            $wrapper = new BytesValue();
            $wrapper->setValue(stream_get_contents($value));
            $any->pack($wrapper);
            return $any;
        }

        throw new InvalidArgumentException('Unsupported type: ' . gettype($value));
    }

    /**
     * Convert a protobuf Any value to PHP value.
     */
    public static function fromAny(?Any $any): mixed
    {
        if ($any === null || $any->getTypeUrl() === '') {
            return null;
        }

        $typeUrl = $any->getTypeUrl();

        return match ($typeUrl) {
            self::TYPE_URL_PREFIX . 'Empty' => null,
            self::TYPE_URL_PREFIX . 'StringValue' => self::unpackStringValue($any),
            self::TYPE_URL_PREFIX . 'DoubleValue' => self::unpackDoubleValue($any),
            self::TYPE_URL_PREFIX . 'FloatValue' => self::unpackFloatValue($any),
            self::TYPE_URL_PREFIX . 'Int64Value' => self::unpackInt64Value($any),
            self::TYPE_URL_PREFIX . 'Int32Value' => self::unpackInt32Value($any),
            self::TYPE_URL_PREFIX . 'UInt64Value' => self::unpackUInt64Value($any),
            self::TYPE_URL_PREFIX . 'UInt32Value' => self::unpackUInt32Value($any),
            self::TYPE_URL_PREFIX . 'BoolValue' => self::unpackBoolValue($any),
            self::TYPE_URL_PREFIX . 'Timestamp' => self::unpackTimestamp($any),
            self::TYPE_URL_PREFIX . 'BytesValue' => self::unpackBytesValue($any),
            default => throw new InvalidArgumentException('Unsupported type: ' . $typeUrl),
        };
    }

    private static function unpackStringValue(Any $any): string
    {
        $wrapper = new StringValue();
        $any->unpack($wrapper);
        return $wrapper->getValue();
    }

    private static function unpackDoubleValue(Any $any): float
    {
        $wrapper = new DoubleValue();
        $any->unpack($wrapper);
        return $wrapper->getValue();
    }

    private static function unpackFloatValue(Any $any): float
    {
        $wrapper = new FloatValue();
        $any->unpack($wrapper);
        return $wrapper->getValue();
    }

    private static function unpackInt64Value(Any $any): int
    {
        $wrapper = new Int64Value();
        $any->unpack($wrapper);
        return $wrapper->getValue();
    }

    private static function unpackInt32Value(Any $any): int
    {
        $wrapper = new Int32Value();
        $any->unpack($wrapper);
        return $wrapper->getValue();
    }

    private static function unpackUInt64Value(Any $any): int
    {
        $wrapper = new UInt64Value();
        $any->unpack($wrapper);
        return $wrapper->getValue();
    }

    private static function unpackUInt32Value(Any $any): int
    {
        $wrapper = new UInt32Value();
        $any->unpack($wrapper);
        return $wrapper->getValue();
    }

    private static function unpackBoolValue(Any $any): bool
    {
        $wrapper = new BoolValue();
        $any->unpack($wrapper);
        return $wrapper->getValue();
    }

    private static function unpackTimestamp(Any $any): DateTimeImmutable
    {
        $timestamp = new Timestamp();
        $any->unpack($timestamp);
        return $timestamp->toDateTime();
    }

    private static function unpackBytesValue(Any $any): string
    {
        $wrapper = new BytesValue();
        $any->unpack($wrapper);
        return $wrapper->getValue();
    }
}
