<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use InvalidArgumentException;

final readonly class PrincipalClaim
{
    public function __construct(
        public string $name,
        public string|int|float|bool|null $value,
        public string $source,
    ) {
        if (! preg_match('/\A[a-zA-Z][a-zA-Z0-9_.:-]{0,127}\z/', $name)
            || $source === '' || strlen($source) > 4096
            || (is_string($value) && strlen($value) > 4096)
            || (is_float($value) && ! is_finite($value))) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_principal_claim');
        }
    }
}
