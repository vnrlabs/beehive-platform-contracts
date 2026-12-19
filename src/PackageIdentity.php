<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use InvalidArgumentException;

final readonly class PackageIdentity
{
    public string $shortName;

    /** Use a trusted Composer name supplied at package or host registration. */
    public function __construct(public string $fullName)
    {
        if (! preg_match('/\A[a-z0-9]+(?:[_.-][a-z0-9]+)*\/([a-z0-9]+(?:(?:[_.]|-{1,2})[a-z0-9]+)*)\z/', $fullName, $parts)) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_package_name');
        }

        $this->shortName = $parts[1];
    }
}
