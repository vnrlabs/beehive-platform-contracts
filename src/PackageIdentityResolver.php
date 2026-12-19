<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use InvalidArgumentException;
use JsonException;

final class PackageIdentityResolver
{
    public static function fromManifest(string $path): PackageIdentity
    {
        if ($path === '' || ! is_file($path) || ($contents = @file_get_contents($path)) === false) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_package_manifest');
        }

        try {
            $manifest = json_decode($contents, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $failure) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_package_manifest', previous: $failure);
        }

        if (! is_array($manifest) || ! is_string($manifest['name'] ?? null)) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_package_manifest');
        }

        return new PackageIdentity($manifest['name']);
    }
}
