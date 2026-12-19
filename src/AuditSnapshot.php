<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use InvalidArgumentException;
use JsonException;

/** @internal */
final class AuditSnapshot
{
    public static function copy(mixed $value): null|bool|int|float|string|array
    {
        $snapshot = self::copyValue($value, 0);

        try {
            json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_audit_snapshot_json', previous: $exception);
        }

        return $snapshot;
    }

    private static function copyValue(mixed $value, int $depth): null|bool|int|float|string|array
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if (! is_array($value) || $depth >= 500) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_audit_snapshot_value');
        }

        $snapshot = [];
        foreach ($value as $key => $item) {
            $snapshot[$key] = self::copyValue($item, $depth + 1);
        }

        return $snapshot;
    }

    public static function equals(mixed $left, mixed $right): bool
    {
        if (! is_array($left) || ! is_array($right)) {
            return $left === $right;
        }

        if (count($left) !== count($right) || array_is_list($left) !== array_is_list($right)) {
            return false;
        }

        foreach ($left as $key => $value) {
            if (! array_key_exists($key, $right) || ! self::equals($value, $right[$key])) {
                return false;
            }
        }

        return true;
    }
}
