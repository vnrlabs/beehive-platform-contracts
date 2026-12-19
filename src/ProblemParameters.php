<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use InvalidArgumentException;

/** @internal */
final class ProblemParameters
{
    /** @return array<string, bool|float|int|string|null> */
    public static function snapshot(array $parameters): array
    {
        $snapshot = [];
        foreach ($parameters as $name => $value) {
            if (! is_string($name) || $name === '' || (! is_scalar($value) && $value !== null)
                || (is_float($value) && ! is_finite($value))) {
                throw new InvalidArgumentException('platform-contracts::exceptions.invalid_translation_parameters');
            }

            $snapshot[$name] = $value;
        }

        return $snapshot;
    }
}
